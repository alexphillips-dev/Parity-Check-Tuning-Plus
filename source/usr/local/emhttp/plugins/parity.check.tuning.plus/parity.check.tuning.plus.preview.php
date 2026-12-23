<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

define('PCT_PLUS_READ_ONLY', true);
require_once __DIR__ . '/parity.check.tuning.plus.helpers.php';

require_once __DIR__ . '/parity.check.tuning.plus.temperature.php';

header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
$now = pctScheduleNow();
$request = $_GET['settings'] ?? null;
$candidate = $parityTuningPlusCfg;
if ($request !== null) {
    $values = is_string($request) && strlen($request) <= 4096 ? json_decode($request, true) : false;
    $defaults = parse_ini_file(PARITY_TUNING_PLUS_DEFAULTS_FILE, false, INI_SCANNER_RAW);
    $updates = is_array($values) && is_array($defaults) ? pctSettingsInput($values, $defaults, $candidate) : false;
    if ($updates === false) {
        http_response_code(422);
        echo '{"state":"invalid"}';
        return;
    }
    $candidate = array_replace($candidate, $updates);
}
$preview = pctSchedulePreview($candidate, $parityTuningPlusCumulative, $now);
$native = pctNativeNextCheck($now);
$preview['native_start'] = $native === null ? null : $now->setTimestamp($native)->format('Y-m-d H:i T');
$preview['timezone'] = $now->getTimezone()->getName();
foreach ($preview['events'] as &$event) $event['display'] = $now->setTimestamp($event['time'])->format('Y-m-d H:i T');
unset($event);
echo json_encode($preview);
