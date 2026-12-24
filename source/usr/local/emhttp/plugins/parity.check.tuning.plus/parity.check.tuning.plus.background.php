<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026, alexphillips-dev.
require_once __DIR__ . '/parity.check.tuning.plus.temperature.php';
define('PCT_PLUS_MDCMD_LOCK', '/var/run/parity.check.tuning.plus.mdcmd.lock');

/** Identify a mover process, rather than a command merely mentioning mover. */
function pctMoverCommand(array $args) {
    $names = ['mover', 'mover.old', 'age_mover', 'share_mover'];
    if (!$args) return false;
    if (in_array(basename($args[0]), $names, true)) return true;
    if (!in_array(basename($args[0]), ['bash', 'sh', 'dash', 'ash', 'ksh'], true)) return false;
    foreach (array_slice($args, 1) as $arg) {
        if ($arg === '--') continue;
        if (isset($arg[0]) && $arg[0] === '-') {
            // A shell command string is not a mover script invocation.
            if (strpos($arg, 'c') !== false) return false;
            continue;
        }
        return in_array(basename($arg), $names, true);
    }
    return false;
}

function pctTaskPid($pidFile) {
    if (!is_file($pidFile) || is_link($pidFile)) return null;
    $pid = trim((string)@file_get_contents($pidFile));
    return preg_match('/^[1-9][0-9]*$/D', $pid) && (string)(int)$pid === $pid ? $pid : null;
}

function pctProcessArguments($path) {
    $command = @file_get_contents($path);
    return $command === false || $command === '' ? [] : explode("\0", rtrim($command, "\0"));
}

function isMoverRunning($pidFile = '/var/run/mover.pid', $procRoot = '/proc') {
    $pid = pctTaskPid($pidFile);
    if ($pid === null) return false;
    $args = pctProcessArguments("$procRoot/$pid/cmdline");
    // Recheck ownership of the PID file if mover exited/restarted while reading procfs.
    return pctMoverCommand($args) && pctTaskPid($pidFile) === $pid;
}

function pctBackupWorker(array $args, array $scripts) {
    if (!$args) return false;
    if (basename($args[0]) !== 'php') return in_array($args[0], $scripts, true);
    $script = $args[1] ?? '';
    if ($script === '-f') $script = $args[2] ?? '';
    return in_array($script, $scripts, true);
}

function pctBackupStatus($procRoot = '/proc') {
    $modern = is_file(PARITY_TUNING_PLUS_APPBACKUP_FILE);
    $legacy = is_file(PARITY_TUNING_PLUS_CABACKUP2_FILE);
    if (!$modern && !$legacy) return 'not_installed';
    $markerPresent = false;
    if ($modern) {
        $marker = '/tmp/appdata.backup/running';
        $markerPresent = is_file($marker);
        $pid = pctTaskPid($marker);
        $scripts = array_map(static function ($name) {
            return EMHTTP_DIR . '/plugins/appdata.backup/scripts/' . $name . '.php';
        }, ['backup', 'restore', 'verify']);
        if ($pid !== null && pctBackupWorker(pctProcessArguments("$procRoot/$pid/cmdline"), $scripts)
            && pctTaskPid($marker) === $pid) return 'running';
    }
    $scripts = [EMHTTP_DIR . '/plugins/ca.backup2/scripts/backup.php'];
    $markers = $legacy ? ['/tmp/ca.backup2/tempFiles/backupInProgress', '/tmp/ca.backup2/tempFiles/restoreInProgress'] : [];
    foreach ($markers as $marker) {
        $markerPresent = $markerPresent || is_file($marker);
        $pid = pctTaskPid($marker);
        if ($pid === null) continue;
        if (pctBackupWorker(pctProcessArguments("$procRoot/$pid/cmdline"), $scripts) && pctTaskPid($marker) === $pid) return 'running';
        // Legacy CA writes the tar child's PID once it begins copying. Verify the PHP worker too.
        foreach (glob("$procRoot/[0-9]*/cmdline", GLOB_NOSORT) ?: [] as $path) {
            if (pctBackupWorker(pctProcessArguments($path), $scripts) && pctTaskPid($marker) === $pid) return 'running';
        }
    }
    return $markerPresent ? (is_readable($procRoot) ? 'stale' : 'unavailable') : 'idle';
}

function isBackupRunning() {
    return pctBackupStatus() === 'running';
}

function pctHotArrayDrives() {
    global $parityTuningPlusCfg, $dynamixCfg, $disks;
    if (($parityTuningPlusCfg['parityTuningPlusHeat'] ?? '0') !== '1') return [];
    return array_keys(pctArrayTemperatures($disks, $dynamixCfg['display'] ?? [], $parityTuningPlusCfg)['hot']);
}

function pctPauseOperation(array $var) {
    $start = (int)($var['sbSynced'] ?? 0);
    if ($start <= 0) return null;
    return ['start' => $start, 'action' => $var['mdResyncAction'],
            'size' => (int)$var['mdResyncSize'], 'correct' => (int)$var['mdResyncCorr']];
}

function pctPauseIdentity(array $var) {
    return ['paused' => pctPauseOperation($var), 'pausedAt' => (int)($var['sbSynced2'] ?? 0)];
}

function pctPauseDispatch() {
    $dispatch = trim((string)@file_get_contents(PCT_PLUS_MDCMD_LOCK));
    return preg_match('/^pause-[a-f0-9]{32}$/D', $dispatch) ? $dispatch : null;
}

function pctPauseMarkerIdentity(array $var) {
    $identity = pctPauseIdentity($var);
    if ($identity['pausedAt'] === 0 && ($dispatch = pctPauseDispatch())) {
        $identity += ['dispatch' => $dispatch, 'position' => (int)$var['mdResyncPos']];
    }
    return $identity;
}

function pctPauseStateMatches($state, array $var) {
    $expected = pctPauseIdentity($var);
    if (!$expected['paused'] || ($state['paused'] ?? null) !== $expected['paused']) return false;
    if (array_key_exists('dispatch', $state)) {
        // A zero stamp can advance only on the exact pause that Plus dispatched.
        return ($state['pausedAt'] ?? null) === 0 && ($state['position'] ?? 0) > 0
            && $state['position'] === (int)($var['mdResyncPos'] ?? 0)
            && ($expected['pausedAt'] === 0 || $expected['pausedAt'] >= $expected['paused']['start'])
            && is_string($state['dispatch']) && $state['dispatch'] === pctPauseDispatch();
    }
    return !array_key_exists('pausedAt', $state) || $state['pausedAt'] === $expected['pausedAt'];
}

// Pin the first observed native stamp before any blocker releases ownership.
function pctConfirmPauseTimestamp() {
    global $var, $parityTuningPlusPaused;
    if (!$parityTuningPlusPaused || (int)$var['sbSynced2'] === 0 || !pctPauseDispatch()) return true;
    $expected = pctPauseIdentity($var);
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'transition.lock', static function () use ($expected) {
        global $var, $parityTuningPlusPaused;
        loadVars();
        if (!$parityTuningPlusPaused || pctPauseIdentity($var) !== $expected) return false;
        foreach ([PARITY_TUNING_PLUS_MANUAL_PAUSE, PARITY_TUNING_PLUS_HOT_FILE, PARITY_TUNING_PLUS_WINDOW_PAUSE,
                  PARITY_TUNING_PLUS_BACKUP_FILE, PARITY_TUNING_PLUS_MOVER_FILE] as $path) {
            $state = json_decode((string)@file_get_contents($path), true);
            if (!isset($state['dispatch']) || !pctPauseStateMatches($state, $var)) continue;
            // Atomic replacement changes mtime. Preserve the excessive-heat wait timer.
            if ($path === PARITY_TUNING_PLUS_HOT_FILE && !isset($state['heatSince'])) $state['heatSince'] = @filemtime($path);
            unset($state['dispatch'], $state['position']);
            $state['pausedAt'] = (int)$var['sbSynced2'];
            if (!pctAtomicStateWrite($path, json_encode($state))) return false;
        }
        return true;
    });
}

function pctRecordHeatPause($drives) {
    global $var;
    $identity = pctPauseMarkerIdentity($var);
    if (!$identity['paused']) return false;
    $state = json_encode($identity + ['drives' => $drives]);
    return $state !== false && pctAtomicStateWrite(PARITY_TUNING_PLUS_HOT_FILE, $state);
}

function pctOwnsHeatPause() {
    global $var;
    return pctOwnsPauseMarker(PARITY_TUNING_PLUS_HOT_FILE, $var);
}

// Status, wait accounting and the command gate must agree about hysteresis.
function pctThermalResumeBlocked(array $temperatures, $heatOwned, $explicit) {
    return $temperatures['hot'] || ($heatOwned && $temperatures['warm'])
        || ($temperatures['unknown'] && (!$explicit || $heatOwned));
}

// Claim one reminder for the pause, even when a poll crosses the deadline
// by more than one interval. A closed window can outlast the thermal hold.
function pctHeatReminderDue(array $thermal, $limit) {
    global $var;
    $above = $thermal['hot'] || $thermal['warm'];
    if (!$above && $thermal['unknown']) return false;
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'transition.lock', static function () use ($var, $above, $limit) {
        $path = PARITY_TUNING_PLUS_HOT_FILE;
        $state = json_decode((string)@file_get_contents($path), true);
        if (!pctPauseStateMatches($state, $var) || !empty($state['heatReminded'])) return false;
        $since = is_int($state['heatSince'] ?? null) ? $state['heatSince'] : @filemtime($path);
        if (!$above || !$since) {
            $next = $above ? time() : 0;
            if ($since !== $next) pctAtomicStateWrite($path, json_encode(['heatSince'=>$next] + $state));
            return false;
        }
        $wait = intdiv(time() - $since, 60);
        if ($wait < max(1, (float)$limit)) return false;
        $state['heatSince'] = $since;
        $state['heatReminded'] = true;
        return pctAtomicStateWrite($path, json_encode($state)) ? $wait : false;
    });
}

function pctOwnsPauseMarker($path, array $var) {
    if (!is_file($path)) return false;
    $state = json_decode((string)@file_get_contents($path), true);
    return pctPauseStateMatches($state, $var);
}

function pctRecordPauseOwner($path, array $var) {
    $identity = pctPauseMarkerIdentity($var);
    if (!$identity['paused'] || !pctAtomicStateWrite($path, json_encode($identity))) {
        parityTuningPlusLogger('Unable to persist pause ownership');
        return false;
    }
    if ($path === PARITY_TUNING_PLUS_MANUAL_PAUSE) {
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_WINDOW_PAUSE);
        foreach ([PARITY_TUNING_PLUS_MOVER_FILE, PARITY_TUNING_PLUS_BACKUP_FILE] as $marker) {
            if (!is_file($marker)) continue;
            $state = json_decode((string)@file_get_contents($marker), true);
            if (!empty($state['notified'])) {
                pctAtomicStateWrite($marker, json_encode(['paused' => false, 'notified' => true]));
            } else {
                parityTuningPlusDeleteFile($marker);
            }
        }
    }
    return true;
}

function pctRestartPauseOwner() {
    global $var, $parityTuningPlusPaused;
    if (!$parityTuningPlusPaused) return '';
    return pctSavedPauseOwner($var);
}

function pctSavedPauseOwner(array $var) {
    if (pctOwnsPauseMarker(PARITY_TUNING_PLUS_MANUAL_PAUSE, $var)) return 'manual';
    if (pctOwnsPauseMarker(PARITY_TUNING_PLUS_HOT_FILE, $var)) return 'heat';
    foreach (['backup' => PARITY_TUNING_PLUS_BACKUP_FILE, 'mover' => PARITY_TUNING_PLUS_MOVER_FILE,
              'window' => PARITY_TUNING_PLUS_WINDOW_PAUSE] as $owner => $path) {
        if (pctOwnsPauseMarker($path, $var)) return $owner;
    }
    return 'manual';
}

function pctRestartEvidenceMatches(array $restart, array $records, array $last) {
    $paused = (int)$restart['mdResync'] === 0;
    $owner = $restart['pauseOwner'] ?? '';
    $prior = ['sbSynced'=>$last[3], 'sbSynced2'=>$last[4], 'mdResyncAction'=>$last[12],
              'mdResyncPos'=>$last[9], 'mdResyncSize'=>$last[10], 'mdResyncCorr'=>$last[11]];
    foreach ($records as $row) {
        if (in_array($row[0], ['MANUAL','SCHEDULED','AUTOMATIC'], true)
            && $row[0] !== strtoupper($restart['triggerType'])) return false;
        if ((int)$row[3] === (int)$last[3] && in_array($row[0], ['STOPPING','PAUSE (RESTART)'], true)
            && ((int)$row[8] === 0) !== $paused) return false;
    }
    if (!$paused) return $owner === '' && !pctOwnsPauseMarker(PARITY_TUNING_PLUS_MANUAL_PAUSE, $prior);
    // A legacy record without an owner is always restored as a manual hold.
    return $owner === '' || $owner === pctSavedPauseOwner($prior);
}

function pctRestoreRestartPauseOwner($owner) {
    global $var;
    $operation = pctPauseOperation($var);
    if (!$operation) return;
    $markers = ['heat' => PARITY_TUNING_PLUS_HOT_FILE, 'backup' => PARITY_TUNING_PLUS_BACKUP_FILE,
                'mover' => PARITY_TUNING_PLUS_MOVER_FILE, 'window' => PARITY_TUNING_PLUS_WINDOW_PAUSE,
                'manual' => PARITY_TUNING_PLUS_MANUAL_PAUSE, '' => PARITY_TUNING_PLUS_MANUAL_PAUSE];
    if (!isset($markers[$owner])) return;
    $path = $markers[$owner];
    if (in_array($owner, ['', 'window', 'manual'], true)) return pctRecordPauseOwner($path, $var);
    $prior = json_decode((string)@file_get_contents($path), true);
    if (is_array($prior)) unset($prior['dispatch'], $prior['position'], $prior['heatSince'], $prior['heatReminded']);
    $state = pctPauseMarkerIdentity($var) + (is_array($prior) ? $prior : []);
    if (!pctAtomicStateWrite($path, json_encode($state))) {
        parityTuningPlusLogger('Unable to restore saved restart pause ownership');
    }
}

/** One snapshot of both tasks prevents an early resume while another task is active. */
function pctHandleBackgroundTasks(array $tasks, &$resumed = null) {
    $resumed = false;
    global $parityTuningPlusCfg, $parityTuningPlusActive, $parityTuningPlusPaused, $parityTuningPlusAction, $var;
    $notify = ($parityTuningPlusCfg['parityTuningPlusBackground'] ?? '0') === '1';
    if (!$parityTuningPlusActive) {
        foreach ($tasks as $task) parityTuningPlusDeleteFile($task['marker']);
        return false;
    }
    $operation = pctPauseOperation($var);
    $ownerMarker = null;
    $blocking = [];
    foreach ($tasks as &$task) {
        $task['prior'] = is_file($task['marker'])
            ? json_decode((string)@file_get_contents($task['marker']), true) : null;
        if ($parityTuningPlusPaused && pctPauseStateMatches($task['prior'], $var)) {
            $ownerMarker = $task['marker'];
        }
        $task['enabled'] = ($parityTuningPlusCfg[$task['config']] ?? '0') === '1';
        if ($task['running'] && $task['enabled']) $blocking[] = $task['label'];
    }
    unset($task);
    $owned = $ownerMarker !== null;
    if ($blocking && !$parityTuningPlusPaused
        && parityTuningPlusPause(sprintf(pctT('Background activity: %s'), implode(', ', $blocking)), $notify)) {
        $owned = $operation && $operation === pctPauseOperation($var);
    }
    $canResume = !$blocking && $owned && !pctOwnsPauseMarker(PARITY_TUNING_PLUS_MANUAL_PAUSE, $var)
        && !file_exists(PARITY_TUNING_PLUS_HOT_FILE)
        && !file_exists(PARITY_TUNING_PLUS_RESTART_FILE) && !parityTuningPlusPartial();
    $expected = $canResume ? pctPauseIdentity($var) : null;
    if ($canResume && ($hot = pctHotArrayDrives())) {
        if (pctRecordHeatPause(implode(' ', $hot))) $ownerMarker = null;
        $canResume = false;
    }

    foreach ($tasks as $task) {
        $notified = !empty($task['prior']['notified']);
        if ($task['running'] && !is_array($task['prior']) && $notify) {
            sendNotification(sprintf(pctT('%s running'), $task['label']));
            $notified = true;
        } elseif (!$task['running'] && $notified && $notify) {
            sendNotificationWithCompletion(sprintf(pctT('%s no longer running'), $task['label']));
            if ($canResume && !isIncrementActive($parityTuningPlusAction)) {
                sendNotificationWithCompletion(pctT('Array operation not resumed - outside increment window'));
            }
        }
        // Retain an eligible pause across a closed window or failed resume.
        // Transfer it to an overlapping blocker or to the thermal handler when appropriate.
        $keepPause = $blocking ? ($owned && $task['running'] && $task['enabled']) : $ownerMarker === $task['marker'];
        if ($task['running'] || $keepPause) {
            $state = ['paused' => $keepPause ? $operation : false, 'notified' => $task['running'] && $notified];
            if ($keepPause) $state += pctPauseMarkerIdentity($var);
            if ($state !== $task['prior']) {
                if (!pctAtomicStateWrite($task['marker'], json_encode($state))) {
                    parityTuningPlusLogger('Unable to save background task pause state');
                }
            }
        } else {
            parityTuningPlusDeleteFile($task['marker']);
        }
    }
    if ($canResume && isIncrementActive($parityTuningPlusAction)) {
        $resumed = parityTuningPlusResume($notify, false, $expected, $ownerMarker === PARITY_TUNING_PLUS_BACKUP_FILE ? 'backup' : 'mover');
    }
    return (bool)$blocking;
}

function backGroundTaskRunning(&$resumed = null) {
    $resumed = false;
    global $parityTuningPlusStateValid;
    $lock = @fopen(PARITY_TUNING_PLUS_FILE_PREFIX . 'background.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        parityTuningPlusLogger('Unable to lock background task state');
        return true;
    }
    try {
        loadVars();
        if (!$parityTuningPlusStateValid || !pctConfirmPauseTimestamp()) return true;
        return pctHandleBackgroundTasks([
            ['config' => 'parityTuningPlusMover', 'label' => pctT('mover'),
             'marker' => PARITY_TUNING_PLUS_MOVER_FILE, 'running' => isMoverRunning()],
            ['config' => 'parityTuningPlusBackup', 'label' => pctT('backup'),
             'marker' => PARITY_TUNING_PLUS_BACKUP_FILE, 'running' => isBackupRunning()],
        ], $resumed);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
