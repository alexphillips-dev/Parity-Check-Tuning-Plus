<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// Parse the recorded clock fields without allowing calendar overflow or a
// timezone transition to change the date. UTC here gives a neutral clock.
function pctHistoryClock($value) {
    $date = trim($value);
    if (!preg_match('/^\d{4}\s+[A-Za-z]{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}$/D', $date)) return null;
    $clock = DateTimeImmutable::createFromFormat('!Y M j H:i:s', preg_replace('/\s+/', ' ', $date), new DateTimeZone('UTC'));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$clock || ($errors && ($errors['warning_count'] || $errors['error_count']))) return null;
    return $clock;
}

// The native PHP environment uses the server's /etc/localtime. CLI defaults
// can differ. A wall time alone cannot distinguish the two sides of a fold.
function pctHistoryTimes($value) {
    $clock = pctHistoryClock($value);
    if (!$clock) return [];
    $zone = pctScheduleNow()->getTimezone();
    $wall = $clock->getTimestamp();
    $possibilities = [];
    // Check the actual offsets in effect, including non-hour changes. A
    // skipped clock time has no matching epoch and must not roll forward.
    $transitions = $zone->getTransitions($wall - 86400, $wall + 86400);
    $offsets = $transitions ? array_unique(array_column($transitions, 'offset')) : [$zone->getOffset($clock)];
    foreach ($offsets as $offset) {
        $stamp = $wall - $offset;
        if ($zone->getOffset($clock->setTimestamp($stamp)) === $offset) $possibilities[] = $stamp;
    }
    return $possibilities;
}

function pctHistoryTimestamp($value) {
    $times = pctHistoryTimes($value);
    return count($times) === 1 ? $times[0] : false;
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
        // Retain the clock used to write the row if the server later moves
        // to another zone. Its finish epoch remains the operation identity.
        if (isset($entry['row'], $entry['action']) && is_int($entry['finish'] ?? null)) {
            $entry['utcOffset'] = pctScheduleNow($entry['finish'])->getOffset();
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
function pctHistoryCompatibleOperation(array $fields, $action, $size) {
    if (($fields[5] ?? '') !== '' && $fields[5] !== $action) return false;
    $nativeSize = $fields[6] ?? '';
    return $nativeSize === '' || $nativeSize === '0' || !$size
        || (is_numeric($nativeSize) && (float)$nativeSize === (float)$size);
}

function pctHistoryMatchesNative(array $fields, $finish, $action, $size) {
    return count($fields) >= 5 && count($fields) <= 7 && pctHistoryTimestamp($fields[0]) === $finish
        && preg_match('/^-?[0-9]+$/D', $fields[3]) && ctype_digit($fields[4])
        && pctHistoryCompatibleOperation($fields, $action, $size);
}

// A plausible conflicting row can veto power-off without being attributed
// to the run. Retain native fallback for folds and older PHP-local writers.
function pctHistoryBlocksShutdown(array $fields, $finish, $action, $size) {
    if (count($fields) < 4 || count($fields) > 7 || !pctHistoryCompatibleOperation($fields, $action, $size)) return false;
    $times = pctHistoryTimes($fields[0]);
    if (!in_array($finish, $times, true)) {
        $clock = preg_replace('/\s+/', ' ', trim($fields[0]));
        return $clock === date('Y M j H:i:s', $finish) || $clock === date('Y M d H:i:s', $finish);
    }
    return count($times) !== 1 || !preg_match('/^0+$/D', $fields[3]) || !preg_match('/^0+$/D', $fields[4] ?? '');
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

// An annotation can replace a native result only if its embedded record
// agrees with its own operation metadata and can be displayed afterwards.
function pctHistoryAnnotationValid($entry) {
    if (!is_string($entry['row'] ?? null) || !is_int($entry['finish'] ?? null) || $entry['finish'] <= 0
        || !is_string($entry['action'] ?? null) || !pctDisplayKind($entry['action'])) return false;
    $fields = array_map('trim', explode('|', $entry['row']));
    $count = count($fields);
    if ($count < 8 || $count > 10 || ($count >= 9 && $fields[5] !== $entry['action'])) return false;
    $finish = $entry['finish'];
    $clock = pctHistoryClock($fields[0]);
    if (!$clock) return false;
    if (array_key_exists('utcOffset', $entry)) {
        $offset = $entry['utcOffset'];
        if (!is_int($offset) || abs($offset) > 86400 || $clock->getTimestamp() !== $finish + $offset) return false;
    } elseif (!in_array($finish, pctHistoryTimes($fields[0]), true)
        && $clock->getTimestamp() !== $finish + (int)date('Z', $finish)) {
        // Older writers used PHP's default zone without retaining an offset.
        return false;
    }
    $data = pctHistoryRecord($entry['row'], [], $reason, true, $finish)['data'] ?? null;
    if (!$data || !$data['runtimeSeconds'] || !$data['elapsedSeconds'] || !$data['increments']
        || $data['status'] === null || $data['errors'] === null || $data['operation'] === 'partial') return false;
    $size = pctHistoryAnnotationSize($entry);
    if ((isset($entry['sizeKiB']) || isset($entry['report']['size'])) && $size === null) return false;
    if ($count === 10 && (!pctHistoryNumber($fields[6]) || ($size && (int)$fields[6] !== $size))) return false;
    return true;
}

function pctHistoryRows($nativeFile, $annotations = null, &$origins = [], &$epochs = []) {
    $rows = @file($nativeFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $annotations = $annotations ?? pctHistoryAnnotations();
    $replacements = [];
    $byFinish = [];
    $sources = [];
    $sizes = [];
    foreach ($annotations as $entry) {
        if (!pctHistoryAnnotationValid($entry)) continue;
        $key = $entry['finish'] . '|' . $entry['action'];
        $replacements[$key] = $entry['row'];
        $byFinish[$entry['finish']][] = $key;
        // Older overlays stored a single source hash or null.
        $sources[$key] = (array)($entry['source'] ?? null);
        $sizes[$key] = pctHistoryAnnotationSize($entry);
    }
    foreach ($rows as $index => $row) {
        $hash = hash('sha256', trim($row));
        $fields = array_map('trim', explode('|', $row));
        if (($annotations['hide:' . $hash]['hide'] ?? false) === true && ($fields[3] ?? '') === '-4') {
            unset($rows[$index]);
            continue;
        }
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
    // Keep the epoch with its own row, even when two Plus checks end at
    // identical local clock readings on the day the clocks go back.
    $rows = array_values($rows);
    $epochs = array_map(static function ($row) { return pctHistoryTimestamp(explode('|', $row, 2)[0]); }, $rows);
    foreach ($replacements as $key=>$row) {
        $rows[] = $row;
        $epochs[] = (int)explode('|', $key, 2)[0];
    }
    $dates = $epochs;
    foreach ($dates as $i=>$stamp) {
        if ($stamp === false) $dates[$i] = pctHistoryTimes(explode('|', $rows[$i], 2)[0])[0] ?? 0;
    }
    $order = array_keys($rows);
    array_multisort($dates, SORT_ASC, SORT_NUMERIC, $order, SORT_ASC, SORT_NUMERIC, $rows, $epochs);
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

function pctHistoryRecord($row, $waits, &$reason, $dataOnly = false, $epoch = null) {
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
    if (is_int($epoch)) {
        if (!pctHistoryClock($date)) return null;
    } else {
        $epoch = pctHistoryTimes($date)[0] ?? null;
        if ($epoch === null) return null;
    }
    $clock = pctScheduleNow($epoch);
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
        'date'=>$clock->format('Y-m-d H:i:s'), 'operation'=>$kind, 'trigger'=>$trigger, 'mode'=>$mode,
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
        'data'=>$data, 'legacy'=>$legacy, 'weekday'=>pctT($clock->format('l')), 'statusText'=>$status,
        'sizeText'=>$size ? my_scale($size*1024, $unit, -1)." $unit" : '—',
        'speedText'=>!$speed ? '—' : (is_numeric($speed)
            ? ($data['bytesPerSecond'] ? my_scale($speed, $unit, 1)." $unit/s" : '—') : $speed),
    ];
}
