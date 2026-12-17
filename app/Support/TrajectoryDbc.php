<?php



declare(strict_types=1);

namespace Acme\Panel\Support;

use Acme\Panel\Core\Config;
use Acme\Panel\Core\Lang;

final class TrajectoryDbc
{
    private const CACHE_VERSION = 1;

    
    private static array $cache = [];

    
    public static function maps(?int $serverId = null): array
    {
        $serverId ??= ServerContext::currentId();
        $key = $serverId . '|' . Lang::locale();
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $fromDisk = self::loadFromDisk($serverId);
        if ($fromDisk !== null) {
            return self::$cache[$key] = $fromDisk;
        }

        $maps = self::build($serverId);
        self::$cache[$key] = $maps;
        self::persist($serverId, $maps);
        return $maps;
    }

    
    public static function areaByFlag(int $flag): ?array
    {
        $maps = self::maps();
        $row = $maps['areaByFlag'][$flag] ?? null;
        return is_array($row) ? $row : null;
    }

    public static function areaNameById(int $areaId): ?string
    {
        $maps = self::maps();
        $row = $maps['areaById'][$areaId] ?? null;
        return is_array($row) && (string) ($row['name'] ?? '') !== '' ? (string) $row['name'] : null;
    }

    
    public static function achievement(int $id): array
    {
        $maps = self::maps();
        $row = $maps['achievements'][$id] ?? null;
        if (!is_array($row)) {
            return ['name' => '', 'desc' => ''];
        }
        return ['name' => (string) ($row['name'] ?? ''), 'desc' => (string) ($row['desc'] ?? '')];
    }

    
    public static function criteria(int $id): ?array
    {
        $maps = self::maps();
        $row = $maps['criteria'][$id] ?? null;
        return is_array($row) ? $row : null;
    }

    public static function skillName(int $id): ?string
    {
        $maps = self::maps();
        $name = $maps['skills'][$id] ?? null;
        return is_string($name) && $name !== '' ? $name : null;
    }

    public static function zoneCategory(int $questSortId): string
    {
        if ($questSortId > 0) {
            return self::areaNameById($questSortId) ?? ('#' . $questSortId);
        }
        if ($questSortId < 0) {
            $maps = self::maps();
            $name = $maps['questSorts'][-$questSortId] ?? null;
            return is_string($name) && $name !== '' ? $name : ('#' . (-$questSortId));
        }
        return Lang::get('app.character.trajectory.misc.other');
    }

    
    public static function lfgForMap(int $mapId): array
    {
        $maps = self::maps();
        $rows = $maps['lfg'][$mapId] ?? [];
        return is_array($rows) ? $rows : [];
    }

    
    public static function exploredGroups(string $raw): array
    {
        $words = preg_split('/\s+/', trim($raw)) ?: [];

        
        $areas = [];
        foreach ($words as $wordIndex => $word) {
            if ($word === '' || !ctype_digit($word)) {
                continue;
            }
            $value = (int) $word;
            if ($value === 0) {
                continue;
            }
            for ($bit = 0; $bit < 32; $bit++) {
                if (($value & (1 << $bit)) === 0) {
                    continue;
                }
                $flag = $wordIndex * 32 + $bit;
                $area = self::areaByFlag($flag);
                if ($area === null) {
                    continue;
                }
                $areas[$area['id']] = ['name' => $area['name'], 'map' => $area['map']];
            }
        }

        $grouped = [];
        foreach ($areas as $area) {
            $map = (int) $area['map'];
            if (!isset($grouped[$map])) {
                $grouped[$map] = ['map' => $map, 'map_name' => (string) (GameMaps::mapName($map) ?? ('map ' . $map)), 'areas' => [], 'count' => 0];
            }
            if ($area['name'] !== '' && !in_array($area['name'], $grouped[$map]['areas'], true)) {
                $grouped[$map]['areas'][] = $area['name'];
            }
        }
        foreach ($grouped as &$group) {
            $group['count'] = count($group['areas']);
        }
        unset($group);
        ksort($grouped);
        return array_values($grouped);
    }

    
    public static function releaseRoot(?int $serverId = null): ?string
    {
        $serverId ??= ServerContext::currentId();
        $server = ServerContext::server($serverId);
        $hints = [];
        if (is_array($server)) {
            $realmId = (int) ($server['realm_id'] ?? 0);
            if ($realmId > 0) {
                $hints[] = (string) $realmId;
            }
            if (preg_match('/^\s*(\d+)/', (string) ($server['name'] ?? ''), $m)) {
                $hints[] = $m[1];
            }
            if (preg_match('/(\d+)$/', (string) ($server['characters']['database'] ?? ''), $m)) {
                $hints[] = $m[1];
            }
        }

        $candidates = [];
        $configured = trim((string) Config::get('app.server_root', ''));
        if ($configured !== '' && is_dir($configured)) {
            $candidates[] = rtrim($configured, '\\/');
        }

        $serverRoot = dirname(__DIR__, 4);
        foreach (array_values(array_unique([$serverRoot, dirname($serverRoot)])) as $root) {
            $candidates[] = rtrim((string) $root, '\\/');
        }

        foreach ($candidates as $root) {
            $releaseBase = $root . DIRECTORY_SEPARATOR . 'release';
            $realms = $hints;
            if (is_dir($releaseBase)) {
                $dirs = [];
                foreach (@scandir($releaseBase) ?: [] as $entry) {
                    if (ctype_digit($entry) && is_dir($releaseBase . DIRECTORY_SEPARATOR . $entry)) {
                        $dirs[] = $entry;
                    }
                }
                rsort($dirs, SORT_NATURAL);
                $realms = array_merge($realms, $dirs);
            }
            foreach (array_values(array_unique($realms)) as $realm) {
                $release = $releaseBase . DIRECTORY_SEPARATOR . $realm;
                if (is_dir($release . DIRECTORY_SEPARATOR . 'configs') || is_dir($release . DIRECTORY_SEPARATOR . 'Data')) {
                    return $release;
                }
            }
        }

        return null;
    }

    private static function dbcDirectory(int $serverId): ?string
    {
        $candidates = [];
        $configured = trim((string) Config::get('app.game_data_dir', ''));
        if ($configured !== '') {
            $candidates[] = rtrim($configured, '\\/') . DIRECTORY_SEPARATOR . 'dbc';
            $candidates[] = rtrim($configured, '\\/');
        }

        $release = self::releaseRoot($serverId);
        if ($release !== null) {
            $candidates[] = $release . DIRECTORY_SEPARATOR . 'Data' . DIRECTORY_SEPARATOR . 'dbc';
        }

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_dir($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    
    private static function build(int $serverId): array
    {
        $empty = [
            'areaByFlag' => [], 'areaById' => [], 'achievements' => [], 'criteria' => [],
            'skills' => [], 'questSorts' => [], 'lfg' => [],
        ];

        $dir = self::dbcDirectory($serverId);
        if ($dir === null) {
            return $empty;
        }

        $out = $empty;

        $areaPath = $dir . DIRECTORY_SEPARATOR . 'AreaTable.dbc';
        $areaReader = is_file($areaPath) ? DbcReader::open($areaPath) : null;
        if ($areaReader !== null) {
            $slot = self::localeSlot($areaReader, 11);
            $nameField = 11 + $slot;
            foreach ($areaReader->records([0, 1, 3, $nameField]) as $record) {
                $id = (int) ($record[0] ?? 0);
                $flag = (int) ($record[3] ?? 0);
                $name = (string) ($areaReader->string((int) ($record[$nameField] ?? 0)) ?? '');
                if ($id <= 0) {
                    continue;
                }
                $row = ['map' => (int) ($record[1] ?? 0), 'name' => $name, 'flag' => $flag];
                $out['areaById'][$id] = $row;
                if ($flag > 0) {
                    $out['areaByFlag'][$flag] = ['id' => $id, 'map' => $row['map'], 'name' => $name];
                }
            }
        }

        $achPath = $dir . DIRECTORY_SEPARATOR . 'Achievement.dbc';
        $achReader = is_file($achPath) ? DbcReader::open($achPath) : null;
        if ($achReader !== null) {
            $slot = self::localeSlot($achReader, 4);
            $titleField = 4 + $slot;
            $descField = 21 + $slot;
            foreach ($achReader->records([0, $titleField, $descField]) as $record) {
                $id = (int) ($record[0] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $out['achievements'][$id] = [
                    'name' => (string) ($achReader->string((int) ($record[$titleField] ?? 0)) ?? ''),
                    'desc' => (string) ($achReader->string((int) ($record[$descField] ?? 0)) ?? ''),
                ];
            }
        }

        $critPath = $dir . DIRECTORY_SEPARATOR . 'Achievement_Criteria.dbc';
        $critReader = is_file($critPath) ? DbcReader::open($critPath) : null;
        if ($critReader !== null) {
            foreach ($critReader->records([0, 1, 2, 3]) as $record) {
                $id = (int) ($record[0] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $out['criteria'][$id] = [
                    'ach' => (int) ($record[1] ?? 0),
                    'type' => (int) ($record[2] ?? 0),
                    'asset' => (int) ($record[3] ?? 0),
                ];
            }
        }

        $skillPath = $dir . DIRECTORY_SEPARATOR . 'SkillLine.dbc';
        $skillReader = is_file($skillPath) ? DbcReader::open($skillPath) : null;
        if ($skillReader !== null) {
            $slot = self::localeSlot($skillReader, 3);
            $nameField = 3 + $slot;
            foreach ($skillReader->records([0, $nameField]) as $record) {
                $id = (int) ($record[0] ?? 0);
                $name = (string) ($skillReader->string((int) ($record[$nameField] ?? 0)) ?? '');
                if ($id > 0 && $name !== '') {
                    $out['skills'][$id] = $name;
                }
            }
        }

        $qsortPath = $dir . DIRECTORY_SEPARATOR . 'QuestSort.dbc';
        $qsortReader = is_file($qsortPath) ? DbcReader::open($qsortPath) : null;
        if ($qsortReader !== null) {
            $slot = self::localeSlot($qsortReader, 1);
            $nameField = 1 + $slot;
            foreach ($qsortReader->records([0, $nameField]) as $record) {
                $id = (int) ($record[0] ?? 0);
                $name = (string) ($qsortReader->string((int) ($record[$nameField] ?? 0)) ?? '');
                if ($id > 0 && $name !== '') {
                    $out['questSorts'][$id] = $name;
                }
            }
        }

        $lfgPath = $dir . DIRECTORY_SEPARATOR . 'LFGDungeons.dbc';
        $lfgReader = is_file($lfgPath) ? DbcReader::open($lfgPath) : null;
        if ($lfgReader !== null && $lfgReader->fieldCount() > 23) {
            foreach ($lfgReader->records([0, 18, 19, 23]) as $record) {
                $map = (int) ($record[23] ?? 0);
                if ($map <= 0) {
                    continue;
                }
                $out['lfg'][$map][] = [
                    'id' => (int) ($record[0] ?? 0),
                    'min' => (int) ($record[18] ?? 0),
                    'max' => (int) ($record[19] ?? 0),
                ];
            }
        }

        return $out;
    }

    
    private static function localeSlot(DbcReader $reader, int $nameBaseField): int
    {
        $wanted = strtolower(str_replace('-', '_', Lang::locale()));
        $preferred = str_starts_with($wanted, 'zh')
            ? [4, 6, 5, 7, 0, 1, 2, 3]
            : [0, 5, 4, 6, 7, 1, 2, 3];
        for ($slot = 0; $slot < 16; $slot++) {
            if (!in_array($slot, $preferred, true)) {
                $preferred[] = $slot;
            }
        }
        foreach ($preferred as $slot) {
            if (self::slotHasData($reader, $nameBaseField + $slot)) {
                return $slot;
            }
        }
        return 0;
    }

    private static function slotHasData(DbcReader $reader, int $field, int $sample = 160): bool
    {
        if ($field < 0 || $field >= $reader->fieldCount()) {
            return false;
        }
        $checked = 0;
        $hits = 0;
        foreach ($reader->records([$field]) as $record) {
            $checked++;
            if ($reader->string((int) ($record[$field] ?? 0)) !== null) {
                $hits++;
            }
            if ($checked >= $sample) {
                break;
            }
        }
        return $checked > 0 && $hits >= max(1, (int) floor($checked * 0.5));
    }

    private static function cacheFile(int $serverId): string
    {
        $base = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'game_names';
        $locale = strtolower(str_replace('-', '_', Lang::locale()));
        return $base . DIRECTORY_SEPARATOR . 's' . $serverId . '_' . $locale . '_trajectory_dbc.json';
    }

    
    private static function loadFromDisk(int $serverId): ?array
    {
        $file = self::cacheFile($serverId);
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || (int) ($decoded['v'] ?? 0) !== self::CACHE_VERSION) {
            return null;
        }
        $maps = $decoded['maps'] ?? null;
        if (!is_array($maps)) {
            return null;
        }
        return [
            'areaByFlag' => is_array($maps['areaByFlag'] ?? null) ? $maps['areaByFlag'] : [],
            'areaById' => is_array($maps['areaById'] ?? null) ? $maps['areaById'] : [],
            'achievements' => is_array($maps['achievements'] ?? null) ? $maps['achievements'] : [],
            'criteria' => is_array($maps['criteria'] ?? null) ? $maps['criteria'] : [],
            'skills' => is_array($maps['skills'] ?? null) ? $maps['skills'] : [],
            'questSorts' => is_array($maps['questSorts'] ?? null) ? $maps['questSorts'] : [],
            'lfg' => is_array($maps['lfg'] ?? null) ? $maps['lfg'] : [],
        ];
    }

    
    private static function persist(int $serverId, array $maps): void
    {
        if (($maps['areaByFlag'] ?? []) === [] && ($maps['achievements'] ?? []) === []) {
            return;
        }
        $file = self::cacheFile($serverId);
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }
        $payload = json_encode(['v' => self::CACHE_VERSION, 'maps' => $maps], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            return;
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $payload) !== false) {
            @rename($tmp, $file);
        }
    }
}
