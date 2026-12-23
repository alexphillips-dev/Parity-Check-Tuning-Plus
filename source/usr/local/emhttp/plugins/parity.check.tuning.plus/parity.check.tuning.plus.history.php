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

// Normalize only for presentation. Stored native and Plus records remain untouched.
function pctHistorySpeedBytes($value) {
    if (is_numeric($value)) {
        $speed = (float)$value;
    } elseif (preg_match('/^(\d+(?:[,.]\d{1,2})?)\s*([KMGTPE]?)(i?)B\/s$/iD', $value, $parts)) {
        $power = $parts[2] === '' ? 0 : strpos(' KMGTPE', strtoupper($parts[2]));
        $speed = (float)str_replace(',', '.', $parts[1]) * pow($parts[3] ? 1024 : 1000, $power);
    } else {
        return null;
    }
    return $speed > 0 && $speed <= PHP_INT_MAX ? $speed : null;
}

function pctHistoryNumber($text) {
    $text = trim($text);
    if (!ctype_digit($text)) return null;
    $digits = ltrim($text, '0') ?: '0';
    return (string)(int)$digits === $digits ? (int)$digits : null;
}

function pctHistoryRecord($row, $waits, &$reason) {
    $fields = array_map('trim', explode('|', $row));
    $count = count($fields);
    $reason = 'format';
    if ($count < 4 || $count > 10) return null;
    $legacy = $count === 4;
    // Extended layouts append the same three fields to each native layout.
    $elapsed = $increments = null;
    $description = '';
    if ($count >= 8) {
        [$elapsed, $increments, $description] = array_splice($fields, -3);
        $elapsed = pctHistoryNumber($elapsed) ?: null;
        $increments = pctHistoryNumber($increments) ?: null;
    }
    [$date, $duration, $speed, $status, $error, $action, $size] = array_pad($fields, 7, '');
    $reason = 'date';
    // Early Unraid rows can have a space-padded day. Never supply a missing year.
    if ($legacy) {
        if (!preg_match('/^\d{4}\s+[A-Za-z]{3}\s+\d{1,2}\s+\d{2}:\d{2}:\d{2}$/D', $date)) return null;
        $parsed = date_parse_from_format('Y M j H:i:s', preg_replace('/\s+/', ' ', $date));
        if ($parsed['warning_count'] || $parsed['error_count']) return null;
    }
    $stamp = pctHistoryTimestamp($date);
    if ($stamp === false) return null;
    $reason = 'malformed';
    $runtime = pctHistoryNumber($duration);
    if ($runtime === null || ($size !== '' &&
        (!is_numeric($size) || !is_finite((float)$size) || $size < 0 || $size > PHP_INT_MAX / 1024))) return null;
    $size = (float)$size > 0 ? (float)$size : null;
    $errors = pctHistoryNumber($error);
    $code = filter_var($status, FILTER_VALIDATE_INT);
    $code = $code === false ? null : $code;
    if ($legacy && $code === null) return null;
    $words = preg_split('/\s+/', strtoupper($description));
    $trigger = in_array($words[0], ['MANUAL','AUTOMATIC','SCHEDULED','PARTIAL'], true) ? strtolower($words[0]) : 'unknown';
    $mode = in_array('NON-CORRECTING', $words, true) ? 'noncorrecting'
        : (in_array('CORRECTING', $words, true) ? 'correcting' : 'unknown');
    // Retain the old five-field display convention but do not infer full-check statistics.
    $kind = $legacy ? 'unknown' : (pctParityKind($action ?: 'check P') ?: 'unknown');
    if (preg_match('/^recon\s+Q(?:\s|$)/', $action)) $kind = 'paritysync';
    if (in_array('PARTIAL', $words, true)) $kind = 'partial';
    $outcome = 'unknown';
    if ($code === -4) $outcome = 'canceled';
    elseif ($code === -5) $outcome = 'failed';
    elseif ($legacy && $code === 0) $outcome = 'completed';
    elseif ($code === 0 && $errors !== null) {
        if ($errors > 0) $outcome = 'errors';
        elseif ($kind !== 'unknown') $outcome = in_array($kind, ['paritycheck','readcheck'], true) ? 'passed' : 'completed';
    }
    // Only typed values and enumerated tokens are made available to downloads.
    $data = [
        'date'=>date('Y-m-d H:i:s', $stamp), 'operation'=>$kind, 'trigger'=>$trigger, 'mode'=>$mode,
        'result'=>$outcome, 'status'=>$code, 'errors'=>$errors, 'sizeKiB'=>$size,
        'runtimeSeconds'=>$runtime ?: null, 'elapsedSeconds'=>$elapsed,
        'inactiveSeconds'=>$runtime && $elapsed >= $runtime ? $elapsed - $runtime : null,
        'increments'=>$increments, 'bytesPerSecond'=>pctHistorySpeedBytes($speed),
        'fullCheck'=>$kind === 'paritycheck' && $action !== '' && $code === 0 && $errors !== null && $runtime > 0,
        'waitSeconds'=>(object)$waits,
    ];
    $unit = '';
    return [
        'data'=>$data, 'legacy'=>$legacy, 'weekday'=>pctT(date('l', $stamp)), 'statusText'=>$status,
        'sizeText'=>$size ? my_scale($size*1024, $unit, -1)." $unit" : '—',
        'speedText'=>!$speed ? '—' : (is_numeric($speed)
            ? ($data['bytesPerSecond'] ? my_scale($speed, $unit, 1)." $unit/s" : '—') : $speed),
    ];
}

$locale = pctLocaleDefinition();
$annotations = pctHistoryAnnotations();
$origins = [];
$lines = pctHistoryRows('/boot/config/parity-checks.log', $annotations, $origins);
$detailsByRow = [];
foreach ($annotations as $entry) {
    if (!is_string($entry['row'] ?? null)) continue;
    $versions = $entry['unraidVersions'] ?? null;
    if (!is_array($versions) || !$versions || array_values($versions) !== $versions
        || array_filter($versions, 'pctValidatedVersion') !== $versions) $versions = null;
    $waits = is_array($entry['waits'] ?? null) ? $entry['waits'] : [];
    $detailsByRow[hash('sha256', $entry['row'])] = [$versions, array_filter(
        array_intersect_key($waits, array_flip(pctWaitReasons())),
        static function ($value) { return is_int($value) && $value > 0; })];
}
$records = [];
$legacyCount = 0;
$skipped = ['format'=>0, 'date'=>0, 'malformed'=>0];
foreach (array_reverse($lines) as $row) {
    $hash = hash('sha256', $row);
    [$versions, $waits] = $detailsByRow[$origins[$hash] ?? $hash] ?? [null, []];
    $record = pctHistoryRecord($row, $waits, $reason);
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
$today = new DateTimeImmutable('today');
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
