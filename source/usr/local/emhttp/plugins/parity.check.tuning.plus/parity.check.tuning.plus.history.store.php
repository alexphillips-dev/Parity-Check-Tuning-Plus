<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

function pctHistoryTimestamp($value) {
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
    if ((int)$status !== 0 || ($alreadyObserved && (int)$native === -4)) return (int)$status;
    return (int)$native;
}

function pctHistoryRows($nativeFile, $annotations = null, &$origins = []) {
    $rows = @file($nativeFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $annotations = $annotations ?? pctHistoryAnnotations();
    $replacements = [];
    $byFinish = [];
    $sources = [];
    foreach ($annotations as $entry) {
        if (!is_string($entry['row'] ?? null) || !is_int($entry['finish'] ?? null)
            || !is_string($entry['action'] ?? null)) continue;
        $key = $entry['finish'] . '|' . $entry['action'];
        $replacements[$key] = $entry['row'];
        $byFinish[$entry['finish']][] = $key;
        $sources[$key] = $entry['source'] ?? null;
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
        $action = trim($fields[5] ?? '');
        $key = $finish . '|' . $action;
        if ($action === '' && count($byFinish[$finish] ?? []) === 1) $key = $byFinish[$finish][0];
        if (!isset($replacements[$key])) continue;
        $saved = $replacements[$key];
        $plus = explode('|', $saved);
        if (count($plus) < 8 || count($plus) > 10) continue;
        $size = count($plus) === 10 ? $plus[6] : null;
        if (!pctHistoryMatchesNative($fields, $finish, $action, $size)) continue;
        unset($rows[$index]);
        $plus[4] = max((int)$plus[4], (int)$fields[4]);
        $plus[3] = pctHistoryStatus($plus[3], $fields[3], $sources[$key] === $hash);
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
