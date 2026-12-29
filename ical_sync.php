<?php
/**
 * Library Hours & Status Banner — Google Calendar / iCal (.ics) Holiday Sync
 * Pure PHP RFC 5545 parser (zero external dependencies) that imports holiday
 * dates directly into SLiMS's native `holiday` table.
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

require_once __DIR__ . '/lang.php';

const LH_PRESET_ID_HOLIDAYS_ICS = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';

/**
 * Unescape iCalendar text values.
 */
function lh_ics_unescape(string $text): string
{
    $text = str_replace(['\\n', '\\N'], ' ', $text);
    $text = str_replace(['\\,', '\\;', '\\\\'], [',', ';', '\\'], $text);
    return trim(preg_replace('/\s+/', ' ', $text));
}

/**
 * Parse an .ics string into a list of ['date' => 'YYYY-MM-DD', 'summary' => '...'].
 */
function lh_parse_ics(string $icsContent, bool $publicOnly = true, string $minDateYmd = ''): array
{
    // Normalize line endings and unfold RFC 5545 continuation lines (CRLF + space/tab)
    $raw = str_replace(["\r\n", "\r"], "\n", $icsContent);
    $unfolded = preg_replace("/\n[ \t]/", '', $raw);
    $lines = explode("\n", (string) $unfolded);

    $events = [];
    $inEvent = false;
    $current = [];

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === 'BEGIN:VEVENT') {
            $inEvent = true;
            $current = [];
            continue;
        }
        if ($trimmed === 'END:VEVENT') {
            $inEvent = false;
            $summary = $current['SUMMARY'] ?? '';
            $desc    = $current['DESCRIPTION'] ?? '';
            $dtStart = $current['DTSTART'] ?? '';
            $dtEnd   = $current['DTEND'] ?? '';

            if ($summary === '' || $dtStart === '') {
                continue;
            }

            // Skip Google Calendar non-holiday observances (e.g. Kartini Day, Valentine's Day)
            if ($publicOnly && stripos($desc, 'observance') !== false) {
                continue;
            }

            if (!preg_match('/^(\d{4})(\d{2})(\d{2})/', $dtStart, $mStart)) {
                continue;
            }
            $startYmd = "{$mStart[1]}-{$mStart[2]}-{$mStart[3]}";

            // In iCal VALUE=DATE, DTEND is exclusive (e.g. 1-day Dec 25 has DTEND Dec 26)
            $endExclusiveYmd = date('Y-m-d', strtotime($startYmd . ' +1 day'));
            if ($dtEnd !== '' && preg_match('/^(\d{4})(\d{2})(\d{2})/', $dtEnd, $mEnd)) {
                $parsedEnd = "{$mEnd[1]}-{$mEnd[2]}-{$mEnd[3]}";
                if ($parsedEnd > $startYmd) {
                    $endExclusiveYmd = $parsedEnd;
                }
            }

            $curYmd = $startYmd;
            $guard = 0;
            while ($curYmd < $endExclusiveYmd && $guard < 366) {
                if ($minDateYmd === '' || $curYmd >= $minDateYmd) {
                    $events[] = [
                        'date'    => $curYmd,
                        'summary' => mb_substr($summary, 0, 100, 'UTF-8'),
                    ];
                }
                $curYmd = date('Y-m-d', strtotime($curYmd . ' +1 day'));
                $guard++;
            }
            continue;
        }

        if (!$inEvent || strpos($line, ':') === false) {
            continue;
        }

        [$keyPart, $valPart] = explode(':', $line, 2);
        $propName = strtoupper(explode(';', $keyPart, 2)[0]);
        if (in_array($propName, ['SUMMARY', 'DESCRIPTION', 'DTSTART', 'DTEND'], true)) {
            $current[$propName] = lh_ics_unescape($valPart);
        }
    }

    return $events;
}

/**
 * Fetch an .ics feed URL over HTTP(S).
 */
function lh_fetch_ics_url(string $url, int $timeout = 8): array
{
    $url = trim($url);
    if (!preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'content' => '', 'error' => lht('Invalid URL (must start with http:// or https://).')];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => 'SLiMS-LibraryHours/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false || $code < 200 || $code >= 300) {
            return ['ok' => false, 'content' => '', 'error' => $err ?: sprintf(lht('HTTP %d while fetching calendar.'), $code)];
        }
        return ['ok' => true, 'content' => (string) $body, 'error' => ''];
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout'    => $timeout,
            'user_agent' => 'SLiMS-LibraryHours/1.0',
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        return ['ok' => false, 'content' => '', 'error' => lht('Failed to fetch calendar URL.')];
    }
    return ['ok' => true, 'content' => (string) $body, 'error' => ''];
}

/**
 * Import parsed holiday events into SLiMS's native `holiday` table.
 * Skips any date that already exists so manual admin entries are never overwritten.
 */
function lh_import_ics_events($dbs, array $events): array
{
    $existingDates = [];
    try {
        $q = $dbs->query("SELECT holiday_date FROM holiday WHERE holiday_date IS NOT NULL");
        if ($q) {
            while ($r = $q->fetch_row()) {
                if (!empty($r[0])) {
                    $existingDates[$r[0]] = true;
                }
            }
        }
    } catch (\Throwable $e) {
        return ['imported' => 0, 'skipped' => 0, 'total' => count($events), 'error' => $e->getMessage()];
    }

    $imported = 0;
    $skipped  = 0;

    foreach ($events as $ev) {
        $ymd  = $ev['date'];
        $desc = trim((string) $ev['summary']);
        if ($ymd === '' || $desc === '') {
            continue;
        }
        if (isset($existingDates[$ymd])) {
            $skipped++;
            continue;
        }

        $dayName = date('D', strtotime($ymd));
        $eDay    = $dbs->escape_string($dayName);
        $eDate   = $dbs->escape_string($ymd);
        $eDesc   = $dbs->escape_string($desc);

        // INSERT IGNORE avoids crashing if SLiMS has a unique constraint on description or date
        $ok = @$dbs->query("INSERT IGNORE INTO holiday (holiday_dayname, holiday_date, description) VALUES ('{$eDay}', '{$eDate}', '{$eDesc}')");
        if ($ok && $dbs->affected_rows > 0) {
            $imported++;
            $existingDates[$ymd] = true;
            if (isset($_SESSION['holiday_date']) && is_array($_SESSION['holiday_date'])) {
                $_SESSION['holiday_date'][$ymd] = $ymd;
            }
        } else {
            $skipped++;
        }
    }

    return [
        'imported' => $imported,
        'skipped'  => $skipped,
        'total'    => count($events),
        'error'    => '',
    ];
}

/**
 * Sync holidays from all configured .ics URLs in $config['ical_urls'].
 */
function lh_run_ical_sync($dbs, array &$config, bool $force = false): array
{
    $rawUrls = trim((string) ($config['ical_urls'] ?? ''));
    if ($rawUrls === '') {
        return ['ok' => false, 'message' => lht('No iCal (.ics) URL configured.')];
    }

    $autoDays = (int) ($config['ical_auto_days'] ?? 0);
    $lastSync = (int) ($config['ical_last_sync'] ?? 0);
    if (!$force) {
        if ($autoDays <= 0) {
            return ['ok' => false, 'skipped_schedule' => true, 'message' => 'Auto-sync disabled'];
        }
        if ($lastSync > 0 && (time() - $lastSync) < ($autoDays * 86400)) {
            return ['ok' => false, 'skipped_schedule' => true, 'message' => 'Not due yet'];
        }
    }

    $urls = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $rawUrls))));
    $publicOnly = !empty($config['ical_public_only']);
    $minDateYmd = date('Y-01-01'); // Import current year onward

    $allEvents = [];
    $errors = [];
    foreach ($urls as $url) {
        $res = lh_fetch_ics_url($url, $force ? 10 : 4);
        if (!$res['ok']) {
            $errors[] = $res['error'];
            continue;
        }
        $parsed = lh_parse_ics($res['content'], $publicOnly, $minDateYmd);
        $allEvents = array_merge($allEvents, $parsed);
    }

    if (empty($allEvents) && !empty($errors)) {
        return ['ok' => false, 'message' => implode(' | ', $errors)];
    }

    $stats = lh_import_ics_events($dbs, $allEvents);
    $summary = sprintf(
        lht('%d added, %d skipped (%d events found from %s onward)'),
        $stats['imported'],
        $stats['skipped'],
        $stats['total'],
        $minDateYmd
    );

    $config['ical_last_sync']    = time();
    $config['ical_last_summary'] = $summary;
    lh_save_config($dbs, $config);

    return [
        'ok'       => true,
        'imported' => $stats['imported'],
        'skipped'  => $stats['skipped'],
        'message'  => lht('Holiday sync complete: ') . $summary,
    ];
}
