<?php
/**
 * Library Hours & Status Banner — Public JSON API
 * Accessed via: index.php?p=hours_api
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

global $dbs;
require_once __DIR__ . '/schedule.php';

$config = lh_get_config($dbs);
$status = lh_compute_status($dbs, $config);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
echo json_encode([
    'enabled' => !empty($config['enabled']),
    'status'  => $status,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
exit;
