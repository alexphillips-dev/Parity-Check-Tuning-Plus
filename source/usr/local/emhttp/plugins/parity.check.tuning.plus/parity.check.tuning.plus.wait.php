<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

function pctWaitReasons() {
    return ['manual', 'unowned', 'window', 'heat', 'mover', 'backup', 'restart'];
}

function pctReadWaitState(array $records) {
    $key = hash('sha256', implode('|', $records[0]));
    $state = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_FILE_PREFIX . 'waits'), true);
    if (($state['run'] ?? '') !== $key || !is_int($state['at'] ?? null) || $state['at'] < 0
        || !is_array($state['blockers'] ?? null) || !is_array($state['totals'] ?? null)) {
        return ['run' => $key, 'at' => 0, 'blockers' => [], 'totals' => []];
    }
    $state['blockers'] = array_values(array_filter(pctWaitReasons(), static function ($reason) use ($state) {
        return in_array($reason, $state['blockers'], true);
    }));
    $state['totals'] = array_filter(array_intersect_key($state['totals'], array_flip(pctWaitReasons())),
        static function ($seconds) { return is_int($seconds) && $seconds > 0; });
    return $state;
}

function pctAccumulateWaits(array $state, $until) {
    $seconds = max(0, $until - $state['at']);
    foreach ($state['blockers'] as $blocker) {
        $previous = $state['totals'][$blocker] ?? 0;
        $state['totals'][$blocker] = min($seconds, PHP_INT_MAX - $previous) + $previous;
    }
    return $state['totals'];
}

function pctObserveWaits() {
    global $parityTuningPlusStateValid;
    if (!$parityTuningPlusStateValid || !is_file(PARITY_TUNING_PLUS_PROGRESS_FILE)) return;
    $lock = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);
    if (!$lock) return;
    try {
        global $var, $parityTuningPlusActive, $parityTuningPlusPaused, $parityTuningPlusCfg, $parityTuningPlusCumulative;
        loadVars();
        if (!$parityTuningPlusStateValid) return;
        $pending = is_file(PARITY_TUNING_PLUS_RESTART_FILE);
        if (!$parityTuningPlusActive && !$pending) return;
        $records = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
        if (!$records || pctPartialProgress($records)) return;
        $last = end($records);
        // A pending restart keeps its existing journal across an array stop.
        if (!$pending && (int)$last[3] !== (int)$var['sbSynced']) return;
        $now = pctScheduleNow();
        $scheduled = pctOperationUsesSchedule($parityTuningPlusCfg, $var['mdResyncAction'], pctStatusTrigger($var), $parityTuningPlusCumulative);
        $owner = $parityTuningPlusPaused ? pctRestartPauseOwner() : null;
        if ($owner === 'manual' && !pctOwnsPauseMarker(PARITY_TUNING_PLUS_MANUAL_PAUSE, $var)) $owner = 'unowned';
        if (!$pending) pctTraceObserve($records,$owner);
        $blockers = array_values(array_intersect(pctWaitReasons(), pctStatusBlockers($now, $scheduled, $owner)));
        $state = pctReadWaitState($records);
        if ($state['blockers'] === $blockers || $now->getTimestamp() < $state['at']) return;
        $state['totals'] = pctAccumulateWaits($state, $now->getTimestamp());
        $state['blockers'] = $blockers;
        $state['at'] = $now->getTimestamp();
        if (!pctAtomicStateWrite(PARITY_TUNING_PLUS_FILE_PREFIX . 'waits', json_encode($state))) {
            parityTuningPlusLoggerDebug('Unable to save observed wait times');
        }
    } finally {
        fclose($lock);
    }
}
