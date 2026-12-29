<?php
/**
 * Library Hours & Status Banner — Dedicated OPAC Live Hours Page
 * Accessed via: index.php?p=hours
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

require_once __DIR__ . '/lang.php';

global $dbs, $sysconf, $opac;

require_once __DIR__ . '/schedule.php';
$config = lh_get_config($dbs);
$status = lh_compute_status($dbs, $config);

$page_title = lht('Library Hours') . ' | ' . ($sysconf['library_name'] ?? 'SLiMS');
if (isset($opac) && is_object($opac)) {
    $opac->page_title = $page_title;
}

$stateClass = $status['state'] === 'open'
    ? 'lh-badge-open'
    : ($status['state'] === 'break' ? 'lh-badge-break' : 'lh-badge-closed');
?>
<style>
.lh-page {
  font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  color: #171717;
}
.lh-hero {
  border: 1px solid #e5e5e5;
  border-top: 4px solid #b91c1c;
  background: #fafafa;
  padding: 24px 28px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 28px;
}
.lh-eyebrow {
  display: block;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.1em;
  color: #b91c1c;
  margin-bottom: 4px;
}
.lh-title {
  font-size: 26px;
  font-weight: 700;
  margin: 0;
  color: #171717;
}
.lh-sub {
  font-size: 13px;
  color: #525252;
  margin: 6px 0 0;
}
.lh-status-box {
  background: #fff;
  border: 1px solid #e5e5e5;
  padding: 14px 18px;
  min-width: 240px;
}
.lh-badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  padding: 3px 10px;
}
.lh-badge-open   { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
.lh-badge-break  { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
.lh-badge-closed { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
.lh-status-detail {
  font-size: 13px;
  color: #404040;
  margin: 8px 0 0;
}
.lh-notice {
  border-left: 4px solid #b91c1c;
  background: #fef2f2;
  color: #7f1d1d;
  padding: 12px 16px;
  font-size: 14px;
  font-weight: 500;
  margin-bottom: 24px;
}
.lh-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 24px;
}
@media (min-width: 768px) {
  .lh-grid { grid-template-columns: 2fr 1fr; }
}
.lh-card {
  border: 1px solid #e5e5e5;
  background: #fff;
}
.lh-card-head {
  padding: 14px 18px;
  border-bottom: 1px solid #e5e5e5;
  background: #fafafa;
  font-size: 12px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #171717;
}
.lh-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}
.lh-table th, .lh-table td {
  padding: 12px 18px;
  border-bottom: 1px solid #f0f0f0;
  text-align: start;
}
.lh-table tr:last-child td { border-bottom: 0; }
.lh-row-today {
  background: #fef2f2;
}
.lh-row-today td:first-child {
  border-left: 3px solid #b91c1c;
}
.lh-today-tag {
  display: inline-block;
  margin-left: 8px;
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  padding: 2px 6px;
  background: #b91c1c;
  color: #fff;
}
.lh-closed-text { color: #b91c1c; font-weight: 500; }
.lh-open-text   { color: #171717; font-weight: 500; }
.lh-holiday-list {
  list-style: none;
  margin: 0;
  padding: 0;
}
.lh-holiday-list li {
  padding: 12px 18px;
  border-bottom: 1px solid #f0f0f0;
  font-size: 13px;
}
.lh-holiday-list li:last-child { border-bottom: 0; }
.lh-holiday-date {
  display: block;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #b91c1c;
}
.lh-holiday-empty {
  padding: 18px;
  font-size: 13px;
  color: #737373;
}
</style>

<div class="lh-page">
  <div class="lh-hero">
    <div>
      <span class="lh-eyebrow"><?= htmlspecialchars($sysconf['library_name'] ?? 'Library') ?></span>
      <h1 class="lh-title"><?= lht('Library Hours') ?></h1>
      <p class="lh-sub">
        <?= htmlspecialchars($status['today_date']) ?> &middot;
        <?= htmlspecialchars($status['current_time']) ?> (<?= htmlspecialchars($status['timezone']) ?>)
      </p>
    </div>

    <div class="lh-status-box">
      <span class="lh-badge <?= $stateClass ?>"><?= htmlspecialchars($status['badge']) ?></span>
      <?php if ($status['detail'] !== ''): ?>
        <p class="lh-status-detail"><?= htmlspecialchars($status['detail']) ?></p>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($status['announcement'])): ?>
    <div class="lh-notice">
      <?= htmlspecialchars($status['announcement']) ?>
      <?php if (!empty($status['announcement_link_url'])): ?>
        <?php
        $lhNoticeUrl   = $status['announcement_link_url'];
        $lhNoticeLabel = $status['announcement_link_label'] !== '' ? $status['announcement_link_label'] : lht('Read more');
        $lhNoticeExt   = (bool) preg_match('#^https?://#i', $lhNoticeUrl);
        ?>
        <a
          href="<?= htmlspecialchars($lhNoticeUrl) ?>"
          <?= $lhNoticeExt ? 'target="_blank" rel="noopener noreferrer"' : '' ?>
          style="margin-left:8px; color:#7f1d1d; font-weight:700; text-decoration:underline;"
        >
          <?= htmlspecialchars($lhNoticeLabel) ?><?= $lhNoticeExt ? ' &nearr;' : ' &rarr;' ?>
        </a>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="lh-grid">
    <!-- This Week's Schedule -->
    <div class="lh-card">
      <div class="lh-card-head"><?= lht('This Week\'s Hours') ?></div>
      <table class="lh-table">
        <tbody>
          <?php foreach ($status['week'] as $row): ?>
            <tr class="<?= $row['is_today'] ? 'lh-row-today' : '' ?>">
              <td>
                <strong><?= htmlspecialchars($row['day_name']) ?></strong>
                <span style="color:#737373; font-size:12px; margin-left:6px;"><?= htmlspecialchars($row['date_label']) ?></span>
                <?php if ($row['is_today']): ?>
                  <span class="lh-today-tag"><?= lht('Today') ?></span>
                <?php endif; ?>
              </td>
              <td class="<?= $row['is_open'] ? 'lh-open-text' : 'lh-closed-text' ?>" style="text-align: end;">
                <?= htmlspecialchars($row['hours_label']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Upcoming Holidays -->
    <div class="lh-card">
      <div class="lh-card-head"><?= lht('Upcoming Holidays') ?></div>
      <?php if (!empty($status['upcoming_holidays'])): ?>
        <ul class="lh-holiday-list">
          <?php foreach ($status['upcoming_holidays'] as $hol): ?>
            <?php
            $hStart = $hol['start_date'] ?? $hol['date'];
            $hEnd   = $hol['end_date'] ?? $hol['date'];
            $hLabel = ($hStart === $hEnd)
                ? date('D, M j, Y', strtotime($hStart))
                : date('M j, Y', strtotime($hStart)) . ' – ' . date('M j, Y', strtotime($hEnd));
            ?>
            <li>
              <span class="lh-holiday-date"><?= htmlspecialchars($hLabel) ?></span>
              <span><?= htmlspecialchars($hol['description']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="lh-holiday-empty"><?= lht('No upcoming holidays scheduled.') ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
