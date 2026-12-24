<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026, alexphillips-dev.

const PCT_PARTIAL_SECTOR_FORMAT = '(0|[1-9][0-9]*)';
// Keep the form and CLI within the saved setting's 40-character limit.
const PCT_PARTIAL_PERCENT_FORMAT = '(?=.{1,40}$)(?:[0-9]+(?:\\.[0-9]*)?|\\.[0-9]+)';
const PCT_PARTIAL_SECTOR_ALIGNMENT = 8;

/** Validate submitted values independently of the browser before invoking mdcmd. */
function pctPartialCheckRange(array $cfg, $totalSectors) {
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
            $value = is_scalar($value) ? (string)$value : '';
            if (!preg_match('~^' . PCT_PARTIAL_PERCENT_FORMAT . '$~D', $value)
                || !is_finite((float)$value) || (float)$value > 100) {
                throw new InvalidArgumentException('Percentage endpoints must be between 0 and 100');
            }
            $values[] = (float)$value;
        }
        if ($values[1] <= $values[0]) throw new InvalidArgumentException('The end point must be larger than the start');
        $start = (int)floor($values[0] / 100 * $totalSectors);
        $end = (int)ceil($values[1] / 100 * $totalSectors);
    } else {
        throw new InvalidArgumentException('Choose sectors or percentages');
    }
    if ($end <= $start) throw new InvalidArgumentException('The end point must be larger than the start');
    $correct = $cfg['parityProblemPlusCorrect'] ?? '';
    $correct = is_scalar($correct) ? (string)$correct : '';
    if (!in_array($correct, ['0', '1'], true)) throw new InvalidArgumentException('Choose whether to write corrections');
    return ['startSector' => $start - ($start % PCT_PARTIAL_SECTOR_ALIGNMENT), 'endSector' => $end, 'correct' => $correct === '1'];
}

function pctPartialState() {
    $range = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_PARTIAL_FILE), true);
    if (!is_array($range) || !is_bool($range['correct'] ?? null)) return false;
    foreach (['startSector','endSector'] as $key) {
        if (!is_int($range[$key] ?? null) || $range[$key] < 0) return false;
    }
    return $range['startSector'] % PCT_PARTIAL_SECTOR_ALIGNMENT === 0 && $range['endSector'] > $range['startSector'] ? $range : false;
}

function pctCanStartPartial() {
    global $parityTuningPlusStarted, $parityTuningPlusActive, $parityTuningPlusNoParity, $parityTuningPlusSize, $var;
    return $parityTuningPlusStarted && !$parityTuningPlusActive && (int)$var['mdResync'] === 0 && !$parityTuningPlusNoParity
        && $parityTuningPlusSize > 0 && $parityTuningPlusSize <= intdiv(PHP_INT_MAX, 2)
        && !is_file(PARITY_TUNING_PLUS_RESTART_FILE);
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
        && (int)$var['sbSynced2'] > $range['kernelStart']
        && ((int)$var['mdResyncSize'] === 0 || (int)$var['mdResyncSize'] === ($range['size'] ?? null))
        && ($var['mdResyncAction'] === '' || (
            (int)$var['mdResyncCorr'] === (int)$range['correct']
            && (isset($range['action']) ? $range['action'] === $var['mdResyncAction']
                : preg_match('/^check [PQ](?: [PQ])?$/D', $var['mdResyncAction']))));
}

function pctPartialNotStarted() {
    sendNotification(pctT('Partial check not started'), pctT('Start the array and wait for other array operations to finish'), 'warning');
}

function pctDiscardStoppedPartial() {
    if (!parityTuningPlusPartial()) return false;
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () {
        $state = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, false, INI_SCANNER_RAW);
        if (($state['mdState'] ?? null) !== 'STOPPED') return false;
        $range = pctPartialState();
        if ($range && isset($range['kernelStart'])) pctStorePartialResult($range, 'interrupted', false);
        return parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
    }, true);
}

// Internal mdcmd callbacks skip partial.lock because they run inside the native command.
function pctStartPartial(array $cfg) {
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($cfg) {
        global $parityTuningPlusSize, $var;
        loadVars();
        if (!pctCanStartPartial() || parityTuningPlusPartial()) {
            pctPartialNotStarted();
            return false;
        }
        try {
            $range = pctPartialCheckRange($cfg, $parityTuningPlusSize * 2);
        } catch (InvalidArgumentException $error) {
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
        $range['size'] = $parityTuningPlusSize;
        $range['issuedAt'] = time();
        $range['previousStart'] = (int)$var['sbSynced2'] > 0 ? (int)$var['sbSynced'] : 0;
        if (!pctWritePartialState($range) || !updateCronEntries()) {
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
            pctPartialNotStarted();
            return false;
        }
        loadVars();
        if (!pctCanStartPartial() || $parityTuningPlusSize !== $range['size']) {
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
            $range['action'] = $native['mdResyncAction'];
            if (!pctWritePartialState($range)) return false;
        }
        loadVars();
        if (pctConfirmPartialStart($range)) return true;
        return is_file(PARITY_TUNING_PLUS_PARTIAL_FILE) && !$GLOBALS['parityTuningPlusActive'] ? null : false;
    });
}

function pctConfirmPartialStart(array $range) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
    if (!$parityTuningPlusStateValid) return false;
    $matchingStart = is_int($range['observedStart'] ?? null) && (int)$var['sbSynced'] === $range['observedStart']
        && $range['observedStart'] > $range['previousStart'];
    if ($matchingStart) {
        // emhttp may first publish this driver receipt after a pause or even after termination.
        $range['kernelStart'] = $range['observedStart'];
        if (pctPartialTerminal($range, $var)) {
            $range['action'] = $range['action'] ?? $var['mdResyncAction'];
            return pctFinishPartial($range);
        }
        // A contradictory snapshot of this exact start must not arm a full-check shutdown.
        if (!pctPartialNativeMatches($range, $var)) return false;
    } elseif (!$parityTuningPlusActive && time() - $range['issuedAt'] < 30) {
        return false;
    } else {
        parityTuningPlusLoggerDebug('Assistant start did not reach the requested native mode, size or offset');
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
        updateCronEntries();
        pctPartialNotStarted();
        return false;
    }
    $range['action'] = $var['mdResyncAction'];
    $range['lastSector'] = (int)$var['mdResyncPos'] * 2;
    if ((int)$var['mdResync'] === 0) {
        $range['pausedAt'] = (int)$var['sbSynced2'];
        $range['pausedPosition'] = (int)$var['mdResyncPos'];
    }
    unset($range['issuedAt'], $range['previousStart'], $range['observedStart']);
    if (!pctWritePartialState($range)) return false;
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

function pctMonitorPartial($resumeDispatch = null, $newCheckDispatch = null) {
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($resumeDispatch, $newCheckDispatch) {
        global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
        loadVars();
        if (!$parityTuningPlusStateValid || !parityTuningPlusPartial()) return false;
        $range = pctPartialState();
        if ($range && !isset($range['kernelStart']) && is_int($range['issuedAt'] ?? null)
            && is_int($range['previousStart'] ?? null)) {
            // A resume hook may arrive before emhttp ever exposed the initial running or paused state.
            if ($resumeDispatch) $range = pctRebindPartial($range, $resumeDispatch) ?: $range;
            return pctConfirmPartialStart($range);
        }
        if ($newCheckDispatch !== null && (!pctCurrentDispatch($newCheckDispatch) || !$parityTuningPlusActive
            || ($range && pctPartialMatchesIdentity($range, $var)))) return false;
        if ($range && pctPartialTerminal($range, $var)) return pctFinishPartial($range);
        if ($range && isset($range['kernelStart']) && $parityTuningPlusActive && pctPartialNativeMatches($range, $var)) {
            if (pctPartialMatchesIdentity($range, $var) && (int)$var['mdResync'] === 0) {
                $paused = ['pausedAt'=>(int)$var['sbSynced2'], 'pausedPosition'=>(int)$var['mdResyncPos']] + $range;
                if ($paused !== $range) pctWritePartialState($paused);
                return false;
            }
            if ($newCheckDispatch === null && !pctPartialMatchesIdentity($range, $var) && ($resumeDispatch !== null || isset($range['pausedAt']))) {
                $resumed = $resumeDispatch ? pctRebindPartial($range, $resumeDispatch) : false;
                // Hold an ambiguous continuation without stopping it or claiming a full check.
                if (!$resumed) {
                    if (!isset($range['pausedAt'])) pctWritePartialState(['pausedAt'=>0] + $range);
                    return false;
                }
                $range = $resumed;
                parityTuningPlusProgressWrite('RESUME', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
            }
        }
        if (!$range || !pctPartialMatchesIdentity($range, $var)
            || ($parityTuningPlusActive && !pctPartialNativeMatches($range, $var))) {
            if (!parityTuningPlusProgressSave(true)) return false;
            if ($range && isset($range['pausedAt'])) pctStorePartialResult($range, 'interrupted', false);
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
            updateCronEntries();
            return false;
        }
        return pctCheckPartialBound($range);
    });
}

// The caller holds partial.lock and has confirmed the same native operation.
function pctCheckPartialBound(array $range) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusActive;
    if (!$parityTuningPlusActive || pctPartialState() !== $range) return false;
    $position = (int)$var['mdResyncPos'] * 2;
    if ($position > ($range['lastSector'] ?? -1)) {
        $updated = $range;
        $updated['lastSector'] = $position;
        if (pctWritePartialState($updated)) $range = $updated;
    }
    if ($position < $range['endSector']) return false;

    exec(pctMdCommand('nocheck', $var), $output, $status);
    if ($status === 0) {
        $range['lastSector'] = max($position, $range['lastSector'] ?? 0);
        $range['stopAccepted'] = true;
        pctWritePartialState($range);
    }
    loadVars(3);
    if (!$parityTuningPlusStateValid || !pctPartialTerminal($range, $var)) return false;
    return pctFinishPartial($range);
}

function pctFinishPartial(array $range) {
    global $var;
    $status = (int)$var['sbSyncExit'];
    $errors = (int)$var['sbSyncErrs'];
    $mode = $range['correct'] ? pctT('Correcting') : pctT('Non-Correcting');
    $complete = $status === 0 || ($status === -4 && !empty($range['stopAccepted']));
    // Native History may be appended after this callback. Keep the raw log untouched.
    $finish = (int)$var['sbSynced2'];
    if (!empty($range['action']) && !pctStoreHistoryAnnotation('partial:' . $finish . '|' . $range['action'],
        ['partial' => true, 'size' => $range['size']])) return false;
    if (parityTuningPlusProgressWrite('PARTIAL STOP') === false || !parityTuningPlusProgressSave()) return false;
    pctStorePartialResult($range, $complete ? 'finished' : ($status === -4 ? 'canceled' : 'error'),
        !empty($range['stopAccepted']), $errors);
    $subject = $complete ? sprintf(pctT('Completed partial check (%s)'), $mode)
                         : ($status === -4 ? pctT('canceled') : pctT('exit code') . ' ' . $status);
    sendNotification($subject, pctPartialRangeText($range) . ' ' . pctT('Errors') . ' ' . $errors,
        $complete && $errors === 0 ? 'normal' : 'warning');
    parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_PARTIAL_FILE);
    updateCronEntries();
    return true;
}

function pctStorePartialResult(array $range, $outcome, $stopped, $errors = null) {
    $result = [
        'startSector' => $range['startSector'], 'endSector' => $range['endSector'], 'correct' => $range['correct'],
        'lastSector' => $range['lastSector'] ?? null, 'outcome' => $outcome, 'stopConfirmed' => (bool)$stopped,
        'errors' => $errors,
    ];
    if (!pctAtomicStateWrite(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-result', json_encode($result))) {
        parityTuningPlusLogger('Unable to save the Assistant result');
    }
}

function pctReadPartialResult() {
    $result = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial-result'), true);
    if (!is_array($result) || !is_bool($result['correct'] ?? null) || !is_bool($result['stopConfirmed'] ?? null)
        || !in_array($result['outcome'] ?? null, ['finished', 'canceled', 'error', 'interrupted'], true)) return null;
    foreach (['startSector', 'endSector', 'lastSector', 'errors'] as $key) {
        if (!array_key_exists($key, $result)) return null;
        if (($key === 'lastSector' || $key === 'errors') && $result[$key] === null) continue;
        if (!is_int($result[$key]) || $result[$key] < 0) return null;
    }
    return $result['startSector'] < $result['endSector'] ? $result : null;
}

function pctPartialRangeText(array $range) {
    return pctT('Range') . ': ' . pctT('Sectors') . ' ' . $range['startSector'] . '-' . $range['endSector'];
}
