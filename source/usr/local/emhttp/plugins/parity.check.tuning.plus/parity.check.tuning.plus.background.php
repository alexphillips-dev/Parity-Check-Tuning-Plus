<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026, alexphillips-dev.
require_once __DIR__ . '/parity.check.tuning.plus.temperature.php';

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

function isMoverRunning($pidFile = '/var/run/mover.pid', $procRoot = '/proc') {
    $pid = trim((string)@file_get_contents($pidFile));
    if (!preg_match('/^[1-9][0-9]*$/D', $pid) || (string)(int)$pid !== $pid) return false;
    $command = @file_get_contents($procRoot . '/' . $pid . '/cmdline');
    if ($command === false || $command === '') return false;
    $args = explode("\0", rtrim($command, "\0"));
    // Recheck ownership of the PID file if mover exited/restarted while reading procfs.
    return pctMoverCommand($args) && trim((string)@file_get_contents($pidFile)) === $pid;
}

function isBackupRunning() {
    return file_exists('/tmp/appdata.backup/running')
        || file_exists('/tmp/ca.backup2/tempFiles/backupInProgress')
        || file_exists('/tmp/ca.backup2/tempFiles/restoreInProgress');
}

function pctHotArrayDrives() {
    global $parityTuningPlusCfg, $dynamixCfg, $disks;
    if (($parityTuningPlusCfg['parityTuningPlusHeat'] ?? '0') !== '1') return [];
    $hot = [];
    foreach (($disks ?? []) as $name => $disk) {
        $temperature = pctDiskTemperature($disk);
        if (!preg_match('/^(parity\d*|disk\d+)$/D', $name) || $temperature === null
            || strpos($disk['status'] ?? '', 'DISK_NP') === 0) continue;
        $warning = pctDiskTemperatureLimit($disk, $dynamixCfg['display'] ?? [], 'hotTemp');
        $threshold = $warning - (float)$parityTuningPlusCfg['parityTuningPlusHeatHigh'];
        if ($warning > 0 && $temperature >= $threshold) $hot[] = $name;
    }
    return $hot;
}

function pctPauseOperation(array $var) {
    $start = (int)($var['sbSynced'] ?? 0);
    if ($start <= 0) return null;
    return ['start' => $start, 'action' => $var['mdResyncAction'],
            'size' => (int)$var['mdResyncSize'], 'correct' => (int)$var['mdResyncCorr']];
}

function pctRecordHeatPause($drives) {
    global $var;
    $operation = pctPauseOperation($var);
    if (!$operation) return false;
    $state = json_encode(['paused' => $operation, 'drives' => $drives]);
    return $state !== false && file_put_contents(PARITY_TUNING_PLUS_HOT_FILE, $state, LOCK_EX) === strlen($state);
}

function pctOwnsHeatPause() {
    global $var;
    $operation = pctPauseOperation($var);
    $state = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_HOT_FILE), true);
    return $operation && ($state['paused'] ?? null) === $operation;
}

function pctRestartPauseOwner() {
    global $var, $parityTuningPlusPaused;
    if (!$parityTuningPlusPaused) return '';
    if (pctOwnsHeatPause()) return 'heat';
    $operation = pctPauseOperation($var);
    foreach (['backup' => PARITY_TUNING_PLUS_BACKUP_FILE, 'mover' => PARITY_TUNING_PLUS_MOVER_FILE] as $owner => $path) {
        $state = json_decode((string)@file_get_contents($path), true);
        if ($operation && ($state['paused'] ?? null) === $operation) return $owner;
    }
    return '';
}

function pctRestoreRestartPauseOwner($owner) {
    global $var;
    $operation = pctPauseOperation($var);
    if (!$operation) return;
    $markers = ['heat' => PARITY_TUNING_PLUS_HOT_FILE, 'backup' => PARITY_TUNING_PLUS_BACKUP_FILE,
                'mover' => PARITY_TUNING_PLUS_MOVER_FILE];
    if (!isset($markers[$owner])) return;
    $path = $markers[$owner];
    $prior = json_decode((string)@file_get_contents($path), true);
    $state = ['paused' => $operation] + (is_array($prior) ? $prior : []);
    if (!pctAtomicStateWrite($path, json_encode($state))) {
        parityTuningPlusLogger('Unable to restore saved restart pause ownership');
    }
}

/** One snapshot of both tasks prevents an early resume while another task is active. */
function pctHandleBackgroundTasks(array $tasks) {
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
        if ($parityTuningPlusPaused && $operation && ($task['prior']['paused'] ?? null) === $operation) {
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
    $canResume = !$blocking && $owned && !file_exists(PARITY_TUNING_PLUS_HOT_FILE)
        && !file_exists(PARITY_TUNING_PLUS_RESTART_FILE) && !parityTuningPlusPartial();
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
            if ($state !== $task['prior']) {
                file_put_contents($task['marker'], json_encode($state), LOCK_EX);
            }
        } else {
            parityTuningPlusDeleteFile($task['marker']);
        }
    }
    if ($canResume && isIncrementActive($parityTuningPlusAction)) parityTuningPlusResume($notify);
    return (bool)$blocking;
}

function backGroundTaskRunning() {
    global $parityTuningPlusStateValid;
    $lock = @fopen(PARITY_TUNING_PLUS_FILE_PREFIX . 'background.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        parityTuningPlusLogger('Unable to lock background task state');
        return true;
    }
    try {
        loadVars();
        if (!$parityTuningPlusStateValid) return true;
        return pctHandleBackgroundTasks([
            ['config' => 'parityTuningPlusMover', 'label' => pctT('mover'),
             'marker' => PARITY_TUNING_PLUS_MOVER_FILE, 'running' => isMoverRunning()],
            ['config' => 'parityTuningPlusBackup', 'label' => pctT('backup'),
             'marker' => PARITY_TUNING_PLUS_BACKUP_FILE, 'running' => isBackupRunning()],
        ]);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
