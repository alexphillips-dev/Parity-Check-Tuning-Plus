<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

function pctScheduleTypes(array $config) {
    $types = ['Scheduled', 'Manual', 'Automatic', 'Recon', 'Clear'];
    return array_values(array_filter($types, static function ($type) use ($config) {
        return ($config['parityTuningPlus'.$type] ?? '0') === '1';
    }));
}

function pctScheduleEdges(array $config) {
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
        if ($normalized === false) return false;
        $result[strtolower($edge)] = $normalized;
    }
    return $result['pause'] === $result['resume'] ? false : $result;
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
        foreach (range((int)$bounds[0], (int)end($bounds), (int)$step) as $value) $values[$value] = true;
    }
    ksort($values, SORT_NUMERIC);
    return $values;
}

/** Expand normalized cron fields into upcoming server-local clock occurrences. */
function pctCronOccurrences($expression, DateTimeImmutable $now, $limit) {
    [$minute, $hour, $day, $month, $weekday] = explode(' ', $expression);
    $minutes = pctCronValues($minute, 0, 59);
    $hours = pctCronValues($hour, 0, 23);
    $days = pctCronValues($day, 1, 31);
    $months = pctCronValues($month, 1, 12);
    $weekdays = pctCronValues($weekday, 0, 7);
    if (isset($weekdays[7])) $weekdays[0] = true;
    $allDays = count($days) === 31;
    $allWeekdays = count(array_intersect_key($weekdays, array_fill(0, 7, true))) === 7;
    $cursor = $now->setTime(12, 0);
    $end = $cursor->modify('+5 years');
    $times = [];
    // A rare expression can skip years. The horizon includes a full ordinary leap-year cycle.
    for (; $cursor < $end; $cursor = $cursor->modify('+1 day')) {
        if (!isset($months[(int)$cursor->format('n')])) continue;
        $dom = isset($days[(int)$cursor->format('j')]);
        $dow = isset($weekdays[(int)$cursor->format('w')]);
        if ($allDays || $allWeekdays ? (!$dom || !$dow) : (!$dom && !$dow)) continue;
        foreach (array_keys($hours) as $h) {
            foreach (array_keys($minutes) as $m) {
                $time = $cursor->setTime($h, $m);
                // A skipped local clock time should not be displayed as a different time.
                if ($time <= $now || (int)$time->format('G') !== $h || (int)$time->format('i') !== $m) continue;
                $times[] = $time->getTimestamp();
                if (count($times) >= $limit) return $times;
            }
        }
    }
    return $times;
}

function pctSchedulePreview(array $config, $nativeCumulative, DateTimeImmutable $now) {
    $types = pctScheduleTypes($config);
    $edges = pctScheduleEdges($config);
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

function pctSettingsInput(array $request, array $defaults, array $candidate) {
    $settings = [];
    $mode = $request['parityTuningPlusFrequency'] ?? $candidate['parityTuningPlusFrequency'];
    foreach ($request as $key => $value) {
        if (!is_string($value) || strlen($value) > 256 || !isset($defaults[$key])
            || strpos($key, 'parityTuningPlus') !== 0) return false;
        $field = substr($key, strlen('parityTuningPlus'));
        if ($field === 'ResumeCustom' || $field === 'PauseCustom') {
            $value = pctCronExpression($value);
            if ($value === false && $mode !== '1') continue;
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
    return $settings ?: false;
}

function pctOperationUsesSchedule(array $config, $action, $trigger, $cumulative) {
    if ($cumulative) return false;
    $type = ['recon' => 'Recon', 'clear' => 'Clear'][strtok($action, ' ')] ?? null;
    if ($type === null && strtok($action, ' ') === 'check') {
        $type = ['SCHEDULED' => 'Scheduled', 'AUTOMATIC' => 'Automatic', 'MANUAL' => 'Manual'][$trigger] ?? null;
    }
    return $type !== null && in_array($type, pctScheduleTypes($config), true);
}
