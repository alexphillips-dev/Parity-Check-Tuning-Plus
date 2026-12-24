<?php
// SPDX-License-Identifier: GPL-2.0-only
define('PCT_PLUS_READ_ONLY', true);
require_once __DIR__ . '/parity.check.tuning.plus.helpers.php';
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
$id = $_GET['requestId'] ?? '';
$receipt = json_decode((string)@file_get_contents('/var/run/parity.check.tuning.plus.assistant-request'), true);
$status = is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id) && ($receipt['id'] ?? null) === $id
    ? ($receipt['status'] ?? null) : null;
$range = pctPartialState();
$state = 'idle';
$details = null;
if (!$parityTuningPlusStateValid) $state = 'unknown';
elseif (!$parityTuningPlusStarted) $state = 'stopped';
elseif ($range && pctPartialMatchesIdentity($range, $var) && pctPartialNativeMatches($range, $var)) {
    $now = time();
    $position = (int)$var['mdResyncPos'] * 2;
    $start = $range['startedAt'] ?? null;
    $state = $parityTuningPlusPaused ? 'paused' : (!empty($range['stopFailed']) ? 'retry'
        : (!empty($range['stopAccepted']) ? 'stopping' : ($position >= $range['endSector'] ? 'reached' : 'running')));
    $sample = pctPartialObservation($range, $var);
    $details = ['id'=>$range['kernelStart'], 'start'=>$range['startSector'], 'end'=>$range['endSector'],
        'requested'=>pctPartialRequestedStart($range), 'sectors'=>$range['sectors'] ?? [],
        'fast'=>pctPartialWatchActive($range), 'position'=>$position, 'correct'=>$range['correct'], 'errors'=>$sample['errors'] ?? null,
        'elapsed'=>$start && $start <= $now ? $now-$start : null];
} elseif (parityTuningPlusPartial()) {
    if ($range && pctPartialTerminal($range, $var)) $state = 'saving';
    elseif ($range && !isset($range['kernelStart']) && is_int($range['issuedAt'] ?? null)
        && time() - $range['issuedAt'] < 30) $state = 'pending';
    else $state = 'uncertain';
} elseif ($parityTuningPlusActive) $state = $parityTuningPlusPaused ? 'otherPaused' : 'other';
elseif (is_file(PARITY_TUNING_PLUS_STOPPING_FILE)) $state = 'arrayStopping';
elseif (is_file(PARITY_TUNING_PLUS_RESTART_FILE)) $state = 'restart';
elseif ((int)$var['mdResync'] > 0) $state = 'pending';
elseif ($parityTuningPlusNoParity) $state = 'noParity';
elseif (!pctCanStartPartial() || $parityTuningPlusSize > 4503599627370495) $state = 'blocked';
if ($state === 'idle') {
    pctReadPartialResult($available);
    if (!$available) $state = 'historyUnavailable';
}
echo json_encode(['status'=>$status, 'active'=>(bool)$parityTuningPlusActive, 'state'=>$state, 'details'=>$details,
    'size'=>$parityTuningPlusSize * 2, 'checked'=>date('H:i:s T')]);
