<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

function pctScheduleNow($timestamp = null) {
    // Unraid points localtime to its configured zone. PHP CLI can have a different default.
    $zoneDirectory = '/usr/share/zoneinfo/';
    $localtime = realpath('/etc/localtime');
    $zone = date_default_timezone_get();
    if (is_string($localtime) && strpos($localtime, $zoneDirectory) === 0) {
        $zone = substr($localtime, strlen($zoneDirectory));
    }
    try {
        $timezone = new DateTimeZone($zone);
    } catch (Exception $error) {
        $timezone = new DateTimeZone(date_default_timezone_get());
    }
    return (new DateTimeImmutable('@' . ($timestamp ?? time())))->setTimezone($timezone);
}

// Saved switches survive changes in native mode and parity assignment.
function pctScheduleEligibility($nativeCumulative = null) {
    global $parityTuningPlusCumulative, $parityTuningPlusNoParity;
    $checks = !($nativeCumulative ?? $parityTuningPlusCumulative);
    $parity = $checks && !$parityTuningPlusNoParity;
    return ['Scheduled'=>$checks, 'Manual'=>$checks, 'Automatic'=>$checks, 'Recon'=>$parity, 'Clear'=>$parity];
}

function pctScheduleTypes(array $config, $nativeCumulative = null) {
    $types = array_keys(array_filter(pctScheduleEligibility($nativeCumulative)));
    return array_values(array_filter($types, static function ($type) use ($config) {
        return ($config['parityTuningPlus'.$type] ?? '0') === '1';
    }));
}

function pctScheduleEdges(array $config, $rejectOverlap = true) {
    $mode = $config['parityTuningPlusFrequency'] ?? '0';
    $result = [];
    foreach (['Resume', 'Pause'] as $edge) {
        $prefix = 'parityTuningPlus'.$edge;
        switch ($mode) {
            case '1':
                $expression = $config[$prefix.'Custom'] ?? '';
                break;
            case '0':
            case '2':
                $expression = ($config[$prefix.'Minute'] ?? '') . ' '
                    . ($config[$prefix.'Hour'] ?? '') . ' * * '
                    . ($mode === '2' ? ($config[$prefix.'Day'] ?? '') : '*');
                break;
            default:
                return false;
        }
        $normalized = pctCronExpression($expression);
        // A custom edge must have at least one possible calendar day, including leap days.
        if ($normalized === false || ($mode === '1' && !pctCronSchedulesOverlap($normalized, $normalized))) return false;
        $result[strtolower($edge)] = $normalized;
    }
    return $rejectOverlap && pctCronSchedulesOverlap($result['pause'], $result['resume']) ? false : $result;
}

function pctScheduleWindowOpen(array $config, $customOpen, $weekday, $hours, $minutes) {
    $mode = $config['parityTuningPlusFrequency'] ?? '0';
    if ($mode === '1') return (bool)$customOpen;
    $edges = pctScheduleEdges($config);
    if ($edges === false) return false;
    $weekly = $mode === '2';
    $boundaries = [];
    foreach ($edges as $edge => $expression) {
        [$min, $hour, , , $day] = explode(' ', $expression);
        if (!ctype_digit($min) || !ctype_digit($hour) || ($weekly && (!ctype_digit($day) || (int)$day > 6))) return false;
        $boundaries[$edge] = ($weekly ? (int)$day * 1440 : 0) + (int)$hour * 60 + (int)$min;
    }
    ['resume' => $resume, 'pause' => $pause] = $boundaries;
    $now = ($weekly ? $weekday * 1440 : 0) + $hours * 60 + $minutes;
    return $resume < $pause ? $now >= $resume && $now < $pause : $now >= $resume || $now < $pause;
}

function pctCronValues($field, $minimum, $maximum) {
    $values = [];
    foreach (explode(',', $field) as $part) {
        [$range, $step] = array_pad(explode('/', $part), 2, '1');
        $bounds = $range === '*' ? [$minimum, $maximum] : explode('-', $range);
        // A positive step wider than the range still selects its first value.
        $last = (int)end($bounds);
        for ($value = (int)$bounds[0]; $value <= $last; $value += (int)$step) $values[$value] = true;
    }
    ksort($values, SORT_NUMERIC);
    return $values;
}

function pctCronFields($expression) {
    $fields = array_map(static function ($field, $bounds) {
        return pctCronValues($field, $bounds[0], $bounds[1]);
    }, explode(' ', $expression), pctCronGrammar()['bounds']);
    if (isset($fields[4][7])) $fields[4][0] = true;
    unset($fields[4][7]);
    return $fields;
}

function pctCronMatchesDate(array $fields, $month, $day, $weekday) {
    [, , $days, $months, $weekdays] = $fields;
    if (!isset($months[$month])) return false;
    $dom = isset($days[$day]);
    $dow = isset($weekdays[$weekday]);
    return count($days) === 31 || count($weekdays) === 7 ? $dom && $dow : $dom || $dow;
}

// Use the same date semantics in preview and on cron daemons that interpret mixed day fields differently.
function pctCronJobExpressions($expression) {
    $parts = explode(' ', $expression);
    [, , $days, , $weekdays] = pctCronFields($expression);
    $parts[2] = count($days) === 31 ? '*' : str_replace('*/', '1-31/', $parts[2]);
    if (count($weekdays) === 7) {
        $parts[4] = '*';
    } else {
        ksort($weekdays, SORT_NUMERIC);
        $parts[4] = implode(',', array_keys($weekdays));
    }
    if ($parts[2] === '*' || $parts[4] === '*') return [implode(' ', $parts)];
    $dayOfMonth = $parts;
    $dayOfMonth[4] = '*';
    $parts[2] = '*';
    return [implode(' ', $dayOfMonth), implode(' ', $parts)];
}

function pctCronSchedulesOverlap($first, $second) {
    $a = pctCronFields($first);
    $b = pctCronFields($second);
    if (!array_intersect_key($a[0], $b[0]) || !array_intersect_key($a[1], $b[1])) return false;
    $monthLengths = [31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    // Every valid month/day can occur on every weekday over the Gregorian cycle.
    foreach (array_keys(array_intersect_key($a[3], $b[3])) as $month) {
        for ($day = 1; $day <= $monthLengths[$month - 1]; $day++) {
            for ($weekday = 0; $weekday < 7; $weekday++) {
                if (pctCronMatchesDate($a, $month, $day, $weekday) && pctCronMatchesDate($b, $month, $day, $weekday)) return true;
            }
        }
    }
    return false;
}

/** Expand normalized cron fields into upcoming server-local clock occurrences. */
function pctCronOccurrences($expression, DateTimeImmutable $now, $limit, $past = false) {
    $fields = pctCronFields($expression);
    $hours = array_keys($fields[1]);
    $minutes = array_keys($fields[0]);
    $direction = $past ? '-' : '+';
    if ($past) {
        $hours = array_reverse($hours);
        $minutes = array_reverse($minutes);
    }
    $cursor = $now->setTime(12, 0);
    $end = $cursor->modify($direction.'8 years');
    $times = [];
    // A rare expression can skip years. The horizon includes a full ordinary leap-year cycle.
    for (; $past ? $cursor > $end : $cursor < $end; $cursor = $cursor->modify($direction.'1 day')) {
        if (!pctCronMatchesDate($fields, (int)$cursor->format('n'), (int)$cursor->format('j'), (int)$cursor->format('w'))) continue;
        foreach ($hours as $h) {
            foreach ($minutes as $m) {
                $time = $cursor->setTime($h, $m);
                // A skipped local clock time should not be displayed as a different time.
                if (($past ? $time > $now : $time <= $now) || (int)$time->format('G') !== $h || (int)$time->format('i') !== $m) continue;
                $times[] = $time->getTimestamp();
                if (count($times) >= $limit) return $times;
            }
        }
    }
    return $times;
}

function pctLatestScheduleEdge(array $config, DateTimeImmutable $now) {
    $edges = pctScheduleEdges($config, false);
    if ($edges === false) return null;
    $last = null;
    // An already-saved overlapping schedule closes the window on a tie.
    foreach ($edges as $edge => $expression) {
        $times = pctCronOccurrences($expression, $now, 1, true);
        if ($times && (!$last || $times[0] >= $last['at'])) $last = ['edge' => $edge, 'at' => $times[0]];
    }
    return $last;
}

function pctSchedulePreview(array $config, $nativeCumulative, DateTimeImmutable $now) {
    $types = pctScheduleTypes($config, $nativeCumulative);
    $edges = $types ? pctScheduleEdges($config) : false;
    $state = $nativeCumulative ? 'native' : (!$types ? 'disabled' : ($edges === false ? 'invalid' : 'enabled'));
    $events = [];
    if ($state === 'enabled') {
        foreach ($edges as $edge => $expression) {
            foreach (pctCronOccurrences($expression, $now, 3) as $timestamp) {
                $events[] = ['edge' => $edge, 'time' => $timestamp];
            }
        }
        usort($events, static function ($a, $b) { return $a['time'] <=> $b['time']; });
    }
    return ['state' => $state, 'types' => $types, 'events' => $events];
}

function pctNativeNextCheck(DateTimeImmutable $now) {
    $lines = @file('/boot/config/plugins/dynamix/parity-check.cron', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $starts = [];
    foreach ($lines as $line) {
        if (!preg_match('~^\s*((?:[^#\s]+\s+){5})\S*/mdcmd\s+check(?:\s|$)~', $line, $match)) continue;
        $expression = pctCronExpression($match[1]);
        if ($expression !== false) {
            $start = pctCronOccurrences($expression, $now, 1);
            if ($start) $starts[] = $start[0];
        }
    }
    return $starts ? min($starts) : null;
}

function pctSettingsInput(array $request, array $defaults, array $candidate, $scheduleOnly = false) {
    $settings = [];
    if ($scheduleOnly) {
        $request = array_filter($request, static function ($key) {
            return preg_match('~'.PARITY_TUNING_PLUS_SCHEDULE_FIELDS.'~D', $key);
        }, ARRAY_FILTER_USE_KEY);
    }
    $draft = array_replace($candidate, $request);
    $eligibility = pctScheduleEligibility();
    $enabled = pctScheduleTypes($draft);
    $mode = $request['parityTuningPlusFrequency'] ?? $candidate['parityTuningPlusFrequency'];
    foreach ($request as $key => $value) {
        if (!isset($defaults[$key]) || strpos($key, 'parityTuningPlus') !== 0) return false;
        $field = substr($key, strlen('parityTuningPlus'));
        if (isset($eligibility[$field]) && !$eligibility[$field]) continue;
        $custom = $field === 'ResumeCustom' || $field === 'PauseCustom';
        if ($custom && (!$enabled || $mode !== '1')) continue;
        if (!is_string($value) || strlen($value) > 256) return false;
        if ($field === 'HeatCritical' && $draft['parityTuningPlusHeatShutdown'] === '0') continue;
        if (in_array($field, ['HeatHigh','HeatLow','HeatNotify'], true) && $draft['parityTuningPlusHeat'] === '0') continue;
        if ($custom) {
            $value = pctCronExpression($value);
            if ($value === false) return false;
        } elseif (in_array($field, ['HeatHigh', 'HeatLow', 'HeatCritical', 'HeatTooLong'], true)) {
            if (!preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D', $value) || (float)$value > PHP_INT_MAX) return false;
        } else {
            $maximum = ['Frequency' => 2, 'Logging' => 2, 'LogTarget' => 2,
                        'ResumeDay' => 6, 'PauseDay' => 6, 'ResumeHour' => 23, 'PauseHour' => 23,
                        'ResumeMinute' => 59, 'PauseMinute' => 59][$field] ?? 1;
            $monitor = strpos($field, 'Monitor') === 0;
            if (!ctype_digit($value) || (int)$value > ($monitor ? 59 : $maximum) || ($monitor && (int)$value < 1)) return false;
            $value = (string)(int)$value;
        }
        $settings[$key] = $value;
    }
    if ($scheduleOnly) return $request ? $settings : false;
    $effective = array_replace($candidate, $settings);
    if (($effective['parityTuningPlusHeat'] ?? '0') === '1') {
        $limit = pctMinimumHeatLimit();
        if (!pctHeatOffsetsValid($effective) || $limit === false
            || ($limit !== null && (float)$effective['parityTuningPlusHeatLow'] >= $limit)) return false;
    }
    if (($effective['parityTuningPlusHeatShutdown'] ?? '0') === '1'
        && !pctCriticalOffsetValid($effective['parityTuningPlusHeatCritical'])) return false;
    return $settings ?: false;
}

function pctOperationUsesSchedule(array $config, $action, $trigger, $cumulative) {
    $type = ['recon' => 'Recon', 'clear' => 'Clear'][strtok($action, ' ')] ?? null;
    if ($type === null && strtok($action, ' ') === 'check') {
        $type = ['SCHEDULED' => 'Scheduled', 'AUTOMATIC' => 'Automatic', 'MANUAL' => 'Manual'][$trigger] ?? null;
    }
    return $type !== null && in_array($type, pctScheduleTypes($config, $cumulative), true);
}
