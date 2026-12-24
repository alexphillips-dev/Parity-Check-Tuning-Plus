<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// Keep the slot layout comparable without retaining disk identifiers.
function pctReportLayout($inventory = null) {
    global $disks;
    $inventory = $inventory ?? $disks;
    $slots = [];
    foreach (pctDiskEntries(is_array($inventory) ? $inventory : []) as $name=>$disk) {
        if (preg_match('/^(?:parity2?|disk[0-9]+)$/D',$name)) $slots[$name] = (int)($disk['size'] ?? 0);
    }
    ksort($slots);
    $parity = count(array_intersect(['parity','parity2'],array_keys($slots)));
    return ['key'=>$slots ? hash('sha256',json_encode($slots)) : '', 'data'=>count($slots)-$parity,'parity'=>$parity];
}

function pctReportSavedLayout($layout) {
    if (!is_string($layout['key'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$layout['key'])
        || !is_int($layout['data'] ?? null) || $layout['data'] < 0
        || !is_int($layout['parity'] ?? null) || $layout['parity'] < 0 || $layout['parity'] > 2) return [];
    return array_intersect_key($layout,array_flip(['key','data','parity']));
}

function pctReportContext(array $records, $end, $pause, $exit = null, $reached = null) {
    $state = pctTraceRead($records);
    // An older journal may be retried after a reboot or a later run. Only
    // the matching trace can establish its original slot layout.
    $context = ['layout'=>$state['layout'] ?? [], 'waits'=>array_filter(pctAccumulateWaits(pctReadWaitState($records),$end)),
        'id'=>strtoupper(substr($state['run'],0,10))];
    $context['drives'] = $state['drives'];
    $context['segments'] = pctTraceSegments($records,$state['owners'],$exit,$reached);
    if ($pause) {
        global $var;
        $context['pause'] = pctPauseIdentity($var);
    }
    return $context;
}

// Only earlier, completed full checks from a matching layout, size and correction mode.
function pctReportComparisons(array $r, $depth) {
    $layout = $r['context']['layout']['key'] ?? '';
    if (!$layout || !$r['timed'] || $r['event'] !== 'completion' || $r['exit'] !== 0
        || pctDisplayKind($r['action']) !== 'paritycheck' || (float)$r['fraction'] !== 1.0) return [];
    $annotations = pctHistoryAnnotations();
    $rows = pctHistoryRows(CONFIG_DIR.'/parity-checks.log',$annotations,$origins,$epochs);
    $prior = [];
    foreach (array_reverse($rows,true) as $index=>$row) {
        $fields = explode('|',$row);
        $finish = $epochs[$index];
        if (!$finish || $finish >= $r['start'] || ($fields[5] ?? null) !== $r['action']) continue;
        $entry = $annotations[$finish.'|'.$r['action']] ?? [];
        if (($entry['layout'] ?? '') !== $layout || isset($prior[$finish])) continue;
        $data = pctHistoryRecord($row,[],$reason,true,$finish)['data'] ?? null;
        if (!$data || !$data['fullCheck'] || pctReportHistorySize($fields, $entry, $data, $finish) !== $r['size']
            || $data['mode'] !== ($r['correct'] ? 'correcting' : 'noncorrecting')) continue;
        $prior[$finish] = ['runtime'=>$data['runtimeSeconds'],'errors'=>$data['errors'],
            'increments'=>$data['increments'],'inactive'=>$data['inactiveSeconds'],
            'speed'=>$r['size']*1024/$data['runtimeSeconds']/1e6];
        if (count($prior) >= $depth) break;
    }
    return $prior;
}

function pctReportMedian(array $values) {
    sort($values,SORT_NUMERIC);
    $n = count($values);
    return $n ? ($values[intdiv($n-1,2)] + $values[intdiv($n,2)])/2 : null;
}

function pctReportIdentity(array $mail) {
    global $parityTuningPlusServer;
    $mode = $mail['identity'] ?? 'off';
    $name = $mode === 'alias' ? ($mail['alias'] ?? '') : ($mode === 'server' ? $parityTuningPlusServer : '');
    return is_string($name) && preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,39}$/D',$name) ? $name : '';
}

function pctReportEnrich(array $r, array $mail) {
    $mail += pctMailOptionDefaults();
    $r['pdf'] = $mail['pdf'];
    $r['appendix'] = $mail['appendix'] === '1';
    $r['link'] = $mail['link'];
    $r['eta'] = $mail['eta'] === '1';
    $c = $r['context'];
    if (!$mail['waits']) unset($c['waits']);
    if (!$mail['thermal']) unset($c['drives']);
    if (!$r['eta']) unset($c['next']);
    // Background and heat ownership is persisted after the journal append.
    // Read it at dispatch only for the exact pause that generated this report.
    if (isset($c['pause'])) {
        global $var, $parityTuningPlusPaused;
        if ($parityTuningPlusPaused && pctPauseStateMatches($c['pause'],$var)) {
            $state = pctStatusSnapshot(pctScheduleNow());
            $c['blockers'] = $state['blockers'];
            $c['owner'] = $state['pause_owner'];
            if (!empty($c['segments'])) $c['segments'][array_key_last($c['segments'])]['reason'] = $c['owner'] ?? 'unowned';
            if ($r['eta'] && !in_array($state['pause_owner'],['manual','unowned',null],true)) $c['next'] = $state['next_window'];
        }
    }
    $r['thermal'] = $mail['thermal'] ? pctTraceSummary($c) : ['peak'=>null,'missing'=>0,'thermal'=>0];
    if (!$mail['segments']) unset($c['segments']);
    $r['context'] = $c;
    $r['identity'] = pctReportIdentity($mail);
    $r['id'] = $c['id'] ?? 'SAMPLE';
    $r['showDrives'] = ($mail['drives'] ?? '0') === '1';
    $r['history'] = $mail['compare'] ? pctReportComparisons($r,(int)$mail['depth']) : [];
    $info = [];
    if ($r['thermal']['peak'] !== null) {
        $info[] = [pctT('Peak temperature'),'Peak temperature',$r['thermal']['peak'].' °C'];
        $info[] = [pctT('Thermal pauses'),'Thermal pauses',(string)$r['thermal']['thermal']];
    }
    if ($r['thermal']['missing']) $info[] = [pctT('Missing readings'),'Missing readings',(string)$r['thermal']['missing']];
    if (!empty($c['layout']['key'])) {
        $info[] = [pctT('Data drives'),'Data drives',(string)$c['layout']['data']];
        $info[] = [pctT('Parity drives'),'Parity drives',(string)$c['layout']['parity']];
    }
    if ($r['event'] === 'increment') {
        $labels = array_map('pctBlockerLabel',$c['blockers'] ?? []);
        $info[] = [pctT('Pause owner'),'Pause owner',($c['owner'] ?? '') === 'window' ? pctT('Increment window') : pctBlockerLabel($c['owner'] ?? 'unowned')];
        if ($labels) $info[] = [pctT('Current restrictions'),'Current restrictions',implode(', ',$labels)];
        if (!empty($c['next'])) $info[] = [pctT('Next eligible window'),'Next eligible window',
            pctScheduleNow($c['next'])->format('Y-m-d H:i P')];
        $remaining = $r['size'] - $r['position'];
        if ($remaining > 0 && $r['fraction'] !== null) {
            $info[] = [pctT('Remaining data'),'Remaining data',($remaining < 1000000 ? number_format($remaining).' KiB' : number_format($remaining*1024/1e12,3).' TB')];
            $estimate = $r['position'] > 0 && $r['timed'] ? $remaining*$r['duration']/$r['position'] : 0;
            if ($r['eta'] && $estimate > 0 && $estimate < PHP_INT_MAX) {
                global $parityTuningPlusCfg;
                if (!empty($c['next']) && ($c['owner'] ?? '') === 'window' && !array_diff($c['blockers'],['window'])) {
                    $forecast = pctReportForecast($estimate,pctScheduleNow(),$parityTuningPlusCfg);
                    if ($forecast) {
                        $r['forecast'] = $forecast;
                        $info[] = [pctT('Estimated finish if uninterrupted'),'Estimated finish',pctScheduleNow($forecast['finish'])->format('Y-m-d H:i P')];
                        $info[] = [pctT('Estimated windows left'),'Estimated windows',(string)$forecast['windows']];
                    }
                }
                $info[] = [pctT('Estimated active time left'),'Estimated active time left',pctReportTime((int)ceil($estimate))];
            }
        }
        if (in_array($c['owner'] ?? '',['manual','unowned'],true)) $r['note'] = pctT('Check the pause in Unraid before resuming manually.');
        elseif (!empty($c['next'])) $r['note'] = pctT('Resume depends on the schedule and all active restrictions clearing.');
    }
    if ($r['event'] === 'completion') {
        if ($r['exit'] === -4) $r['note'] = pctT('Canceled. Full coverage was not confirmed.');
        elseif ($r['exit'] !== 0) $r['note'] = pctT('The operation failed. Review the native status and Unraid system log.');
        elseif ($r['errors'] && !$r['correct'] && pctDisplayKind($r['action']) === 'paritycheck')
            $r['note'] = pctT('Non-correcting check. Review disk health and parity history before deciding on a correcting check.');
        elseif ($r['errors']) $r['note'] = pctT('Errors were reported. Review disk health and the operation history.');
        if ($mail['compare'] && pctDisplayKind($r['action']) === 'paritycheck' && !$r['exit'] && $r['timed']) {
            $n = count($r['history']);
            if ($n >= 3) {
                $median = pctReportMedian(array_column($r['history'],'speed'));
                // Normalize floating-point noise at the inclusive 15% boundary.
                // Use extra display precision if rounding would imply a warning.
                $change = round(100*($r['speedMB']/$median-1), 10);
                $digits = 1;
                while ($digits < 10 && $change > -15 && round($change, $digits) === -15.0) $digits++;
                $r['speedComparison'] = ['median'=>$median, 'review'=>$change <= -15,
                    'label'=>sprintf('%+.'.$digits.'F%%',$change)];
                $info[] = [pctT('Median speed').' ('.$n.')','Median speed',number_format($median,2).' MB/s'];
                $info[] = [pctT('Speed change'),'Speed change',$r['speedComparison']['label']];
                if (!$r['errors'] && $r['speedComparison']['review']) $r['note'] = pctT('Speed is below the recent median. Review concurrent activity, cooling and drive health if this persists.');
            } else $info[] = [pctT('History'),'History',pctT('Fewer than three comparable checks')];
        }
    }
    if ($r['thermal']['thermal'] >= 2 && !$r['errors'] && $r['exit'] === 0)
        $r['note'] = pctT('Repeated temperature pauses were observed. Review cooling and the configured limits.');
    if ($mail['format'] === 'summary') {
        $r['sections'] = [[pctT('Operation insights'),array_merge([$r['details'][1],$r['details'][2]],$info)]];
        return $r;
    }
    if ($info) array_splice($r['sections'],1,0,[[pctT('Operation insights'),$info]]);
    if (!empty($c['waits'])) {
        $rows = [];
        foreach ($c['waits'] as $reason=>$seconds) $rows[] = [pctBlockerLabel($reason),$reason,pctReportTime($seconds)];
        $r['sections'][] = [pctT('Observed waits may overlap'),$rows];
    }
    if (!empty($c['segments'])) {
        $rows = [];
        $first = max(1,$r['increments']-count($c['segments'])+1);
        foreach (array_slice($c['segments'],-10,null,true) as $index=>$s) {
            $rows[] = ['#'.($s['number'] ?? ($first+$index)).' · '.pctReportTime($s['end']-$s['start']),'',
                ($s['speed'] === null ? '-' : number_format($s['speed'],2).' MB/s').' · '.pctT('Errors').' '.$s['errors']];
        }
        $r['sections'][] = [pctT('Recent increments'),$rows];
    }
    return $r;
}
