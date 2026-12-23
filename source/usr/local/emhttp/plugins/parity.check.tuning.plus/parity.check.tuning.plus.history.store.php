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

function pctHistoryRows($nativeFile, $annotations = null) {
    $rows = @file($nativeFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $annotations = $annotations ?? pctHistoryAnnotations();
    $replacements = [];
    $undatedAction = [];
    $replacedRows = [];
    foreach ($annotations as $entry) {
        if (!is_string($entry['row'] ?? null) || !is_int($entry['finish'] ?? null)
            || !is_string($entry['action'] ?? null)) continue;
        $key = $entry['finish'] . '|' . $entry['action'];
        $replacements[$key] = $entry['row'];
        $undatedAction[$entry['finish']][] = $key;
        if (is_string($entry['source'] ?? null)) $replacedRows[$entry['source']] = true;
    }
    foreach ($rows as $index => $row) {
        $hash = hash('sha256', trim($row));
        if (isset($replacedRows[$hash]) || !empty($annotations['hide:' . $hash]['hide'])) {
            unset($rows[$index]);
            continue;
        }
        $fields = explode('|', $row);
        if (count($fields) < 5 || count($fields) > 7) continue;
        $finish = pctHistoryTimestamp($fields[0]);
        $action = trim($fields[5] ?? '');
        $key = $finish . '|' . $action;
        if ($action === '' && count($undatedAction[$finish] ?? []) === 1) $key = $undatedAction[$finish][0];
        if (isset($replacements[$key])) {
            $rows[$index] = $replacements[$key];
            unset($replacements[$key]);
        }
    }
    $rows = array_values(array_merge($rows, $replacements));
    $dates = array_map(static function ($row) { return (int)pctHistoryTimestamp(explode('|', $row, 2)[0]); }, $rows);
    $order = array_keys($rows);
    array_multisort($dates, SORT_ASC, SORT_NUMERIC, $order, SORT_ASC, SORT_NUMERIC, $rows);
    return $rows;
}
