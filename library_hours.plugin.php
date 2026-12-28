<?php
/**
 * Plugin Name: Library Hours & Status Banner
 * Plugin URI: https://github.com/slims/slims9_bulian
 * Description: Live library opening hours, dismissible OPAC Open/Closed & announcement banner, and dedicated weekly hours page synced with SLiMS Holiday Settings.
 * Version: 1.0.0
 * Author: Raindrop
 */

use SLiMS\Plugins;

$plugins = Plugins::getInstance();

// Admin submenu: System -> Library Hours
$plugins->registerMenu('system', __('Library Hours'), __DIR__ . '/admin.php');

// OPAC dedicated live hours page: index.php?p=hours
$plugins->registerMenu('opac', 'hours', __DIR__ . '/opac_hours.php');

// OPAC JSON endpoint: index.php?p=hours_api
$plugins->registerMenu('opac', 'hours_api', __DIR__ . '/api.php');

// Inject dismissible top status / announcement banner on all OPAC pages
// Note: CONTENT_BEFORE_LOAD runs for every route (including ?p=...), whereas CONTENT_AFTER_LOAD is skipped after handle('p') exits
$plugins->register(Plugins::CONTENT_BEFORE_LOAD, function ($opac) {
    global $dbs;

    static $injected = false;
    if ($injected) {
        return;
    }
    $injected = true;

    // Skip non-HTML or kiosk/download endpoints
    $page = $_GET['p'] ?? '';
    if (in_array($page, ['hours_api', 'visitor', 'download_current_loan', 'download_member_loan_report', 'download_loan_history'], true)) {
        return;
    }

    require_once __DIR__ . '/schedule.php';
    $config = lh_get_config($dbs);
    if (empty($config['enabled'])) {
        return;
    }

    $status = lh_compute_status($dbs, $config);

    // If banner_mode is 'special_only', only show on holidays, overrides, or announcements
    if (($config['banner_mode'] ?? 'special_only') === 'special_only' && empty($status['is_special'])) {
        return;
    }

    ob_start();
    include __DIR__ . '/banner.php';
    $bannerSnippet = ob_get_clean();

    $opac->js = ($opac->js ?? '') . "\n" . $bannerSnippet;
});
