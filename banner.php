<?php
/**
 * Library Hours & Status Banner — Dismissible OPAC Announcement Banner
 * Injected via Plugins::CONTENT_AFTER_LOAD into $opac->js (theme-agnostic).
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

require_once __DIR__ . '/lang.php';

$lhBadge        = trim((string) ($status['badge'] ?? ''));
$lhDetail       = trim((string) ($status['detail'] ?? ''));
$lhAnnouncement = trim((string) ($status['announcement'] ?? ''));
$lhLinkUrl      = trim((string) ($status['announcement_link_url'] ?? ''));
$lhLinkLabel    = trim((string) ($status['announcement_link_label'] ?? '')) ?: lht('Read more');

// Build concise announcement text
$lhParts = [];
if ($lhBadge !== '') {
    $lhParts[] = $lhBadge;
}
if ($lhDetail !== '' && $lhDetail !== $lhAnnouncement) {
    $lhParts[] = $lhDetail;
}
if ($lhAnnouncement !== '') {
    $lhParts[] = $lhAnnouncement;
}
$lhMessageText = rtrim(implode(' — ', $lhParts), '.');
$lhDismissKey  = 'slims_lh_dismiss_' . substr(md5($lhMessageText . '|' . $lhLinkUrl . '|' . $lhLinkLabel), 0, 12);

$lhPayload = [
    'message'    => $lhMessageText,
    'linkUrl'    => $lhLinkUrl,
    'linkLabel'  => $lhLinkLabel,
    'hoursUrl'   => 'index.php?p=hours',
    'hoursLabel' => lht('Library Hours'),
    'checkLabel' => lht('Check'),
    'andLabel'   => lht('and'),
    'aboutLabel' => lht('about this announcement.'),
    'closeLabel' => lht('Dismiss'),
    'dismissKey' => $lhDismissKey,
];
?>
<style>
#slims-lh-banner {
  position: relative;
  z-index: 60;
  background: #e3c978;
  color: #171717;
  font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 13px;
  line-height: 1.5;
  border-bottom: 1px solid rgba(23, 23, 23, 0.14);
}
#slims-lh-banner .lh-inner {
  max-width: 72rem;
  margin: 0 auto;
  padding: 9px 16px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
#slims-lh-banner .lh-left {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
#slims-lh-banner .lh-bell {
  width: 16px;
  height: 16px;
  flex-shrink: 0;
  color: #171717;
}
#slims-lh-banner .lh-msg {
  color: #171717;
  font-weight: 500;
}
#slims-lh-banner .lh-link {
  color: #171717;
  font-weight: 700;
  text-decoration: underline;
  text-underline-offset: 2px;
}
#slims-lh-banner .lh-link:hover {
  opacity: 0.72;
}
#slims-lh-banner .lh-close {
  appearance: none;
  background: transparent;
  border: 0;
  color: rgba(23, 23, 23, 0.7);
  font-size: 18px;
  line-height: 1;
  padding: 2px 4px;
  cursor: pointer;
  flex-shrink: 0;
}
#slims-lh-banner .lh-close:hover {
  color: #171717;
}
@media print {
  #slims-lh-banner { display: none !important; }
}
</style>
<script>
(function () {
  var data = <?= json_encode($lhPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  if (!data.message) return;

  try {
    if (sessionStorage.getItem(data.dismissKey) === '1') return;
  } catch (e) {}

  function esc(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function mount() {
    if (document.getElementById('slims-lh-banner') || !document.body) return;

    var bellSvg =
      '<svg class="lh-bell" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
        '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>' +
        '<path d="M13.73 21a2 2 0 0 1-3.46 0"></path>' +
      '</svg>';

    var hoursAnchor = '<a class="lh-link" href="' + esc(data.hoursUrl) + '">' + esc(data.hoursLabel) + '</a>';
    var tailSentence = '';

    if (data.linkUrl) {
      var isExt = /^https?:\/\//i.test(data.linkUrl);
      var moreAnchor =
        '<a class="lh-link" href="' + esc(data.linkUrl) + '"' +
        (isExt ? ' target="_blank" rel="noopener noreferrer"' : '') +
        '>' + esc(data.linkLabel) + '</a>';
      tailSentence = ' ' + esc(data.checkLabel) + ' ' + hoursAnchor + ' ' + esc(data.andLabel) + ' ' + moreAnchor + ' ' + esc(data.aboutLabel);
    } else {
      tailSentence = ' ' + esc(data.checkLabel) + ' ' + hoursAnchor + '.';
    }

    var bar = document.createElement('div');
    bar.id = 'slims-lh-banner';
    bar.setAttribute('role', 'region');
    bar.setAttribute('aria-label', data.hoursLabel);

    bar.innerHTML =
      '<div class="lh-inner">' +
        '<div class="lh-left">' +
          bellSvg +
          '<span class="lh-msg">' + esc(data.message) + '.' + tailSentence + '</span>' +
        '</div>' +
        '<button type="button" class="lh-close" aria-label="' + esc(data.closeLabel) + '" title="' + esc(data.closeLabel) + '">&times;</button>' +
      '</div>';

    bar.querySelector('.lh-close').addEventListener('click', function () {
      bar.remove();
      try { sessionStorage.setItem(data.dismissKey, '1'); } catch (e) {}
    });

    document.body.insertBefore(bar, document.body.firstChild);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
  } else {
    mount();
  }
})();
</script>
