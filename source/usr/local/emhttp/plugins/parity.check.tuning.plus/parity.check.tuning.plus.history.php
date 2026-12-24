#!/usr/bin/php -q
<?PHP
/* Copyright 2005-2022, Lime Technology
 * Copyright 2012-2022, Bergware International.
 * Copyright 2019-2025, Dave Walker (itimpi).
 * Modified 2026-11-04 by alexphillips-dev for Parity Check Tuning Plus.
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License version 2,
 * as published by the Free Software Foundation.
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * This version extends the native history display with:
 * - Handling of extended information in parity history log file added by plugin
 * - Elapsed time, increments and observed wait details
 * - Extended Operation type information when available
 *
 * Useful site for checking php sytax: https://phphub.net/linter/
 */
?>
<?
if (!defined('PCT_PLUS_READ_ONLY')) define('PCT_PLUS_READ_ONLY', true);
require_once  '/usr/local/emhttp/plugins/parity.check.tuning.plus/parity.check.tuning.plus.helpers.php';
require_once PARITY_TUNING_PLUS_EMHTTP_DIR . '/parity.check.tuning.plus.history.store.php';
require_once PARITY_TUNING_PLUS_EMHTTP_DIR . '/parity.check.tuning.plus.status.php';
require_once PARITY_TUNING_PLUS_EMHTTP_DIR . '/parity.check.tuning.plus.wait.php';
parityTuningPlusLogger("Parity History invoked");
extract(parse_plugin_cfg('dynamix',true));

// add translations
$_SERVER['REQUEST_URI'] = 'main';
$login_locale = _var($display,'locale');
require_once "$docroot/webGui/include/Translations.php";

$locale = pctLocaleDefinition();
$annotations = pctHistoryAnnotations();
$origins = [];
$lines = pctHistoryRows('/boot/config/parity-checks.log', $annotations, $origins, $epochs);
$detailsByRow = [];
foreach ($annotations as $entry) {
    if (!is_string($entry['row'] ?? null)) continue;
    $versions = $entry['unraidVersions'] ?? null;
    if (!is_array($versions) || !$versions || array_values($versions) !== $versions
        || array_filter($versions, 'pctValidatedVersion') !== $versions) $versions = null;
    $waits = is_array($entry['waits'] ?? null) ? $entry['waits'] : [];
    if (!is_int($entry['finish'] ?? null)) continue;
    $detailsByRow[$entry['finish']][hash('sha256', $entry['row'])] = [$versions, array_filter(
        array_intersect_key($waits, array_flip(pctWaitReasons())),
        static function ($value) { return is_int($value) && $value > 0; })];
}
$records = [];
$legacyCount = 0;
$skipped = ['format'=>0, 'date'=>0, 'malformed'=>0];
foreach (array_reverse($lines, true) as $index=>$row) {
    $hash = hash('sha256', $row);
    [$versions, $waits] = $detailsByRow[$epochs[$index]][$origins[$hash] ?? $hash] ?? [null, []];
    $record = pctHistoryRecord($row, $waits, $reason, false, $epochs[$index]);
    if (!$record) {
        $skipped[$reason]++;
        continue;
    }
    $record['data']['unraidVersions'] = $versions;
    if ($record['legacy']) $legacyCount++;
    $records[] = $record;
}
$operations = ['paritycheck'=>pctT('Parity-Check'), 'readcheck'=>pctT('Read-Check'),
    'paritysync'=>pctT('Parity-Sync'), 'datarebuild'=>pctT('Data-Rebuild'), 'diskclear'=>pctT('Disk-Clear'),
    'partial'=>pctT('Partial check'), 'unknown'=>pctT('Unknown')];
$triggers = ['scheduled'=>pctT('Scheduled'), 'manual'=>pctT('Manual'), 'automatic'=>pctT('Automatic'),
    'partial'=>pctT('Partial'), 'unknown'=>pctT('Not recorded')];
$modes = ['correcting'=>pctT('Correcting'), 'noncorrecting'=>pctT('Non-Correcting'), 'unknown'=>pctT('Not recorded')];
$results = ['passed'=>pctT('Passed'), 'completed'=>pctT('Completed'), 'errors'=>pctT('Completed with errors'),
    'canceled'=>pctT('Canceled'), 'failed'=>pctT('Failed'), 'unknown'=>pctT('Unknown')];
$icons = ['passed'=>'✓','completed'=>'✓','errors'=>'!','canceled'=>'⊘','failed'=>'×','unknown'=>'?'];
$metrics = ['bytesPerSecond'=>pctT('Speed'),'runtimeSeconds'=>pctT('Runtime'),'elapsedSeconds'=>pctT('Elapsed Time'),
    'errors'=>pctT('Errors'),'increments'=>pctT('Increments')];
$columns = ['date'=>pctT('Date'),'operation'=>pctT('Action'),'runtimeSeconds'=>pctT('Runtime'),
    'elapsedSeconds'=>pctT('Elapsed Time'),'bytesPerSecond'=>pctT('Speed'),'errors'=>pctT('Errors'),'result'=>pctT('Outcome')];
$periods = ['30'=>pctT('Last 30 days'),'90'=>pctT('Last 90 days'),'6'=>pctT('Last 6 months'),'12'=>pctT('Last 12 months'),'custom'=>pctT('Custom')];
$today = pctScheduleNow()->setTime(0, 0);
$cutoffs = [];
foreach ([30,90] as $days) $cutoffs[$days] = $today->modify('-'.($days-1).' days')->format('Y-m-d');
foreach ([6,12] as $months) {
    $first = $today->modify('first day of this month')->modify("-$months months");
    $cutoffs[$months] = $first->format('Y-m-').sprintf('%02d', min($today->format('j'),$first->format('t')));
}

function pctHistoryOptions($choices) {
    foreach ($choices as $key=>$value) echo '<option value="'.pctEscape($key).'">'.pctEscape($value).'</option>';
}

require PARITY_TUNING_PLUS_EMHTTP_DIR . '/parity.check.tuning.plus.history.view.php';
?>
