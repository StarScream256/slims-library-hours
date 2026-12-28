<?php
/**
 * Library Hours & Status Banner — Admin Configuration Page
 * Registered under: Admin -> System -> Library Hours
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

require SB . 'admin/default/session.inc.php';
require SB . 'admin/default/session_check.inc.php';
require_once __DIR__ . '/schedule.php';

$can_read  = utility::havePrivilege('system', 'r');
$can_write = utility::havePrivilege('system', 'w');

if (!$can_read) {
    die('<div class="errorBox">' . __('You don\'t have enough privileges to view this section') . '</div>');
}

$selfUrl = $_SERVER['PHP_SELF'] . '?' . http_build_query([
    'mod' => $_GET['mod'] ?? 'system',
    'id'  => $_GET['id'] ?? '',
]);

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

    $newConfig = [
        'enabled'                 => !empty($_POST['enabled']),
        'timezone'                => $tz,
        'banner_mode'             => $bannerMode,
        'sync_holidays'           => !empty($_POST['sync_holidays']),
        'manual_override'         => $override,
        'announcement'            => trim(strip_tags((string) ($_POST['announcement'] ?? ''))),
        'announcement_start'      => $sanitizeDate($_POST['announcement_start'] ?? ''),
        'announcement_end'        => $sanitizeDate($_POST['announcement_end'] ?? ''),
        'announcement_link_label' => trim(strip_tags((string) ($_POST['announcement_link_label'] ?? ''))),
        'announcement_link_url'   => lh_sanitize_url((string) ($_POST['announcement_link_url'] ?? '')),
        'days'                    => $days,
    ];

    $ok = lh_save_config($dbs, $newConfig);
    echo json_encode([
        'ok'      => $ok,
        'message' => $ok ? __('Library hours saved successfully.') : __('Failed to save library hours.'),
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
    $annStateBadge = '<span class="badge badge-success ml-2">' . __('Active on OPAC') . '</span>';
} elseif ($annState === 'scheduled') {
    $annStateBadge = '<span class="badge badge-info ml-2">' . sprintf(__('Scheduled (starts %s)'), htmlspecialchars($config['announcement_start'])) . '</span>';
} elseif ($annState === 'expired') {
    $annStateBadge = '<span class="badge badge-secondary ml-2">' . sprintf(__('Expired (ended %s) — Hidden on OPAC'), htmlspecialchars($config['announcement_end'])) . '</span>';
}
?>
<div class="menuBox">
  <div class="menuBoxInner systemIcon">
    <div class="per_title">
      <h2><?= __('Library Hours & Status Banner') ?></h2>
    </div>
    <div class="infoBox d-flex flex-wrap align-items-center justify-content-between">
      <div>
        <strong><?= __('Current OPAC Status:') ?></strong>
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
          <?= __('Preview OPAC Hours Page') ?> &nearr;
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
      <div class="card-header font-weight-bold"><?= __('System Settings') ?></div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-md-6">
            <label for="lhBannerMode" class="font-weight-bold"><?= __('Banner Visibility') ?></label>
            <select id="lhBannerMode" name="banner_mode" class="form-control">
              <option value="special_only" <?= ($config['banner_mode'] ?? 'special_only') === 'special_only' ? 'selected' : '' ?>>
                <?= __('Only on holidays, closures, or active announcements') ?>
              </option>
              <option value="always" <?= ($config['banner_mode'] ?? 'special_only') === 'always' ? 'selected' : '' ?>>
                <?= __('Always show live Open/Closed status') ?>
              </option>
            </select>
          </div>

          <div class="form-group col-md-6">
            <label for="lhTimezone" class="font-weight-bold"><?= __('Timezone') ?></label>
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
              <?= __('Enable OPAC top banner') ?>
            </label>
          </div>
          <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="lhSyncHolidays" name="sync_holidays" value="1" <?= !empty($config['sync_holidays']) ? 'checked' : '' ?>>
            <label class="custom-control-label" for="lhSyncHolidays">
              <?= __('Automatically sync with SLiMS Holiday Settings (System -> Holiday Settings)') ?>
            </label>
          </div>
        </div>
      </div>
    </div>

    <!-- 2. Banner Content & Override -->
    <div class="card mb-4">
      <div class="card-header font-weight-bold d-flex align-items-center justify-content-between">
        <span><?= __('Banner Content & Override') ?><?= $annStateBadge ?></span>
        <?php if (!empty($config['announcement']) || !empty($config['announcement_start']) || !empty($config['announcement_end'])): ?>
          <button type="button" id="lhClearAnnouncement" class="btn btn-xs btn-outline-secondary" style="font-size: 11px; padding: 2px 8px;">
            <?= __('Clear Announcement') ?>
          </button>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="lhOverride" class="font-weight-bold"><?= __('Manual Status Override') ?></label>
            <select id="lhOverride" name="manual_override" class="form-control">
              <option value="auto" <?= ($config['manual_override'] ?? 'auto') === 'auto' ? 'selected' : '' ?>>
                <?= __('Automatic (follow schedule & holidays)') ?>
              </option>
              <option value="force_closed" <?= ($config['manual_override'] ?? '') === 'force_closed' ? 'selected' : '' ?>>
                <?= __('Force Closed (emergency / stock opname)') ?>
              </option>
              <option value="force_open" <?= ($config['manual_override'] ?? '') === 'force_open' ? 'selected' : '' ?>>
                <?= __('Force Open (special event)') ?>
              </option>
            </select>
          </div>

          <div class="form-group col-md-8">
            <label for="lhAnnouncement" class="font-weight-bold"><?= __('Announcement Message') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="text"
              id="lhAnnouncement"
              name="announcement"
              class="form-control"
              maxlength="240"
              value="<?= htmlspecialchars((string) ($config['announcement'] ?? '')) ?>"
              placeholder="<?= htmlspecialchars(__('e.g. Library closed Dec 24–Jan 2 for Winter Holiday, or Extended Exam Week Hours')) ?>"
            >
          </div>
        </div>

        <hr class="my-3">

        <!-- Schedule / Tie to Holiday -->
        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="lhHolidayPicker" class="font-weight-bold"><?= __('Tie to SLiMS Holiday') ?> <small class="text-muted">(opt)</small></label>
            <select id="lhHolidayPicker" class="form-control">
              <option value="">-- <?= __('Pick an upcoming holiday') ?> --</option>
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
            <small class="form-text text-muted"><?= __('Auto-fills Start/End date so the banner expires automatically.') ?></small>
          </div>

          <div class="form-group col-md-4">
            <label for="lhAnnStart" class="font-weight-bold"><?= __('Show From (Start Date)') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="date"
              id="lhAnnStart"
              name="announcement_start"
              class="form-control"
              value="<?= htmlspecialchars((string) ($config['announcement_start'] ?? '')) ?>"
            >
          </div>

          <div class="form-group col-md-4">
            <label for="lhAnnEnd" class="font-weight-bold"><?= __('Show Until (End Date)') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="date"
              id="lhAnnEnd"
              name="announcement_end"
              class="form-control"
              value="<?= htmlspecialchars((string) ($config['announcement_end'] ?? '')) ?>"
            >
            <small class="form-text text-muted"><?= __('Banner hides automatically after this date.') ?></small>
          </div>
        </div>

        <hr class="my-3">

        <!-- Attached Link -->
        <div class="form-row">
          <div class="form-group col-md-4">
            <label for="lhLinkPicker" class="font-weight-bold"><?= __('Quick Pick Link (News / Content)') ?></label>
            <select id="lhLinkPicker" class="form-control">
              <option value="">-- <?= __('Select a News or Content page') ?> --</option>
              <?php if (!empty($newsItems)): ?>
                <optgroup label="<?= htmlspecialchars(__('News')) ?>">
                  <?php foreach ($newsItems as $item): ?>
                    <option value="<?= htmlspecialchars('index.php?p=' . $item['content_path']) ?>">
                      <?= htmlspecialchars($item['content_title']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
              <?php if (!empty($contentItems)): ?>
                <optgroup label="<?= htmlspecialchars(__('Content Pages')) ?>">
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
            <label for="lhLinkLabel" class="font-weight-bold"><?= __('Link Text') ?> <small class="text-muted">(opt)</small></label>
            <input
              type="text"
              id="lhLinkLabel"
              name="announcement_link_label"
              class="form-control"
              maxlength="80"
              value="<?= htmlspecialchars((string) ($config['announcement_link_label'] ?? '')) ?>"
              placeholder="<?= htmlspecialchars(__('e.g. Read more')) ?>"
            >
          </div>

          <div class="form-group col-md-5">
            <label for="lhLinkUrl" class="font-weight-bold"><?= __('Link URL') ?> <small class="text-muted">(opt)</small></label>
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
      <div class="card-header font-weight-bold"><?= __('Weekly Opening Hours') ?></div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered table-sm mb-0">
            <thead class="thead-light">
              <tr>
                <th style="width: 18%;"><?= __('Day') ?></th>
                <th style="width: 10%;" class="text-center"><?= __('Open') ?></th>
                <th style="width: 18%;"><?= __('Open Time') ?></th>
                <th style="width: 18%;"><?= __('Close Time') ?></th>
                <th style="width: 18%;"><?= __('Break Start') ?> <small class="text-muted">(opt)</small></th>
                <th style="width: 18%;"><?= __('Break End') ?> <small class="text-muted">(opt)</small></th>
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
            <?= __('Save Library Hours') ?>
          </button>
        </div>
      <?php endif; ?>
    </div>
  </form>
</div>

<script>
(function () {
  var holidayPicker = document.getElementById('lhHolidayPicker');
  var annInput      = document.getElementById('lhAnnouncement');
  var startInput    = document.getElementById('lhAnnStart');
  var endInput      = document.getElementById('lhAnnEnd');
  var linkPicker    = document.getElementById('lhLinkPicker');
  var urlInput      = document.getElementById('lhLinkUrl');
  var labelInput    = document.getElementById('lhLinkLabel');
  var clearBtn      = document.getElementById('lhClearAnnouncement');

  if (holidayPicker) {
    holidayPicker.addEventListener('change', function () {
      var opt = holidayPicker.options[holidayPicker.selectedIndex];
      if (!opt || !opt.value) return;
      if (startInput) startInput.value = opt.getAttribute('data-start') || opt.value;
      if (endInput) endInput.value = opt.getAttribute('data-end') || opt.value;
      var desc = opt.getAttribute('data-desc') || '';
      if (annInput && !annInput.value.trim() && desc) {
        annInput.value = desc;
      }
    });
  }

  if (linkPicker && urlInput) {
    linkPicker.addEventListener('change', function () {
      if (!linkPicker.value) return;
      urlInput.value = linkPicker.value;
      if (labelInput && !labelInput.value.trim()) {
        labelInput.value = '<?= addslashes(__('Read more')) ?>';
      }
    });
  }

  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      if (annInput) annInput.value = '';
      if (startInput) startInput.value = '';
      if (endInput) endInput.value = '';
      if (labelInput) labelInput.value = '';
      if (urlInput) urlInput.value = '';
      if (holidayPicker) holidayPicker.value = '';
      if (linkPicker) linkPicker.value = '';
    });
  }

  var form = document.getElementById('lhSettingsForm');
  if (!form) return;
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
