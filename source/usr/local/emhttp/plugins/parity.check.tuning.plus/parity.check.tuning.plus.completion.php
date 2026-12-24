<?php
/* Parity Check Tuning Plus completion notification coordination.
 * Copyright 2026 alexphillips-dev. Distributed under GPL version 2.
 */

function pctCompletionLock($directory) {
    $lock = @fopen($directory . '/parity.check.tuning.plus.completion.lock', 'c');
    if (!$lock) return false;
    if (!flock($lock, LOCK_EX)) { fclose($lock); return false; }
    return $lock;
}

function pctProgressNumberValid($value, $signed) {
    if (!is_string($value) || !preg_match($signed ? '/^-?[0-9]+$/D' : '/^[0-9]+$/D', $value)) return false;
    $canonical = ltrim($value, '0');
    if ($value[0] === '-') $canonical = '-'.ltrim(substr($value, 1), '0');
    return (string)(int)$value === ($canonical === '' || $canonical === '-' ? '0' : $canonical);
}

// The native snapshot and a persisted active observation must meet the same
// bounds. Terminal fields may subsequently be cleared by the driver.
function pctActiveFieldsValid($position, $size, $action, $correct) {
    return (int)$position > 0 && (int)$position <= (int)$size && in_array((int)$correct, [0, 1], true)
        && is_string($action) && preg_match('/^(?:check(?:[ \t]+[PQ]){0,2}|recon(?:[ \t]+(?:[PQ]|(?:disk|D)?[0-9]+))+|clear(?:[ \t]+(?:disk|D)?[0-9]+)*)$/D', $action);
}

/** Validate the shared progress protocol before claiming notification ownership or analysis. */
function pctProgressRecords($lines) {
    if (!is_array($lines)) return false;
    $records = [];
    foreach ($lines as $line) {
        if (trim($line) === '') continue;
        $fields = explode('|', rtrim($line, "\r\n"));
        if ($fields[0] === 'type') continue;
        if (count($fields) < 14 || count($fields) > 15 || (count($fields) === 15 && $fields[14] !== '')
            || !preg_match('/^[A-Z]+(?: [A-Z]+| \([A-Z]+\))*$/D', $fields[0])) return false;
        foreach ([2,3,4,5,6,8,9,10,11] as $index) {
            if (!pctProgressNumberValid($fields[$index], $index === 6)) return false;
        }
        if (!in_array($fields[7], ['STARTED','STOPPED'], true) || (int)$fields[2] <= 0) return false;
        if ($fields[7] === 'STARTED' && (int)$fields[9] > 0
            && !pctActiveFieldsValid($fields[9], $fields[10], $fields[12], $fields[11])) return false;
        $records[] = $fields;
    }
    return $records ?: false;
}

function pctPartialProgress(array $records) {
    foreach ($records as $record) {
        if (in_array($record[0], ['PARTIAL', 'PARTIAL STOP'], true)) return true;
    }
    return false;
}

function pctPausedTrigger(array $row) {
    return in_array($row[0], ['MANUAL','AUTOMATIC','SCHEDULED'], true) && $row[7] === 'STARTED'
        && (int)$row[8] === 0 && (int)$row[9] > 0 && (int)$row[3] > 0 && (int)$row[4] > (int)$row[3];
}

// A pause hook may precede the measured finish. Once measured, a pause ends
// active time even if cancellation or failure arrives much later.
function pctProgressSegmentEnds(array $records) {
    $ends = [];
    $paused = [];
    foreach ($records as $row) {
        $start = (int)$row[3];
        $end = (int)$row[4];
        if ($start <= 0) continue;
        $active = $row[7] === 'STARTED' && (int)$row[9] > 0;
        if ($active && (int)$row[8] > 0) unset($paused[$start]);
        if ($end <= $start) continue;
        if (pctPausedTrigger($row) || in_array($row[0], ['PAUSE','PAUSE (MANUAL)','PAUSE (RESTART)'], true)) {
            if ($active && (int)$row[8] === 0) $paused[$start] = true;
        } elseif (isset($paused[$start]) || !in_array($row[0], ['STOPPING','COMPLETED','CANCELLED'], true)) {
            continue;
        }
        $ends[$start] = max($ends[$start] ?? 0, $end);
    }
    return $ends;
}

// Startup can still expose the previous operation's terminal counters.
// Keep one definition of a checkpoint for the summary and the timeline.
function pctProgressCheckpointErrors(array $row) {
    if (pctPausedTrigger($row) || strpos($row[0], 'PAUSE') === 0
        || in_array($row[0], ['STOPPING','COMPLETED','CANCELLED'], true)) return (int)$row[5];
    if ($row[7] !== 'STARTED' || (int)$row[3] <= 0 || (int)$row[8] <= 0
        || (int)$row[9] <= 0 || (int)$row[9] > (int)$row[10]
        || ((int)$row[4] > 0 && (int)$row[4] < (int)$row[3])) return 0;
    return (int)$row[5];
}

// Counters may repeat across pauses or reset on a new segment.
function pctProgressPeakErrors(array $records) {
    $peak = 0;
    foreach ($records as $row) {
        $peak = max($peak, pctProgressCheckpointErrors($row));
    }
    return $peak;
}

function pctLastActiveProgress(array $records) {
    for ($index = count($records) - 1; $index >= 0; $index--) {
        $row = $records[$index];
        if (in_array($row[0], ['COMPLETED','CANCELLED'], true)) continue;
        if ($row[7] === 'STARTED' && (int)$row[9] > 0 && (int)$row[3] > 0) return $row;
    }
    return null;
}

// The driver may clear its terminal action, size or correction flag.
// A populated value must agree with the independent active observation.
function pctTerminalFieldsMatch($action, $size, $correct, $activeAction, $activeSize, $activeCorrect) {
    return ($action === '' || $action === $activeAction)
        && ((int)$size === 0 || (int)$size === (int)$activeSize)
        && ((int)$correct === 0 || (int)$correct === (int)$activeCorrect);
}

function pctNativeTerminalMatches(array $var, array $active) {
    $start = (int)$active[3];
    return $start > 0 && in_array($var['mdState'], ['STARTED', 'STOPPED'], true)
        && (int)$var['mdResyncPos'] === 0 && (int)$var['mdResync'] === 0
        && (int)$var['sbSynced'] === $start && (int)$var['sbSynced2'] > max($start, (int)$active[4])
        && pctTerminalFieldsMatch($var['mdResyncAction'], $var['mdResyncSize'], $var['mdResyncCorr'],
                                  $active[12], $active[10], $active[11]);
}

function pctRecordedTerminalMatches(array $row, array $active) {
    // Older journals retained the full position on successful completion.
    $full = $row[0] === 'COMPLETED' && (int)$row[6] === 0 && (int)$row[9] === (int)$active[10];
    return in_array($row[0], ['COMPLETED', 'CANCELLED'], true)
        && (int)$row[8] === 0 && ((int)$row[9] === 0 || $full)
        && (int)$row[3] === (int)$active[3] && (int)$row[4] > max((int)$row[3], (int)$active[4])
        && pctTerminalFieldsMatch($row[12], $row[10], $row[11], $active[12], $active[10], $active[11]);
}

function pctBrowserNoticePath(array $notify, $event, $timestamp) {
    $directory = $notify['path'] ?? '/tmp/notifications';
    return rtrim($directory, '/') . '/unread/' . str_replace(' ', '_', $event) . '_' . $timestamp . '.notify';
}

function pctBrowserNoticeRecorded(array $notify, array $expected, $since, $existing) {
    if ((string)($notify[$expected['importance']] ?? '') !== '1') return false;
    for ($stamp = $since; $stamp <= min(time(), $since + 5); $stamp++) {
        $path = pctBrowserNoticePath($notify, $expected['event'], $stamp);
        if ($path === $existing || !is_file($path) || is_link($path)) continue;
        $record = [];
        foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            if ($value !== '' && $value[0] === '"' && substr($value, -1) === '"') {
                $value = strtr(substr($value, 1, -1), ['\\"' => '"', '\\\\' => '\\']);
            }
            $record[$key] = $value;
        }
        if (($record['timestamp'] ?? '') === (string)$stamp && array_intersect_key($record, $expected) == $expected) return true;
    }
    return false;
}

// Keep the native monitor's notification tokens independent of display classifications.
function pctDisplayKind($action) {
    $action = trim($action);
    if (preg_match('/^recon\s+Q(?:\s|$)/', $action)) return 'paritysync';
    if (preg_match('/^check\b/', $action) && !preg_match('/^check(?:\s+[PQ](?:\s+[PQ])?)?$/D', $action)) return '';
    return pctParityKind($action);
}

function pctParityKind($action) {
    $parts = preg_split('/\s+/', trim((string)$action));
    switch ($parts[0]) {
        case 'check': return count($parts) > 1 ? 'paritycheck' : 'readcheck';
        case 'recon': return ($parts[1] ?? '') === 'P' ? 'paritysync' : 'datarebuild';
        case 'clear': return 'diskclear';
        default: return '';
    }
}

// Native monitor subjects/events are protocol strings, independent of GUI locale.
function pctNativeFinishNotice(array $arguments) {
    $options = [];
    for ($i = 0; $i < count($arguments); $i++) {
        $argument = $arguments[$i];
        if ($argument === 'add') continue;
        if (in_array($argument, ['-x', '-t', '-b'], true)) continue;
        if (!in_array($argument, ['-e', '-s', '-d', '-i', '-m', '-l', '-r'], true)
            || !isset($arguments[$i + 1]) || isset($options[$argument])) return '';
        $options[$argument] = $arguments[++$i];
    }
    $event = $options['-e'] ?? '';
    if (substr($event, 0, 7) !== 'Unraid ') return '';
    $name = substr($event, 7);
    $kind = strtolower(str_replace(['-', ' '], '', $name));
    if (!in_array($kind, ['paritycheck', 'readcheck', 'paritysync', 'datarebuild', 'diskclear', 'paritysync/datarebuild'], true)) return '';
    if (!preg_match('/^Notice \[[^\]\r\n]+\] - ' . preg_quote($name, '/') . ' finished \(([0-9]+) errors\)$/D', $options['-s'] ?? '', $match)) return null;
    $description = $options['-d'] ?? '';
    if ($description === 'Canceled') {
        $status = -4;
    } elseif (strpos($description, 'Duration: ') === 0) {
        $status = 0;
    } elseif (preg_match('/^Error code: (-?[0-9]+)$/D', $description, $code)) {
        $status = (int)$code[1];
    } else {
        return null;
    }
    return ['kind' => $kind, 'errors' => (int)$match[1], 'status' => $status];
}

function pctSameParityKind($first, $second) {
    if ($first === $second) return true;
    return $first === 'paritysync/datarebuild' && in_array($second, ['paritysync', 'datarebuild'], true);
}

function pctCompletionReceipt($directory, array $var, array $active, $status, $errors, $nativeStatus = null) {
    $action = $active[12];
    // Never hide a kernel error by trusting a contradictory plugin result.
    if (!pctNativeTerminalMatches($var, $active)
        || (int)$var['sbSyncExit'] !== (int)$status || !pctParityKind($action)) return false;
    $receipt = ['start' => (int)$var['sbSynced'], 'end' => (int)$var['sbSynced2'],
                'action' => $action, 'size' => (int)$active[10], 'correct' => (int)$active[11],
                'status' => (int)$status, 'errors' => (int)$errors, 'kind' => pctParityKind($action), 'created' => time()];
    if ($nativeStatus === 0) $receipt['nativeSuccess'] = true;
    $path = $directory . '/parity.check.tuning.plus.completion.json';
    $temporary = @tempnam($directory, '.completion-');
    if (!$temporary) return false;
    $text = json_encode($receipt) . "\n";
    $written = @file_put_contents($temporary, $text) === strlen($text) && @rename($temporary, $path);
    if (file_exists($temporary)) @unlink($temporary);
    return $written;
}

// Called under the same lock as completion analysis. Unknown state passes through.
function pctOwnsNativeFinish(array $notice, $directory, array $var, $now = null) {
    $kind = $notice['kind'];
    if (!$kind || !in_array($var['mdState'] ?? null, ['STARTED', 'STOPPED'], true)
        || ($var['mdResync'] ?? null) !== '0' || !is_string($var['mdResyncAction'] ?? null)) return false;
    foreach (['sbSynced', 'sbSynced2', 'sbSyncExit', 'sbSyncErrs', 'mdResyncPos', 'mdResyncSize', 'mdResyncCorr'] as $key) {
        if (!pctProgressNumberValid($var[$key] ?? null, $key === 'sbSyncExit')) return false;
    }
    if ((int)$var['sbSynced'] <= 0 || (int)$var['sbSynced2'] <= (int)$var['sbSynced']) return false;
    $now = $now ?? time();
    $receipt = json_decode((string)@file_get_contents($directory . '/parity.check.tuning.plus.completion.json'), true);
    $valid = is_array($receipt) && is_string($receipt['action'] ?? null)
        && pctDisplayKind($receipt['action']) !== '' && pctParityKind($receipt['action']) === ($receipt['kind'] ?? null);
    foreach (['start', 'end', 'status', 'errors', 'created', 'size', 'correct'] as $key) {
        $valid = $valid && is_int($receipt[$key] ?? null);
    }
    if ($valid && $receipt['created'] > 0 && $now >= $receipt['created']
        && $receipt['size'] > 0 && in_array($receipt['correct'], [0, 1], true)
        && $var['mdResyncPos'] === '0' && (int)$var['sbSynced'] === $receipt['start']
        && pctTerminalFieldsMatch($var['mdResyncAction'], $var['mdResyncSize'], $var['mdResyncCorr'],
                                  $receipt['action'], $receipt['size'], $receipt['correct'])
        && (int)$var['sbSynced2'] === $receipt['end'] && (int)$var['sbSyncExit'] === $receipt['status']
        // A late monitor can hold a canceled increment or read a stale success from this run.
        && ($notice['status'] === $receipt['status'] || ($notice['status'] === -4 && $receipt['status'] === 0)
            || ($notice['status'] === 0 && ($receipt['nativeSuccess'] ?? false) === true))
        && $notice['errors'] <= $receipt['errors'] && (int)$var['sbSyncErrs'] <= $receipt['errors']
        && pctSameParityKind($kind, $receipt['kind'])) return true;

    // Before successful delivery, only a confirmed, still-paused increment can
    // account for a native cancellation. Any terminal operation keeps native fallback.
    if ($notice['status'] !== -4 || $var['mdState'] !== 'STARTED' || $var['sbSyncExit'] !== '-4'
        || (int)$var['mdResyncPos'] <= 0 || (int)$var['mdResyncPos'] > (int)$var['mdResyncSize']) return false;
    $lines = @file($directory . '/parity.check.tuning.plus.progress', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $records = pctProgressRecords($lines);
    if (!$records) return false;
    // Last complete record identifies the tracked kernel increment; another run cannot borrow its ownership.
    $fields = $records[count($records) - 1];
    return preg_match('/^PAUSE(?: \((?:MANUAL|HOT)\))?$/D', $fields[0])
        && (int)$fields[3] === (int)$var['sbSynced']
        && (int)$fields[4] === (int)$var['sbSynced2']
        && (int)$fields[6] === -4 && (int)$fields[8] === 0
        && (int)$fields[9] === (int)$var['mdResyncPos']
        && (int)$fields[10] === (int)$var['mdResyncSize'] && (int)$fields[11] === (int)$var['mdResyncCorr']
        && (int)$fields[5] === (int)$var['sbSyncErrs'] && $notice['errors'] <= (int)$fields[5]
        && $fields[12] === ($var['mdResyncAction'] ?? null)
        && pctSameParityKind($kind, pctParityKind($fields[12]));
}
