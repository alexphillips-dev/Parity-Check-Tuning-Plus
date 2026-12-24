<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

require_once __DIR__.'/parity.check.tuning.plus.history.store.php';
require_once __DIR__.'/parity.check.tuning.plus.completion.php';
require_once __DIR__.'/parity.check.tuning.plus.wait.php';

// A native row can share an end time with an annotation. Match the persisted
// Plus row, allowing only reconciliation of status and errors, before using its size.
function pctReportHistorySize(array $fields, $entry, $data) {
    if (!$data || !is_string($entry['row'] ?? null)
        || ($entry['finish'] ?? null) !== pctHistoryTimestamp($fields[0])
        || ($entry['action'] ?? null) !== ($fields[5] ?? '')) return null;
    $saved = explode('|',$entry['row']);
    if (array_diff_key($fields,[3=>1,4=>1]) !== array_diff_key($saved,[3=>1,4=>1])) return null;
    $size = $data['sizeKiB'];
    $recorded = pctHistoryAnnotationSize($entry);
    if ($size === null && count($fields) === 9) return $recorded;
    if (!$size || (float)(int)$size !== (float)$size) return null;
    if ((isset($entry['sizeKiB']) || isset($entry['report']['size'])) && $recorded !== (int)$size) return null;
    return (int)$size;
}

// The Assistant can estimate from a native full check even when it has no
// report snapshot. Keep these samples separate from strict report comparisons.
function pctAssistantRateSamples($size, $layout) {
    $rates = ['noncorrecting'=>[], 'correcting'=>[]];
    $samples = [];
    $annotations = pctHistoryAnnotations(true);
    $rows = $size > 0 && is_array($annotations)
        ? pctHistoryRows(CONFIG_DIR.'/parity-checks.log', $annotations) : [];
    $now = time();
    foreach (array_reverse($rows) as $row) {
        $fields = array_map('trim', explode('|', $row));
        $finish = pctHistoryTimestamp($fields[0]);
        if (!$finish || $finish >= $now || !preg_match('/^check [PQ](?: [PQ])?$/D', $fields[5] ?? '')) continue;
        $data = pctHistoryRecord($row, [], $reason, true)['data'] ?? null;
        if (!$data || !$data['fullCheck'] || $data['runtimeSeconds'] > $finish) continue;
        $key = $finish.'|'.$fields[5];
        $entry = $annotations[$key] ?? [];
        if (isset($annotations['partial:'.$key])) continue;
        $extended = count($fields) >= 8;
        if ($extended && (!$data['increments'] || $data['elapsedSeconds'] < $data['runtimeSeconds']
            || $data['elapsedSeconds'] > $finish || $data['mode'] === 'unknown')) continue;
        if ($entry) {
            if (pctReportHistorySize($fields, $entry, $data) !== $size) continue;
        } elseif ($data['sizeKiB'] !== (float)$size) continue;
        $savedLayout = $entry['layout'] ?? $entry['report']['layout']['key'] ?? '';
        if ($savedLayout !== '' && $savedLayout !== $layout) continue;
        // Native rows omit correction policy. Never combine these with matched runs.
        $group = !$extended ? 'native' : ($savedLayout !== '' ? 'matched' : 'mode');
        $mode = $data['mode'];
        if (count($samples[$mode][$group] ?? []) < 25) {
            $samples[$mode][$group][$finish] = ['date'=>$data['date'],'runtime'=>$data['runtimeSeconds'],
                'speed'=>$size * 1024 / $data['runtimeSeconds'],'errors'=>$data['errors']];
        }
    }
    $sources = [];
    foreach ($rates as $mode=>$_) {
        foreach (['matched','mode','native'] as $group) {
            $values = $samples[$group === 'native' ? 'unknown' : $mode][$group] ?? [];
            if (!$values) continue;
            $rates[$mode] = array_column($values, 'speed');
            $sources[$mode] = ['group'=>$group, 'count'=>count($values),'checks'=>array_values($values)];
            break;
        }
    }
    return [$rates, $sources];
}

// Re-read reconciled History on every request. The browser selects an opaque
// snapshot, never supplies a report body, action, recipient or filesystem path.
function pctReportChoices() {
    $annotations = pctHistoryAnnotations();
    $choices = [];
    foreach (array_reverse(pctHistoryRows(CONFIG_DIR.'/parity-checks.log',$annotations)) as $row) {
        $fields = explode('|',$row);
        $finish = pctHistoryTimestamp($fields[0]);
        $action = $fields[5] ?? '';
        if (!$finish || !preg_match('/^(?:check(?: [PQ]){0,2}|(?:recon|clear)(?: (?:[PQ]|D?[0-9]{1,3})){0,2})$/D',$action)) continue;
        $entry = $annotations[$finish.'|'.$action] ?? [];
        $data = pctHistoryRecord($row,[],$reason,true)['data'] ?? null;
        if (!$data || !$data['runtimeSeconds'] || $data['elapsedSeconds'] < $data['runtimeSeconds']
            || $data['elapsedSeconds'] > $finish || !$data['increments'] || $data['errors'] === null
            || $data['status'] === null || in_array($data['operation'],['unknown','partial'],true)
            || ($data['operation']==='paritycheck' && $data['mode']==='unknown')) continue;
        $size = pctReportHistorySize($fields, $entry, $data);
        if ($size === null) continue;
        $id = hash('sha256',$row);
        $choices[$id] = ['data'=>$data,'action'=>$action,'end'=>$finish,'size'=>(int)$size,'entry'=>$entry];
        if (count($choices) >= 25) break;
    }
    return $choices;
}

// Treat saved JSON as untrusted. Rebuild strictly typed display fields and
// discard unknown properties, labels, identifiers and damaged observations.
function pctReportRestore(array $choice) {
    $entry = $choice['entry'];
    $d = $choice['data'];
    $end = $choice['end'];
    $start = $end-$d['elapsedSeconds'];
    $size = $choice['size'];
    $snapshot = is_array($entry['report'] ?? null) ? $entry['report'] : [];
    $context = ['id'=>'HISTORY','waits'=>[],'drives'=>[],'segments'=>[]];
    if (is_string($snapshot['id'] ?? null) && preg_match('/^[A-F0-9]{10}$/D',$snapshot['id'])) $context['id'] = $snapshot['id'];
    $layout = $snapshot['layout'] ?? [];
    if (is_string($layout['key'] ?? null) && preg_match('/^[a-f0-9]{64}$/D',$layout['key'])
        && is_int($layout['data'] ?? null) && is_int($layout['parity'] ?? null)) {
        $context['layout'] = array_intersect_key($layout,array_flip(['key','data','parity']));
    }
    foreach (pctWaitReasons() as $reason) {
        $seconds = $entry['waits'][$reason] ?? null;
        if (is_int($seconds) && $seconds>0) $context['waits'][$reason] = $seconds;
    }
    $context['drives'] = pctReportDriveReadings((array)($snapshot['drives'] ?? []));
    $position = $snapshot['position'] ?? null;
    if ($d['status'] !== 0 || !is_int($position) || $position <= 0 || $position > $size) $position = null;
    $reasons = array_merge(pctWaitReasons(),['complete','failed','canceled']);
    foreach (array_slice((array)($snapshot['segments'] ?? []),-128) as $segment) {
        if (!is_int($segment['start'] ?? null) || !is_int($segment['end'] ?? null)
            || $segment['start'] < $start || $segment['end'] > $end || $segment['end'] <= $segment['start']
            || !is_int($segment['errors'] ?? null) || !in_array($segment['reason'] ?? null,$reasons,true)) continue;
        $pos = $segment['position'] ?? null;
        $speed = $segment['speed'] ?? null;
        $reason = $segment['reason'];
        if ($segment['end'] === $end && $d['status'] !== 0) {
            $reason = $d['status'] === -4 ? 'canceled' : 'failed';
            $pos = $speed = null;
        }
        $number = $segment['number'] ?? null;
        $context['segments'][] = ['number'=>is_int($number) && $number>0 ? $number : null,
            'start'=>$segment['start'],'end'=>$segment['end'],'errors'=>$segment['errors'],
            'position'=>is_int($pos) && $pos>0 && $pos<=$size ? $pos : null,'reason'=>$reason,
            'speed'=>(is_float($speed) || is_int($speed)) && is_finite($speed) && $speed>0 ? $speed : null];
    }
    $versions = array_filter((array)($entry['unraidVersions'] ?? []),'pctValidatedVersion');
    return pctReportData('completion',$choice['action'],(int)($d['mode']==='correcting'),strtoupper($d['trigger']),
        $d['status'],$d['errors'],$size,$position,$start,$end,$d['runtimeSeconds'],$d['increments'],
        array_slice($versions,0,16),$context);
}
