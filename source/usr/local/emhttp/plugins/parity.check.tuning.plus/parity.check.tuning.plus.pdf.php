<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// Each row carries selectable text and an optional numeric range for a vector
// bar. Paginate on row boundaries, repeating the section and column headers.
function pctPdfTables(array $r) {
    if (($r['pdf'] ?? '') === 'summary') return [];
    $c = $r['context'];
    $tables = [];
    $date = static function ($at) { return pctScheduleNow($at)->format('Y-m-d H:i:s'); };
    $rows = [];
    if (!empty($r['forecast'])) {
        $rows[] = ['Estimated finish if uninterrupted   '.$date($r['forecast']['finish'])];
        $rows[] = ['Estimated windows remaining          '.$r['forecast']['windows']];
    }
    if (!empty($c['owner'])) $rows[] = ['Pause owner                          '.$c['owner']];
    if (!empty($c['next'])) $rows[] = ['Next eligible window                 '.$date($c['next'])];
    if (!empty($c['blockers'])) $rows[] = ['Current restrictions                 '.implode(', ',$c['blockers'])];
    if ($r['event']==='increment' && $r['position'] > 0 && $r['fraction'] !== null) {
        $remaining = $r['size']-$r['position'];
        $rows[] = ['Remaining work                       '.number_format($remaining).' KiB'];
        $estimate = $remaining*$r['duration']/$r['position'];
        if ($r['eta'] && $r['timed'] && $estimate < PHP_INT_MAX) $rows[] = ['Estimated active time remaining       '.pctReportTime((int)ceil($estimate))];
    }
    if ($rows) $tables[] = ['Next steps','Estimates assume the observed average speed. Other restrictions can delay resume.',$rows];

    $segments = $c['segments'] ?? [];
    if ($segments) {
        $base = max(1,$r['increments']-count($segments)+1);
        $timeline = $speeds = [];
        $max = max(1,max(array_column($segments,'speed')));
        foreach ($segments as $i=>$s) {
            $number = $s['number'] ?? ($base+$i);
            $runtime = $s['end']-$s['start'];
            $from = ($s['start']-$r['start'])/max(1,$r['end']-$r['start']);
            $to = ($s['end']-$r['start'])/max(1,$r['end']-$r['start']);
            $timeline[] = [sprintf('%3d   %s   %s   %s   %s',$number,$date($s['start']),$date($s['end']),
                pctReportTime($runtime),$s['reason']),$from,$to];
            $progress = $s['position'] && $r['size'] > 0 ? number_format($s['position'] === $r['size'] ? 100 : min(99.99,100*$s['position']/$r['size']),2).'%' : '-';
            $speeds[] = [sprintf('%3d     %-21s  %-10s  %-16s  %s',$number,
                $s['position'] ? number_format($s['position']) : '-', $progress,
                $s['speed'] !== null ? number_format($s['speed'],2) : '-', $s['errors']),0,($s['speed'] ?? 0)/$max];
        }
        $tables[] = ['Activity timeline','  #   Started               Ended                 Runtime    End reason',$timeline];
        $tables[] = ['Increment performance','  #     Position (KiB)         Progress    Average MB/s      Errors observed',$speeds];
    }
    if (!empty($c['waits'])) {
        $waits = [];
        foreach ($c['waits'] as $reason=>$seconds) $waits[] = [sprintf('%-20s %s',$reason,pctReportTime($seconds)),0,$seconds/max(1,max($c['waits']))];
        $tables[] = ['Observed waits','Durations can overlap. Bars are relative to the longest observed wait.',$waits];
    }

    if (isset($r['speedComparison'])) {
        $rows = [];
        $rows[] = ['Current    '.$r['metrics'][1][2].'   /   Previous    '.number_format(reset($r['history'])['speed'],2).' MB/s'];
        $max = max(1,max(array_column($r['history'],'speed')),$r['speedMB']);
        foreach (array_reverse($r['history'],true) as $at=>$h) {
            $rows[] = [sprintf('%s     %-10s   %-12s  %-7s  %-7s   %s',$date($at),number_format($h['speed'],2),
                pctReportTime($h['runtime']),$h['errors'],$h['increments'] ?? '-',isset($h['inactive']) ? pctReportTime($h['inactive']) : '-'),0,$h['speed']/$max];
        }
        $tables[] = ['Comparable full checks','Finished                MB/s         Runtime       Errors   Runs      Inactive',$rows];
        $rows = [];
        foreach (['runtime'=>'Runtime','speed'=>'Speed (MB/s)','errors'=>'Errors','increments'=>'Increments','inactive'=>'Inactive time'] as $key=>$label) {
            $sample = array_filter(array_column($r['history'],$key),'is_numeric');
            $median = $key === 'speed' ? $r['speedComparison']['median'] : pctReportMedian($sample);
            if ($median === null) continue;
            $value = ['runtime'=>$r['duration'],'speed'=>$r['speedMB'],'errors'=>$r['errors'],'increments'=>$r['increments'],
                'inactive'=>$r['end']-$r['start']-$r['duration']][$key];
            $time = in_array($key,['runtime','inactive'],true);
            $change = $key === 'speed' ? $r['speedComparison']['label']
                : ($median > 0 ? sprintf('%+.1f%%',100*($value/$median-1)) : '-');
            $rows[] = [sprintf('%-21s %-15s %-15s %-13s %d',$label,$time ? pctReportTime($value) : number_format($value,2),
                $time ? pctReportTime((int)round($median)) : number_format($median,2),
                $change,count($sample))];
        }
        $tables[] = ['Baseline comparison','Metric                Current         Median          Change        Samples',$rows];
    }

    $layout = $c['layout'] ?? [];
    $rows = [];
    if (!empty($layout['key'])) $rows[] = ['Data drives   '.$layout['data'].'       Parity drives   '.$layout['parity']];
    $thermal = $r['thermal'] ?? [];
    if (isset($thermal['peak']) || !empty($thermal['missing']) || !empty($thermal['thermal'])) {
        $rows[] = ['Highest observed    '.($thermal['peak'] ?? '-').' C     Thermal pauses    '.$thermal['thermal']];
        $rows[] = ['At or within 2 C of pause limit    '.$thermal['near'].'     Missing latest readings    '.$thermal['missing']];
    }
    if ($rows) $tables[] = ['Array overview','Array slots only. Temperature summaries use available observations.',$rows];
    if (!empty($c['drives']) && !empty($r['showDrives'])) {
        $rows = [];
        foreach ($c['drives'] as $slot=>$d) {
            $rows[] = [sprintf('%-14s %-10s %-10s %-10s %-10s %s',$slot,$d['first'] ?? '-',$d['peak'] ?? '-',
                $d['last'] ?? '-',$d['pause'] ?? '-',$d['resume'] ?? '-')];
        }
        $tables[] = ['Drive temperatures (C)','Slot           First      Peak       Latest     Pause      Resume',$rows];
    }
    if ($r['appendix'] ?? true) {
        $rows = [['Generated     '.pctScheduleNow()->format('Y-m-d H:i:s P').'     '.pctScheduleNow()->getTimezone()->getName()],
            ['Report ID     '.($r['id'] ?? 'SAMPLE').'       Native action   '.$r['action'].'       Trigger   '.$r['trigger']],
            ['Errors are observed checkpoints. Values may repeat or reset between segments.']];
        if ($segments) $rows[] = ['Timeline bars show active intervals. Speed bars share a scale within each table.'];
        if (!empty($c['drives'])) $rows[] = ['Thermal peaks are sampled. Missing readings and unknown positions use a dash.'];
        foreach ($r['versions'] ?? [] as $version) $rows[] = ['Observed Unraid version   '.$version];
        $tables[] = ['Technical notes','Units use decimal MB/s and TB. Times are local to the server.',$rows];
    }
    return $tables;
}

function pctPdfDocument(array $pages) {
    $objects = [1=>'<< /Type /Catalog /Pages 2 0 R >>',
        3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        4=>'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        5=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>'];
    $kids = [];
    foreach ($pages as $i=>$stream) {
        $page = 6+2*$i;
        $kids[] = "$page 0 R";
        $objects[$page] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /R 3 0 R /B 4 0 R /M 5 0 R >> >> /Contents '.($page+1).' 0 R >>';
        $objects[$page+1] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
    }
    $objects[2] = '<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';
    ksort($objects);
    $pdf = "%PDF-1.4\n";
    $count = count($objects)+1;
    $xref = "xref\n0 $count\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref .= sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf .= "$i 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}
