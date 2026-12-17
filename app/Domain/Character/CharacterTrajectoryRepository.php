<?php



declare(strict_types=1);

namespace Acme\Panel\Domain\Character;

use Acme\Panel\Core\Config;
use Acme\Panel\Core\Lang;
use Acme\Panel\Domain\Support\MultiServerRepository;
use Acme\Panel\Support\{GameMaps, ServerContext, TrajectoryDbc};
use PDO;
use Throwable;

class CharacterTrajectoryRepository extends MultiServerRepository
{
    public const MAX_GUIDS = 10;

    
    public const FOCUS_KEYS = ['explore', 'timeline', 'trade', 'progression', 'items', 'teleport'];

    private const PROFESSION_SKILL_IDS = [182, 186, 356, 185, 202, 755, 762, 777, 778, 413, 414, 415, 433];



    public function buildReport(array $guids, array $options = []): array
    {
        $guids = array_values(array_unique(array_filter(array_map('intval', $guids), static fn (int $g): bool => $g > 0)));
        if ($guids === []) {
            return ['found' => false, 'requested_guids' => [], 'missing_guids' => [], 'focus' => [], 'window' => ['since' => null, 'until' => null]];
        }
        if (count($guids) > self::MAX_GUIDS) {
            return ['error' => 'too_many', 'requested_guids' => $guids, 'missing_guids' => [], 'focus' => [], 'window' => ['since' => null, 'until' => null]];
        }

        $focusInput = $options['focus'] ?? [];
        if (is_string($focusInput)) {
            $focusInput = preg_split('/[\s,，;；]+/u', $focusInput) ?: [];
        }
        $focus = array_values(array_unique(array_intersect(
            self::FOCUS_KEYS,
            array_map(static fn ($v): string => trim((string) $v), is_array($focusInput) ? $focusInput : [])
        )));
        $since = $this->normalizeDate($options['since'] ?? null);
        $until = $this->normalizeDate($options['until'] ?? null);
        if ($since !== null && $until !== null && $since > $until) {
            [$since, $until] = [$until, $since];
        }
        $qualityInput = $options['quality'] ?? [];
        if (is_string($qualityInput)) {
            $qualityInput = preg_split('/[\s,，;；]+/u', $qualityInput) ?: [];
        }
        $qualityFilter = [];
        foreach (is_array($qualityInput) ? $qualityInput : [] as $q) {
            $qv = (int) $q;
            if ($qv >= 0 && $qv <= 7) {
                $qualityFilter[] = $qv;
            }
        }
        $qualityFilter = array_values(array_unique($qualityFilter));
        sort($qualityFilter);

        $charRows = $this->fetchCharacters($guids);
        if ($charRows === []) {
            return ['found' => false, 'requested_guids' => $guids, 'missing_guids' => $guids];
        }
        $foundGuids = array_map('intval', array_column($charRows, 'guid'));
        $missing = array_values(array_diff($guids, $foundGuids));

        $chars = [];
        foreach ($charRows as $row) {
            $guid = (int) $row['guid'];
            $row['guid'] = $guid;
            $row['account'] = (int) $row['account'];
            $row['race_name'] = GameMaps::raceName((int) $row['race']);
            $row['class_name'] = GameMaps::className((int) $row['class']);
            $row['gender_name'] = GameMaps::genderName((int) $row['gender']);
            $row['map_name'] = GameMaps::mapLabel((int) $row['map']);
            $row['zone_name'] = GameMaps::zoneLabel((int) $row['zone']);
            $row['explored_raw'] = (string) ($row['exploredZones'] ?? '');
            unset($row['exploredZones']);
            $chars[$guid] = $row;
        }

        $accountIds = array_values(array_unique(array_map('intval', array_column($chars, 'account'))));
        $accounts = $this->fetchAccounts($accountIds);
        $homebinds = $this->fetchHomebinds($foundGuids);
        $guilds = $this->fetchGuilds($foundGuids);

        $explored = [];
        foreach ($foundGuids as $guid) {
            $explored[$guid] = TrajectoryDbc::exploredGroups($chars[$guid]['explored_raw']);
        }

        $achievements = $this->fetchAchievements($foundGuids);
        $exploreTimeline = $this->fetchExploreTimeline($foundGuids, $chars);
        [$mails, $mailCharNames] = $this->fetchMails($foundGuids, $chars);
        $moneys = $this->fetchMoneyLog($foundGuids, $chars);
        $guildBank = $this->fetchGuildBank($foundGuids);
        $itemFlow = $this->fetchItemFlow($foundGuids, $chars, $guildBank);
        if ($qualityFilter !== []) {
            $itemFlow = array_values(array_filter($itemFlow, static fn (array $ev): bool => in_array((int) $ev['quality'], $qualityFilter, true)));
        }
        $skills = $this->fetchSkills($foundGuids);
        [$questsRewarded, $questsProgress] = $this->fetchQuests($foundGuids);
        $misc = $this->fetchMiscCounts($foundGuids);
        $audit = $this->fetchAudit($foundGuids, $accountIds);
        $timeline = $this->buildTimeline($chars, $accounts, $achievements, $mails, $moneys, $guildBank);

        
        if ($since !== null || $until !== null) {
            $sinceTs = $since !== null ? (int) strtotime($since . ' 00:00:00') : PHP_INT_MIN;
            $untilTs = $until !== null ? (int) strtotime($until . ' 23:59:59') : PHP_INT_MAX;
            $inRange = static fn (int $ts): bool => $ts >= $sinceTs && $ts <= $untilTs;

            foreach ($achievements as $guid => $list) {
                $achievements[$guid] = array_values(array_filter($list, static fn (array $a): bool => $inRange((int) $a['ts'])));
            }
            foreach ($exploreTimeline as $guid => $list) {
                $exploreTimeline[$guid] = array_values(array_filter($list, static fn (array $a): bool => $inRange((int) $a['ts'])));
            }
            $mails = array_values(array_filter($mails, static fn (array $m): bool => $inRange((int) $m['deliver_ts'])));
            $moneys = array_values(array_filter($moneys, static fn (array $m): bool => $inRange((int) $m['ts'])));
            $guildBank = array_values(array_filter($guildBank, static fn (array $e): bool => $inRange((int) $e['ts'])));
            $itemFlow = array_values(array_filter($itemFlow, static fn (array $ev): bool => $inRange((int) $ev['ts'])));
            $timeline = array_values(array_filter($timeline, static function (array $ev) use ($inRange): bool {
                $ts = strtotime((string) ($ev['time'] ?? ''));
                return $ts !== false && $inRange((int) $ts);
            }));
        }

        return [
            'found' => true,
            'requested_guids' => $guids,
            'missing_guids' => $missing,
            'guids' => $foundGuids,
            'focus' => $focus,
            'window' => ['since' => $since, 'until' => $until],
            'quality' => $qualityFilter,
            'chars' => $chars,
            'accounts' => $accounts,
            'homebinds' => $homebinds,
            'guilds' => $guilds,
            'explored' => $explored,
            'achievements' => $achievements,
            'explore_timeline' => $exploreTimeline,
            'mails' => $mails,
            'moneys' => $moneys,
            'guildbank' => $guildBank,
            'item_flow' => $itemFlow,
            'skills' => $skills,
            'quests_rewarded' => $questsRewarded,
            'quests_progress' => $questsProgress,
            'misc' => $misc,
            'audit' => $audit,
            'timeline' => $timeline,
            'summary' => $this->buildSummary($chars, $accounts, $explored, $achievements, $exploreTimeline, $mails, $moneys, $guildBank, $audit, $itemFlow),
        ];
    }

    private function normalizeDate(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '' || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    
    private function fetchCharacters(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        $sql = 'SELECT c.guid, c.account, c.name, c.race, c.class, c.gender, c.level, c.xp, c.money, '
            . 'c.totalHonorPoints, c.arenaPoints, c.zone, c.map, c.position_x, c.position_y, c.position_z, '
            . 'c.orientation, c.online, c.totaltime, c.leveltime, c.logout_time, c.creation_date, c.exploredZones '
            . 'FROM characters c WHERE c.guid IN (' . $in . ') ORDER BY c.guid ASC';
        $stmt = $this->characters()->prepare($sql);
        $this->bindAll($stmt, $params);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    
    private function fetchAccounts(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }
        [$in, $params] = $this->inClause($accountIds, 'a');
        $stmt = $this->auth()->prepare(
            'SELECT id, username, joindate, last_login, last_ip, online, expansion FROM account WHERE id IN (' . $in . ')'
        );
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['id']] = $row;
        }
        return $out;
    }

    
    private function fetchHomebinds(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        $stmt = $this->characters()->prepare(
            'SELECT guid, mapId, zoneId, posX, posY, posZ FROM character_homebind WHERE guid IN (' . $in . ')'
        );
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['guid']] = $row;
        }
        return $out;
    }

    
    private function fetchGuilds(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        try {
            $stmt = $this->characters()->prepare(
                'SELECT gm.guildid, gm.guid, gm.rank, g.name, g.leaderguid FROM guild_member gm '
                . 'LEFT JOIN guild g ON g.guildid = gm.guildid WHERE gm.guid IN (' . $in . ')'
            );
            $this->bindAll($stmt, $params);
            $stmt->execute();
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['guid']] = $row;
        }
        return $out;
    }

    
    private function fetchAchievements(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        $stmt = $this->characters()->prepare(
            'SELECT guid, achievement, date FROM character_achievement WHERE guid IN (' . $in . ') ORDER BY guid ASC, date ASC'
        );
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = array_fill_keys($guids, []);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $guid = (int) $row['guid'];
            $achId = (int) $row['achievement'];
            $ts = (int) $row['date'];
            $meta = TrajectoryDbc::achievement($achId);
            $out[$guid][] = [
                'id' => $achId,
                'ts' => $ts,
                'time' => date('Y-m-d H:i:s', $ts),
                'name' => $meta['name'] !== '' ? $meta['name'] : ('#' . $achId),
                'desc' => $meta['desc'],
            ];
        }
        return $out;
    }

    
    private function fetchExploreTimeline(array $guids, array $chars): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        $stmt = $this->characters()->prepare(
            'SELECT guid, criteria, counter, date FROM character_achievement_progress '
            . 'WHERE guid IN (' . $in . ') AND date > 0 ORDER BY date ASC'
        );
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = array_fill_keys($guids, []);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $criteria = TrajectoryDbc::criteria((int) $row['criteria']);
            if ($criteria === null || (int) $criteria['type'] !== 43) {
                continue;
            }
            $guid = (int) $row['guid'];
            $ach = TrajectoryDbc::achievement((int) $criteria['ach']);
            $area = TrajectoryDbc::areaByFlag((int) $criteria['asset']);
            $out[$guid][] = [
                'time' => date('Y-m-d H:i:s', (int) $row['date']),
                'ts' => (int) $row['date'],
                'guid' => $guid,
                'char_name' => (string) ($chars[$guid]['name'] ?? $guid),
                'achievement' => $ach['name'] !== '' ? $ach['name'] : ('#' . $criteria['ach']),
                'criteria' => (int) $row['criteria'],
                'asset' => (int) $criteria['asset'],
                'area_name' => is_array($area) ? (string) $area['name'] : '',
                'counter' => (int) $row['counter'],
            ];
        }
        return $out;
    }

    
    private function fetchMails(array $guids, array $chars): array
    {
        [$inR, $paramsR] = $this->inClause($guids, 'mr');
        [$inS, $paramsS] = $this->inClause($guids, 'ms');
        $stmt = $this->characters()->prepare(
            'SELECT id, messageType, sender, receiver, subject, deliver_time, money, checked '
            . 'FROM mail WHERE receiver IN (' . $inR . ') OR sender IN (' . $inS . ') ORDER BY deliver_time ASC'
        );
        $this->bindAll($stmt, $paramsR);
        $this->bindAll($stmt, $paramsS);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            return [[], []];
        }

        $mailIds = array_map('intval', array_column($rows, 'id'));
        $charIds = [];
        foreach ($rows as $row) {
            $charIds[(int) $row['sender']] = true;
            $charIds[(int) $row['receiver']] = true;
        }
        $names = [];
        foreach ($chars as $guid => $char) {
            $names[(int) $guid] = (string) $char['name'];
        }
        $extraIds = array_values(array_diff(array_keys($charIds), array_keys($names)));
        if ($extraIds !== []) {
            [$inC, $paramsC] = $this->inClause($extraIds, 'c');
            $nameStmt = $this->characters()->prepare('SELECT guid, name FROM characters WHERE guid IN (' . $inC . ')');
            $this->bindAll($nameStmt, $paramsC);
            $nameStmt->execute();
            foreach ($nameStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $names[(int) $r['guid']] = (string) $r['name'];
            }
        }

        
        $attachments = [];
        [$inM, $paramsM] = $this->inClause($mailIds, 'm');
        $miStmt = $this->characters()->prepare(
            'SELECT mail_id, item_guid FROM mail_items WHERE mail_id IN (' . $inM . ') ORDER BY mail_id ASC, item_guid ASC'
        );
        $this->bindAll($miStmt, $paramsM);
        $miStmt->execute();
        $mailItems = $miStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($mailItems !== []) {
            $itemGuids = array_values(array_unique(array_map('intval', array_column($mailItems, 'item_guid'))));
            [$inI, $paramsI] = $this->inClause($itemGuids, 'i');
            $iiStmt = $this->characters()->prepare(
                'SELECT guid, itemEntry, count FROM item_instance WHERE guid IN (' . $inI . ')'
            );
            $this->bindAll($iiStmt, $paramsI);
            $iiStmt->execute();
            $instances = [];
            foreach ($iiStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $instances[(int) $r['guid']] = ['entry' => (int) $r['itemEntry'], 'count' => (int) $r['count']];
            }
            $entries = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['entry'], $instances)));
            $entryNames = $this->fetchItemNames($entries);
            foreach ($mailItems as $mi) {
                $itemGuid = (int) $mi['item_guid'];
                $inst = $instances[$itemGuid] ?? null;
                if ($inst === null) {
                    continue;
                }
                $name = $entryNames[$inst['entry']] ?? ('#' . $inst['entry']);
                $attachments[(int) $mi['mail_id']][] = $name . ' x' . $inst['count'];
            }
        }

        $mails = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $deliverTs = (int) $row['deliver_time'];
            $mails[] = [
                'id' => $id,
                'message_type' => (int) $row['messageType'],
                'sender_guid' => (int) $row['sender'],
                'receiver_guid' => (int) $row['receiver'],
                'sender_name' => $names[(int) $row['sender']] ?? ('#' . (int) $row['sender']),
                'receiver_name' => $names[(int) $row['receiver']] ?? ('#' . (int) $row['receiver']),
                'subject' => (string) $row['subject'],
                'deliver_ts' => $deliverTs,
                'time' => date('Y-m-d H:i:s', $deliverTs),
                'money' => (int) $row['money'],
                'checked' => (int) $row['checked'],
                'items' => implode('、', $attachments[$id] ?? []),
            ];
        }
        return [$mails, $names];
    }

    
    private function fetchMoneyLog(array $guids, array $chars): array
    {
        $names = [];
        foreach ($chars as $guid => $char) {
            $names[(int) $guid] = (string) $char['name'];
            $names[(string) $char['name']] = (int) $guid;
        }
        $charNames = [];
        foreach ($chars as $char) {
            $charNames[] = (string) $char['name'];
        }
        [$inG, $paramsG] = $this->inClause($guids, 'g');
        if ($charNames === []) {
            $namePlaceholders = [];
            $paramsN = [];
        } else {
            [$inN, $paramsN] = $this->inClause($charNames, 'n', PDO::PARAM_STR);
            $namePlaceholders = explode(',', $inN);
        }
        
        $sql = 'SELECT sender_acc, sender_guid, sender_name, sender_ip, receiver_acc, receiver_name, money, topic, date, type '
            . 'FROM log_money WHERE sender_guid IN (' . $inG . ')';
        if ($charNames !== []) {
            $sql .= ' OR receiver_name IN (' . $inN . ')';
        }
        $sql .= ' ORDER BY date ASC';
        $stmt = $this->characters()->prepare($sql);
        $this->bindAll($stmt, $paramsG);
        if ($charNames !== []) {
            $this->bindAll($stmt, $paramsN);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $senderGuid = (int) $row['sender_guid'];
            $out[] = [
                'date' => (string) $row['date'],
                'sender_guid' => $senderGuid,
                'sender_name' => $names[$senderGuid] ?? (string) $row['sender_name'],
                'sender_ip' => (string) $row['sender_ip'],
                'receiver_name' => (string) $row['receiver_name'],
                'money' => (int) $row['money'],
                'topic' => (string) $row['topic'],
                'type' => (int) $row['type'],
                'ts' => (int) strtotime((string) $row['date']),
            ];
        }
        return $out;
    }

    
    private function fetchGuildBank(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        try {
            $stmt = $this->characters()->prepare(
                'SELECT e.LogGuid, e.TabId, e.EventType, e.ItemOrMoney, e.ItemStackCount, e.DestTabId, e.TimeStamp, '
                . 'c.name AS player_name FROM guild_bank_eventlog e LEFT JOIN characters c ON c.guid = e.PlayerGuid '
                . 'WHERE e.PlayerGuid IN (' . $in . ') ORDER BY e.TimeStamp ASC'
            );
            $this->bindAll($stmt, $params);
            $stmt->execute();
        } catch (Throwable) {
            return [];
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($rows === []) {
            return [];
        }
        $itemEntries = [];
        foreach ($rows as $row) {
            $type = (int) $row['EventType'];
            if (in_array($type, [1, 2, 3], true)) {
                $itemEntries[] = (int) $row['ItemOrMoney'];
            }
        }
        $itemNames = $this->fetchItemNames(array_values(array_unique($itemEntries)));
        $labels = [
            1 => Lang::get('app.character.trajectory.gb_events.1'),
            2 => Lang::get('app.character.trajectory.gb_events.2'),
            3 => Lang::get('app.character.trajectory.gb_events.3'),
            4 => Lang::get('app.character.trajectory.gb_events.4'),
            5 => Lang::get('app.character.trajectory.gb_events.5'),
            6 => Lang::get('app.character.trajectory.gb_events.6'),
        ];
        $out = [];
        foreach ($rows as $row) {
            $ts = (int) $row['TimeStamp'];
            $type = (int) $row['EventType'];
            $out[] = [
                'time' => date('Y-m-d H:i:s', $ts),
                'ts' => $ts,
                'tab' => (int) $row['TabId'],
                'event_type' => $type,
                'event_label' => $labels[$type] ?? ('#' . $type),
                'item_or_money' => (int) $row['ItemOrMoney'],
                'item_name' => $itemNames[(int) $row['ItemOrMoney']] ?? ('#' . (int) $row['ItemOrMoney']),
                'count' => (int) $row['ItemStackCount'],
                'player_name' => (string) ($row['player_name'] ?? ''),
            ];
        }
        return $out;
    }



    private function fetchItemFlow(array $guids, array $chars, array $guildBank): array
    {
        $guidSet = array_fill_keys($guids, true);
        $nameToGuid = [];
        foreach ($chars as $guid => $char) {
            $nameToGuid[(string) $char['name']] = (int) $guid;
        }
        $events = [];

        
        try {
            [$inR, $pR] = $this->inClause($guids, 'mr');
            [$inS, $pS] = $this->inClause($guids, 'ms');
            $sql = 'SELECT m.id, m.sender, m.receiver, m.subject, m.deliver_time, ii.itemEntry, ii.count, '
                . 'cs.name AS sender_name, cr.name AS receiver_name '
                . 'FROM mail m JOIN mail_items mi ON mi.mail_id = m.id '
                . 'JOIN item_instance ii ON ii.guid = mi.item_guid '
                . 'LEFT JOIN characters cs ON cs.guid = m.sender '
                . 'LEFT JOIN characters cr ON cr.guid = m.receiver '
                . 'WHERE m.receiver IN (' . $inR . ') OR m.sender IN (' . $inS . ') ORDER BY m.deliver_time ASC';
            $stmt = $this->characters()->prepare($sql);
            $this->bindAll($stmt, $pR);
            $this->bindAll($stmt, $pS);
            $stmt->execute();
            $agg = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $key = (int) $row['id'] . '|' . (int) $row['itemEntry'];
                if (!isset($agg[$key])) {
                    $agg[$key] = ['row' => $row, 'count' => 0];
                }
                $agg[$key]['count'] += (int) $row['count'];
            }
            foreach ($agg as $a) {
                $row = $a['row'];
                $ts = (int) $row['deliver_time'];
                if ($ts <= 0) {
                    continue;
                }
                $sender = (int) $row['sender'];
                $receiver = (int) $row['receiver'];
                $senderName = (string) ($row['sender_name'] ?? ('#' . $sender));
                $receiverName = (string) ($row['receiver_name'] ?? ('#' . $receiver));
                $entry = (int) $row['itemEntry'];
                $base = [
                    'time' => date('Y-m-d H:i:s', $ts),
                    'ts' => $ts,
                    'source' => 'mail',
                    'item_entry' => $entry,
                    'count' => (int) $a['count'],
                    'price' => 0,
                    'tab' => 0,
                    'subject' => (string) $row['subject'],
                ];
                if (isset($guidSet[$receiver])) {
                    $events[] = $base + [
                        'guid' => $receiver,
                        'char_name' => $receiverName,
                        'direction' => 'in',
                        'counterparty' => $senderName,
                    ];
                }
                if (isset($guidSet[$sender])) {
                    $events[] = $base + [
                        'guid' => $sender,
                        'char_name' => $senderName,
                        'direction' => 'out',
                        'counterparty' => $receiverName,
                    ];
                }
            }
        } catch (Throwable) {
        }

        
        try {
            [$inS, $pS] = $this->inClause($guids, 'as');
            [$inB, $pB] = $this->inClause($guids, 'ab');
            $sql = 'SELECT s.seller_guid, s.buyer_guid, s.item_entry, s.item_count, s.price, s.sold_at, '
                . 'cs.name AS seller_name, cb.name AS buyer_name '
                . 'FROM mod_auctionator_sale s '
                . 'LEFT JOIN characters cs ON cs.guid = s.seller_guid '
                . 'LEFT JOIN characters cb ON cb.guid = s.buyer_guid '
                . 'WHERE s.seller_guid IN (' . $inS . ') OR s.buyer_guid IN (' . $inB . ') ORDER BY s.sold_at ASC';
            $stmt = $this->characters()->prepare($sql);
            $this->bindAll($stmt, $pS);
            $this->bindAll($stmt, $pB);
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $ts = strtotime((string) $row['sold_at']);
                if ($ts === false) {
                    continue;
                }
                $seller = (int) $row['seller_guid'];
                $buyer = (int) $row['buyer_guid'];
                $sellerName = (string) ($row['seller_name'] ?? ('#' . $seller));
                $buyerName = (string) ($row['buyer_name'] ?? ('#' . $buyer));
                $base = [
                    'time' => date('Y-m-d H:i:s', $ts),
                    'ts' => $ts,
                    'source' => 'auction',
                    'item_entry' => (int) $row['item_entry'],
                    'count' => (int) $row['item_count'],
                    'price' => (int) $row['price'],
                    'tab' => 0,
                    'subject' => '',
                ];
                if (isset($guidSet[$buyer])) {
                    $events[] = $base + [
                        'guid' => $buyer,
                        'char_name' => $buyerName,
                        'direction' => 'in',
                        'counterparty' => $sellerName,
                    ];
                }
                if (isset($guidSet[$seller])) {
                    $events[] = $base + [
                        'guid' => $seller,
                        'char_name' => $sellerName,
                        'direction' => 'out',
                        'counterparty' => $buyerName,
                    ];
                }
            }
        } catch (Throwable) {
        }

        
        foreach ($guildBank as $e) {
            $type = (int) ($e['event_type'] ?? 0);
            if ($type !== 1 && $type !== 2) {
                continue;
            }
            $guid = $nameToGuid[(string) ($e['player_name'] ?? '')] ?? 0;
            if ($guid <= 0 || !isset($guidSet[$guid])) {
                continue;
            }
            $events[] = [
                'time' => (string) $e['time'],
                'ts' => (int) $e['ts'],
                'source' => 'guildbank',
                'guid' => $guid,
                'char_name' => (string) ($chars[$guid]['name'] ?? $e['player_name']),
                'direction' => $type === 1 ? 'out' : 'in',
                'item_entry' => (int) $e['item_or_money'],
                'count' => (int) $e['count'],
                'price' => 0,
                'tab' => (int) $e['tab'],
                'subject' => '',
                'counterparty' => '',
            ];
        }

        
        try {
            [$in, $params] = $this->inClause($guids, 'rg');
            $stmt = $this->characters()->prepare(
                'SELECT Id, Guid, ItemEntry, Count, Source, Money, DeleteDate FROM recovery_item WHERE Guid IN (' . $in . ') ORDER BY DeleteDate ASC'
            );
            $this->bindAll($stmt, $params);
            $stmt->execute();
            $sourceMap = [0 => 'destroy', 1 => 'vendor', 2 => 'disenchant'];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $ts = (int) ($row['DeleteDate'] ?? 0);
                if ($ts <= 0) {
                    continue;
                }
                $guid = (int) $row['Guid'];
                $events[] = [
                    'time' => date('Y-m-d H:i:s', $ts),
                    'ts' => $ts,
                    'source' => $sourceMap[(int) $row['Source']] ?? 'destroy',
                    'guid' => $guid,
                    'char_name' => (string) ($chars[$guid]['name'] ?? ('#' . $guid)),
                    'direction' => 'out',
                    'item_entry' => (int) $row['ItemEntry'],
                    'count' => (int) $row['Count'],
                    'price' => (int) $row['Money'],
                    'tab' => 0,
                    'subject' => '',
                    'counterparty' => '',
                ];
            }
        } catch (Throwable) {
        }

        if ($events === []) {
            return [];
        }
        $meta = $this->fetchItemMeta(array_map(static fn (array $ev): int => (int) $ev['item_entry'], $events));
        foreach ($events as &$ev) {
            $info = $meta[(int) $ev['item_entry']] ?? null;
            $ev['item_name'] = $info['name'] ?? ('#' . (int) $ev['item_entry']);
            $ev['quality'] = $info['quality'] ?? -1;
        }
        unset($ev);
        usort($events, static function (array $a, array $b): int {
            return [$a['ts'], $a['guid'], $a['source']] <=> [$b['ts'], $b['guid'], $b['source']];
        });
        return $events;
    }

    
    private function fetchItemMeta(array $entries): array
    {
        $entries = array_values(array_unique(array_filter(array_map('intval', $entries), static fn (int $e): bool => $e > 0)));
        if ($entries === []) {
            return [];
        }
        [$in, $params] = $this->inClause($entries, 'ime');
        $stmt = $this->world()->prepare('SELECT entry, name, Quality FROM item_template WHERE entry IN (' . $in . ')');
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['entry']] = ['name' => (string) $row['name'], 'quality' => (int) $row['Quality']];
        }
        return $out;
    }

    
    private function fetchItemNames(array $entries): array
    {
        $entries = array_values(array_unique(array_filter(array_map('intval', $entries), static fn (int $e): bool => $e > 0)));
        if ($entries === []) {
            return [];
        }
        [$in, $params] = $this->inClause($entries, 'e');
        $stmt = $this->world()->prepare('SELECT entry, name FROM item_template WHERE entry IN (' . $in . ')');
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int) $row['entry']] = (string) $row['name'];
        }
        return $out;
    }

    
    private function fetchSkills(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        $stmt = $this->characters()->prepare(
            'SELECT guid, skill, value, max FROM character_skills WHERE guid IN (' . $in . ') ORDER BY guid ASC, skill ASC'
        );
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $out = array_fill_keys($guids, []);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $guid = (int) $row['guid'];
            $skillId = (int) $row['skill'];
            $value = (int) $row['value'];
            if (!in_array($skillId, self::PROFESSION_SKILL_IDS, true) && $value < 150) {
                continue;
            }
            $out[$guid][] = [
                'id' => $skillId,
                'name' => TrajectoryDbc::skillName($skillId) ?? ('#' . $skillId),
                'value' => $value,
                'max' => (int) $row['max'],
            ];
        }
        return $out;
    }

    
    private function fetchQuests(array $guids): array
    {
        [$in, $params] = $this->inClause($guids, 'g');
        $rewStmt = $this->characters()->prepare(
            'SELECT guid, quest FROM character_queststatus_rewarded WHERE guid IN (' . $in . ') ORDER BY guid ASC, quest ASC'
        );
        $this->bindAll($rewStmt, $params);
        $rewStmt->execute();
        $progStmt = $this->characters()->prepare(
            'SELECT guid, quest, status FROM character_queststatus WHERE guid IN (' . $in . ') ORDER BY guid ASC, quest ASC'
        );
        $this->bindAll($progStmt, $params);
        $progStmt->execute();

        $rewRows = $rewStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $progRows = $progStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $questIds = array_values(array_unique(array_merge(
            array_map('intval', array_column($rewRows, 'quest')),
            array_map('intval', array_column($progRows, 'quest'))
        )));
        $meta = $this->fetchQuestMeta($questIds);

        $groups = array_fill_keys($guids, []);
        foreach ($rewRows as $row) {
            $guid = (int) $row['guid'];
            $qid = (int) $row['quest'];
            $m = $meta[$qid] ?? ['title' => '#' . $qid, 'level' => -1, 'cat' => TrajectoryDbc::zoneCategory(0)];
            $cat = $m['cat'];
            $groups[$guid][$cat][] = [
                'id' => $qid,
                'title' => $m['title'],
                'level' => $m['level'],
            ];
        }
        $rewarded = [];
        foreach ($guids as $guid) {
            $cats = $groups[$guid];
            $groupsOrdered = [];
            foreach ($cats as $cat => $items) {
                usort($items, static function (array $a, array $b): int {
                    $la = $a['level'] > 0 ? $a['level'] : 999;
                    $lb = $b['level'] > 0 ? $b['level'] : 999;
                    return $la <=> $lb ?: $a['id'] <=> $b['id'];
                });
                $groupsOrdered[] = ['name' => (string) $cat, 'count' => count($items), 'items' => $items];
            }
            usort($groupsOrdered, static function (array $a, array $b): int {
                return $b['count'] <=> $a['count'] ?: strcmp($a['name'], $b['name']);
            });
            $total = 0;
            foreach ($groupsOrdered as $g) {
                $total += $g['count'];
            }
            $rewarded[$guid] = ['count' => $total, 'groups' => $groupsOrdered];
        }

        $progress = array_fill_keys($guids, []);
        foreach ($progRows as $row) {
            $guid = (int) $row['guid'];
            $qid = (int) $row['quest'];
            $m = $meta[$qid] ?? ['title' => '#' . $qid, 'level' => -1, 'cat' => TrajectoryDbc::zoneCategory(0)];
            $progress[$guid][] = [
                'id' => $qid,
                'title' => $m['title'],
                'level' => $m['level'],
                'cat' => $m['cat'],
                'status' => (int) $row['status'],
            ];
        }
        foreach ($progress as &$list) {
            usort($list, static function (array $a, array $b): int {
                $la = $a['level'] > 0 ? $a['level'] : 999;
                $lb = $b['level'] > 0 ? $b['level'] : 999;
                return $la <=> $lb ?: $a['id'] <=> $b['id'];
            });
        }
        unset($list);

        return [$rewarded, $progress];
    }

    
    private function fetchQuestMeta(array $questIds): array
    {
        $questIds = array_values(array_unique(array_filter(array_map('intval', $questIds), static fn (int $q): bool => $q > 0)));
        if ($questIds === []) {
            return [];
        }
        [$in, $params] = $this->inClause($questIds, 'q');
        $stmt = $this->world()->prepare(
            'SELECT ID, QuestLevel, QuestSortID, LogTitle FROM quest_template WHERE ID IN (' . $in . ')'
        );
        $this->bindAll($stmt, $params);
        $stmt->execute();
        $base = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $base[(int) $row['ID']] = $row;
        }

        $localeTitle = [];
        $locale = str_starts_with(strtolower(str_replace('-', '_', Lang::locale())), 'zh') ? 'zhCN' : 'enUS';
        try {
            $locStmt = $this->world()->prepare(
                'SELECT ID, Title FROM quest_template_locale WHERE locale = :locale AND ID IN (' . $in . ')'
            );
            $this->bindAll($locStmt, $params);
            $locStmt->bindValue(':locale', $locale, PDO::PARAM_STR);
            $locStmt->execute();
            foreach ($locStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $localeTitle[(int) $row['ID']] = (string) $row['Title'];
            }
        } catch (Throwable) {
            $localeTitle = [];
        }

        $meta = [];
        foreach ($questIds as $qid) {
            $row = $base[$qid] ?? null;
            if ($row === null) {
                $meta[$qid] = ['title' => '#' . $qid, 'level' => -1, 'cat' => TrajectoryDbc::zoneCategory(0)];
                continue;
            }
            $title = trim((string) ($localeTitle[$qid] ?? ''));
            if ($title === '') {
                $title = trim((string) ($row['LogTitle'] ?? ''));
            }
            if ($title === '') {
                $title = '#' . $qid;
            }
            $sortId = (int) ($row['QuestSortID'] ?? 0);
            $meta[$qid] = [
                'title' => $title,
                'level' => (int) ($row['QuestLevel'] ?? -1),
                'cat' => TrajectoryDbc::zoneCategory($sortId),
            ];
        }
        return $meta;
    }

    
    private function fetchMiscCounts(array $guids): array
    {
        $tables = [
            'character_instance' => ['table' => 'character_instance', 'col' => 'guid'],
            'pvpstats_players' => ['table' => 'pvpstats_players', 'col' => 'character_guid'],
            'character_pet' => ['table' => 'character_pet', 'col' => 'owner'],
            'character_battleground_random' => ['table' => 'character_battleground_random', 'col' => 'guid'],
            'character_gifts' => ['table' => 'character_gifts', 'col' => 'guid'],
            'character_social' => ['table' => 'character_social', 'col' => 'guid'],
        ];
        $out = [];
        foreach ($guids as $guid) {
            $out[$guid] = [];
        }
        foreach ($tables as $label => $cfg) {
            try {
                [$in, $params] = $this->inClause($guids, 'g');
                $stmt = $this->characters()->prepare(
                    'SELECT ' . $cfg['col'] . ' AS k, COUNT(*) AS n FROM ' . $cfg['table']
                    . ' WHERE ' . $cfg['col'] . ' IN (' . $in . ') GROUP BY ' . $cfg['col']
                );
                $this->bindAll($stmt, $params);
                $stmt->execute();
                $counts = [];
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                    $counts[(int) $row['k']] = (int) $row['n'];
                }
                foreach ($guids as $guid) {
                    $out[$guid][$label] = $counts[$guid] ?? 0;
                }
            } catch (Throwable) {
                foreach ($guids as $guid) {
                    $out[$guid][$label] = null;
                }
            }
        }
        return $out;
    }

    
    private function fetchAudit(array $guids, array $accountIds): array
    {
        $release = TrajectoryDbc::releaseRoot($this->serverId);
        $aegisConf = $release ? $release . DIRECTORY_SEPARATOR . 'configs' . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'AcAegis.conf' : null;
        $worldConf = $release ? $release . DIRECTORY_SEPARATOR . 'configs' . DIRECTORY_SEPARATOR . 'worldserver.conf' : null;
        $luaConf = $release ? $release . DIRECTORY_SEPARATOR . 'lua_scripts' . DIRECTORY_SEPARATOR . 'RecruitAFriend_conf.lua' : null;

        $audit = [
            'aegis_enabled' => $this->readEnabledFlag($aegisConf, 'AcAegis.Enabled'),
            'warden_enabled' => $this->readEnabledFlag($worldConf, 'Warden.Enabled'),
            'aegis_events_total' => null,
            'aegis_events_guids' => null,
            'aegis_last_at' => null,
            'coord_teleport_history' => [],
            'account_access' => [],
            'rbac_permissions' => [],
            'raf_links' => [],
            'raf_maps' => [],
            'lfg_574' => TrajectoryDbc::lfgForMap(574),
        ];

        try {
            $audit['aegis_events_total'] = (int) $this->characters()->query('SELECT COUNT(*) FROM ac_aegis_event')->fetchColumn();
            [$in, $params] = $this->inClause($guids, 'g');
            $stmt = $this->characters()->prepare('SELECT COUNT(*) FROM ac_aegis_event WHERE guid IN (' . $in . ')');
            $this->bindAll($stmt, $params);
            $stmt->execute();
            $audit['aegis_events_guids'] = (int) $stmt->fetchColumn();
            $last = $this->characters()->query('SELECT MAX(created_at) FROM ac_aegis_event')->fetchColumn();
            $audit['aegis_last_at'] = $last !== false && $last !== null ? (string) $last : null;
            $hStmt = $this->characters()->query(
                "SELECT guid, account_id, evidence_tag, detail_text, created_at FROM ac_aegis_event "
                . "WHERE evidence_tag LIKE '%eleport%' ORDER BY created_at DESC LIMIT 10"
            );
            $audit['coord_teleport_history'] = $hStmt ? ($hStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (Throwable) {
            
        }

        foreach ($accountIds as $accountId) {
            try {
                $stmt = $this->auth()->prepare('SELECT COUNT(*) FROM account_access WHERE id = :id');
                $stmt->bindValue(':id', (int) $accountId, PDO::PARAM_INT);
                $stmt->execute();
                $audit['account_access'][(int) $accountId] = (int) $stmt->fetchColumn();
            } catch (Throwable) {
                $audit['account_access'][(int) $accountId] = null;
            }
            try {
                $stmt = $this->auth()->prepare('SELECT COUNT(*) FROM rbac_account_permissions WHERE accountId = :id');
                $stmt->bindValue(':id', (int) $accountId, PDO::PARAM_INT);
                $stmt->execute();
                $audit['rbac_permissions'][(int) $accountId] = (int) $stmt->fetchColumn();
            } catch (Throwable) {
                $audit['rbac_permissions'][(int) $accountId] = null;
            }
        }

        try {
            $customDb = (string) Config::get('raf.custom_db_name', 'ac_eluna');
            if (!preg_match('/^[A-Za-z0-9_]+$/', $customDb)) {
                $customDb = 'ac_eluna';
            }
            if ($accountIds !== []) {
                [$inA, $paramsA] = $this->inClause($accountIds, 'a');
                $stmt = $this->characters()->prepare(
                    'SELECT account_id, recruiter_guid, time_stamp FROM `' . $customDb . '`.`recruit_a_friend_links` WHERE account_id IN (' . $inA . ')'
                );
                $this->bindAll($stmt, $paramsA);
                $stmt->execute();
                $audit['raf_links'] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        } catch (Throwable) {
            $audit['raf_links'] = [];
        }

        if ($luaConf && is_file($luaConf)) {
            $raw = (string) @file_get_contents($luaConf);
            if (preg_match_all('/^\s*table\.insert\(\s*Config_maps\s*,\s*(\d+)\s*\)/m', $raw, $m)) {
                $audit['raf_maps'] = array_values(array_map('intval', $m[1]));
            }
        }

        return $audit;
    }

    private function readEnabledFlag(?string $file, string $key): ?int
    {
        if (!$file || !is_file($file)) {
            return null;
        }
        $raw = (string) @file_get_contents($file);
        if (preg_match('/^\s*' . preg_quote($key, '/') . '\s*=\s*(\d+)/m', $raw, $m)) {
            return (int) $m[1];
        }
        return null;
    }



    private function buildTimeline(array $chars, array $accounts, array $achievements, array $mails, array $moneys, array $guildBank): array
    {
        $events = [];
        foreach ($chars as $guid => $char) {
            $events[] = [
                'time' => (string) $char['creation_date'],
                'who' => (string) $char['name'],
                'kind' => 'creation',
                'desc' => Lang::get('app.character.trajectory.timeline.creation', [
                    'name' => (string) $char['name'],
                    'race' => (string) $char['race_name'],
                    'class' => (string) $char['class_name'],
                ]),
                'place' => '—',
            ];
            $account = $accounts[(int) $char['account']] ?? null;
            if ($account !== null) {
                $events[] = [
                    'time' => (string) $account['joindate'],
                    'who' => (string) $char['name'],
                    'kind' => 'register',
                    'desc' => Lang::get('app.character.trajectory.timeline.register', [
                        'user' => (string) $account['username'],
                        'id' => (int) $account['id'],
                    ]),
                    'place' => '—',
                ];
            }
        }
        foreach ($achievements as $guid => $list) {
            foreach ($list as $ach) {
                $events[] = [
                    'time' => $ach['time'],
                    'who' => (string) ($chars[$guid]['name'] ?? $guid),
                    'kind' => 'achievement',
                    'desc' => Lang::get('app.character.trajectory.timeline.achievement', [
                        'name' => $ach['name'],
                        'desc' => $ach['desc'] !== '' ? ('：' . $ach['desc']) : '',
                    ]),
                    'place' => '—',
                ];
            }
        }
        foreach ($mails as $m) {
            $desc = Lang::get('app.character.trajectory.timeline.mail', [
                'sender' => $m['sender_name'],
                'receiver' => $m['receiver_name'],
                'subject' => $m['subject'],
                'items' => $m['items'] !== '' ? Lang::get('app.character.trajectory.timeline.mail_items', ['items' => $m['items']]) : '',
                'money' => $m['money'] > 0 ? Lang::get('app.character.trajectory.timeline.mail_money', ['money' => format_money_gsc($m['money'])]) : '',
            ]);
            $events[] = [
                'time' => $m['time'], 'who' => Lang::get('app.character.trajectory.kind.mail'), 'kind' => 'mail',
                'desc' => $desc, 'place' => Lang::get('app.character.trajectory.timeline.place_mailbox'),
            ];
        }
        foreach ($moneys as $m) {
            $events[] = [
                'time' => $m['date'],
                'who' => Lang::get('app.character.trajectory.kind.money'),
                'kind' => 'money',
                'desc' => Lang::get('app.character.trajectory.timeline.money', [
                    'sender' => $m['sender_name'],
                    'receiver' => $m['receiver_name'],
                    'money' => format_money_gsc($m['money']),
                    'topic' => $m['topic'],
                    'ip' => $m['sender_ip'],
                ]),
                'place' => Lang::get('app.character.trajectory.timeline.place_trade'),
            ];
        }
        foreach ($guildBank as $e) {
            $events[] = [
                'time' => $e['time'],
                'who' => Lang::get('app.character.trajectory.kind.guildbank'),
                'kind' => 'guildbank',
                'desc' => Lang::get('app.character.trajectory.timeline.guildbank', [
                    'player' => $e['player_name'],
                    'event' => $e['event_label'],
                    'item' => $e['item_name'],
                    'count' => $e['count'],
                    'tab' => $e['tab'],
                ]),
                'place' => Lang::get('app.character.trajectory.timeline.place_guildbank'),
            ];
        }
        foreach ($chars as $guid => $char) {
            $account = $accounts[(int) $char['account']] ?? null;
            if ($account === null) {
                continue;
            }
            $total = (int) $char['totaltime'];
            $events[] = [
                'time' => date('Y-m-d H:i:s', (int) $char['logout_time']),
                'who' => (string) $char['name'],
                'kind' => 'logout',
                'desc' => Lang::get('app.character.trajectory.timeline.logout', [
                    'name' => (string) $char['name'],
                    'hours' => intdiv($total, 3600),
                    'mins' => intdiv($total % 3600, 60),
                    'login' => (string) $account['last_login'],
                    'ip' => (string) $account['last_ip'],
                ]),
                'place' => Lang::get('app.character.trajectory.timeline.place_logout'),
            ];
        }
        usort($events, static fn (array $a, array $b): int => strcmp($a['time'], $b['time']));
        return $events;
    }



    private function buildSummary(array $chars, array $accounts, array $explored, array $achievements, array $exploreTimeline, array $mails, array $moneys, array $guildBank, array $audit, array $itemFlow = []): array
    {
        $allTs = [];
        foreach ($achievements as $list) {
            foreach ($list as $a) {
                $allTs[] = (int) $a['ts'];
            }
        }
        foreach ($exploreTimeline as $list) {
            foreach ($list as $a) {
                $allTs[] = (int) $a['ts'];
            }
        }
        foreach ($mails as $m) {
            $allTs[] = (int) $m['deliver_ts'];
        }
        foreach ($moneys as $m) {
            if ((int) $m['ts'] > 0) {
                $allTs[] = (int) $m['ts'];
            }
        }
        foreach ($guildBank as $e) {
            $allTs[] = (int) $e['ts'];
        }
        $lastTs = $allTs !== [] ? max($allTs) : 0;
        $windowStart = $lastTs > 0 ? $lastTs - 86400 : 0;

        $recent = ['chars' => [], 'mail' => 0, 'money' => 0, 'gb' => 0];
        if ($lastTs > 0) {
            foreach (array_keys($chars) as $guid) {
                $achN = 0;
                foreach ($achievements[$guid] ?? [] as $a) {
                    if ((int) $a['ts'] >= $windowStart) {
                        $achN++;
                    }
                }
                $expN = 0;
                foreach ($exploreTimeline[$guid] ?? [] as $a) {
                    if ((int) $a['ts'] >= $windowStart) {
                        $expN++;
                    }
                }
                $recent['chars'][$guid] = ['ach' => $achN, 'explore' => $expN];
            }
            $recent['mail'] = count(array_filter($mails, static fn (array $m): bool => (int) $m['deliver_ts'] >= $windowStart));
            $recent['money'] = count(array_filter($moneys, static fn (array $m): bool => (int) $m['ts'] >= $windowStart));
            $recent['gb'] = count(array_filter($guildBank, static fn (array $e): bool => (int) $e['ts'] >= $windowStart));
        }

        $nonClassic = [];
        foreach ($explored as $guid => $groups) {
            $picked = array_values(array_filter($groups, static fn (array $g): bool => !in_array((int) $g['map'], [0, 1, 530], true)));
            if ($picked !== []) {
                $nonClassic[$guid] = $picked;
            }
        }

        
        $exploreOverview = [];
        foreach ($explored as $guid => $groups) {
            $ov = [
                'main' => 0,
                'northrend' => 0,
                'northrend_inst' => 0,
                'outland' => 0,
                'outland_inst' => 0,
                'other_inst' => 0,
            ];
            foreach ($groups as $grp) {
                $mid = (int) ($grp['map'] ?? 0);
                $areaCount = count($grp['areas'] ?? []);
                $mapName = (string) ($grp['map_name'] ?? '');
                if ($mid === 0 || $mid === 1) {
                    $ov['main'] += $areaCount;
                } elseif ($mid === 571) {
                    $ov['northrend'] += $areaCount;
                } elseif ($mid === 530) {
                    $ov['outland'] += $areaCount;
                } elseif (str_contains($mapName, '诺森德')) {
                    $ov['northrend_inst']++;
                } elseif (str_contains($mapName, '外域')) {
                    $ov['outland_inst']++;
                } else {
                    $ov['other_inst']++;
                }
            }
            $exploreOverview[$guid] = $ov;
        }

        $itemOverview = [];
        foreach (array_keys($chars) as $guid) {
            $itemOverview[$guid] = ['in' => 0, 'out' => 0];
        }
        foreach ($itemFlow as $ev) {
            $g = (int) ($ev['guid'] ?? 0);
            if (!isset($itemOverview[$g])) {
                continue;
            }
            $dir = (string) ($ev['direction'] ?? '');
            if ($dir === 'in' || $dir === 'out') {
                $itemOverview[$g][$dir]++;
            }
        }

        return [
            'last_ts' => $lastTs,
            'last_until' => $lastTs > 0 ? date('Y-m-d H:i:s', $lastTs) : '—',
            'recent' => $recent,
            'non_classic' => $nonClassic,
            'explore_overview' => $exploreOverview,
            'item_overview' => $itemOverview,
            'aegis_state' => $this->stateLabel($audit['aegis_enabled'] ?? null),
            'warden_state' => $this->stateLabel($audit['warden_enabled'] ?? null),
            'verdict' => ($audit['aegis_events_guids'] ?? 0) > 0
                ? Lang::get('app.character.trajectory.summary.verdict_events')
                : Lang::get('app.character.trajectory.summary.verdict_none'),
        ];
    }

    private function stateLabel(?int $flag): string
    {
        return match ($flag) {
            1 => Lang::get('app.character.trajectory.state.on'),
            0 => Lang::get('app.character.trajectory.state.off'),
            default => Lang::get('app.character.trajectory.state.unknown'),
        };
    }

    
    private function inClause(array $values, string $prefix, int $paramType = PDO::PARAM_INT): array
    {
        $placeholders = [];
        $params = [];
        foreach (array_values($values) as $i => $value) {
            $key = ':' . $prefix . $i;
            $placeholders[] = $key;
            $params[$key] = $value;
        }
        return [implode(',', $placeholders), $params];
    }

    
    private function bindAll(\PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt->bindValue($key, $value, $type);
        }
    }
}
