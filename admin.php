<?php
/**
 * Library Hours & Status Banner — Admin Configuration Page
 * Registered under: Admin -> System -> Library Hours
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

require_once __DIR__ . '/lang.php';

require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require_once __DIR__ . '/schedule.php';
require_once __DIR__ . '/ical_sync.php';

$can_read  = utility::havePrivilege('system', 'r');
$can_write = utility::havePrivilege('system', 'w');

if (!$can_read) {
    die('<div class="errorBox">' . lht('You don\'t have enough privileges to view this section') . '</div>');
}

$selfUrl = $_SERVER['PHP_SELF'] . '?' . http_build_query([
    'mod' => $_GET['mod'] ?? 'system',
    'id'  => $_GET['id'] ?? '',
]);

// Handle AJAX iCal URL sync
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lh_ical_sync']) && $can_write) {
    header('Content-Type: application/json; charset=UTF-8');
    $curConfig = lh_get_config($dbs);
    $curConfig['ical_urls']        = trim((string) ($_POST['ical_urls'] ?? $curConfig['ical_urls']));
    $curConfig['ical_public_only'] = !empty($_POST['ical_public_only']);
    $curConfig['ical_auto_days']   = in_array((int) ($_POST['ical_auto_days'] ?? 30), [0, 7, 30], true) ? (int) $_POST['ical_auto_days'] : 30;
    lh_save_config($dbs, $curConfig);

    $result = lh_run_ical_sync($dbs, $curConfig, true);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

// Handle AJAX manual .ics file upload (for offline/intranet servers)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lh_ical_upload']) && $can_write) {
    header('Content-Type: application/json; charset=UTF-8');
    if (empty($_FILES['ics_file']['tmp_name']) || !is_uploaded_file($_FILES['ics_file']['tmp_name'])) {
        echo json_encode(['ok' => false, 'message' => lht('Please choose an .ics file to upload.')]);
        exit;
    }
    $rawIcs = (string) file_get_contents($_FILES['ics_file']['tmp_name']);
    $publicOnly = !empty($_POST['ical_public_only']);
    $minDateYmd = date('Y-01-01');
    $events = lh_parse_ics($rawIcs, $publicOnly, $minDateYmd);
    if (empty($events)) {
        echo json_encode(['ok' => false, 'message' => lht('No holiday events found in the uploaded .ics file (from current year onward).')]);
        exit;
    }
    $stats = lh_import_ics_events($dbs, $events);
    $summary = sprintf(
        lht('%d added, %d skipped (%d events found from %s onward)'),
        $stats['imported'],
        $stats['skipped'],
        $stats['total'],
        $minDateYmd
    );
    $curConfig = lh_get_config($dbs);
    $curConfig['ical_last_sync']    = time();
    $curConfig['ical_last_summary'] = $summary;
    lh_save_config($dbs, $curConfig);

    echo json_encode(['ok' => true, 'message' => lht('File import complete: ') . $summary], JSON_UNESCAPED_UNICODE);
    exit;
}

// Handle AJAX save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lh_save']) && $can_write) {
    header('Content-Type: application/json; charset=UTF-8');

    $sanitizeTime = function ($val): string {
        $v = trim((string) $val);
        return preg_match('/^\d{2}:\d{2}$/', $v) ? $v : '';
    };
    $sanitizeDate = function ($val): string {
        $v = trim((string) $val);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    };

    $tz = trim((string) ($_POST['timezone'] ?? 'Asia/Jakarta'));
    if (!in_array($tz, DateTimeZone::listIdentifiers(), true)) {
        $tz = 'Asia/Jakarta';
    }

    $bannerMode = in_array($_POST['banner_mode'] ?? 'special_only', ['special_only', 'always'], true)
        ? $_POST['banner_mode']
        : 'special_only';

    $override = in_array($_POST['manual_override'] ?? 'auto', ['auto', 'force_closed', 'force_open'], true)
        ? $_POST['manual_override']
        : 'auto';

    $days = [];
    for ($d = 1; $d <= 7; $d++) {
        $days[$d] = [
            'open'        => !empty($_POST['days'][$d]['open']),
            'start'       => $sanitizeTime($_POST['days'][$d]['start'] ?? ''),
            'end'         => $sanitizeTime($_POST['days'][$d]['end'] ?? ''),
            'break_start' => $sanitizeTime($_POST['days'][$d]['break_start'] ?? ''),
            'break_end'   => $sanitizeTime($_POST['days'][$d]['break_end'] ?? ''),
        ];
    }

    $prevConfig = lh_get_config($dbs);
    $autoDays = (int) ($_POST['ical_auto_days'] ?? ($prevConfig['ical_auto_days'] ?? 30));
    if (!in_array($autoDays, [0, 7, 30], true)) {
        $autoDays = 30;
    }

    $newConfig = [
        'enabled'                 => !empty($_POST['enabled']),
        'timezone'                => $tz,
        'banner_mode'             => $bannerMode,
        'sync_holidays'           => !empty($_POST['sync_holidays']),
        'manual_override'         => $override,
        'announcement'              => trim(strip_tags((string) ($_POST['announcement'] ?? ''))),
        'announcement_start'        => $sanitizeDate($_POST['announcement_start'] ?? ''),
        'announcement_end'          => $sanitizeDate($_POST['announcement_end'] ?? ''),
        'announcement_holiday_desc' => trim(strip_tags((string) ($_POST['announcement_holiday_desc'] ?? ''))),
        'announcement_link_label'   => trim(strip_tags((string) ($_POST['announcement_link_label'] ?? ''))),
        'announcement_link_url'   => lh_sanitize_url((string) ($_POST['announcement_link_url'] ?? '')),
        'ical_urls'               => trim((string) ($_POST['ical_urls'] ?? '')),
        'ical_public_only'        => !empty($_POST['ical_public_only']),
        'ical_auto_days'          => $autoDays,
        'ical_last_sync'          => (int) ($prevConfig['ical_last_sync'] ?? 0),
        'ical_last_summary'       => (string) ($prevConfig['ical_last_summary'] ?? ''),
        'days'                    => $days,
    ];

    $ok = lh_save_config($dbs, $newConfig);
    echo json_encode([
        'ok'      => $ok,
        'message' => $ok ? lht('Library hours saved successfully.') : lht('Failed to save library hours.'),
    ]);
    exit;
}

$config   = lh_get_config($dbs);
$status   = lh_compute_status($dbs, $config);
$dayNames = lh_day_names();

// Load existing SLiMS News & Content pages for quick-pick dropdown
$newsItems    = [];
$contentItems = [];
try {
    $qNews = $dbs->query("SELECT content_title, content_path FROM content WHERE is_news = 1 ORDER BY last_update DESC LIMIT 15");
    if ($qNews) {
        while ($r = $qNews->fetch_assoc()) {
            if (!empty($r['content_path'])) {
                $newsItems[] = $r;
            }
        }
    }
    $qPages = $dbs->query("SELECT content_title, content_path FROM content WHERE is_news = 0 OR is_news IS NULL ORDER BY content_title ASC LIMIT 25");
    if ($qPages) {
        while ($r = $qPages->fetch_assoc()) {
            if (!empty($r['content_path'])) {
                $contentItems[] = $r;
            }
        }
    }
} catch (\Throwable $e) {
    // Ignore if content table unavailable
}

$commonTimezones = [
    'Asia/Jakarta',
    'Asia/Makassar',
    'Asia/Jayapura',
    'Asia/Singapore',
    'Asia/Kuala_Lumpur',
    'Asia/Bangkok',
    'Asia/Tokyo',
    'Asia/Riyadh',
    'Europe/London',
    'Europe/Berlin',
    'America/New_York',
    'America/Los_Angeles',
    'UTC',
];
if (!in_array($config['timezone'], $commonTimezones, true)) {
    array_unshift($commonTimezones, $config['timezone']);
}

$badgeColor = $status['state'] === 'open'
    ? 'badge-success'
    : ($status['state'] === 'break' ? 'badge-warning' : 'badge-danger');

$annState = $status['announcement_state'] ?? 'empty';
$annStateBadge = '';
if ($annState === 'active') {
    $tiedNote = !empty($config['announcement_holiday_desc']) ? ' (' . lht('tied to holiday') . ')' : '';
    $annStateBadge = '<span class="badge badge-success ml-2">' . lht('Active on OPAC') . $tiedNote . '</span>';
} elseif ($annState === 'scheduled') {
    $annStateBadge = '<span class="badge badge-info ml-2">' . sprintf(lht('Scheduled (starts %s)'), htmlspecialchars($config['announcement_start'])) . '</span>';
} elseif ($annState === 'expired') {
    $annStateBadge = '<span class="badge badge-secondary ml-2">' . sprintf(lht('Expired (ended %s) — Hidden on OPAC'), htmlspecialchars($config['announcement_end'])) . '</span>';
} elseif ($annState === 'holiday_deleted') {
    $annStateBadge = '<span class="badge badge-warning ml-2">' . lht('Linked holiday removed — Hidden on OPAC') . '</span>';
}
?>
<div class="menuBox">
  <div class="menuBoxInner systemIcon">
    <div class="per_title">
      <h2><?= lht('Library Hours & Status Banner') ?></h2>
    </div>
    <div class="infoBox d-flex flex-wrap align-items-center justify-content-between">
      <div>
        <strong><?= lht('Current OPAC Status:') ?></strong>
        <span class="badge <?= $badgeColor ?> ml-1" style="font-size: 0.85rem; padding: 0.35em 0.6em;">
          <?= htmlspecialchars($status['badge']) ?>
        </span>
        <?php if ($status['detail'] !== ''): ?>
          <span class="ml-2 text-muted"><?= htmlspecialchars($status['detail']) ?></span>
        <?php endif; ?>
        <small class="d-block text-muted mt-1">
          <?= htmlspecialchars($status['today_date']) ?> &middot; <?= htmlspecialchars($status['current_time']) ?> (<?= htmlspecialchars($status['timezone']) ?>)
        </small>
      </div>
      <div class="mt-2 mt-md-0">
        <a href="<?= SWB ?>index.php?p=hours" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
          <?= lht('Preview OPAC Hours Page') ?> &nearr;
        </a>
      </div>
    </div>
  </div>
</div>

<div class="container-fluid py-3">
  <form id="lhSettingsForm" action="<?= htmlspecialchars($selfUrl) ?>" method="post">
    <input type="hidden" name="lh_save" value="1">

    <!-- 1. System Settings -->
    <div class="card mb-4">
      <div class="card-header font-weight-bold"><?= lht('System Settings') ?></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-md-6">
            <label for="lhBannerMode" class="font-weight-bold"><?= lht('Banner Visibility') ?></label>
            <select id="lhBannerMode" name="banner_mode" class="form-control">
              <option value="special_only" <?= ($config['banner_mode'] ?? 'special_only') === 'special_only' ? 'selected' : '' ?>>
                <?= lht('Only on holidays, closures, or active announcements') ?>
              </option>
              <option value="always" <?= ($config['banner_mode'] ?? 'special_only') === 'always' ? 'selected' : '' ?>>
                <?= lht('Always show live Open/Closed status') ?>
              </option>
            </select>
          </div>

          <div class="form-group col-md-6">
            <label for="lhTimezone" class="font-weight-bold"><?= lht('Timezone') ?></label>
            <select id="lhTimezone" name="timezone" class="form-control">
              <?php foreach ($commonTimezones as $tz): ?>
                <option value="<?= htmlspecialchars($tz) ?>" <?= $config['timezone'] === $tz ? 'selected' : '' ?>>
                  <?= htmlspecialchars($tz) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="pt-1">
          <div class="custom-control custom-checkbox mb-2">
            <input type="checkbox" class="custom-control-input" id="lhEnabled" name="enabled" value="1" <?= !empty($config['enabled']) ? 'checked' : '' ?>>
            <label class="custom-control-label" for="lhEnabled">
              <?= lht('Enable OPAC top banner') ?>
            </label>
          </div>
          <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="lhSyncHolidays" name="sync_holidays" value="1" <?= !empty($config['sync_holidays']) ? 'checked' : '' ?>>
            <label class="custom-control-label" for="lhSyncHolidays">
              <?= lht('Automatically sync with SLiMS Holiday Settings (System -> Holiday Settings)') ?>
            </label>
          </div>
        </div>
      </div>
    </div>

    <!-- 2. Banner Content & Override -->
    <div class="card mb-4">
      <div class="card-header font-weight-bold d-flex align-items-center justify-content-between">
        <span><?= lht('Banner Content & Override') ?><?= $annStateBadge ?></span>
        <?php if (!empty($config['announcement']) || !empty($config['announcement_start']) || !empty($config['announcement_end'])): ?>
          <button type="button" id="lhClearAnnouncement" class="btn btn-xs btn-outline-secondary" style="font-size: 11px; padding: 2px 8px;">
            <?= lht('Clear Announcement') ?>
          </button>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="lhOverride" class="font-weight-bold"><?= lht('Manual Status Override') ?></label>
            <select id="lhOverride" name="manual_override" class="form-control">
              <option value="auto" <?= ($config['manual_override'] ?? 'auto') === 'auto' ? 'selected' : '' ?>>
                <?= lht('Automatic (follow schedule & holidays)') ?>
              </option>
              <option value="force_closed" <?= ($config['manual_override'] ?? '') === 'force_closed' ? 'selected' : '' ?>>
                <?= lht('Force Closed (emergency / stock opname)') ?>
              </option>
              <option value="force_open" <?= ($config['manual_override'] ?? '') === 'force_open' ? 'selected' : '' ?>>
                <?= lht('Force Open (special event)') ?>
              </option>
            </select>
          </div>

          <div class="form-group col-md-8">
            <label for="lhAnnouncement" class="font-weight-bold"><?= lht('Announcement Message') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="text"
              id="lhAnnouncement"
              name="announcement"
              class="form-control"
              maxlength="240"
              value="<?= htmlspecialchars((string) ($config['announcement'] ?? '')) ?>"
              placeholder="<?= htmlspecialchars(lht('e.g. Library closed Dec 24–Jan 2 for Winter Holiday, or Extended Exam Week Hours')) ?>"
            >
          </div>
        </div>

        <hr class="my-3">

        <!-- Schedule / Tie to Holiday -->
        <input type="hidden" id="lhAnnHolidayDesc" name="announcement_holiday_desc" value="<?= htmlspecialchars((string) ($config['announcement_holiday_desc'] ?? '')) ?>">
        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="lhHolidayPicker" class="font-weight-bold"><?= lht('Tie to SLiMS Holiday') ?> <small class="text-muted">(opt)</small></label>
            <select id="lhHolidayPicker" class="form-control">
              <option value="">-- <?= lht('Pick an upcoming holiday') ?> --</option>
              <?php foreach ($status['upcoming_holidays'] as $hol): ?>
                <?php
                $holStart = $hol['start_date'] ?? $hol['date'];
                $holEnd   = $hol['end_date'] ?? $hol['date'];
                $holRange = ($holStart === $holEnd) ? $holStart : ($holStart . ' – ' . $holEnd);
                ?>
                <option
                  value="<?= htmlspecialchars($holStart) ?>"
                  data-start="<?= htmlspecialchars($holStart) ?>"
                  data-end="<?= htmlspecialchars($holEnd) ?>"
                  data-desc="<?= htmlspecialchars($hol['description']) ?>"
                >
                  <?= htmlspecialchars($holRange . ' — ' . $hol['description']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <small class="form-text text-muted"><?= lht('Auto-fills Start/End date so the banner expires automatically.') ?></small>
          </div>

          <div class="form-group col-md-4">
            <label for="lhAnnStart" class="font-weight-bold"><?= lht('Show From (Start Date)') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="date"
              id="lhAnnStart"
              name="announcement_start"
              class="form-control"
              value="<?= htmlspecialchars((string) ($config['announcement_start'] ?? '')) ?>"
            >
          </div>

          <div class="form-group col-md-4">
            <label for="lhAnnEnd" class="font-weight-bold"><?= lht('Show Until (End Date)') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="date"
              id="lhAnnEnd"
              name="announcement_end"
              class="form-control"
              value="<?= htmlspecialchars((string) ($config['announcement_end'] ?? '')) ?>"
            >
            <small class="form-text text-muted"><?= lht('Banner hides automatically after this date.') ?></small>
          </div>
        </div>

        <hr class="my-3">

        <!-- Attached Link -->
        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="lhLinkPicker" class="font-weight-bold"><?= lht('Quick Pick Link (News / Content)') ?></label>
            <select id="lhLinkPicker" class="form-control">
              <option value="">-- <?= lht('Select a News or Content page') ?> --</option>
              <?php if (!empty($newsItems)): ?>
                <optgroup label="<?= htmlspecialchars(lht('News')) ?>">
                  <?php foreach ($newsItems as $item): ?>
                    <option value="<?= htmlspecialchars('index.php?p=' . $item['content_path']) ?>">
                      <?= htmlspecialchars($item['content_title']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
              <?php if (!empty($contentItems)): ?>
                <optgroup label="<?= htmlspecialchars(lht('Content Pages')) ?>">
                  <?php foreach ($contentItems as $item): ?>
                    <option value="<?= htmlspecialchars('index.php?p=' . $item['content_path']) ?>">
                      <?= htmlspecialchars($item['content_title']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
            </select>
          </div>

          <div class="form-group col-md-3">
            <label for="lhLinkLabel" class="font-weight-bold"><?= lht('Link Text') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="text"
              id="lhLinkLabel"
              name="announcement_link_label"
              class="form-control"
              maxlength="80"
              value="<?= htmlspecialchars((string) ($config['announcement_link_label'] ?? '')) ?>"
              placeholder="<?= htmlspecialchars(lht('e.g. Read more')) ?>"
            >
          </div>

          <div class="form-group col-md-5">
            <label for="lhLinkUrl" class="font-weight-bold"><?= lht('Link URL') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="text"
              id="lhLinkUrl"
              name="announcement_link_url"
              class="form-control"
              maxlength="300"
              value="<?= htmlspecialchars((string) ($config['announcement_link_url'] ?? '')) ?>"
              placeholder="index.php?p=winter-holiday or https://..."
            >
          </div>
        </div>
      </div>
    </div>

    <!-- 3. Weekly Opening Hours -->
    <div class="card mb-4">
      <div class="card-header font-weight-bold"><?= lht('Weekly Opening Hours') ?></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-sm mb-0">
            <thead class="thead-light">
              <tr>
                <th style="width: 18%;"><?= lht('Day') ?></th>
                <th style="width: 10%;" class="text-center"><?= lht('Open') ?></th>
                <th style="width: 18%;"><?= lht('Open Time') ?></th>
                <th style="width: 18%;"><?= lht('Close Time') ?></th>
                <th style="width: 18%;"><?= lht('Break Start') ?> <small class="text-muted">(opt)</small></th>
                <th style="width: 18%;"><?= lht('Break End') ?> <small class="text-muted">(opt)</small></th>
              </tr>
            </thead>
            <tbody>
              <?php for ($d = 1; $d <= 7; $d++): ?>
                <?php $day = $config['days'][$d]; ?>
                <tr>
                  <td class="align-middle font-weight-bold"><?= htmlspecialchars($dayNames[$d]) ?></td>
                  <td class="align-middle text-center">
                    <input type="checkbox" name="days[<?= $d ?>][open]" value="1" <?= !empty($day['open']) ? 'checked' : '' ?>>
                  </td>
                  <td>
                    <input type="time" name="days[<?= $d ?>][start]" class="form-control form-control-sm" value="<?= htmlspecialchars((string) $day['start']) ?>">
                  </td>
                  <td>
                    <input type="time" name="days[<?= $d ?>][end]" class="form-control form-control-sm" value="<?= htmlspecialchars((string) $day['end']) ?>">
                  </td>
                  <td>
                    <input type="time" name="days[<?= $d ?>][break_start]" class="form-control form-control-sm" value="<?= htmlspecialchars((string) $day['break_start']) ?>">
                  </td>
                  <td>
                    <input type="time" name="days[<?= $d ?>][break_end]" class="form-control form-control-sm" value="<?= htmlspecialchars((string) $day['break_end']) ?>">
                  </td>
                </tr>
              <?php endfor; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php if ($can_write): ?>
        <div class="card-footer d-flex justify-content-end">
          <button type="submit" id="lhSaveBtn" class="btn btn-primary">
            <?= lht('Save Library Hours') ?>
          </button>
        </div>
      <?php endif; ?>
    </div>

    <!-- 4. Google Calendar / iCal Holiday Sync -->
    <div class="card mb-4">
      <div class="card-header font-weight-bold d-flex align-items-center justify-content-between">
        <span><?= lht('Google Calendar / iCal (.ics) Holiday Sync') ?></span>
        <?php if (!empty($config['ical_last_sync'])): ?>
          <small class="text-muted font-weight-normal">
            <?= lht('Last synced:') ?> <?= htmlspecialchars(date('Y-m-d H:i', (int) $config['ical_last_sync'])) ?>
            <?= !empty($config['ical_last_summary']) ? ' — ' . htmlspecialchars((string) $config['ical_last_summary']) : '' ?>
          </small>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <p class="text-muted small mb-3">
          <?= lht('Automatically imports public holidays or campus calendar events into SLiMS\'s native Holiday Settings table (from the current year onward). Existing dates are skipped so manual entries are never overwritten.') ?>
        </p>

        <div class="form-group">
          <div class="d-flex align-items-center justify-content-between mb-1">
            <label for="lhIcalUrls" class="font-weight-bold mb-0"><?= lht('iCal (.ics) Feed URL(s)') ?> <small class="text-muted">(<?= lht('one per line') ?>)</small></label>
            <button type="button" id="lhPresetIdHol" class="btn btn-xs btn-outline-secondary" style="font-size: 11px; padding: 2px 8px;">
              + <?= lht('Add Indonesian Public Holidays') ?>
            </button>
          </div>
          <textarea
            id="lhIcalUrls"
            name="ical_urls"
            rows="2"
            class="form-control form-control-sm"
            placeholder="https://calendar.google.com/calendar/ical/.../public/basic.ics"
          ><?= htmlspecialchars((string) ($config['ical_urls'] ?? '')) ?></textarea>
        </div>

        <div class="form-row align-items-center">
          <div class="form-group col-md-4 mb-2">
            <label for="lhIcalAutoDays" class="font-weight-bold"><?= lht('Auto-Sync Frequency') ?></label>
            <select id="lhIcalAutoDays" name="ical_auto_days" class="form-control form-control-sm">
              <option value="30" <?= (int) ($config['ical_auto_days'] ?? 30) === 30 ? 'selected' : '' ?>><?= lht('Monthly (every 30 days)') ?></option>
              <option value="7" <?= (int) ($config['ical_auto_days'] ?? 30) === 7 ? 'selected' : '' ?>><?= lht('Weekly (every 7 days)') ?></option>
              <option value="0" <?= (int) ($config['ical_auto_days'] ?? 30) === 0 ? 'selected' : '' ?>><?= lht('Manual only') ?></option>
            </select>
          </div>

          <div class="form-group col-md-8 mb-2 pt-md-4">
            <div class="custom-control custom-checkbox">
              <input type="checkbox" class="custom-control-input" id="lhIcalPublicOnly" name="ical_public_only" value="1" <?= !empty($config['ical_public_only']) ? 'checked' : '' ?>>
              <label class="custom-control-label" for="lhIcalPublicOnly">
                <?= lht('Public holidays only (skip Google "Observance" days like Kartini Day / Mother\'s Day)') ?>
              </label>
            </div>
          </div>
        </div>

        <?php if ($can_write): ?>
          <hr class="my-3">
          <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
              <button type="button" id="lhSyncNowBtn" class="btn btn-sm btn-success">
                <?= lht('Sync Holidays Now') ?>
              </button>
            </div>

            <div class="d-flex align-items-center mt-2 mt-md-0">
              <input type="file" id="lhIcsFile" accept=".ics,text/calendar" class="form-control-file form-control-sm mr-2" style="width: auto;">
              <button type="button" id="lhUploadIcsBtn" class="btn btn-sm btn-outline-secondary">
                <?= lht('Import .ics File') ?>
              </button>
            </div>
          </div>
          <small class="form-text text-muted mt-1">
            <?= lht('Use "Import .ics File" if your SLiMS server is on an offline intranet without access to calendar.google.com.') ?>
          </small>
        <?php endif; ?>
      </div>
    </div>
  </form>
</div>

<script>
(function () {
  var holidayPicker  = document.getElementById('lhHolidayPicker');
  var annHolidayDesc = document.getElementById('lhAnnHolidayDesc');
  var annInput       = document.getElementById('lhAnnouncement');
  var startInput     = document.getElementById('lhAnnStart');
  var endInput       = document.getElementById('lhAnnEnd');
  var linkPicker     = document.getElementById('lhLinkPicker');
  var urlInput       = document.getElementById('lhLinkUrl');
  var labelInput     = document.getElementById('lhLinkLabel');
  var clearBtn       = document.getElementById('lhClearAnnouncement');

  if (holidayPicker) {
    holidayPicker.addEventListener('change', function () {
      var opt = holidayPicker.options[holidayPicker.selectedIndex];
      if (!opt || !opt.value) {
        if (annHolidayDesc) annHolidayDesc.value = '';
        return;
      }
      if (startInput) startInput.value = opt.getAttribute('data-start') || opt.value;
      if (endInput) endInput.value = opt.getAttribute('data-end') || opt.value;
      var desc = opt.getAttribute('data-desc') || '';
      if (annHolidayDesc) annHolidayDesc.value = desc;
      if (annInput && !annInput.value.trim() && desc) {
        annInput.value = desc;
      }
    });
  }

  // Unlink holiday if admin manually edits dates to a custom non-holiday schedule
  [startInput, endInput].forEach(function (el) {
    if (el) {
      el.addEventListener('input', function () {
        if (annHolidayDesc) annHolidayDesc.value = '';
        if (holidayPicker) holidayPicker.value = '';
      });
    }
  });

  if (linkPicker && urlInput) {
    linkPicker.addEventListener('change', function () {
      if (!linkPicker.value) return;
      urlInput.value = linkPicker.value;
      if (labelInput && !labelInput.value.trim()) {
        labelInput.value = '<?= addslashes(lht('Read more')) ?>';
      }
    });
  }

  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      if (annInput) annInput.value = '';
      if (startInput) startInput.value = '';
      if (endInput) endInput.value = '';
      if (annHolidayDesc) annHolidayDesc.value = '';
      if (labelInput) labelInput.value = '';
      if (urlInput) urlInput.value = '';
      if (holidayPicker) holidayPicker.value = '';
      if (linkPicker) linkPicker.value = '';
    });
  }

  var form = document.getElementById('lhSettingsForm');
  if (!form) return;

  var presetBtn = document.getElementById('lhPresetIdHol');
  var icalUrls  = document.getElementById('lhIcalUrls');
  if (presetBtn && icalUrls) {
    var presetUrl = <?= json_encode(LH_PRESET_ID_HOLIDAYS_ICS) ?>;
    presetBtn.addEventListener('click', function () {
      var cur = icalUrls.value.trim();
      if (cur.indexOf(presetUrl) !== -1) return;
      icalUrls.value = cur ? (cur + '\n' + presetUrl) : presetUrl;
    });
  }

  var syncBtn = document.getElementById('lhSyncNowBtn');
  if (syncBtn) {
    syncBtn.addEventListener('click', function () {
      syncBtn.disabled = true;
      var fd = new FormData();
      fd.append('lh_ical_sync', '1');
      fd.append('ical_urls', icalUrls ? icalUrls.value : '');
      fd.append('ical_auto_days', (document.getElementById('lhIcalAutoDays') || {}).value || '30');
      var pubCb = document.getElementById('lhIcalPublicOnly');
      if (pubCb && pubCb.checked) fd.append('ical_public_only', '1');

      fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (window.toastr) {
            if (res.ok) toastr.success(res.message, 'Holiday Sync');
            else toastr.error(res.message, 'Holiday Sync');
          } else {
            alert(res.message);
          }
          if (res.ok && window.jQuery) {
            jQuery('#mainContent').simbioAJAX(form.action);
          }
        })
        .catch(function () {
          if (window.toastr) toastr.error('Sync request failed', 'Holiday Sync');
        })
        .finally(function () { syncBtn.disabled = false; });
    });
  }

  var uploadBtn = document.getElementById('lhUploadIcsBtn');
  var fileInput = document.getElementById('lhIcsFile');
  if (uploadBtn && fileInput) {
    uploadBtn.addEventListener('click', function () {
      if (!fileInput.files || !fileInput.files[0]) {
        if (window.toastr) toastr.warning('Please select an .ics file first.', 'Holiday Import');
        return;
      }
      uploadBtn.disabled = true;
      var fd = new FormData();
      fd.append('lh_ical_upload', '1');
      fd.append('ics_file', fileInput.files[0]);
      var pubCb = document.getElementById('lhIcalPublicOnly');
      if (pubCb && pubCb.checked) fd.append('ical_public_only', '1');

      fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (window.toastr) {
            if (res.ok) toastr.success(res.message, 'Holiday Import');
            else toastr.error(res.message, 'Holiday Import');
          } else {
            alert(res.message);
          }
          if (res.ok && window.jQuery) {
            jQuery('#mainContent').simbioAJAX(form.action);
          }
        })
        .catch(function () {
          if (window.toastr) toastr.error('Import request failed', 'Holiday Import');
        })
        .finally(function () { uploadBtn.disabled = false; });
    });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var btn = document.getElementById('lhSaveBtn');
    if (btn) btn.disabled = true;

    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (window.toastr) {
          if (res.ok) toastr.success(res.message, 'Library Hours');
          else toastr.error(res.message, 'Library Hours');
        } else {
          alert(res.message);
        }
        if (res.ok && window.jQuery) {
          jQuery('#mainContent').simbioAJAX(form.action);
        }
      })
      .catch(function () {
        if (window.toastr) toastr.error('Request failed', 'Library Hours');
      })
      .finally(function () {
        if (btn) btn.disabled = false;
      });
  });
})();
</script>
