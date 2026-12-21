<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

require_once __DIR__ . '/parity.check.tuning.plus.background.php';
require_once __DIR__ . '/parity.check.tuning.plus.completion.php';

function pctStatusTrigger(array $var) {
    if (!startsWith($var['mdResyncAction'], 'check')) return 'AUTOMATIC';
    if (pctPartialOwner($var)) return 'PARTIAL';
    foreach (['SCHEDULED' => PARITY_TUNING_PLUS_SCHEDULED_FILE, 'AUTOMATIC' => PARITY_TUNING_PLUS_AUTOMATIC_FILE,
              'MANUAL' => PARITY_TUNING_PLUS_MANUAL_FILE] as $type => $path) {
        if (is_file($path)) return $type;
    }
    return 'MANUAL';
}

function pctStatusBlockers(DateTimeImmutable $now, $scheduled, $owner, $backup = null) {
    global $var, $parityTuningPlusCfg, $parityTuningPlusPaused;
    $blockers = [];
    if (is_file(PARITY_TUNING_PLUS_RESTART_FILE)) $blockers[] = 'restart';
    if (parityTuningPlusPartial()) $blockers[] = 'partial';
    if (!$parityTuningPlusPaused) return $blockers;
    if ($owner === 'manual') $blockers[] = 'manual';
    if ($owner === 'unowned') $blockers[] = 'unowned';
    if ($parityTuningPlusCfg['parityTuningPlusMover'] === '1' && isMoverRunning()) $blockers[] = 'mover';
    if ($parityTuningPlusCfg['parityTuningPlusBackup'] === '1' && ($backup ?? pctBackupStatus()) === 'running') $blockers[] = 'backup';
    if ($parityTuningPlusCfg['parityTuningPlusHeat'] && (pctOwnsHeatPause() || pctHotArrayDrives())) $blockers[] = 'heat';
    if ($scheduled && !pctScheduleWindowOpen($parityTuningPlusCfg, is_file(PARITY_TUNING_PLUS_INCREMENT_FILE),
        (int)$now->format('w'), (int)$now->format('G'), (int)$now->format('i'))) $blockers[] = 'window';
    return $blockers;
}

function pctBlockerLabel($key) {
    return [
        'manual' => pctT('Manual pause'), 'unowned' => pctT('Pause owner unavailable'),
        'window' => pctT('Outside the increment window'), 'heat' => pctT('Temperature'),
        'mover' => pctT('mover'), 'backup' => pctT('backup'),
        'restart' => pctT('Restart pending'), 'partial' => pctT('Partial check'),
    ][$key] ?? pctT('Unavailable');
}

function pctHookHealth($path, $target, $executable) {
    $runtime = PARITY_TUNING_PLUS_EMHTTP_DIR . '/' . PARITY_TUNING_PLUS_PLUGIN . $target;
    $backup = $path . '.' . PARITY_TUNING_PLUS_PLUGIN . '.orig';
    $launcher = basename($path) === 'parity_history';
    if ($launcher) $executable = true;
    if (is_link($path)) {
        if ($launcher || readlink($path) !== $runtime) return 'conflict';
    } elseif ($launcher && is_file($path) && @file_get_contents($path, false, null, 0, 512) === "#!/bin/sh\nexec $runtime\n") {
        if (!is_file($runtime) || !is_executable($runtime)) return 'missing';
    } else {
        if ($launcher && (file_exists($backup) || is_link($backup))) return 'conflict';
        return is_file($path) && (!$executable || is_executable($path)) ? 'native' : 'missing';
    }
    if (!is_file($path) || ($executable && !is_executable($path))) return 'missing';
    return is_file($backup) && !is_link($backup) && (!$executable || is_executable($backup)) ? 'owned' : 'missing_backup';
}

function pctRecordRestartResult($outcome) {
    pctAtomicStateWrite(PARITY_TUNING_PLUS_FILE_PREFIX . 'restart-result', json_encode(['outcome' => $outcome, 'time' => time()]));
}

function pctStatusSnapshot(DateTimeImmutable $now) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusStarted, $parityTuningPlusActive, $parityTuningPlusPaused;
    global $parityTuningPlusCfg, $parityTuningPlusCumulative, $parityTuningPlusUnraidVersion;
    $state = !$parityTuningPlusStateValid ? 'unknown' : ($parityTuningPlusStarted
        ? (!$parityTuningPlusActive ? 'idle' : ($parityTuningPlusPaused ? 'paused' : 'running'))
        : ($var['mdState'] === 'STOPPED' ? 'stopped' : 'unknown'));
    $trigger = $parityTuningPlusActive ? pctStatusTrigger($var) : null;
    $scheduled = $trigger && pctOperationUsesSchedule($parityTuningPlusCfg, $var['mdResyncAction'], $trigger, $parityTuningPlusCumulative);
    $owner = $parityTuningPlusPaused ? pctRestartPauseOwner() : null;
    if ($owner === 'manual' && !pctOwnsPauseMarker(PARITY_TUNING_PLUS_MANUAL_PAUSE, $var)) $owner = 'unowned';
    $showWindow = $trigger ? $scheduled : !$parityTuningPlusCumulative;
    $preview = $showWindow ? pctSchedulePreview($parityTuningPlusCfg, false, $now) : ['events' => []];
    $next = null;
    foreach ($preview['events'] as $event) {
        if ($event['edge'] === 'resume') {
            $next = $event['time'];
            break;
        }
    }
    $last = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_FILE_PREFIX . 'restart-result'), true);
    $outcome = $last['outcome'] ?? '';
    $last = in_array($outcome, ['restarted', 'restarted_pause_failed', 'skipped'], true) && is_int($last['time'] ?? null)
        ? ['outcome' => $outcome, 'time' => $last['time']] : null;
    $version = static function ($value) {
        return is_string($value) && preg_match('/^[0-9]+(?:\.[0-9]+)+(?:-(?:rc|beta)[0-9]+)?$/D', $value) ? $value : null;
    };
    $history = '/usr/local/emhttp/plugins/dynamix/scripts/parity_history';
    if (!file_exists($history) && !is_link($history)) $history = '/usr/local/emhttp/plugins/dynamix/include/ParityHistory.php';
    $backup = pctBackupStatus();
    return [
        'schema' => 1, 'observed_at' => $now->getTimestamp(),
        'plugin_version' => $version(pctVersion(PARITY_TUNING_PLUS_VERSION_FILE)),
        'unraid_version' => $version($parityTuningPlusUnraidVersion),
        'state' => $state, 'operation' => $trigger ? (pctParityKind($var['mdResyncAction']) ?: 'unknown') : null,
        'trigger' => $trigger, 'pause_owner' => $owner,
        'blockers' => pctStatusBlockers($now, $scheduled, $owner, $backup), 'next_window' => $next,
        'backup_task' => $backup,
        'native_cumulative' => (bool)$parityTuningPlusCumulative, 'last_restart' => $last,
        'hooks' => [
            'mdcmd' => pctHookHealth('/usr/local/sbin/mdcmd', '.mdcmd', true),
            'history' => pctHookHealth($history, '.history.php', false),
            'notify' => pctHookHealth('/usr/local/emhttp/webGui/scripts/notify', '.notify.php', true),
        ],
    ];
}

function pctStatusLines(array $snapshot) {
    global $var, $parityTuningPlusPos, $parityTuningPlusSize;
    $state = $snapshot['state'];
    $lines = [];
    if (in_array($state, ['running', 'paused'], true)) {
        $description = actionDescription($var['mdResyncAction'], (int)$var['mdResyncCorr'], $snapshot['trigger'], true);
        $percent = $parityTuningPlusSize > 0 ? sprintf('%.1f', $parityTuningPlusPos / $parityTuningPlusSize * 100) : '0';
        $lines[] = $description . ($state === 'paused' ? ' ' . pctT('PAUSED') : '') . ' (' . $percent . '% ' . pctT('completed') . ')';
    } else {
        $lines[] = ['unknown' => pctT('Native array state unavailable'), 'stopped' => pctT('Array not yet started'),
                    'idle' => pctT('No array operation currently in progress')][$state];
    }
    if ($snapshot['pause_owner']) {
        $owner = $snapshot['pause_owner'] === 'window' ? pctT('Increment window') : pctBlockerLabel($snapshot['pause_owner']);
        $lines[] = pctT('Pause owner') . ': ' . $owner;
    }
    if ($snapshot['blockers']) $lines[] = pctT('Waiting for') . ': ' . implode(', ', array_map('pctBlockerLabel', $snapshot['blockers']));
    if ($snapshot['next_window']) $lines[] = pctT('Next scheduled window') . ': ' . pctScheduleNow($snapshot['next_window'])->format('Y-m-d H:i T');
    if ($snapshot['last_restart']) {
        $restart = [
            'restarted' => pctT('Array operation restarted'),
            'restarted_pause_failed' => pctT('Restarted but prior pause could not be restored'),
            'skipped' => pctT('Array operation will not be restarted'),
        ][$snapshot['last_restart']['outcome']];
        $lines[] = pctT('Last restart') . ': ' . $restart . ' (' . date('Y-m-d H:i T', $snapshot['last_restart']['time']) . ')';
    }
    return $lines;
}
