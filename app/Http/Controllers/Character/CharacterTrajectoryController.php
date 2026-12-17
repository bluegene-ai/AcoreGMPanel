<?php



declare(strict_types=1);

namespace Acme\Panel\Http\Controllers\Character;

use Acme\Panel\Core\{Controller, Lang, Request, Response};
use Acme\Panel\Domain\Character\CharacterTrajectoryRepository;
use Acme\Panel\Support\Audit;
use Acme\Panel\Support\Auth;
use Throwable;

class CharacterTrajectoryController extends Controller
{
    private ?CharacterTrajectoryRepository $repo = null;

    private function repo(): CharacterTrajectoryRepository
    {
        if ($this->repo === null) {
            $this->repo = new CharacterTrajectoryRepository();
        }
        return $this->repo;
    }

    public function index(Request $request): Response
    {
        if (!Auth::check()) {
            return $this->redirect('/account/login');
        }
        $this->requireCapability('characters.trajectory');
        $this->switchServerAndRebind($request, $this->repo());

        $format = strtolower(trim((string) $request->input('format', '')));
        $wantJson = $format === 'json';

        $raw = trim((string) $request->input('guids', ''));
        if ($raw === '') {
            $raw = trim((string) $request->input('guid', ''));
        }

        $focusInput = $request->input('focus', []);
        if (is_string($focusInput)) {
            
            $focusInput = preg_split('/[\s,，;；]+/u', $focusInput) ?: [];
        }
        $focus = [];
        foreach (is_array($focusInput) ? $focusInput : [] as $item) {
            $item = trim((string) $item);
            if (in_array($item, CharacterTrajectoryRepository::FOCUS_KEYS, true)) {
                $focus[] = $item;
            }
        }
        $focus = array_values(array_unique($focus));

        $qualityInput = $request->input('quality', []);
        if (is_string($qualityInput)) {
            $qualityInput = preg_split('/[\s,，;；]+/u', $qualityInput) ?: [];
        }
        $quality = [];
        foreach (is_array($qualityInput) ? $qualityInput : [] as $item) {
            $qv = (int) $item;
            if ($qv >= 0 && $qv <= 7) {
                $quality[] = $qv;
            }
        }
        $quality = array_values(array_unique($quality));
        sort($quality);

        $sinceRaw = trim((string) $request->input('since', ''));
        $untilRaw = trim((string) $request->input('until', ''));
        $since = $this->validDate($sinceRaw) ? $sinceRaw : null;
        $until = $this->validDate($untilRaw) ? $untilRaw : null;

        $guids = [];
        $error = null;
        $report = null;

        if (($sinceRaw !== '' && $since === null) || ($untilRaw !== '' && $until === null)
            || ($since !== null && $until !== null && $since > $until)) {
            $error = Lang::get('app.character.trajectory.errors.invalid_date');
        }

        if ($error === null && $raw !== '') {
            $parts = preg_split('/[\s,，;；]+/u', $raw) ?: [];
            $invalid = false;
            foreach ($parts as $part) {
                if ($part === '') {
                    continue;
                }
                if (!ctype_digit($part) || (int) $part <= 0) {
                    $invalid = true;
                    break;
                }
                $guids[] = (int) $part;
            }
            $guids = array_values(array_unique($guids));

            if ($invalid || $guids === []) {
                $error = Lang::get('app.character.trajectory.errors.invalid');
            } elseif (count($guids) > CharacterTrajectoryRepository::MAX_GUIDS) {
                $error = Lang::get('app.character.trajectory.errors.too_many', ['max' => CharacterTrajectoryRepository::MAX_GUIDS]);
            } else {
                try {
                    $report = $this->repo()->buildReport($guids, [
                        'focus' => $focus,
                        'since' => $since,
                        'until' => $until,
                        'quality' => $quality,
                    ]);
                    if (!empty($report['error'])) {
                        $error = Lang::get('app.character.trajectory.errors.too_many', ['max' => CharacterTrajectoryRepository::MAX_GUIDS]);
                    } elseif (empty($report['found'])) {
                        $error = Lang::get('app.character.trajectory.errors.not_found', ['guids' => implode(', ', $guids)]);
                    }
                } catch (Throwable $exception) {
                    Audit::error('character', 'trajectory_load_failed', $exception->getMessage(), ['guids' => $guids]);
                    $error = Lang::get('app.character.trajectory.errors.load_failed');
                }
            }
        }

        if ($wantJson) {
            if ($error !== null || $report === null) {
                return $this->json([
                    'success' => false,
                    'error' => $error ?? Lang::get('app.character.trajectory.empty.prompt'),
                    'focus' => $focus,
                    'window' => ['since' => $since, 'until' => $until],
                ], $error !== null ? 422 : 200);
            }
            return $this->json([
                'success' => true,
                'focus' => $report['focus'] ?? [],
                'window' => $report['window'] ?? ['since' => $since, 'until' => $until],
                'quality' => $report['quality'] ?? $quality,
                'report' => $this->filterReportForFocus($report, $report['focus'] ?? []),
            ]);
        }

        return $this->pageView('character.trajectory', [
            'raw_guids' => $raw,
            'raw_focus' => $focus,
            'raw_since' => $sinceRaw,
            'raw_until' => $untilRaw,
            'raw_quality' => $quality,
            'requested_guids' => $guids,
            'error' => $error,
            'report' => $report,
        ], [
            'module' => 'character_trajectory',
            'capabilities' => [
                'view' => 'characters.trajectory',
            ],
            'header' => [
                'title' => Lang::get('app.character.trajectory.page_title'),
                'intro' => Lang::get('app.character.trajectory.intro'),
                'intro_hint' => Lang::get('app.character.trajectory.intro_hint'),
            ],
        ]);
    }

    private function validDate(string $value): bool
    {
        if ($value === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }



    private function filterReportForFocus(array $report, array $focus): array
    {
        if ($focus === []) {
            return $report;
        }
        $keep = [
            'found', 'requested_guids', 'missing_guids', 'guids', 'focus', 'window', 'quality',
            'chars', 'accounts', 'homebinds', 'guilds', 'summary', 'misc',
        ];
        $map = [
            'explore' => ['explored', 'explore_timeline'],
            'timeline' => ['timeline'],
            'trade' => ['mails', 'moneys', 'guildbank'],
            'progression' => ['achievements', 'skills', 'quests_rewarded', 'quests_progress'],
            'items' => ['item_flow'],
            'teleport' => ['audit'],
        ];
        foreach ($focus as $key) {
            foreach ($map[$key] ?? [] as $field) {
                $keep[] = $field;
            }
        }
        return array_intersect_key($report, array_flip(array_unique($keep)));
    }
}
