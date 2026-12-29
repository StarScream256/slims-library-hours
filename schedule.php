<?php
/**
 * Library Hours & Status Banner — Core Schedule Engine
 * Reads/writes settings in SLiMS's `setting` table and syncs with SLiMS's `holiday` table.
 */

if (!defined('INDEX_AUTH')) {
    die('Direct access not allowed.');
}

require_once __DIR__ . '/lang.php';

function lh_default_config(): array
{
    return [
        'enabled'         => true,
        'timezone'        => date_default_timezone_get() ?: 'Asia/Jakarta',
        'banner_mode'     => 'special_only', // 'special_only' | 'always'
        'sync_holidays'   => true,
        'manual_override'         => 'auto',   // 'auto' | 'force_closed' | 'force_open'
        'announcement'              => '',
        'announcement_start'        => '',       // YYYY-MM-DD (optional)
        'announcement_end'          => '',       // YYYY-MM-DD (optional)
        'announcement_holiday_desc' => '',       // set when tied to a SLiMS holiday
        'announcement_link_label'   => '',
        'announcement_link_url'   => '',
        'ical_urls'               => '',
        'ical_public_only'        => true,
        'ical_auto_days'          => 30,       // 0 = manual only, 7 = weekly, 30 = monthly
        'ical_last_sync'          => 0,
        'ical_last_summary'       => '',
        'days'            => [
            1 => ['open' => true,  'start' => '08:00', 'end' => '16:00', 'break_start' => '',      'break_end' => ''],
            2 => ['open' => true,  'start' => '08:00', 'end' => '16:00', 'break_start' => '',      'break_end' => ''],
            3 => ['open' => true,  'start' => '08:00', 'end' => '16:00', 'break_start' => '',      'break_end' => ''],
            4 => ['open' => true,  'start' => '08:00', 'end' => '16:00', 'break_start' => '',      'break_end' => ''],
            5 => ['open' => true,  'start' => '08:00', 'end' => '16:30', 'break_start' => '11:30', 'break_end' => '13:00'],
            6 => ['open' => false, 'start' => '09:00', 'end' => '13:00', 'break_start' => '',      'break_end' => ''],
            7 => ['open' => false, 'start' => '09:00', 'end' => '13:00', 'break_start' => '',      'break_end' => ''],
        ],
    ];
}

function lh_day_names(): array
{
    return [
        1 => lht('Monday'),
        2 => lht('Tuesday'),
        3 => lht('Wednesday'),
        4 => lht('Thursday'),
        5 => lht('Friday'),
        6 => lht('Saturday'),
        7 => lht('Sunday'),
    ];
}

function lh_get_config($dbs): array
{
    $defaults = lh_default_config();
    try {
        $q = $dbs->query("SELECT setting_value FROM setting WHERE setting_name = 'library_hours_config' LIMIT 1");
        if ($q && $q->num_rows > 0) {
            $row = $q->fetch_row();
            $decoded = json_decode((string) $row[0], true);
            if (is_array($decoded)) {
                $merged = array_merge($defaults, $decoded);
                if (isset($decoded['days']) && is_array($decoded['days'])) {
                    foreach ($defaults['days'] as $dayNum => $dayDef) {
                        $merged['days'][$dayNum] = array_merge($dayDef, $decoded['days'][$dayNum] ?? $decoded['days'][(string) $dayNum] ?? []);
                    }
                }
                return $merged;
            }
        }
    } catch (\Throwable $e) {
        // Fallback to defaults
    }
    return $defaults;
}

function lh_save_config($dbs, array $config): bool
{
    $json = json_encode($config, JSON_UNESCAPED_UNICODE);
    $escaped = $dbs->escape_string($json);
    $q = $dbs->query("SELECT setting_id FROM setting WHERE setting_name = 'library_hours_config' LIMIT 1");
    if ($q && $q->num_rows > 0) {
        return (bool) $dbs->query("UPDATE setting SET setting_value = '{$escaped}' WHERE setting_name = 'library_hours_config'");
    }
    return (bool) $dbs->query("INSERT INTO setting (setting_name, setting_value) VALUES ('library_hours_config', '{$escaped}')");
}

function lh_get_holidays($dbs, string $todayYmd): array
{
    $weeklyOff = [];     // ISO day numbers (1..7)
    $specialDates = [];  // 'YYYY-MM-DD' => description
    $upcoming = [];      // list of ['date' => ..., 'description' => ...]

    $dayMap = [
        'mon' => 1, 'monday'    => 1,
        'tue' => 2, 'tuesday'   => 2,
        'wed' => 3, 'wednesday' => 3,
        'thu' => 4, 'thursday'  => 4,
        'fri' => 5, 'friday'    => 5,
        'sat' => 6, 'saturday'  => 6,
        'sun' => 7, 'sunday'    => 7,
    ];

    try {
        $q = $dbs->query("SELECT holiday_dayname, holiday_date, description FROM holiday ORDER BY holiday_date ASC");
        if ($q) {
            while ($row = $q->fetch_assoc()) {
                $hDate = trim((string) ($row['holiday_date'] ?? ''));
                $hDay  = strtolower(trim((string) ($row['holiday_dayname'] ?? '')));
                $desc  = trim((string) ($row['description'] ?? ''));

                if ($hDate === '' || $hDate === '0000-00-00') {
                    if (isset($dayMap[$hDay])) {
                        $weeklyOff[$dayMap[$hDay]] = $desc !== '' ? $desc : lht('Weekly Holiday');
                    }
                } else {
                    $specialDates[$hDate] = $desc !== '' ? $desc : lht('Holiday');
                }
            }
        }
    } catch (\Throwable $e) {
        // Ignore if holiday table is unavailable
    }

    // Group consecutive dates with the same description into single event ranges
    ksort($specialDates);
    $grouped = [];
    foreach ($specialDates as $date => $desc) {
        $lastIdx = count($grouped) - 1;
        if (
            $lastIdx >= 0
            && $grouped[$lastIdx]['description'] === $desc
            && date('Y-m-d', strtotime($grouped[$lastIdx]['end_date'] . ' +1 day')) === $date
        ) {
            $grouped[$lastIdx]['end_date'] = $date;
        } else {
            $grouped[] = [
                'date'        => $date,
                'start_date'  => $date,
                'end_date'    => $date,
                'description' => $desc,
            ];
        }
    }

    foreach ($grouped as $ev) {
        if ($ev['end_date'] >= $todayYmd && count($upcoming) < 8) {
            $upcoming[] = $ev;
        }
    }

    return [
        'weekly_off'    => $weeklyOff,
        'special_dates' => $specialDates,
        'upcoming'      => $upcoming,
    ];
}

function lh_sanitize_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('#^(https?://|index\.php|/)#i', $url)) {
        return $url;
    }
    return '';
}

function lh_format_day_hours(array $day): string
{
    if (empty($day['open']) || empty($day['start']) || empty($day['end'])) {
        return lht('Closed');
    }
    if (!empty($day['break_start']) && !empty($day['break_end'])) {
        return $day['start'] . '–' . $day['break_start'] . ', ' . $day['break_end'] . '–' . $day['end'];
    }
    return $day['start'] . '–' . $day['end'];
}

function lh_compute_status($dbs, array $config): array
{
    $tzName = $config['timezone'] ?: 'Asia/Jakarta';
    try {
        $tz = new DateTimeZone($tzName);
    } catch (\Throwable $e) {
        $tz = new DateTimeZone('UTC');
        $tzName = 'UTC';
    }

    $now       = new DateTimeImmutable('now', $tz);
    $todayYmd  = $now->format('Y-m-d');
    $todayIso  = (int) $now->format('N'); // 1 (Mon) .. 7 (Sun)
    $nowHm     = $now->format('H:i');
    $dayNames  = lh_day_names();
    $syncHol   = !empty($config['sync_holidays']);
    $holidays  = $syncHol ? lh_get_holidays($dbs, $todayYmd) : ['weekly_off' => [], 'special_dates' => [], 'upcoming' => []];

    $override        = $config['manual_override'] ?? 'auto';
    $rawAnnouncement = trim((string) ($config['announcement'] ?? ''));
    $annStart        = trim((string) ($config['announcement_start'] ?? ''));
    $annEnd          = trim((string) ($config['announcement_end'] ?? ''));
    $annHolidayDesc  = trim((string) ($config['announcement_holiday_desc'] ?? ''));

    // Determine if announcement is active today based on holiday link & optional start/end dates
    $announcementState = 'empty'; // 'empty' | 'active' | 'scheduled' | 'expired' | 'holiday_deleted'
    if ($rawAnnouncement !== '') {
        $tiedHolidayMissing = false;
        if ($annHolidayDesc !== '') {
            $foundHoliday = false;
            foreach ($holidays['special_dates'] as $hDate => $hDesc) {
                if ($hDesc !== $annHolidayDesc) {
                    continue;
                }
                if ($annStart !== '' && $hDate < $annStart) {
                    continue;
                }
                if ($annEnd !== '' && $hDate > $annEnd) {
                    continue;
                }
                $foundHoliday = true;
                break;
            }
            $tiedHolidayMissing = !$foundHoliday;
        }

        if ($tiedHolidayMissing) {
            $announcementState = 'holiday_deleted';
        } elseif ($annStart !== '' && $todayYmd < $annStart) {
            $announcementState = 'scheduled';
        } elseif ($annEnd !== '' && $todayYmd > $annEnd) {
            $announcementState = 'expired';
        } else {
            $announcementState = 'active';
        }
    }
    $announcement = ($announcementState === 'active') ? $rawAnnouncement : '';

    $todayCfg     = $config['days'][$todayIso] ?? ['open' => false, 'start' => '', 'end' => '', 'break_start' => '', 'break_end' => ''];
    $todayHours   = lh_format_day_hours($todayCfg);

    $holidayToday = $holidays['special_dates'][$todayYmd] ?? null;
    $weeklyOffToday = isset($holidays['weekly_off'][$todayIso]);

    // Helper to find next open day/time
    $findNextOpen = function () use ($now, $config, $holidays, $dayNames): ?string {
        for ($offset = 1; $offset <= 14; $offset++) {
            $d = $now->modify("+{$offset} days");
            $ymd = $d->format('Y-m-d');
            $iso = (int) $d->format('N');
            if (isset($holidays['special_dates'][$ymd]) || isset($holidays['weekly_off'][$iso])) {
                continue;
            }
            $dc = $config['days'][$iso] ?? null;
            if ($dc && !empty($dc['open']) && !empty($dc['start'])) {
                $dayLabel = $offset === 1 ? lht('Tomorrow') : $dayNames[$iso];
                return $dayLabel . ' ' . $dc['start'];
            }
        }
        return null;
    };

    $state      = 'closed'; // 'open' | 'break' | 'closed'
    $badge      = lht('Closed');
    $detail     = '';
    $isSpecial  = ($announcement !== '');

    if ($override === 'force_closed') {
        $state     = 'closed';
        $badge     = lht('Closed');
        $detail    = $announcement !== '' ? $announcement : lht('Temporarily closed');
        $isSpecial = true;
    } elseif ($override === 'force_open') {
        $state     = 'open';
        $badge     = lht('Open Now');
        $detail    = $announcement !== '' ? $announcement : $todayHours;
        $isSpecial = true;
    } elseif ($holidayToday !== null) {
        $state     = 'closed';
        $badge     = lht('Closed Today');
        $detail    = $holidayToday;
        $isSpecial = true;
    } elseif ($weeklyOffToday || empty($todayCfg['open']) || empty($todayCfg['start']) || empty($todayCfg['end'])) {
        $state = 'closed';
        $badge = lht('Closed Today');
        $next  = $findNextOpen();
        $detail = $next ? sprintf(lht('Opens %s'), $next) : '';
    } else {
        $start = $todayCfg['start'];
        $end   = $todayCfg['end'];
        $bStart = $todayCfg['break_start'] ?? '';
        $bEnd   = $todayCfg['break_end'] ?? '';

        if ($nowHm < $start) {
            $state  = 'closed';
            $badge  = lht('Closed');
            $detail = sprintf(lht('Opens today at %s'), $start);
        } elseif ($nowHm >= $end) {
            $state  = 'closed';
            $badge  = lht('Closed');
            $next   = $findNextOpen();
            $detail = $next ? sprintf(lht('Opens %s'), $next) : '';
        } elseif ($bStart !== '' && $bEnd !== '' && $nowHm >= $bStart && $nowHm < $bEnd) {
            $state  = 'break';
            $badge  = lht('On Break');
            $detail = sprintf(lht('Reopens at %s'), $bEnd);
        } else {
            $state  = 'open';
            $badge  = lht('Open Now');
            $detail = sprintf(lht('Closes at %s'), $end);
        }
    }

    // Build current week schedule (Monday .. Sunday)
    $monday = $now->modify('-' . ($todayIso - 1) . ' days');
    $week = [];
    for ($i = 0; $i < 7; $i++) {
        $d   = $monday->modify("+{$i} days");
        $iso = $i + 1;
        $ymd = $d->format('Y-m-d');
        $dc  = $config['days'][$iso] ?? ['open' => false, 'start' => '', 'end' => '', 'break_start' => '', 'break_end' => ''];
        $hol = $holidays['special_dates'][$ymd] ?? null;
        $wOff = isset($holidays['weekly_off'][$iso]);
        $isOpenDay = ($hol === null) && !$wOff && !empty($dc['open']) && !empty($dc['start']) && !empty($dc['end']);

        $week[] = [
            'day_num'     => $iso,
            'day_name'    => $dayNames[$iso],
            'date'        => $ymd,
            'date_label'  => $d->format('M j'),
            'is_today'    => ($ymd === $todayYmd),
            'is_open'     => $isOpenDay,
            'hours_label' => $hol !== null ? lht('Closed') . ' (' . $hol . ')' : ($isOpenDay ? lh_format_day_hours($dc) : lht('Closed')),
            'holiday'     => $hol,
        ];
    }

    return [
        'state'                   => $state,
        'badge'                   => $badge,
        'detail'                  => $detail,
        'announcement'            => $announcement,
        'announcement_state'      => $announcementState,
        'announcement_link_label' => $announcement !== '' ? trim((string) ($config['announcement_link_label'] ?? '')) : '',
        'announcement_link_url'   => $announcement !== '' ? lh_sanitize_url((string) ($config['announcement_link_url'] ?? '')) : '',
        'is_special'              => $isSpecial,
        'today_hours'       => $holidayToday !== null ? lht('Closed') : $todayHours,
        'today_date'        => $now->format('l, M j, Y'),
        'current_time'      => $nowHm,
        'timezone'          => $tzName,
        'week'              => $week,
        'upcoming_holidays' => $holidays['upcoming'],
    ];
}
