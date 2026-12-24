<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

const PCT_ASSISTANT_HISTORY_LIMIT = 25;
const PCT_ASSISTANT_HISTORY_BYTES = 65536;

function pctAssistantSectorList(array $row) {
    if (!is_array($row['sectors']) || count($row['sectors']) > 32
        || array_values($row['sectors']) !== $row['sectors']) return false;
    foreach ($row['sectors'] as $sector) {
        if (!is_int($sector) || $sector < $row['startSector'] || $sector >= $row['endSector']) return false;
    }
    return true;
}

function pctAssistantRecordId($value) {
    return is_string($value) && preg_match('/^[0-9a-f]{32}$/D', $value);
}

// Whitelist the report fields. Never archive raw log lines, request data or native snapshots.
function pctAssistantRecord(array $row, $legacy = false) {
    $optional = ['requestedStart'=>null, 'startedAt'=>null, 'completedAt'=>null, 'duration'=>null,
                 'size'=>null, 'monitor'=>null, 'sectors'=>[], 'version'=>null];
    if ($legacy) $row += $optional;
    $required = ['id', 'startSector', 'endSector', 'lastSector', 'errors', 'correct', 'stopConfirmed', 'outcome'];
    if (array_diff(array_merge($required, array_keys($optional)), array_keys($row))
        || count($row) !== count($required) + count($optional)
        || !pctAssistantRecordId($row['id']) || !is_bool($row['correct']) || !is_bool($row['stopConfirmed'])
        || !in_array($row['outcome'], ['finished','error','interrupted','canceled'], true)) return false;
    foreach (['startSector', 'endSector', 'lastSector', 'errors', 'size', 'monitor'] as $key) {
        if ($row[$key] === null && !in_array($key, ['startSector', 'endSector'], true)) continue;
        if (!is_int($row[$key]) || $row[$key] < 0) return false;
    }
    if ($row['startSector'] % PCT_PARTIAL_SECTOR_ALIGNMENT !== 0 || $row['startSector'] >= $row['endSector']
        || ($row['size'] !== null && ($row['size'] > intdiv(PHP_INT_MAX, 2)
            || $row['endSector'] > $row['size'] * 2 || $row['lastSector'] > $row['size'] * 2))
        || ($row['monitor'] !== null && ($row['monitor'] < 1 || $row['monitor'] > 59))
        || ($row['version'] !== null && !pctValidatedVersion($row['version']))
        || !pctAssistantSectorList($row)) return false;
    $metadata = pctPartialResultMetadata($row, true);
    return $legacy || $metadata === $row ? $metadata : false;
}

// Comparisons are derived from retained records so a deletion also removes its metrics.
function pctAssistantComparisons(array $rows) {
    $older = [];
    for ($i = count($rows) - 1; $i >= 0; --$i) {
        $row = $rows[$i];
        $rows[$i]['previous'] = null;
        if ($row['outcome'] !== 'finished' || $row['size'] === null) continue;
        $key = implode('|', [$row['size'], $row['startSector'], $row['endSector'], (int)$row['correct']]);
        $rows[$i]['previous'] = $older[$key] ?? null;
        $older[$key] = ['errors'=>$row['errors'], 'duration'=>$row['duration']];
    }
    return $rows;
}

// The root is still a legacy-compatible latest result. Its archive holds only older results.
function pctAssistantHistory(&$available = null) {
    $path = PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-result';
    $available = true;
    if (!file_exists($path) && !is_link($path)) return [];
    $available = false;
    if (!is_file($path) || is_link($path)) return [];
    $raw = @file_get_contents($path, false, null, 0, PCT_ASSISTANT_HISTORY_BYTES + 1);
    if ($raw === false || strlen($raw) > PCT_ASSISTANT_HISTORY_BYTES) return [];
    $latest = json_decode($raw, false, 8);
    if (!is_object($latest)) return [];
    $legacy = !property_exists($latest, 'archive') && !property_exists($latest, 'id');
    if ($legacy) {
        // Read-only migration. Keep this identifier stable until the first edit persists it.
        $latest->id = substr(hash('sha256', $raw), 0, 32);
        $latest->archive = [];
    }
    $history = $latest->archive ?? null;
    if (!is_array($history) || count($history) >= PCT_ASSISTANT_HISTORY_LIMIT) return [];
    unset($latest->archive);
    array_unshift($history, $latest);
    $rows = [];
    foreach ($history as $item) {
        $row = is_object($item) ? pctAssistantRecord((array)$item, $legacy) : false;
        if (!$row || isset($rows[$row['id']])) return [];
        $rows[$row['id']] = $row;
    }
    $available = true;
    return pctAssistantComparisons(array_values($rows));
}

// Writers hold partial.lock. A single atomic replacement updates both latest and archive.
function pctStoreAssistantHistory(array $rows) {
    $path = PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-result';
    if (!$rows) return @unlink($path);
    foreach ($rows as $index=>$row) unset($rows[$index]['previous']);
    $latest = array_shift($rows);
    $latest['archive'] = array_values($rows);
    $data = json_encode($latest);
    return $data !== false && strlen($data) <= PCT_ASSISTANT_HISTORY_BYTES
        && pctAtomicStateWrite($path, $data)
        && @file_get_contents($path, false, null, 0, strlen($data) + 1) === $data;
}

function pctAppendAssistantResult(array $result, &$inserted = null) {
    $inserted = false;
    $rows = pctAssistantHistory($available);
    if (!$available) return false;
    $result['id'] = bin2hex(random_bytes(16));
    $record = pctAssistantRecord($result);
    if (!$record) return false;
    // Cleanup can fail after a successful save. A replay of the same native run is not a new result.
    if ($record['startedAt'] !== null) {
        foreach ($rows as $row) {
            foreach (['startedAt','completedAt','size','correct','startSector','requestedStart','endSector'] as $key) {
                if ($row[$key] !== $record[$key]) continue 2;
            }
            return $row;
        }
    }
    array_unshift($rows, $record);
    $rows = array_slice($rows, 0, PCT_ASSISTANT_HISTORY_LIMIT);
    if (!pctStoreAssistantHistory($rows)) return false;
    $inserted = true;
    return pctAssistantComparisons($rows)[0];
}
