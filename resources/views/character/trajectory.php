<?php



use Acme\Panel\Support\GameMaps;

include dirname(__DIR__) . '/components/page_header.php';

$e = static fn ($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$report = is_array($report ?? null) ? $report : null;
$error = isset($error) && is_string($error) ? $error : null;
$rawGuids = (string) ($raw_guids ?? '');
$t = static fn (string $key, array $replace = []): string => __('app.character.trajectory.' . $key, $replace);
$kindLabels = [
    'creation' => $t('kind.creation'),
    'register' => $t('kind.register'),
    'achievement' => $t('kind.achievement'),
    'mail' => $t('kind.mail'),
    'money' => $t('kind.money'),
    'guildbank' => $t('kind.guildbank'),
    'logout' => $t('kind.logout'),
];
$statusLabels = [1 => $t('quests.status_1'), 2 => $t('quests.status_2'), 3 => $t('quests.status_3')];
$rawFocus = is_array($raw_focus ?? null) ? $raw_focus : [];
$rawSince = (string) ($raw_since ?? '');
$rawUntil = (string) ($raw_until ?? '');
$rawQuality = is_array($raw_quality ?? null) ? array_map('intval', $raw_quality) : [];
$focusChoices = [
    'explore' => 'form.focus_explore',
    'timeline' => 'form.focus_timeline',
    'trade' => 'form.focus_trade',
    'progression' => 'form.focus_progression',
    'items' => 'form.focus_items',
    'teleport' => 'form.focus_teleport',
];
$qualityChoices = [0, 1, 2, 3, 4, 5, 6, 7];
?>
<form class="traj-form" method="get" action="<?= htmlspecialchars(url_with_server('/character-trajectory')) ?>">
  <?php include dirname(__DIR__) . '/partials/server_field.php'; ?>
  <label for="trajGuids"><?= $e($t('form.label')) ?></label>
  <input id="trajGuids" type="text" name="guids" value="<?= $e($rawGuids) ?>" placeholder="<?= $e($t('form.placeholder')) ?>" autocomplete="off">
  <button class="btn" type="submit"><?= $e($t('form.submit')) ?></button>
  <button class="btn outline" type="submit" name="format" value="json"><?= $e($t('form.json_submit')) ?></button>
  <span class="traj-form__hint"><?= $e($t('form.hint')) ?></span>
  <div class="traj-form__filters">
    <span class="traj-form__group"><b><?= $e($t('form.focus_label')) ?></b></span>
    <?php foreach ($focusChoices as $fk => $langKey): ?>
      <label class="traj-form__focus">
        <input type="checkbox" name="focus[]" value="<?= $e($fk) ?>"<?= in_array($fk, $rawFocus, true) ? ' checked' : '' ?>>
        <span><?= $e($t($langKey)) ?></span>
      </label>
    <?php endforeach; ?>
    <span class="traj-form__group"><b><?= $e($t('form.quality_label')) ?></b></span>
    <?php foreach ($qualityChoices as $qv): ?>
      <label class="traj-form__focus">
        <input type="checkbox" name="quality[]" value="<?= $qv ?>"<?= in_array($qv, $rawQuality, true) ? ' checked' : '' ?>>
        <span><?= $e($t('items.quality_' . $qv)) ?></span>
      </label>
    <?php endforeach; ?>
    <span class="traj-form__group">
      <label for="trajSince"><?= $e($t('form.since')) ?></label>
      <input id="trajSince" type="date" name="since" value="<?= $e($rawSince) ?>">
    </span>
    <span class="traj-form__sep">~</span>
    <span class="traj-form__group">
      <label for="trajUntil"><?= $e($t('form.until')) ?></label>
      <input id="trajUntil" type="date" name="until" value="<?= $e($rawUntil) ?>">
    </span>
  </div>
</form>

<?php if ($error !== null): ?>
  <div class="panel-flash panel-flash--warning panel-flash--inline is-visible"><?= $e($error) ?></div>
<?php endif; ?>

<?php if ($report !== null && !empty($report['found'])): ?>
  <?php
  $chars = $report['chars'] ?? [];
  $accounts = $report['accounts'] ?? [];
  $homebinds = $report['homebinds'] ?? [];
  $guilds = $report['guilds'] ?? [];
  $explored = $report['explored'] ?? [];
  $achievements = $report['achievements'] ?? [];
  $exploreTimeline = $report['explore_timeline'] ?? [];
  $mails = $report['mails'] ?? [];
  $moneys = $report['moneys'] ?? [];
  $guildBank = $report['guildbank'] ?? [];
  $skills = $report['skills'] ?? [];
  $questsRewarded = $report['quests_rewarded'] ?? [];
  $questsProgress = $report['quests_progress'] ?? [];
  $misc = $report['misc'] ?? [];
  $audit = $report['audit'] ?? [];
  $timeline = $report['timeline'] ?? [];
  $summary = $report['summary'] ?? [];
  $nonClassic = $summary['non_classic'] ?? [];
  $exploreOverview = $summary['explore_overview'] ?? [];
  $itemOverview = $summary['item_overview'] ?? [];
  $activeFocus = is_array($report['focus'] ?? null) ? $report['focus'] : [];
  $showAllFocus = $activeFocus === [];
  $showExplore = $showAllFocus || in_array('explore', $activeFocus, true);
  $showTimeline = $showAllFocus || in_array('timeline', $activeFocus, true);
  $showTrade = $showAllFocus || in_array('trade', $activeFocus, true);
  $showProgression = $showAllFocus || in_array('progression', $activeFocus, true);
  $showTeleport = $showAllFocus || in_array('teleport', $activeFocus, true);
  $showItems = $showAllFocus || in_array('items', $activeFocus, true);
  $window = is_array($report['window'] ?? null) ? $report['window'] : ['since' => null, 'until' => null];
  $hasWindow = ($window['since'] ?? null) !== null || ($window['until'] ?? null) !== null;
  $activeQuality = is_array($report['quality'] ?? null) ? array_map('intval', $report['quality']) : $rawQuality;
  $itemFlow = $report['item_flow'] ?? [];
  $recent = $summary['recent'] ?? [];
  $guids = $report['guids'] ?? [];
  $missing = $report['missing_guids'] ?? [];

  $rafMapText = !empty($audit['raf_maps']) ? implode(', ', array_map('intval', $audit['raf_maps'])) : '—';
  $rafLinkText = '—';
  if (!empty($audit['raf_links'])) {
      $bits = [];
      foreach ($audit['raf_links'] as $link) {
          $bits[] = $t('audit.raf_link_item', [
              'account' => (int) ($link['account_id'] ?? 0),
              'recruiter' => (int) ($link['recruiter_guid'] ?? 0),
              'stamp' => (int) ($link['time_stamp'] ?? 0),
          ]);
      }
      $rafLinkText = implode('；', $bits);
  }
  $gmBits = [];
  foreach (($audit['account_access'] ?? []) as $aid => $n) {
      $gmBits[] = $aid . ':' . ($n === null ? '—' : (int) $n);
  }
  $rbacBits = [];
  foreach (($audit['rbac_permissions'] ?? []) as $aid => $n) {
      $rbacBits[] = $aid . ':' . ($n === null ? '—' : (int) $n);
  }
  $lfgMin = null;
  foreach (($audit['lfg_574'] ?? []) as $row) {
      $m = (int) ($row['min'] ?? 0);
      if ($m > 0 && ($lfgMin === null || $m < $lfgMin)) {
          $lfgMin = $m;
      }
  }
  $recentText = '';
  if (!empty($summary['last_ts'])) {
      $bits = [];
      foreach ($guids as $g) {
          $rc = $recent['chars'][$g] ?? ['ach' => 0, 'explore' => 0];
          $bits[] = $t('summary.recent_part', [
              'name' => (string) ($chars[$g]['name'] ?? $g),
              'ach' => (int) ($rc['ach'] ?? 0),
              'explore' => (int) ($rc['explore'] ?? 0),
          ]);
      }
      $bits[] = $t('summary.recent_mail', ['n' => (int) ($recent['mail'] ?? 0)]);
      $bits[] = $t('summary.recent_money', ['n' => (int) ($recent['money'] ?? 0)]);
      $bits[] = $t('summary.recent_gb', ['n' => (int) ($recent['gb'] ?? 0)]);
      $recentText = implode('；', $bits);
  }
  ?>

  <?php if ($missing !== []): ?>
    <div class="panel-flash panel-flash--warning panel-flash--inline is-visible"><?= $e($t('errors.partial_not_found', ['guids' => implode(', ', $missing)])) ?></div>
  <?php endif; ?>

  <section class="traj-section" id="sec-summary">
    <h2 class="traj-h2"><?= $e($t('summary.title')) ?></h2>
    <div class="traj-concl">
      <ul>
        <?php if ($hasWindow): ?>
          <li class="traj-window-note"><b><?= $e($t('summary.window_line', ['since' => (string) ($window['since'] ?? '—'), 'until' => (string) ($window['until'] ?? '—')])) ?></b></li>
        <?php endif; ?>
        <?php foreach ($guids as $g): $c = $chars[$g]; $a = $accounts[(int) $c['account']] ?? []; ?>
          <li class="traj-jump-item" data-jump-target="sec-profile">
            <a href="<?= htmlspecialchars(character_view_url($g)) ?>"><b><?= $e($c['name']) ?>（guid <?= (int) $g ?>）</b></a>：
            <?= $e($c['race_name']) ?>·<?= $e($c['class_name']) ?>，<?= (int) $c['level'] ?> 级，
            <?= $e($t('profile.logout')) ?> <?= $e(format_datetime($c['logout_time'])) ?>，
            <?= $e($t('summary.position')) ?> <?= $e($c['zone_name']) ?> / <?= $e($c['map_name']) ?>（zone <?= (int) $c['zone'] ?> / map <?= (int) $c['map'] ?>）。
            <a class="traj-jump-link" href="#sec-profile"><?= $e($t('summary.jump_link')) ?></a>
          </li>
        <?php endforeach; ?>
        <?php if ($showExplore): ?>
        <li class="traj-jump-item" data-jump-target="sec-explored">
          <b><?= $e($t('summary.explored_overview')) ?></b>：
          <?php
          $ovBits = [];
          $ovMap = [
              'main' => 'summary.ov_main',
              'northrend' => 'summary.ov_northrend',
              'northrend_inst' => 'summary.ov_northrend_inst',
              'outland' => 'summary.ov_outland',
              'outland_inst' => 'summary.ov_outland_inst',
              'other_inst' => 'summary.ov_other_inst',
          ];
          foreach ($guids as $g) {
              $ov = $exploreOverview[$g] ?? [];
              $gbits = [];
              foreach ($ovMap as $key => $langKey) {
                  $n = (int) ($ov[$key] ?? 0);
                  if ($n > 0) {
                      $gbits[] = $t($langKey, ['n' => $n]);
                  }
              }
              if ($gbits !== []) {
                  $ovBits[] = $e((string) ($chars[$g]['name'] ?? $g)) . '：' . $e(implode('、', $gbits));
              }
          }
          ?>
          <?php if ($ovBits === []): ?>
            <?= $e($t('summary.explored_overview_none')) ?>
          <?php else: ?>
            <?= implode('<br>', $ovBits) ?> <span class="muted">（<?= $e($t('summary.explored_overview_hint')) ?>）</span>
          <?php endif; ?>
          <a class="traj-jump-link" href="#sec-explored"><?= $e($t('summary.jump_link')) ?></a>
        </li>
        <?php endif; ?>
        <?php if ($showTimeline): ?>
        <li class="traj-jump-item" data-jump-target="sec-timeline">
          <b><?= $e($t('summary.recent', ['until' => (string) ($summary['last_until'] ?? '—')])) ?></b>：<?= $recentText !== '' ? $e($recentText) : $e($t('summary.recent_none')) ?>。
          <a class="traj-jump-link" href="#sec-timeline"><?= $e($t('summary.jump_link')) ?></a>
        </li>
        <?php endif; ?>
        <?php if ($showItems): ?>
        <li class="traj-jump-item" data-jump-target="sec-items">
          <b><?= $e($t('summary.items_label')) ?></b>：
          <?php
          $ioBits = [];
          foreach ($guids as $g) {
              $io = $itemOverview[$g] ?? ['in' => 0, 'out' => 0];
              $ioBits[] = $t('summary.item_part', [
                  'name' => (string) ($chars[$g]['name'] ?? $g),
                  'in' => (int) ($io['in'] ?? 0),
                  'out' => (int) ($io['out'] ?? 0),
              ]);
          }
          ?>
          <?= $ioBits === [] ? $e($t('summary.item_none')) : $e($t('summary.item_line', ['parts' => implode('；', $ioBits)])) ?>
          <a class="traj-jump-link" href="#sec-items"><?= $e($t('summary.jump_link')) ?></a>
        </li>
        <?php endif; ?>
        <?php if ($showTeleport): ?>
        <li class="traj-jump-item" data-jump-target="sec-audit">
          <b><?= $e($t('summary.audit_label')) ?></b>：
          <?= $e($t('summary.audit_line', [
              'aegis_flag' => $audit['aegis_enabled'] === null ? '—' : (string) (int) $audit['aegis_enabled'],
              'aegis_state' => (string) ($summary['aegis_state'] ?? '—'),
              'warden_flag' => $audit['warden_enabled'] === null ? '—' : (string) (int) $audit['warden_enabled'],
              'warden_state' => (string) ($summary['warden_state'] ?? '—'),
              'events_count' => $audit['aegis_events_guids'] === null ? '—' : (string) (int) $audit['aegis_events_guids'],
              'last' => (string) ($audit['aegis_last_at'] ?? '—'),
              'gm' => $gmBits ? implode(', ', $gmBits) : '—',
              'rbac' => $rbacBits ? implode(', ', $rbacBits) : '—',
              'raf_map_list' => $rafMapText,
              'raf_detail' => $rafLinkText,
              'lfg_min' => $lfgMin === null ? '—' : (string) $lfgMin,
              'verdict' => (string) ($summary['verdict'] ?? ''),
          ])) ?>
          <a class="traj-jump-link" href="#sec-audit"><?= $e($t('summary.jump_link')) ?></a>
        </li>
        <?php endif; ?>
      </ul>
    </div>
  </section>

  <details class="traj-section traj-fold" id="sec-profile">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.profile')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <div class="traj-cards">
      <?php foreach ($guids as $g): $c = $chars[$g]; $a = $accounts[(int) $c['account']] ?? []; $hb = $homebinds[$g] ?? null; $gd = $guilds[$g] ?? null; ?>
        <div class="traj-card">
          <h3><a href="<?= htmlspecialchars(character_view_url($g)) ?>"><?= $e($c['name']) ?></a> <span class="muted">guid <?= (int) $g ?></span></h3>
          <table class="traj-kv">
            <tr><th><?= $e($t('profile.account')) ?></th><td><?= $e($a['username'] ?? '—') ?>（account <?= (int) $c['account'] ?>）</td></tr>
            <tr><th><?= $e($t('profile.race_class_gender')) ?></th><td><?= $e($c['race_name']) ?> / <?= $e($c['class_name']) ?> / <?= $e($c['gender_name']) ?></td></tr>
            <tr><th><?= $e($t('profile.level_xp')) ?></th><td><?= (int) $c['level'] ?> 级（xp <?= (int) $c['xp'] ?>）</td></tr>
            <tr><th><?= $e($t('profile.money')) ?></th><td><?= $e(format_money_gsc($c['money'] ?? 0)) ?>（<?= (int) $c['money'] ?>铜） / <?= (int) $c['totalHonorPoints'] ?> / <?= (int) $c['arenaPoints'] ?></td></tr>
            <tr><th><?= $e($t('profile.map_zone')) ?></th><td><?= $e($c['map_name']) ?>（map <?= (int) $c['map'] ?>）/ <?= $e($c['zone_name']) ?>（zone <?= (int) $c['zone'] ?>）</td></tr>
            <tr><th><?= $e($t('profile.position')) ?></th><td>(<?= $e(number_format((float) $c['position_x'], 2, '.', '')) ?>, <?= $e(number_format((float) $c['position_y'], 2, '.', '')) ?>, <?= $e(number_format((float) $c['position_z'], 2, '.', '')) ?>)，朝向 <?= $e(number_format((float) $c['orientation'], 2, '.', '')) ?> rad</td></tr>
            <tr><th><?= $e($t('profile.homebind')) ?></th><td>
              <?php if (is_array($hb)): ?>
                <?= $e(GameMaps::mapLabel((int) ($hb['mapId'] ?? 0))) ?> / <?= $e(GameMaps::zoneLabel((int) ($hb['zoneId'] ?? 0))) ?>
                （<?= $e(number_format((float) ($hb['posX'] ?? 0), 2, '.', '')) ?>, <?= $e(number_format((float) ($hb['posY'] ?? 0), 2, '.', '')) ?>, <?= $e(number_format((float) ($hb['posZ'] ?? 0), 2, '.', '')) ?>）
              <?php else: ?>—<?php endif; ?>
            </td></tr>
            <tr><th><?= $e($t('profile.guild')) ?></th><td>
              <?php if (is_array($gd) && !empty($gd['name'])): ?>「<?= $e($gd['name']) ?>」（guildid <?= (int) $gd['guildid'] ?>，rank <?= (int) $gd['rank'] ?>）
              <?php elseif (is_array($gd)): ?>guildid <?= (int) $gd['guildid'] ?>，rank <?= (int) $gd['rank'] ?>
              <?php else: ?>—<?php endif; ?>
            </td></tr>
            <tr><th><?= $e($t('profile.registered')) ?></th><td><?= $e($a['joindate'] ?? '—') ?></td></tr>
            <tr><th><?= $e($t('profile.created')) ?></th><td><?= $e($c['creation_date'] ?? '—') ?></td></tr>
            <tr><th><?= $e($t('profile.last_login_logout')) ?></th><td><?= $e($a['last_login'] ?? '—') ?>（IP <?= $e($a['last_ip'] ?? '—') ?>）/ <?= $e(format_datetime($c['logout_time'])) ?></td></tr>
            <tr><th><?= $e($t('profile.playtime')) ?></th><td><?= (int) $c['totaltime'] ?> 秒（约 <?= intdiv((int) $c['totaltime'], 3600) ?> 小时 <?= intdiv((int) $c['totaltime'] % 3600, 60) ?> 分）；本等级停留 <?= (int) $c['leveltime'] ?> 秒</td></tr>
            <tr><th><?= $e($t('profile.counts')) ?></th><td><?= count($achievements[$g] ?? []) ?> / <?= (int) ($questsRewarded[$g]['count'] ?? 0) ?> / <?= count($questsProgress[$g] ?? []) ?></td></tr>
          </table>
        </div>
      <?php endforeach; ?>
    </div>
    </div>
  </details>

  <?php if ($showExplore): ?>
  <details class="traj-section traj-fold" id="sec-explored">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.explored')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <p class="traj-note"><?= $e($t('explored.hint')) ?></p>
    <table class="traj-table traj-explore">
      <thead><tr><th><?= $e($t('columns.char')) ?></th><th><?= $e($t('columns.map')) ?></th><th><?= $e($t('columns.areas')) ?></th><th><?= $e($t('columns.count')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($guids as $g): foreach ($explored[$g] ?? [] as $grp): ?>
        <tr>
          <td><?= $e($chars[$g]['name']) ?></td>
          <td>map <?= (int) $grp['map'] ?> <?= $e($grp['map_name']) ?></td>
          <td><?= $e(implode('、', $grp['areas'])) ?></td>
          <td><?= (int) $grp['count'] ?></td>
        </tr>
      <?php endforeach; endforeach; ?>
      </tbody>
    </table>
    <h3 class="traj-h3"><?= $e($t('explored.timeline_title')) ?></h3>
    <p class="traj-note"><?= $e($t('explored.timeline_hint')) ?></p>
    <table class="traj-table traj-explore-tl">
      <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.char')) ?></th><th><?= $e($t('columns.achievement')) ?></th><th><?= $e($t('columns.criteria')) ?></th></tr></thead>
      <tbody>
      <?php $hasTimeline = false; foreach ($guids as $g): foreach ($exploreTimeline[$g] ?? [] as $row): $hasTimeline = true; ?>
        <tr>
          <td class="nowrap"><?= $e($row['time']) ?></td>
          <td><?= $e($row['char_name']) ?></td>
          <td><?= $e($row['achievement']) ?></td>
          <td>#<?= (int) $row['criteria'] ?>（asset <?= (int) $row['asset'] ?><?= $row['area_name'] !== '' ? '，' . $e($row['area_name']) : '' ?>）</td>
        </tr>
      <?php endforeach; endforeach; ?>
      <?php if (!$hasTimeline): ?><tr><td colspan="4" class="muted"><?= $e($t('explored.timeline_empty')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showTimeline): ?>
  <details class="traj-section traj-fold" id="sec-timeline">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.timeline')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <table class="traj-table traj-timeline">
      <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.who')) ?></th><th><?= $e($t('columns.kind')) ?></th><th><?= $e($t('columns.event')) ?></th><th><?= $e($t('columns.place')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($timeline as $ev): ?>
        <tr>
          <td class="nowrap"><?= $e($ev['time']) ?></td>
          <td class="nowrap"><?= $e($ev['who']) ?></td>
          <td class="nowrap"><span class="traj-tag traj-tag-<?= $e($ev['kind']) ?>"><?= $e($kindLabels[$ev['kind']] ?? $ev['kind']) ?></span></td>
          <td><?= $e($ev['desc']) ?></td>
          <td><?= $e($ev['place']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showProgression): ?>
  <details class="traj-section traj-fold" id="sec-achievements">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.achievements')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <?php foreach ($guids as $g): ?>
      <h3 class="traj-h3"><?= $e($chars[$g]['name']) ?>（<?= count($achievements[$g] ?? []) ?>）</h3>
      <table class="traj-table traj-ach">
        <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.achievement')) ?></th><th><?= $e($t('columns.desc')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($achievements[$g] ?? [] as $row): ?>
          <tr><td class="nowrap"><?= $e($row['time']) ?></td><td><?= $e($row['name']) ?></td><td class="muted"><?= $e($row['desc']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endforeach; ?>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showTrade): ?>
  <details class="traj-section traj-fold" id="sec-mails">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.mails')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <table class="traj-table traj-mail">
      <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.sender_receiver')) ?></th><th><?= $e($t('columns.subject')) ?></th><th><?= $e($t('columns.items')) ?></th></tr></thead>
      <tbody>
      <?php if ($mails === []): ?><tr><td colspan="4" class="muted"><?= $e($t('misc.empty')) ?></td></tr><?php endif; ?>
      <?php foreach ($mails as $m): ?>
        <tr>
          <td class="nowrap"><?= $e($m['time']) ?></td>
          <td><?= $e($m['sender_name']) ?> → <?= $e($m['receiver_name']) ?></td>
          <td><?= $e($m['subject']) ?></td>
          <td><?= $e($m['items']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showTrade): ?>
  <details class="traj-section traj-fold" id="sec-money">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.money')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <table class="traj-table traj-money">
      <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.direction')) ?></th><th><?= $e($t('columns.amount')) ?></th><th><?= $e($t('columns.note')) ?></th><th><?= $e($t('columns.ip')) ?></th></tr></thead>
      <tbody>
      <?php if ($moneys === []): ?><tr><td colspan="5" class="muted"><?= $e($t('misc.empty')) ?></td></tr><?php endif; ?>
      <?php foreach ($moneys as $m): ?>
        <tr>
          <td class="nowrap"><?= $e($m['date']) ?></td>
          <td><?= $e($m['sender_name']) ?> → <?= $e($m['receiver_name']) ?></td>
          <td class="nowrap"><?= $e(format_money_gsc($m['money'])) ?></td>
          <td><?= $e($m['topic']) ?></td>
          <td><?= $e($m['sender_ip']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showTrade): ?>
  <details class="traj-section traj-fold" id="sec-guildbank">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.guildbank')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <table class="traj-table traj-guild">
      <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.operator')) ?></th><th><?= $e($t('columns.action')) ?></th><th><?= $e($t('columns.item')) ?></th><th><?= $e($t('columns.qty')) ?></th><th><?= $e($t('columns.tab')) ?></th></tr></thead>
      <tbody>
      <?php if ($guildBank === []): ?><tr><td colspan="6" class="muted"><?= $e($t('misc.empty')) ?></td></tr><?php endif; ?>
      <?php foreach ($guildBank as $eRow): ?>
        <tr>
          <td class="nowrap"><?= $e($eRow['time']) ?></td>
          <td><?= $e($eRow['player_name']) ?></td>
          <td class="nowrap"><?= $e($eRow['event_label']) ?></td>
          <td><?= $e($eRow['item_name']) ?></td>
          <td>x<?= (int) $eRow['count'] ?></td>
          <td><?= (int) $eRow['tab'] ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showItems): ?>
  <details class="traj-section traj-fold" id="sec-items">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.items')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <p class="traj-note"><?= $e($t('items.caveat')) ?></p>
    <?php
    $qNames = [];
    foreach ($activeQuality as $qv) {
        $qNames[] = $t('items.quality_' . $qv);
    }
    $qText = $qNames === [] ? $t('items.quality_all') : implode('、', $qNames);
    ?>
    <p class="traj-note"><?= $e($t('items.quality_filter_note', ['qualities' => $qText])) ?></p>
    <table class="traj-table traj-items">
      <thead><tr>
        <th><?= $e($t('columns.time')) ?></th>
        <th><?= $e($t('columns.char')) ?></th>
        <th><?= $e($t('columns.direction')) ?></th>
        <th><?= $e($t('columns.source')) ?></th>
        <th><?= $e($t('columns.item')) ?></th>
        <th><?= $e($t('columns.quality')) ?></th>
        <th><?= $e($t('columns.qty')) ?></th>
        <th><?= $e($t('columns.counterparty_detail')) ?></th>
      </tr></thead>
      <tbody>
      <?php if ($itemFlow === []): ?>
        <tr><td colspan="8" class="muted"><?= $e($t('misc.empty')) ?></td></tr>
      <?php else: foreach ($itemFlow as $ev): ?>
        <?php
        $dir = (string) ($ev['direction'] ?? '');
        $src = (string) ($ev['source'] ?? '');
        $who = (string) ($ev['counterparty'] ?? '');
        $subject = (string) ($ev['subject'] ?? '');
        $price = (int) ($ev['price'] ?? 0);
        if ($src === 'mail') {
            $detail = $dir === 'in'
                ? $t('items.detail_mail_in', ['who' => $who, 'subject' => $subject])
                : $t('items.detail_mail_out', ['who' => $who, 'subject' => $subject]);
        } elseif ($src === 'auction') {
            $detail = $dir === 'in'
                ? $t('items.detail_auction_in', ['who' => $who, 'price' => format_money_gsc($price)])
                : $t('items.detail_auction_out', ['who' => $who, 'price' => format_money_gsc($price)]);
        } elseif ($src === 'guildbank') {
            $detail = $t('items.detail_guildbank', ['tab' => (int) ($ev['tab'] ?? 0)]);
        } elseif ($src === 'vendor') {
            $detail = $t('items.detail_vendor', ['price' => format_money_gsc($price)]);
        } else {
            $detail = $t('items.detail_default');
        }
        $q = (int) ($ev['quality'] ?? -1);
        $qLabel = $q >= 0 && $q <= 7 ? $t('items.quality_' . $q) : ('#' . $q);
        ?>
        <tr>
          <td class="nowrap"><?= $e($ev['time'] ?? '') ?></td>
          <td class="nowrap"><?= $e($ev['char_name'] ?? '') ?></td>
          <td class="nowrap"><span class="traj-dir traj-dir-<?= $e($dir) ?>"><?= $e($t('items.dir_' . $dir)) ?></span></td>
          <td class="nowrap"><?= $e($t('items.source_' . $src)) ?></td>
          <td><?= $e($ev['item_name'] ?? '') ?> <span class="muted">#<?= (int) ($ev['item_entry'] ?? 0) ?></span></td>
          <td class="nowrap"><?= $e($qLabel) ?></td>
          <td class="nowrap"><?= (int) ($ev['count'] ?? 0) ?></td>
          <td><?= $e($detail) ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showProgression): ?>
  <details class="traj-section traj-fold" id="sec-skills">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.skills')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <p class="traj-note"><?= $e($t('skills.hint')) ?></p>
    <div class="traj-cards">
      <?php foreach ($guids as $g): ?>
        <section class="traj-card">
          <h3><?= $e($chars[$g]['name']) ?></h3>
          <table class="traj-table traj-skill">
            <thead><tr><th><?= $e($t('columns.skill')) ?></th><th><?= $e($t('columns.cur_max')) ?></th><th><?= $e($t('columns.id')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($skills[$g] ?? [] as $sk): ?>
              <tr><td><?= $e($sk['name']) ?></td><td><?= (int) $sk['value'] ?> / <?= (int) $sk['max'] ?></td><td class="muted"><?= (int) $sk['id'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </section>
      <?php endforeach; ?>
    </div>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showProgression): ?>
  <details class="traj-section traj-fold" id="sec-quests">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.quests')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <table class="traj-table traj-qsum">
      <thead><tr><th><?= $e($t('columns.char')) ?></th><th><?= $e($t('columns.done_count')) ?></th><th><?= $e($t('columns.dist')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($guids as $g): $rew = $questsRewarded[$g] ?? ['count' => 0, 'groups' => []]; $dist = []; foreach ($rew['groups'] as $grp): $dist[] = $grp['name'] . ' ' . $grp['count']; endforeach; ?>
        <tr><td><?= $e($chars[$g]['name']) ?></td><td><?= (int) $rew['count'] ?></td><td><?= $e(implode('、', $dist)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <p class="traj-note"><?= $e($t('quests.hint')) ?>
      <button type="button" class="btn btn-sm outline" data-traj-expand-all><?= $e($t('quests.expand_all')) ?></button>
      <button type="button" class="btn btn-sm outline" data-traj-collapse-all><?= $e($t('quests.collapse_all')) ?></button>
    </p>
    <div class="traj-cards">
      <?php foreach ($guids as $g): $rew = $questsRewarded[$g] ?? ['count' => 0, 'groups' => []]; ?>
        <section class="traj-card traj-quest-col">
          <h3><?= $e($chars[$g]['name']) ?></h3>
          <p class="muted"><?= $e($t('quests.group_summary', ['n' => (int) $rew['count']])) ?></p>
          <?php foreach ($rew['groups'] as $grp): ?>
            <details>
              <summary><b><?= $e($grp['name']) ?></b>（<?= (int) $grp['count'] ?>）</summary>
              <div class="traj-quest-inline">
                <?php foreach ($grp['items'] as $q): ?>
                  <span class="traj-quest-item"><?= $q['level'] > 0 ? 'Lv' . (int) $q['level'] : '—' ?> <?= $e($q['title']) ?> <span class="muted">#<?= (int) $q['id'] ?></span></span>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endforeach; ?>
          <h4 class="traj-h4"><?= $e($t('quests.progress_title')) ?></h4>
          <table class="traj-table traj-qprog">
            <thead><tr><th><?= $e($t('columns.category')) ?></th><th><?= $e($t('columns.quest')) ?></th><th><?= $e($t('columns.level')) ?></th><th><?= $e($t('columns.status')) ?></th><th><?= $e($t('columns.id')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($questsProgress[$g] ?? [] as $q): ?>
              <tr>
                <td><?= $e($q['cat']) ?></td>
                <td><?= $e($q['title']) ?></td>
                <td><?= $q['level'] > 0 ? 'Lv' . (int) $q['level'] : '—' ?></td>
                <td><?= $e($statusLabels[$q['status']] ?? ('#' . $q['status'])) ?></td>
                <td class="muted">#<?= (int) $q['id'] ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </section>
      <?php endforeach; ?>
    </div>
    </div>
  </details>
  <?php endif; ?>

  <?php if ($showTeleport): ?>
  <details class="traj-section traj-fold" id="sec-audit">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.audit')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <table class="traj-table traj-audit">
      <thead><tr><th><?= $e($t('columns.audit_item')) ?></th><th><?= $e($t('columns.audit_result')) ?></th></tr></thead>
      <tbody>
        <tr>
          <td><?= $e($t('audit.switches')) ?></td>
          <td>AcAegis.Enabled = <b><?= $audit['aegis_enabled'] === null ? '—' : (int) $audit['aegis_enabled'] ?></b>（<?= $e((string) ($summary['aegis_state'] ?? '—')) ?>）；Warden.Enabled = <b><?= $audit['warden_enabled'] === null ? '—' : (int) $audit['warden_enabled'] ?></b>（<?= $e((string) ($summary['warden_state'] ?? '—')) ?>）。<?= $e($t('audit.switches_desc')) ?></td>
        </tr>
        <tr>
          <td><?= $e($t('audit.events')) ?></td>
          <td><?= $e($t('audit.events_value', [
              'matched' => $audit['aegis_events_guids'] === null ? '—' : (string) (int) $audit['aegis_events_guids'],
              'total' => $audit['aegis_events_total'] === null ? '—' : (string) (int) $audit['aegis_events_total'],
              'last' => (string) ($audit['aegis_last_at'] ?? '—'),
          ])) ?></td>
        </tr>
        <tr>
          <td><?= $e($t('audit.history')) ?></td>
          <td>
            <?php if (($audit['coord_teleport_history'] ?? []) === []): ?>
              <span class="muted"><?= $e($t('misc.empty')) ?></span>
            <?php else: ?>
              <table class="traj-table traj-audit-sub">
                <thead><tr><th><?= $e($t('columns.time')) ?></th><th><?= $e($t('columns.actor')) ?></th><th><?= $e($t('columns.tag')) ?></th><th><?= $e($t('columns.detail')) ?></th></tr></thead>
                <tbody>
                <?php foreach ($audit['coord_teleport_history'] as $h): ?>
                  <tr>
                    <td class="nowrap"><?= $e($h['created_at'] ?? '') ?></td>
                    <td>guid <?= (int) ($h['guid'] ?? 0) ?> / account <?= (int) ($h['account_id'] ?? 0) ?></td>
                    <td><?= $e($h['evidence_tag'] ?? '') ?></td>
                    <td><?= $e($h['detail_text'] ?? '') ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </td>
        </tr>
        <tr>
          <td><?= $e($t('audit.gm')) ?></td>
          <td>account_access：<?= $e($gmBits ? implode(', ', $gmBits) : '—') ?>；rbac_account_permissions：<?= $e($rbacBits ? implode(', ', $rbacBits) : '—') ?>。<?= $e($t('audit.gm_desc')) ?></td>
        </tr>
        <tr>
          <td><?= $e($t('audit.raf')) ?></td>
          <td><?= $e($t('audit.raf_maps', ['maps' => $rafMapText])) ?>；<?= $e($t('audit.raf_links', ['links' => $rafLinkText])) ?>。<?= $e($t('audit.raf_desc')) ?></td>
        </tr>
        <tr>
          <td><?= $e($t('audit.lfg')) ?></td>
          <td><?= $e($t('audit.lfg_value', ['entries' => ($audit['lfg_574'] ?? []) === [] ? '—' : json_encode($audit['lfg_574'], JSON_UNESCAPED_UNICODE), 'min' => $lfgMin === null ? '—' : (string) $lfgMin])) ?></td>
        </tr>
      </tbody>
    </table>
    </div>
  </details>
  <?php endif; ?>

  <details class="traj-section traj-fold" id="sec-limits">
    <summary class="traj-h2"><span class="traj-fold__title"><?= $e($t('sections.limits')) ?></span><span class="traj-fold__hint" data-closed="<?= $e($t('fold.expand')) ?>" data-open="<?= $e($t('fold.collapse')) ?>"></span></summary>
    <div class="traj-fold__body">
    <div class="traj-note">
      <?= $e($t('limits.boundary')) ?><br>
      <?php $miscBits = []; foreach ($guids as $g): $bits = []; foreach (($misc[$g] ?? []) as $k => $v): if ($v !== null): $bits[] = $k . '=' . (int) $v; endif; endforeach; $miscBits[] = $e($chars[$g]['name']) . '：' . $e(implode('、', $bits)); endforeach; ?>
      <b><?= $e($t('limits.tables')) ?></b>：<?= implode('；', $miscBits) ?>。<br>
      <b><?= $e($t('limits.bitmap')) ?></b>：<?= $e($t('limits.bitmap_desc')) ?>
    </div>
    </div>
  </details>
<?php elseif ($error === null): ?>
  <div class="traj-empty">
    <p><?= $e($t('empty.prompt')) ?></p>
  </div>
<?php endif; ?>
