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
    $state = json_encode(['paused' => $operation, 'pausedAt' => (int)$var['sbSynced2'], 'drives' => $drives]);
    return $state !== false && pctAtomicStateWrite(PARITY_TUNING_PLUS_HOT_FILE, $state);
}

function pctOwnsHeatPause() {
    global $var;
    return pctOwnsPauseMarker(PARITY_TUNING_PLUS_HOT_FILE, $var);
}

function pctOwnsPauseMarker($path, array $var) {
    if (!is_file($path)) return false;
    $operation = pctPauseOperation($var);
    $state = json_decode((string)@file_get_contents($path), true);
    return $operation && ($state['paused'] ?? null) === $operation
        && (!isset($state['pausedAt']) || $state['pausedAt'] === (int)($var['sbSynced2'] ?? 0));
}

function pctHeatBlocksExplicitResume() {
    global $parityTuningPlusCfg, $dynamixCfg;
    $disks = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, true);
    if (!is_array($disks) || !$disks) return true;
    foreach ($disks as $key => $disk) {
        $name = $disk['name'] ?? $key;
        if (!preg_match('/^(?:parity[0-9]*|disk[0-9]+)$/D', $name)
            || strpos($disk['status'] ?? '', 'DISK_NP') === 0 || ($disk['temp'] ?? null) === '*') continue;
        $limit = pctDiskTemperatureLimit($disk, $dynamixCfg['display'] ?? [], 'hotTemp');
        $temperature = pctDiskTemperature($disk);
        if ($limit > 0 && ($temperature === null || $temperature > $limit - (float)$parityTuningPlusCfg['parityTuningPlusHeatLow'])) {
            return true;
        }
    }
    return false;
}

function pctRecordPauseOwner($path, array $var) {
    $operation = pctPauseOperation($var);
    if (!$operation || !pctAtomicStateWrite($path, json_encode(['paused' => $operation, 'pausedAt' => (int)$var['sbSynced2']]))) {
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
    if (pctOwnsPauseMarker(PARITY_TUNING_PLUS_MANUAL_PAUSE, $var)) return 'manual';
    if (pctOwnsHeatPause()) return 'heat';
    foreach (['backup' => PARITY_TUNING_PLUS_BACKUP_FILE, 'mover' => PARITY_TUNING_PLUS_MOVER_FILE,
              'window' => PARITY_TUNING_PLUS_WINDOW_PAUSE] as $owner => $path) {
        if (pctOwnsPauseMarker($path, $var)) return $owner;
    }
    return 'manual';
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
    $state = ['paused' => $operation, 'pausedAt' => (int)$var['sbSynced2']] + (is_array($prior) ? $prior : []);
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
        if ($parityTuningPlusPaused && $operation && ($task['prior']['paused'] ?? null) === $operation
            && (!isset($task['prior']['pausedAt']) || $task['prior']['pausedAt'] === (int)$var['sbSynced2'])) {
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
            if ($keepPause) $state['pausedAt'] = (int)$var['sbSynced2'];
            if ($state !== $task['prior']) {
                if (!pctAtomicStateWrite($task['marker'], json_encode($state))) {
                    parityTuningPlusLogger('Unable to save background task pause state');
                }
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
