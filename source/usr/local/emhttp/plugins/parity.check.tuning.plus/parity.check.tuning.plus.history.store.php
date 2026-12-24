<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

function pctHistoryTimestamp($value) {
    $date = trim($value);
    if (!preg_match('/^\d{4}\s+[A-Za-z]{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}$/D', $date)) return false;
    $parsed = date_parse_from_format('Y M j H:i:s', preg_replace('/\s+/', ' ', $date));
    if ($parsed['warning_count'] || $parsed['error_count']) return false;
    $stamp = preg_split('/\s+/', trim($value));
    return count($stamp) === 4 ? strtotime("$stamp[2] $stamp[1] $stamp[0] $stamp[3]") : false;
}

function pctHistoryAnnotations($forWrite = false) {
    $file = PARITY_TUNING_PLUS_HISTORY_OVERLAY;
    if (!file_exists($file) && !is_link($file)) return [];
    $text = is_file($file) ? @file_get_contents($file) : false;
    // A missing overlay is new. Only a valid JSON object can be merged in place.
    if ($text !== false && substr(ltrim($text), 0, 1) === '{') {
        $entries = json_decode($text, true);
        if (is_array($entries)) return $entries;
    }
    return $forWrite ? false : [];
}

// The private overlay can be replaced atomically. Unraid owns parity-checks.log.
function pctStoreHistoryAnnotation($key, array $entry) {
    $lock = @fopen(PARITY_TUNING_PLUS_HISTORY_OVERLAY . '.lock', 'c');
    if ($lock === false) return false;
    try {
        if (!flock($lock, LOCK_EX)) return false;
        $entries = pctHistoryAnnotations(true);
        if ($entries === false) {
            parityTuningPlusLogger('History overlay unreadable or invalid. Preserving existing data and deferring the write.');
            return false;
        }
        $entries[$key] = $entry;
        // Limit detailed report retention without pruning History rows or older annotations.
        if (isset($entry['report'])) {
            $reports = [];
            foreach ($entries as $id=>$item) {
                if (isset($item['report']) && is_int($item['finish'] ?? null)) $reports[$id] = $item['finish'];
            }
            arsort($reports,SORT_NUMERIC);
            foreach (array_slice(array_keys($reports),10) as $id) unset($entries[$id]['report']);
        }
        $text = json_encode($entries);
        return $text !== false && pctAtomicStateWrite(PARITY_TUNING_PLUS_HISTORY_OVERLAY, "$text\n");
    } finally {
        fclose($lock);
    }
}

// Native rows have five to seven fields. A missing legacy action or size is
// unknown, but an explicit mismatch cannot belong to the tracked completion.
function pctHistoryMatchesNative(array $fields, $finish, $action, $size) {
    if (count($fields) < 5 || count($fields) > 7 || pctHistoryTimestamp($fields[0]) !== $finish
        || !preg_match('/^-?[0-9]+$/D', $fields[3]) || !ctype_digit($fields[4])) return false;
    if (($fields[5] ?? '') !== '' && $fields[5] !== $action) return false;
    $nativeSize = $fields[6] ?? '';
    return $nativeSize === '' || $nativeSize === '0' || !$size
        || (is_numeric($nativeSize) && (float)$nativeSize === (float)$size);
}

// A confirmed terminal result resolves an already observed pause (-4).
// A subsequent cancellation or a native failure must remain visible.
function pctHistoryStatus($status, $native, $alreadyObserved) {
    $status = (int)$status;
    $native = (int)$native;
    if ($status !== 0 && $status !== -4) return $status;
    if ($native !== 0 && $native !== -4) return $native;
    return $native === -4 && !$alreadyObserved ? -4 : $status;
}

// Older Plus History rows omit size. Retain the independent measurement even
// after detailed report retention expires, but never guess from a different row.
function pctHistoryAnnotationSize($entry) {
    $size = $entry['sizeKiB'] ?? $entry['report']['size'] ?? null;
    if (!is_int($size) || $size <= 0 || $size > intdiv(PHP_INT_MAX, 1024)
        || ($entry['report']['size'] ?? $size) !== $size) return null;
    return $size;
}

function pctHistoryRows($nativeFile, $annotations = null, &$origins = []) {
    $rows = @file($nativeFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $annotations = $annotations ?? pctHistoryAnnotations();
    $replacements = [];
    $byFinish = [];
    $sources = [];
    $sizes = [];
    foreach ($annotations as $entry) {
        if (!is_string($entry['row'] ?? null) || !is_int($entry['finish'] ?? null)
            || !is_string($entry['action'] ?? null)) continue;
        $key = $entry['finish'] . '|' . $entry['action'];
        $replacements[$key] = $entry['row'];
        $byFinish[$entry['finish']][] = $key;
        // Older overlays stored a single source hash or null.
        $sources[$key] = (array)($entry['source'] ?? null);
        $sizes[$key] = pctHistoryAnnotationSize($entry);
    }
    foreach ($rows as $index => $row) {
        $hash = hash('sha256', trim($row));
        if (!empty($annotations['hide:' . $hash]['hide'])) {
            unset($rows[$index]);
            continue;
        }
        $fields = array_map('trim', explode('|', $row));
        if (count($fields) < 5 || count($fields) > 7) continue;
        $finish = pctHistoryTimestamp($fields[0]);
        if ($finish === false) continue;
        $action = trim($fields[5] ?? '');
        $partial = $annotations['partial:' . $finish . '|' . $action] ?? null;
        if ($action !== '' && ($partial['partial'] ?? false) === true && is_int($partial['size'] ?? null)
            && pctHistoryMatchesNative($fields, $finish, $action, $partial['size'])) {
            $rows[$index] = $row . '|||PARTIAL';
            $origins[hash('sha256', $rows[$index])] = $hash;
            continue;
        }
        $key = $finish . '|' . $action;
        if ($action === '' && count($byFinish[$finish] ?? []) === 1) $key = $byFinish[$finish][0];
        if (!isset($replacements[$key])) continue;
        $saved = $replacements[$key];
        $plus = explode('|', $saved);
        if (count($plus) < 8 || count($plus) > 10) continue;
        $size = count($plus) === 10 ? $plus[6] : $sizes[$key];
        if (!pctHistoryMatchesNative($fields, $finish, $action, $size)) continue;
        unset($rows[$index]);
        $plus[4] = max((int)$plus[4], (int)$fields[4]);
        $plus[3] = pctHistoryStatus($plus[3], $fields[3], in_array($hash, $sources[$key], true));
        $merged = implode('|', $plus);
        if ($merged !== $saved) {
            $prior = hash('sha256', $saved);
            $origins[hash('sha256', $merged)] = $origins[$prior] ?? $prior;
            $replacements[$key] = $merged;
        }
    }
    $rows = array_values(array_merge($rows, $replacements));
    $dates = array_map(static function ($row) { return (int)pctHistoryTimestamp(explode('|', $row, 2)[0]); }, $rows);
    $order = array_keys($rows);
    array_multisort($dates, SORT_ASC, SORT_NUMERIC, $order, SORT_ASC, SORT_NUMERIC, $rows);
    return $rows;
}

// Normalize only for presentation. Stored native and Plus records remain untouched.
function pctHistorySpeedBytes($value) {
    if (is_numeric($value)) {
        $speed = (float)$value;
    } elseif (preg_match('/^(\d+(?:[,.]\d{1,2})?)\s*([KMGTPE]?)(i?)B\/s$/iD', $value, $parts)) {
        $power = $parts[2] === '' ? 0 : strpos(' KMGTPE', strtoupper($parts[2]));
        $speed = (float)str_replace(',', '.', $parts[1]) * pow($parts[3] ? 1024 : 1000, $power);
    } else {
        return null;
    }
    return $speed > 0 && $speed <= PHP_INT_MAX ? $speed : null;
}

function pctHistoryNumber($text) {
    $text = trim($text);
    if (!ctype_digit($text)) return null;
    $digits = ltrim($text, '0') ?: '0';
    return (string)(int)$digits === $digits ? (int)$digits : null;
}

function pctHistoryRecord($row, $waits, &$reason, $dataOnly = false) {
    $fields = array_map('trim', explode('|', $row));
    $count = count($fields);
    $reason = 'format';
    if ($count < 4 || $count > 10) return null;
    $legacy = $count === 4;
    // Extended layouts append the same three fields to each native layout.
    $elapsed = $increments = null;
    $description = '';
    if ($count >= 8) {
        [$elapsed, $increments, $description] = array_splice($fields, -3);
        $elapsed = pctHistoryNumber($elapsed) ?: null;
        $increments = pctHistoryNumber($increments) ?: null;
    }
    [$date, $duration, $speed, $status, $error, $action, $size] = array_pad($fields, 7, '');
    $reason = 'date';
    // Early Unraid rows can have a space-padded day. Never supply a missing year.
    $stamp = pctHistoryTimestamp($date);
    if ($stamp === false) return null;
    $reason = 'malformed';
    $runtime = pctHistoryNumber($duration);
    if ($runtime === null || ($size !== '' &&
        (!is_numeric($size) || !is_finite((float)$size) || $size < 0 || $size > PHP_INT_MAX / 1024))) return null;
    $size = (float)$size > 0 ? (float)$size : null;
    $errors = pctHistoryNumber($error);
    $code = filter_var($status, FILTER_VALIDATE_INT);
    $code = $code === false ? null : $code;
    if ($legacy && $code === null) return null;
    $words = preg_split('/\s+/', strtoupper($description));
    $trigger = in_array($words[0], ['MANUAL','AUTOMATIC','SCHEDULED','PARTIAL'], true) ? strtolower($words[0]) : 'unknown';
    $mode = in_array('NON-CORRECTING', $words, true) ? 'noncorrecting'
        : (in_array('CORRECTING', $words, true) ? 'correcting' : 'unknown');
    // Retain the old five-field display convention but do not infer full-check statistics.
    $kind = $legacy ? 'unknown' : (pctDisplayKind($action ?: 'check P') ?: 'unknown');
    if (in_array('PARTIAL', $words, true)) $kind = 'partial';
    $outcome = 'unknown';
    if ($code === -4) $outcome = 'canceled';
    elseif ($code === -5) $outcome = 'failed';
    elseif ($legacy && $code === 0) $outcome = 'completed';
    elseif ($code === 0 && $errors !== null) {
        if ($errors > 0) $outcome = 'errors';
        elseif ($kind !== 'unknown') $outcome = in_array($kind, ['paritycheck','readcheck'], true) ? 'passed' : 'completed';
    }
    // Only typed values and enumerated tokens are made available to downloads.
    $data = [
        'date'=>date('Y-m-d H:i:s', $stamp), 'operation'=>$kind, 'trigger'=>$trigger, 'mode'=>$mode,
        'result'=>$outcome, 'status'=>$code, 'errors'=>$errors, 'sizeKiB'=>$size,
        'runtimeSeconds'=>$runtime ?: null, 'elapsedSeconds'=>$elapsed,
        'inactiveSeconds'=>$runtime && $elapsed >= $runtime ? $elapsed - $runtime : null,
        'increments'=>$increments, 'bytesPerSecond'=>pctHistorySpeedBytes($speed),
        'fullCheck'=>$kind === 'paritycheck' && $action !== '' && $code === 0 && $errors !== null && $runtime > 0,
        'waitSeconds'=>(object)$waits,
    ];
    if ($dataOnly) return ['data'=>$data];
    $unit = '';
    return [
        'data'=>$data, 'legacy'=>$legacy, 'weekday'=>pctT(date('l', $stamp)), 'statusText'=>$status,
        'sizeText'=>$size ? my_scale($size*1024, $unit, -1)." $unit" : '—',
        'speedText'=>!$speed ? '—' : (is_numeric($speed)
            ? ($data['bytesPerSecond'] ? my_scale($speed, $unit, 1)." $unit/s" : '—') : $speed),
    ];
}
