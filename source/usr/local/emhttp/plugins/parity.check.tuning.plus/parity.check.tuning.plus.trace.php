<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// The progress lock serializes observations. Keep one bounded summary in RAM,
// never a second raw disk inventory or a stream of samples on the flash device.
function pctTraceRead(array $records) {
    $run = hash('sha256',implode('|',$records[0]));
    $state = json_decode((string)@file_get_contents('/var/run/parity.check.tuning.plus.trace',false,null,0,131072),true);
    if (($state['run'] ?? '') !== $run || !is_array($state['drives'] ?? null) || !is_array($state['owners'] ?? null))
        return ['run'=>$run,'drives'=>[],'owners'=>[]];
    $state['owners'] = array_filter($state['owners'],static function ($owner) {
        return in_array($owner,pctWaitReasons(),true);
    });
    $state['drives'] = pctReportDriveReadings($state['drives']);
    return ['run'=>$run,'drives'=>$state['drives'],'owners'=>$state['owners'],
        'layout'=>pctReportSavedLayout($state['layout'] ?? null)];
}

function pctReportDriveReadings(array $source) {
    $drives = [];
    foreach (array_slice($source,0,128,true) as $name=>$drive) {
        if (!is_array($drive) || !preg_match('/^(?:disk[0-9]{1,3}|parity2?)$/D',$name)) continue;
        foreach (['first','peak','last','pause','resume'] as $key) {
            $v = $drive[$key] ?? null;
            $drives[$name][$key] = (is_int($v) || is_float($v)) && is_finite($v) ? $v : null;
        }
    }
    return $drives;
}

function pctTraceObserve(array $records, $owner = null) {
    global $parityTuningPlusCfg;
    try {
        $state = pctTraceRead($records);
        $previous = $state;
        $last = end($records);
        if (in_array($owner,pctWaitReasons(),true) && (int)$last[8] === 0 && (int)$last[3] > 0) {
            $state['owners'][$last[3]] = $owner;
            $state['owners'] = array_slice($state['owners'],-256,null,true);
        }
        [$disks,$display] = pctTemperatureInputs();
        if ($last[7] === 'STARTED' && (int)$last[9] > 0 && !in_array($last[0], ['COMPLETED','CANCELLED'], true)) {
            $layout = pctReportLayout($disks);
            if (!isset($state['layout']) && count($records) === 1) $state['layout'] = $layout;
            // An observed slot change during a run invalidates exact comparisons.
            if (($state['layout']['key'] ?? '') !== $layout['key']) $state['layout'] = [];
        }
        $entries = pctDiskEntries(is_array($disks) ? $disks : []);
        foreach ($entries as $name=>$disk) {
            if (!preg_match('/^(?:parity2?|disk[0-9]{1,3})$/D',$name)) continue;
            if (count($state['drives']) >= 128 && !isset($state['drives'][$name])) continue;
            $temp = pctDiskTemperature($disk);
            $limit = $parityTuningPlusCfg['parityTuningPlusHeat'] && is_array($display)
                ? pctDiskTemperatureLimit($disk,$display,'hotTemp') : 0;
            [$pause, $resume] = pctHeatThresholds($limit, $parityTuningPlusCfg);
            $prior = $state['drives'][$name] ?? [];
            $high = $prior['peak'] ?? null;
            $state['drives'][$name] = [
                'first'=>$prior ? $prior['first'] : $temp,
                'peak'=>$temp === null ? $high : ($high === null ? $temp : max($temp,$high)),
                'last'=>$temp,
                'pause'=>$pause,'resume'=>$resume,
            ];
        }
        foreach ($state['drives'] as $name=>$values) {
            if (!isset($entries[$name])) $state['drives'][$name]['last'] = null;
        }
        $json = json_encode($state);
        if ($json !== false && $json !== json_encode($previous)) pctAtomicStateWrite('/var/run/parity.check.tuning.plus.trace',$json);
    } catch (Throwable $error) {
        parityTuningPlusLoggerDebug('Report observation unavailable');
    }
}

// Derive one event per native segment. Repeated hook and monitor rows share a
// start. A cumulative error checkpoint is never treated as an error delta.
function pctTraceSegments(array $records, array $owners, $exit, $reached) {
    $segments = [];
    $peaks = [];
    $ends = pctProgressSegmentEnds($records);
    $size = max(array_column($records,10));
    foreach ($records as $row) {
        $start = (int)$row[3];
        $end = $ends[$start] ?? 0;
        $event = $row[0];
        $peaks[$start] = max($peaks[$start] ?? 0, pctProgressCheckpointErrors($row));
        if ($start <= 0) continue;
        $terminal = in_array($event,['COMPLETED','CANCELLED'],true);
        if (!$terminal && !pctPausedTrigger($row) && !in_array($event,['STOPPING','PAUSE','PAUSE (MANUAL)','PAUSE (RESTART)'],true)) continue;
        $reason = $terminal ? ($exit === 0 ? 'complete' : ($exit === -4 ? 'canceled' : 'failed'))
            : ($owners[$start] ?? (in_array($event,['STOPPING','PAUSE (RESTART)'],true) ? 'restart' : 'unowned'));
        $position = $terminal ? ($exit === 0 ? $reached : null) : (int)$row[9];
        // Keep a measured position even if the kernel never reported a
        // finish. It is the baseline for the following segment, not a rate.
        $segments[$start] = ['start'=>$start,'end'=>$end,
            'position'=>$position > 0 && $position <= $size ? $position : null,
            'errors'=>$peaks[$start],'reason'=>$reason];
    }
    $previous = 0;
    $index = 0;
    foreach ($segments as $key=>&$segment) {
        $segment['number'] = ++$index;
        $position = $segment['position'];
        if ($segment['end'] <= $segment['start']) {
            $previous = $position;
            unset($segments[$key]);
            continue;
        }
        $segment['speed'] = $previous !== null && $position > $previous
            ? ($position-$previous)*1024/($segment['end']-$segment['start'])/1e6 : null;
        $previous = $position;
    }
    unset($segment);
    return array_values($segments);
}

// Estimate only within complete future windows, with a bounded forecast.
function pctReportForecast($seconds, DateTimeImmutable $now, array $config) {
    $edges = pctScheduleEdges($config);
    if (!$edges || $seconds <= 0) return null;
    $events = [];
    foreach ($edges as $edge=>$expr) {
        foreach (pctCronOccurrences($expr,$now,64) as $stamp) $events[$stamp] = $edge;
    }
    ksort($events,SORT_NUMERIC);
    $start = null;
    $windows = 0;
    foreach ($events as $stamp=>$edge) {
        if ($edge === 'resume') {
            if (!$start) $start = $stamp;
        } elseif ($start) {
            $windows++;
            if ($seconds <= $stamp-$start) return ['finish'=>$start+(int)ceil($seconds),'windows'=>$windows];
            $seconds -= $stamp-$start;
            $start = null;
        }
    }
    return null;
}

function pctTraceSummary(array $context) {
    $peak = null;
    $missing = $near = 0;
    $hottest = '';
    foreach ($context['drives'] ?? [] as $slot=>$drive) {
        if ($drive['last'] === null) $missing++;
        if ($drive['peak'] === null) continue;
        if ($peak === null || $drive['peak'] > $peak) {
            $peak = $drive['peak'];
            $hottest = $slot;
        }
        if ($drive['pause'] !== null && $drive['peak'] >= $drive['pause']-2) $near++;
    }
    $thermal = count(array_filter($context['segments'] ?? [],static function ($s) { return $s['reason']==='heat'; }));
    return compact('peak','missing','near','hottest','thermal');
}
