<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026, alexphillips-dev.

const PCT_PARTIAL_SECTOR_FORMAT = '(0|[1-9][0-9]*)';
// Keep the form and CLI within the saved setting's 40-character limit.
const PCT_PARTIAL_PERCENT_FORMAT = '(?=.{1,40}$)(?:[0-9]+(?:\\.[0-9]*)?|\\.[0-9]+)';
const PCT_PARTIAL_SECTOR_ALIGNMENT = 8;
const PCT_ASSISTANT_RECEIPTS = '/var/run/parity.check.tuning.plus.assistant-request';
const PCT_ASSISTANT_RECEIPT_LIMIT = 64;
const PCT_ASSISTANT_RECEIPT_TTL = 300;

require_once __DIR__ . '/parity.check.tuning.plus.assistant.history.php';
require_once __DIR__ . '/parity.check.tuning.plus.assistant.syslog.php';

// A 40-character percentage can contain up to 39 fractional digits. Keep
// fixed-width decimal strings for exact comparisons, including adjacent inputs.
function pctPercentDigits($text) {
    if (preg_match('~^' . PCT_PARTIAL_PERCENT_FORMAT . '$~D', $text)) {
        [$whole, $fraction] = array_pad(explode('.', $text), 2, '');
        $digits = str_pad(ltrim($whole, '0'), 3, '0', STR_PAD_LEFT) . str_pad($fraction, 39, '0');
        if (strlen($digits) === 42 && strcmp($digits, '1' . str_repeat('0', 41)) <= 0) return $digits;
    }
    throw new InvalidArgumentException('Percentage endpoints must be between 0 and 100');
}

// Decimal multiplication avoids both floating point boundary drift and integer
// overflow. The divisor is 10^39 for the input scale times 100 for percent.
function pctPercentSector($digits, $totalSectors, $roundUp) {
    $size = (string)$totalSectors;
    $product = array_fill(0, strlen($size) + strlen($digits), 0);
    for ($i = 0; $i < strlen($size); ++$i) {
        for ($j = 0; $j < strlen($digits); ++$j) {
            $product[$i + $j + 1] += (int)$size[$i] * (int)$digits[$j];
        }
    }
    for ($i = count($product) - 1; $i > 0; --$i) {
        $product[$i - 1] += intdiv($product[$i], 10);
        $product[$i] %= 10;
    }
    $decimal = implode('', $product);
    $whole = (int)substr($decimal, 0, -41);
    return $roundUp && trim(substr($decimal, -41), '0') !== '' ? $whole + 1 : $whole;
}

/** Validate submitted values independently of the browser before invoking mdcmd. */
function pctPartialCheckRange(array $cfg, $totalSectors, &$requestedStart = null) {
    $totalSectors = (int)$totalSectors;
    if ($totalSectors <= 0) throw new InvalidArgumentException('Array size is not available');
    $type = $cfg['parityProblemPlusType'] ?? '';
    if ($type === 'sector') {
        $values = [];
        foreach (['Start', 'End'] as $edge) {
            $value = $cfg['parityProblemPlus' . $edge . 'Sector'] ?? '';
            $value = is_scalar($value) ? (string)$value : '';
            $sector = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $totalSectors]]);
            if (!preg_match('~^' . PCT_PARTIAL_SECTOR_FORMAT . '$~D', $value) || $sector === false) {
                throw new InvalidArgumentException('Sector endpoints must be whole numbers within the disk');
            }
            $values[] = $sector;
        }
        [$start, $end] = $values;
    } elseif ($type === 'percent') {
        $values = [];
        foreach (['Start', 'End'] as $edge) {
            $value = $cfg['parityProblemPlus' . $edge . 'Percent'] ?? '';
            $values[] = pctPercentDigits(is_scalar($value) ? (string)$value : '');
        }
        if (strcmp($values[1], $values[0]) <= 0) throw new InvalidArgumentException('The end point must be larger than the start');
        $start = pctPercentSector($values[0], $totalSectors, false);
        $end = pctPercentSector($values[1], $totalSectors, true);
    } else {
        throw new InvalidArgumentException('Choose sectors or percentages');
    }
    if ($end <= $start) throw new InvalidArgumentException('The end point must be larger than the start');
    $correct = $cfg['parityProblemPlusCorrect'] ?? '';
    $correct = is_scalar($correct) ? (string)$correct : '';
    if (!in_array($correct, ['0', '1'], true)) throw new InvalidArgumentException('Choose whether to write corrections');
    $requestedStart = $start;
    return ['startSector' => $start - ($start % PCT_PARTIAL_SECTOR_ALIGNMENT), 'endSector' => $end, 'correct' => $correct === '1'];
}

// Unconfirmed dispatches have no stop authority, even if a stale range survived cleanup.
function pctPartialUncertain() {
    return file_exists(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-uncertain');
}

// A resume replaces sbSynced. When both callbacks were missed, a compatible
// operation can veto full completion, but cannot inherit the old stop bounds.
function pctPossiblePartialResume(array $snapshot, $action, $size, $correct) {
    return $snapshot['mdState'] === 'STARTED' && is_string($action)
        && preg_match('/^check [PQ](?: [PQ])?$/D', $action)
        && $action === $snapshot['mdResyncAction'] && (int)$size === (int)$snapshot['mdResyncSize']
        && (int)$correct === (int)$snapshot['mdResyncCorr'];
}

function pctPartialJournal(array $snapshot, $includeResume = true) {
    $start = (int)$snapshot['sbSynced'];
    if ($start <= 0 || !is_file(PARITY_TUNING_PLUS_PROGRESS_FILE)) return false;
    $records = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
    if (!$records || !pctPartialProgress($records)) return false;
    $last = pctLastActiveProgress($records);
    if (!$last) return false;
    if ((int)$last[3] === $start) return $last;
    return $includeResume && pctPossiblePartialResume($snapshot, $last[12], $last[10], $last[11]) ? $last : false;
}

function pctPartialState() {
    if (pctPartialUncertain()) return false;
    $range = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_PARTIAL_FILE), true);
    if (!is_array($range) || !is_bool($range['correct'] ?? null)) return false;
    foreach (['startSector','endSector'] as $key) {
        if (!is_int($range[$key] ?? null) || $range[$key] < 0) return false;
    }
    foreach (['lastSector','errors','startedAt'] as $key) {
        if (isset($range[$key]) && (!is_int($range[$key]) || $range[$key] < 0)) unset($range[$key]);
    }
    foreach (['stopAccepted','stopFailed','stopAlerted'] as $key) {
        if (isset($range[$key]) && !is_bool($range[$key])) unset($range[$key]);
    }
    // Optional report data must never invalidate ownership or block finalization.
    if (isset($range['monitor']) && (!is_int($range['monitor']) || $range['monitor'] < 1 || $range['monitor'] > 59)) unset($range['monitor']);
    if (isset($range['version']) && !pctValidatedVersion($range['version'])) unset($range['version']);
    if (isset($range['sectors']) && !pctAssistantSectorList($range)) unset($range['sectors']);
    if (isset($range['lastSector']) && is_int($range['size'] ?? null) && $range['lastSector'] > $range['size'] * 2) unset($range['lastSector']);
    return $range['startSector'] % PCT_PARTIAL_SECTOR_ALIGNMENT === 0 && $range['endSector'] > $range['startSector'] ? $range : false;
}

function pctCanStartPartial() {
    global $parityTuningPlusStarted, $parityTuningPlusActive, $parityTuningPlusNoParity, $parityTuningPlusSize, $var;
    return $parityTuningPlusStarted && !$parityTuningPlusActive && (int)$var['mdResync'] === 0 && !$parityTuningPlusNoParity
        && $parityTuningPlusSize > 0 && $parityTuningPlusSize <= intdiv(PHP_INT_MAX, 2)
        && !is_file(PARITY_TUNING_PLUS_RESTART_FILE) && !is_file(PARITY_TUNING_PLUS_STOPPING_FILE);
}

function pctWritePartialState(array $range) {
    $data = json_encode($range);
    return $data !== false && pctAtomicStateWrite(PARITY_TUNING_PLUS_PARTIAL_FILE, $data);
}

function pctPartialNativeMatches(array $range, array $var) {
    $size = $range['size'] ?? 0;
    $position = (int)$var['mdResyncPos'];
    return $var['mdState'] === 'STARTED' && is_int($size) && $size > 0 && $size <= intdiv(PHP_INT_MAX, 2)
        && $range['endSector'] <= $size * 2 && $size === (int)$var['mdResyncSize']
        && $position > 0 && $position <= $size && $position >= intdiv($range['startSector'], 2)
        && (int)$var['mdResyncCorr'] === (int)$range['correct']
        && (!isset($range['action']) || $range['action'] === $var['mdResyncAction'])
        && preg_match('/^check [PQ](?: [PQ])?$/D', $var['mdResyncAction']);
}

function pctPartialMatchesIdentity(array $range, array $var) {
    return is_int($range['kernelStart'] ?? null) && $range['kernelStart'] > 0
        && $range['kernelStart'] === (int)$var['sbSynced'];
}

function pctPartialOwner(array $var) {
    $range = pctPartialState();
    return $range && pctPartialMatchesIdentity($range, $var) && pctPartialNativeMatches($range, $var) ? $range : false;
}

function pctPartialTerminal(array $range, array $var) {
    // Native termination can clear the action, mode and size together.
    return pctPartialMatchesIdentity($range, $var) && $var['mdState'] === 'STARTED'
        && (int)$var['mdResyncPos'] === 0 && (int)$var['mdResync'] === 0
        && ((int)$var['sbSynced2'] > $range['kernelStart']
            // A bounded check can start and stop in one clock second. Require
            // both our accepted stop at the bound and native cancellation.
            || ((int)$var['sbSynced2'] === $range['kernelStart'] && (int)$var['sbSyncExit'] === -4
                && !empty($range['stopAccepted']) && ($range['lastSector'] ?? 0) >= $range['endSector']))
        && ((int)$var['mdResyncSize'] === 0 || (int)$var['mdResyncSize'] === ($range['size'] ?? null))
        && ($var['mdResyncAction'] === '' || (
            (int)$var['mdResyncCorr'] === (int)$range['correct']
            && (isset($range['action']) ? $range['action'] === $var['mdResyncAction']
                : preg_match('/^check [PQ](?: [PQ])?$/D', $var['mdResyncAction']))));
}

function pctPartialNotStarted() {
    pctQueueAssistantMail(['outcome'=>'notStarted']);
    sendNotification(pctT('Partial check not started'), pctT('Start the array and wait for other array operations to finish'), 'warning');
}

function pctDiscardStoppedPartial() {
    if (!parityTuningPlusPartial()) return false;
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () {
        $state = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, false, INI_SCANNER_RAW);
        if (($state['mdState'] ?? null) !== 'STOPPED') return false;
        $range = pctPartialState();
        if ($range && isset($range['kernelStart']) && !pctStorePartialResult($range, 'interrupted', false)) return false;
        return pctClearPartialMarkers();
    }, true);
}

function pctClearPartialMarkers() {
    if (file_exists(PARITY_TUNING_PLUS_PARTIAL_FILE) && !parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE)) return false;
    return !pctPartialUncertain() || parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-uncertain');
}

// Called under partial.lock. Keep a veto on full completion independent of the
// bounds. No amount of polling can turn a missing driver receipt into permission
// to cancel. Only a terminal observation, array stop or verified new dispatch
// releases the veto, even if emhttp takes longer than the normal startup wait.
function pctGuardPartial($pending = null, $journal = null) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
    $path = PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-uncertain';
    $first = !pctPartialUncertain();
    $observed = is_int($pending['observedStart'] ?? null) ? $pending['observedStart'] : 0;
    $guard = $first ? ['previousStart'=>max($pending['previousStart'] ?? 0, max(0, $observed) - 1)]
                    : json_decode((string)@file_get_contents($path), true);
    if (!is_array($guard) || !is_int($guard['previousStart'] ?? null) || $guard['previousStart'] < 0) return false;
    $start = (int)$var['sbSynced'];
    $finish = (int)$var['sbSynced2'];
    $updated = $guard;
    if ($parityTuningPlusStateValid && $start > $guard['previousStart'] && !isset($guard['start'])
        && ($parityTuningPlusActive || $finish > $start || $journal)) {
        $action = $journal[12] ?? $var['mdResyncAction'];
        $size = (int)($journal[10] ?? $var['mdResyncSize']);
        if ($size > 0 && preg_match('/^check [PQ](?: [PQ])?$/D', $action)) {
            $updated += ['start'=>$start, 'action'=>$action, 'size'=>$size];
        }
    }
    if (($first || $updated !== $guard) && !pctAtomicStateWrite($path, json_encode($updated))) return false;
    if ($first) {
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
        sendNotification(pctT('Automatic stop unconfirmed'), pctT('Automatic stop unconfirmed. Check the operation on Main.'), 'warning');
    }
    if (!$parityTuningPlusStateValid || $var['mdState'] !== 'STARTED' || $parityTuningPlusActive
        || (int)$var['mdResync'] !== 0 || $start <= $guard['previousStart'] || $finish <= $start
        || (isset($updated['start']) && $start < $updated['start'])) return false;
    if (($updated['start'] ?? null) === $start && is_int($updated['size'] ?? null)
        && is_string($updated['action'] ?? null) && preg_match('/^check [PQ](?: [PQ])?$/D', $updated['action'])
        && !pctStoreHistoryAnnotation('partial:' . $finish . '|' . $updated['action'],
            ['partial'=>true, 'size'=>$updated['size']])) return false;
    if (parityTuningPlusProgressSave(true) && pctClearPartialMarkers()) updateCronEntries();
    return false;
}

function pctAssistantRequestIdValid($id) {
    return is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id);
}

// Writers atomically replace the RAM snapshot. Polling must never create a
// lock file or block behind a native command. Prune stale rows on the next write.
function pctAssistantReceipts() {
    $raw = @file_get_contents(PCT_ASSISTANT_RECEIPTS, false, null, 0, 16385);
    if ($raw === false || strlen($raw) > 16384) return [];
    $rows = json_decode($raw, true, 8);
    if (!is_array($rows)) return [];
    // Allow an already-open page to finish polling across a plugin update.
    if (count($rows) === 2 && pctAssistantRequestIdValid($rows['id'] ?? null) && isset($rows['status'])) {
        $rows = [$rows['id'] => ['at'=>@filemtime(PCT_ASSISTANT_RECEIPTS), 'status'=>$rows['status']]];
    }
    $now = time();
    $receipts = [];
    foreach ($rows as $id => $row) {
        if (!pctAssistantRequestIdValid($id) || !is_array($row) || !is_int($row['at'] ?? null)
            || $row['at'] <= $now - PCT_ASSISTANT_RECEIPT_TTL || $row['at'] > $now
            || !array_key_exists('status', $row) || !in_array($row['status'], [null, 0, 1, 3], true)) continue;
        $receipts[$id] = ['at'=>$row['at'], 'status'=>$row['status']];
    }
    return array_slice($receipts, -PCT_ASSISTANT_RECEIPT_LIMIT, null, true);
}

function pctPartialExitStatus($result) {
    return $result === true ? 0 : ($result === null ? 3 : 1);
}

// Internal mdcmd callbacks skip partial.lock because they run inside the native command.
function pctStartPartial(array $cfg, $saveSettings = false) {
    $dispatch = static function () use ($cfg, $saveSettings) {
        global $parityTuningPlusSize, $var;
        loadVars();
        $membership = pctAssistantParityMembership();
        pctReadPartialResult($historyAvailable);
        if ($membership === false || !$historyAvailable || !pctCanStartPartial() || parityTuningPlusPartial()
            || ($saveSettings && array_key_exists('expectedSectors', $cfg)
                && !in_array($cfg['expectedSectors'], [$parityTuningPlusSize * 2, (string)($parityTuningPlusSize * 2)], true))) {
            pctPartialNotStarted();
            return false;
        }
        try {
            $range = pctPartialCheckRange($cfg, $parityTuningPlusSize * 2, $requestedStart);
            $range['requestedStart'] = $requestedStart;
            $range['size'] = $parityTuningPlusSize;
        } catch (InvalidArgumentException $error) {
            pctQueueAssistantMail(['outcome'=>'notStarted']);
            sendNotification(pctT('Partial check not started'), pctT($error->getMessage()), 'warning');
            return false;
        }
        if (is_file(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
            parityTuningPlusProgressAnalyze();
            if (is_file(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
                pctPartialNotStarted();
                return false;
            }
        }
        $range['sectors'] = pctAssistantSectors($range);
        $range['monitor'] = (int)$GLOBALS['parityTuningPlusCfg']['parityTuningPlusMonitorPartial'];
        $range['version'] = pctValidatedVersion($GLOBALS['parityTuningPlusUnraidVersion']);
        $range['issuedAt'] = time();
        $range['previousStart'] = (int)$var['sbSynced2'] > 0 ? (int)$var['sbSynced'] : 0;
        if (!pctWritePartialState($range) || !updateCronEntries()) {
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
            pctPartialNotStarted();
            return false;
        }
        loadVars();
        if (!pctCanStartPartial() || $parityTuningPlusSize !== $range['size']
            || pctAssistantParityMembership() !== $membership) {
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
            updateCronEntries();
            pctPartialNotStarted();
            return false;
        }
        $command = pctMdCommand('check ' . ($range['correct'] ? 'correct' : 'nocorrect') . ' ' . $range['startSector'], $var, true);
        exec($command, $output, $status);
        if ($status !== 0) {
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
            updateCronEntries();
            pctPartialNotStarted();
            return false;
        }
        $native = @parse_ini_string(implode("\n", $output), false, INI_SCANNER_RAW);
        if (is_array($native) && isset($native['mdResyncPos'], $native['mdResyncSize'], $native['mdResyncCorr'], $native['mdResyncAction'],
                $native['mdState'], $native['mdResync'], $native['sbSynced']) && (int)$native['mdResync'] > 0
            && (int)$native['sbSynced'] > $range['previousStart']
            && pctPartialNativeMatches($range, $native)) {
            $range['observedStart'] = (int)$native['sbSynced'];
            $range['startedAt'] = $range['observedStart'];
            $range['action'] = $native['mdResyncAction'];
            if ($saveSettings) $range['preferences'] = pctAssistantPreferences($cfg);
            if (!pctWritePartialState($range)) return false;
        }
        loadVars();
        if (pctConfirmPartialStart($range)) return true;
        return parityTuningPlusPartial() && !$GLOBALS['parityTuningPlusActive'] ? null : false;
    };
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($cfg, $saveSettings, $dispatch) {
        if (!$saveSettings || !array_key_exists('requestId', $cfg)) return $dispatch();
        $id = $cfg['requestId'];
        if (!pctAssistantRequestIdValid($id)) return false;
        $receipts = pctAssistantReceipts();
        if (isset($receipts[$id])) return false;
        // Reserve before mdcmd. An interrupted dispatch remains unconfirmed,
        // and a retry cannot launch another operation or overwrite its result.
        $receipts[$id] = ['at'=>time(), 'status'=>null];
        $receipts = array_slice($receipts, -PCT_ASSISTANT_RECEIPT_LIMIT, null, true);
        if (!pctAtomicStateWrite(PCT_ASSISTANT_RECEIPTS, json_encode($receipts))) return false;
        $result = $dispatch();
        $receipts[$id] = ['at'=>time(), 'status'=>pctPartialExitStatus($result)];
        if (!pctAtomicStateWrite(PCT_ASSISTANT_RECEIPTS, json_encode($receipts))) {
            // The watcher still needs the actual dispatch result.
            parityTuningPlusLoggerDebug('Assistant request result could not be saved');
        }
        return $result;
    });
}

function pctConfirmPartialStart(array $range) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
    if (!is_int($range['observedStart'] ?? null)) return pctGuardPartial($range);
    if (!$parityTuningPlusStateValid) return false;
    $matchingStart = (int)$var['sbSynced'] === $range['observedStart']
        && $range['observedStart'] > $range['previousStart'];
    if ($matchingStart) {
        // emhttp may first publish this driver receipt after a pause or even after termination.
        $range['kernelStart'] = $range['observedStart'];
        $terminal = pctPartialTerminal($range, $var);
        // A contradictory snapshot of this exact start must not arm a full-check shutdown.
        if (!$terminal && !pctPartialNativeMatches($range, $var)) return false;
    } elseif (!$parityTuningPlusActive && time() - $range['issuedAt'] < 30) {
        return false;
    } elseif ((int)$var['sbSynced'] < $range['observedStart']
        || pctPossiblePartialResume($var, $range['action'] ?? null, $range['size'] ?? null, $range['correct'])) {
        // A stale snapshot or missed resume cannot prove the driver's
        // acknowledged operation never ran.
        return pctGuardPartial($range);
    } else {
        parityTuningPlusLoggerDebug('Assistant start did not reach the requested native mode, size or offset');
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
        updateCronEntries();
        pctPartialNotStarted();
        return false;
    }
    $range['action'] = $range['action'] ?? $var['mdResyncAction'];
    $range = pctPartialObservation($range, $var);
    if (!$terminal && (int)$var['mdResync'] === 0) {
        $range['pausedAt'] = (int)$var['sbSynced2'];
        $range['pausedPosition'] = (int)$var['mdResyncPos'];
    }
    $preferences = $range['preferences'] ?? null;
    unset($range['issuedAt'], $range['previousStart'], $range['observedStart'], $range['preferences']);
    if (!pctWritePartialState($range)) return false;
    if (is_array($preferences) && !pctSaveAssistantSettings($preferences, $range)) {
        parityTuningPlusLogger('Assistant check confirmed but preferences could not be saved');
    }
    if ($terminal) return pctFinishPartial($range);
    pctSetOperationTrigger('PARTIAL');
    parityTuningPlusProgressWrite('PARTIAL', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
    $mode = $range['correct'] ? pctT('Correcting') : pctT('Non-Correcting');
    sendNotification(sprintf(pctT('Partial parity check (%s)'), $mode), pctPartialRangeText($range));
    if (!isset($range['pausedAt']) && $range['lastSector'] >= $range['endSector']) pctCheckPartialBound($range);
    return true;
}

// partial.lock is held. Release the driver lock before any bound-stop command.
function pctRebindPartial(array $range, $dispatch) {
    return pctWithStateLock(PCT_PLUS_MDCMD_LOCK, static function () use ($range, $dispatch) {
        global $var, $parityTuningPlusActive;
        loadVars();
        if (!pctCurrentDispatch($dispatch) || !$parityTuningPlusActive || (int)$var['mdResync'] <= 0
            || (int)$var['sbSynced2'] !== 0 || !pctPartialNativeMatches($range, $var)
            || pctPartialState() !== $range || !empty($range['stopAccepted'])) return false;
        $before = getenv('PCT_PLUS_RESUME_FROM');
        $startKey = isset($range['kernelStart']) ? 'kernelStart' : 'observedStart';
        $start = $range[$startKey] ?? null;
        if (!is_int($start) || $start <= 0 || !isset($range['action'])) return false;
        if ($startKey === 'observedStart' && ($before === false || $start <= $range['previousStart'])) return false;
        if ($before !== false) {
            $fields = explode('|', $before);
            if (count($fields) !== 6 || !ctype_digit($fields[0]) || !ctype_digit($fields[1])
                || !ctype_digit($fields[5]) || (int)$fields[0] !== $start
                || $fields[2] !== $range['action'] || $fields[3] !== (string)$range['size']
                || $fields[4] !== (string)(int)$range['correct']) return false;
            $pausedAt = (int)$fields[1];
            $position = (int)$fields[5];
        } else {
            // Callbacks from an older wrapper can only use an already observed pause.
            $pausedAt = $range['pausedAt'] ?? null;
            $position = $range['pausedPosition'] ?? null;
        }
        if (!is_int($pausedAt) || $pausedAt <= $start || (int)$var['sbSynced'] < $pausedAt
            || !is_int($position) || $position <= 0 || $position > $range['size']
            || $position < intdiv($range['startSector'], 2)
            || (int)$var['mdResyncPos'] < $position - $position % 4) return false;
        $range[$startKey] = (int)$var['sbSynced'];
        unset($range['pausedAt'], $range['pausedPosition']);
        return pctWritePartialState($range) ? $range : false;
    });
}

// The normal cron monitor remains responsible for recovery, thermal policy and retries.
// Watch only a captured driver start. The token binds this process to immutable bounds.
const PCT_PARTIAL_WATCH = '/var/run/parity.check.tuning.plus.partial-watch';
function pctPartialWatchKey($range) {
    $start = $range['kernelStart'] ?? $range['observedStart'] ?? null;
    if (!is_int($start) || $start <= 0 || !is_int($range['size'] ?? null) || !is_string($range['action'] ?? null)
        || isset($range['pausedAt']) || !empty($range['stopAccepted']) || !empty($range['stopFailed'])) return '';
    return hash('sha256', json_encode([$start, $range['size'], $range['action'], $range['correct'],
        $range['startSector'], $range['endSector']]));
}

function pctPartialWatchReady() {
    clearstatcache(true);
    return !is_file(PARITY_TUNING_PLUS_STOPPING_FILE) && !is_file(PARITY_TUNING_PLUS_RESTART_FILE)
        && is_file(PARITY_TUNING_PLUS_PHP_FILE) && is_file(PARITY_TUNING_PLUS_VERSION_FILE)
        && is_link('/usr/local/sbin/mdcmd')
        && @readlink('/usr/local/sbin/mdcmd') === PARITY_TUNING_PLUS_EMHTTP_DIR . '/' . PARITY_TUNING_PLUS_PLUGIN . '.mdcmd'
        && is_executable('/usr/local/sbin/mdcmd');
}

function pctPartialWatchActive(array $range) {
    $key = pctPartialWatchKey($range);
    if (!$key || !($lock = @fopen(PCT_PARTIAL_WATCH, 'r'))) return false;
    try {
        return !flock($lock, LOCK_SH | LOCK_NB, $busy) && $busy && fread($lock, 65) === $key;
    } finally {
        fclose($lock);
    }
}

// Called after releasing the partial lock. Neither a browser session nor its polling
// is required. A failed launch leaves the existing cron job and marker untouched.
function pctLaunchPartialWatch() {
    if (PHP_SAPI !== 'cli' || !function_exists('exec') || !pctPartialWatchReady()) return;
    $range = pctPartialState();
    $key = pctPartialWatchKey($range);
    if (!$key || pctPartialWatchActive($range)) return;
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(PARITY_TUNING_PLUS_PHP_FILE)
        .' partial-watch '.escapeshellarg($key).' </dev/null >/dev/null 2>&1 &');
}

function pctWatchPartial($key) {
    global $var, $parityTuningPlusStateValid;
    if (!preg_match('/^[a-f0-9]{64}$/D', $key) || !pctPartialWatchReady()
        || pctPartialWatchKey(pctPartialState()) !== $key) return;
    $version = @file_get_contents(PARITY_TUNING_PLUS_VERSION_FILE);
    if (!$version || !($lock = @fopen(PCT_PARTIAL_WATCH, 'c+'))) return;
    try {
        // A previous run can take one more sample to notice its replacement.
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            sleep(1);
            if (!flock($lock, LOCK_EX | LOCK_NB)) return;
        }
        if (!ftruncate($lock, 0) || fwrite($lock, $key) !== strlen($key) || !fflush($lock)) return;
        $deadline = hrtime(true) + 86400 * 1000000000;
        $peak = 0;
        do {
            if (!pctPartialWatchReady() || @file_get_contents(PARITY_TUNING_PLUS_VERSION_FILE) !== $version) return;
            $range = pctPartialState();
            if (pctPartialWatchKey($range) !== $key) return;
            loadVars();
            if (!$parityTuningPlusStateValid) return;
            $pending = !isset($range['kernelStart']);
            // emhttp can publish the start timestamp before the first positive position.
            if ($pending && (int)$var['mdResyncPos'] === 0) {
                if (!is_int($range['issuedAt'] ?? null) || time()-$range['issuedAt'] >= 30
                    || $var['mdState'] !== 'STARTED') return;
            } else {
                if (!pctPartialNativeMatches($range, $var) || (int)$var['mdResync'] <= 0
                    || ($pending ? (int)$var['sbSynced'] !== $range['observedStart'] : !pctPartialMatchesIdentity($range, $var))) return;
                $peak = max($peak, pctPartialObservation($range, $var)['errors'] ?? 0);
                if ($pending || $peak > ($range['errors'] ?? 0) || (int)$var['mdResyncPos'] * 2 >= $range['endSector']) {
                    // Never sleep with the operation lock held between samples. Reload
                    // identity, position and settings under it before any transition.
                    $again = pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($key, $version, $peak) {
                        global $var, $parityTuningPlusStateValid, $parityTuningPlusCfg;
                        if (!pctPartialWatchReady() || @file_get_contents(PARITY_TUNING_PLUS_VERSION_FILE) !== $version) return false;
                        $range = pctPartialState();
                        loadVars();
                        if (!$parityTuningPlusStateValid || pctPartialWatchKey($range) !== $key
                            || !pctPartialNativeMatches($range, $var) || (int)$var['mdResync'] <= 0) return false;
                        $parityTuningPlusCfg = pctLoadConfig();
                        if (!isset($range['kernelStart'])) {
                            if (!is_int($range['previousStart'] ?? null) || !is_int($range['issuedAt'] ?? null)
                                || (int)$var['sbSynced'] !== $range['observedStart']) return false;
                            return pctConfirmPartialStart($range);
                        }
                        if (!pctPartialMatchesIdentity($range, $var)) return false;
                        $reached = (int)$var['mdResyncPos'] * 2 >= $range['endSector'];
                        if ($peak > ($range['errors'] ?? 0)) {
                            $updated = pctPartialObservation($range, $var);
                            $updated['errors'] = max($updated['errors'] ?? 0, $peak);
                            if (pctWritePartialState($updated)) $range = $updated;
                        }
                        if (!$reached) return true;
                        pctCheckPartialBound($range);
                        return false;
                    });
                    if (!$again) return;
                }
            }
            sleep(1);
        } while (hrtime(true) < $deadline);
    } finally {
        fclose($lock);
    }
}

function pctMonitorPartial($resumeDispatch = null, $newCheckDispatch = null) {
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($resumeDispatch, $newCheckDispatch) {
        global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
        loadVars();
        if (!$parityTuningPlusStateValid) return false;
        $range = pctPartialState();
        $journal = (!$range || $newCheckDispatch !== null) ? pctPartialJournal($var, $newCheckDispatch === null) : false;
        if (!$journal && !parityTuningPlusPartial()) return false;
        if ($newCheckDispatch !== null && (!pctCurrentDispatch($newCheckDispatch) || !$parityTuningPlusActive
            || $journal || ($range && (pctPartialMatchesIdentity($range, $var)
                || ($range['observedStart'] ?? null) === (int)$var['sbSynced'])))) return false;
        if (!$range && $newCheckDispatch === null) return pctGuardPartial(null, $journal);
        if ($range && !isset($range['kernelStart']) && is_int($range['issuedAt'] ?? null)
            && is_int($range['previousStart'] ?? null) && $newCheckDispatch === null) {
            // A resume hook may arrive before emhttp ever exposed the initial running or paused state.
            if ($resumeDispatch) $range = pctRebindPartial($range, $resumeDispatch) ?: $range;
            return pctConfirmPartialStart($range);
        }
        if ($range && pctPartialTerminal($range, $var)) return pctFinishPartial($range);
        if ($range && isset($range['kernelStart']) && $parityTuningPlusActive && pctPartialNativeMatches($range, $var)) {
            if (pctPartialMatchesIdentity($range, $var) && (int)$var['mdResync'] === 0) {
                $paused = ['pausedAt'=>(int)$var['sbSynced2'], 'pausedPosition'=>(int)$var['mdResyncPos']]
                    + pctPartialObservation($range, $var);
                if ($paused !== $range) pctWritePartialState($paused);
                return false;
            }
            if ($newCheckDispatch === null && !pctPartialMatchesIdentity($range, $var) && ($resumeDispatch !== null || isset($range['pausedAt']))) {
                $resumed = $resumeDispatch ? pctRebindPartial($range, $resumeDispatch) : false;
                // Hold an ambiguous continuation without stopping it or claiming a full check.
                if (!$resumed) {
                    if (!isset($range['pausedAt'])) $range['pausedAt'] = 0;
                    pctAlertPartialStop($range);
                    return false;
                }
                $range = $resumed;
                parityTuningPlusProgressWrite('RESUME', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
            }
        }
        if (!$range || !pctPartialMatchesIdentity($range, $var)
            || ($parityTuningPlusActive && !pctPartialNativeMatches($range, $var))) {
            if ($newCheckDispatch === null) {
                $journal = pctPartialJournal($var);
                if ($journal || !is_int($range['kernelStart'] ?? null) || pctPartialMatchesIdentity($range, $var)
                    || pctPossiblePartialResume($var, $range['action'] ?? null, $range['size'] ?? null, $range['correct'])) {
                    return pctGuardPartial(null, $journal);
                }
            }
            if (!parityTuningPlusProgressSave(true)) return false;
            // Keep the marker for retry only when it cannot obscure a replacement operation.
            if ($range && isset($range['kernelStart']) && !pctStorePartialResult($range, 'interrupted', false)
                && !$parityTuningPlusActive) return false;
            if (!pctClearPartialMarkers()) return false;
            updateCronEntries();
            return false;
        }
        return pctCheckPartialBound($range);
    });
}

// Only called on verified observations of this operation. Never sum cumulative counters.
function pctPartialObservation(array $range, array $var) {
    foreach (['lastSector', 'errors'] as $key) {
        if (!is_int($range[$key] ?? null) || $range[$key] < 0) unset($range[$key]);
    }
    if ((int)$var['mdResyncPos'] > 0) {
        $range['lastSector'] = max((int)$var['mdResyncPos'] * 2, $range['lastSector'] ?? 0);
    }
    // A stale finish from an earlier run can carry that run's error count.
    if ((int)$var['sbSynced2'] === 0 || (int)$var['sbSynced2'] >= (int)$var['sbSynced']) {
        $range['errors'] = max((int)$var['sbSyncErrs'], $range['errors'] ?? 0);
    }
    return $range;
}

function pctCheckpointPartial(array $snapshot) {
    pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($snapshot) {
        $range = pctPartialOwner($snapshot);
        if (!$range) return;
        $updated = pctPartialObservation($range, $snapshot);
        if ($updated !== $range) pctWritePartialState($updated);
    });
}

// The caller holds partial.lock and has confirmed the same native operation.
function pctCheckPartialBound(array $range) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
    if (!$parityTuningPlusActive || pctPartialState() !== $range) return false;
    $position = (int)$var['mdResyncPos'] * 2;
    $updated = pctPartialObservation($range, $var);
    if ($updated !== $range && pctWritePartialState($updated)) $range = $updated;
    if ($position < $range['endSector']) return false;

    exec(pctMdCommand('nocheck', $var), $output, $status);
    if ($status === 0) {
        $range['lastSector'] = max($position, $range['lastSector'] ?? 0);
        $range['stopAccepted'] = true;
        unset($range['stopFailed']);
        pctWritePartialState($range);
    } elseif (empty($range['stopFailed'])) {
        $range['stopFailed'] = true;
        if (!empty($range['stopAlerted'])) pctWritePartialState($range);
        else pctAlertPartialStop($range);
    }
    loadVars(3);
    if (!$parityTuningPlusStateValid || !pctPartialTerminal($range, $var)) {
        if ($status === 0) pctAlertPartialStop($range);
        return false;
    }
    return pctFinishPartial($range);
}

// Alert once per observed incident. Keep retrying only under verified ownership.
function pctAlertPartialStop(array $range) {
    if (!empty($range['stopAlerted'])) return;
    $range['stopAlerted'] = true;
    if (pctWritePartialState($range)) pctQueueAssistantMail(['outcome'=>'stopUnconfirmed'] + $range);
}

function pctFinishPartial(array $range) {
    global $var;
    $status = (int)$var['sbSyncExit'];
    // A deferred History write may be retried after the native error counter resets.
    $updated = pctPartialObservation($range, $var);
    if ($updated !== $range) pctWritePartialState($updated);
    $range = $updated;
    $errors = $range['errors'];
    $mode = $range['correct'] ? pctT('Correcting') : pctT('Non-Correcting');
    $complete = $status === 0 || ($status === -4 && !empty($range['stopAccepted']));
    // Native History may be appended after this callback. Keep the raw log untouched.
    $finish = (int)$var['sbSynced2'];
    if (!empty($range['action']) && !pctStoreHistoryAnnotation('partial:' . $finish . '|' . $range['action'],
        ['partial' => true, 'size' => $range['size']])) return false;
    // A retry after an archive write failure must preserve the full saved journal.
    $tail = explode('|', (string)pctLastProgressLine(PARITY_TUNING_PLUS_PROGRESS_SAVE));
    if (is_file(PARITY_TUNING_PLUS_PROGRESS_FILE) || $tail[0] !== 'PARTIAL STOP'
        || (int)($tail[3] ?? 0) !== $range['kernelStart'] || (int)($tail[4] ?? 0) !== $finish) {
        if (parityTuningPlusProgressWrite('PARTIAL STOP', PARITY_TUNING_PLUS_PROGRESS_FILE, $var) === false
            || !parityTuningPlusProgressSave()) return false;
    }
    if (!pctStorePartialResult($range, $complete ? 'finished' : ($status === -4 ? 'canceled' : 'error'),
        !empty($range['stopAccepted']), $finish)) return false;
    $subject = $complete ? sprintf(pctT('Completed partial check (%s)'), $mode)
                         : ($status === -4 ? pctT('canceled') : pctT('exit code') . ' ' . $status);
    sendNotification($subject, pctPartialRangeText($range) . ' ' . pctT('Errors') . ' ' . $errors,
        $complete && $errors === 0 ? 'normal' : 'warning');
    parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
    updateCronEntries();
    return true;
}

function pctPartialRequestedStart(array $result) {
    $requested = $result['requestedStart'] ?? null;
    return is_int($requested) && $requested >= $result['startSector']
        && $requested - $result['startSector'] < PCT_PARTIAL_SECTOR_ALIGNMENT
        && $requested < $result['endSector'] ? $requested : null;
}

function pctPartialResultMetadata(array $result, $archived = false) {
    $result['requestedStart'] = pctPartialRequestedStart($result);
    foreach (['startedAt', 'completedAt'] as $key) {
        $stamp = $result[$key] ?? null;
        $result[$key] = is_int($stamp) && $stamp > 0 && ($archived || $stamp <= time()) ? $stamp : null;
    }
    if ($result['outcome'] === 'interrupted' || $result['completedAt'] <= $result['startedAt']) {
        $result['completedAt'] = null;
    }
    $result['duration'] = isset($result['startedAt'], $result['completedAt'])
        ? $result['completedAt'] - $result['startedAt'] : null;
    return $result;
}

function pctStorePartialResult(array $range, $outcome, $stopped, $completedAt = null) {
    $result = pctPartialResultMetadata([
        'startSector' => $range['startSector'], 'endSector' => $range['endSector'], 'correct' => $range['correct'],
        'lastSector' => $range['lastSector'] ?? null, 'outcome' => $outcome, 'stopConfirmed' => (bool)$stopped,
        'errors' => $range['errors'] ?? null, 'requestedStart' => $range['requestedStart'] ?? null,
        'startedAt' => $range['startedAt'] ?? null, 'completedAt' => $completedAt,
    ]);
    $result += ['size'=>$range['size'] ?? null, 'monitor'=>$range['monitor'] ?? null,
        'sectors'=>$range['sectors'] ?? [], 'version'=>$range['version'] ?? null];
    $saved = pctAppendAssistantResult($result, $inserted);
    if (!$saved) {
        parityTuningPlusLogger('Unable to save the Assistant result');
        return false;
    }
    if ($inserted) pctQueueAssistantMail($saved);
    return true;
}

function pctReadPartialResult(&$available = null) {
    $history = pctAssistantHistory($available);
    return $history[0] ?? null;
}

function pctPartialRangeText(array $range) {
    return pctT('Range') . ': ' . pctT('Sectors') . ' ' . $range['startSector'] . '-' . $range['endSector'];
}
