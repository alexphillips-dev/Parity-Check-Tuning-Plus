<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

if (!defined('PARITY_TUNING_PLUS_PLUGIN') && !defined('PCT_PLUS_READ_ONLY')) define('PCT_PLUS_READ_ONLY', true);
require_once __DIR__.'/parity.check.tuning.plus.helpers.php';
require_once __DIR__.'/parity.check.tuning.plus.report.php';

// A bounded, left-to-right strip of the aligned range. A marked block contains
// a saved pre-start syslog sample, never a new error inferred from an aggregate.
function pctAssistantMapSnapshot($start, $end, $last, array $sectors) {
    $width = intdiv($end-$start-1, 24)+1;
    $blocks = [];
    for ($a = $start; $a < $end; $a = $b) {
        $b = $a+min($width, $end-$a);
        $state = $last >= $b ? 'observed' : ($last > $a ? 'partial' : 'unseen');
        $sample = false;
        foreach ($sectors as $sector) {
            if ($sector >= $a && $sector < $b) { $sample = true; break; }
        }
        $blocks[] = [$state, $sample];
    }
    return ['blocks'=>$blocks, 'width'=>$width, 'extra'=>max(0,$last-$end),
        'colors'=>['observed'=>'#00796b', 'partial'=>'#4682bb', 'unseen'=>'#d3dfed']];
}

// Only explicitly typed observations reach a report. In particular, never infer
// the final sector from a successful exit or treat historical hits as new errors.
function pctAssistantReportData(array $record, array $mail) {
    $number = static function ($value) { return is_int($value) && $value >= 0 ? $value : null; };
    $date = static function ($value) {
        return is_int($value) && $value > 0 && $value <= time()
            ? pctScheduleNow($value)->format('Y-m-d H:i:s P') : '-';
    };
    $identity = pctReportIdentity($mail);
    $id = $record['id'] ?? null;
    if (!pctAssistantRecordId($id)) $id = '';
    $size = $number($record['size'] ?? null);
    $start = $number($record['startSector'] ?? null);
    $end = $number($record['endSector'] ?? null);
    $last = $number($record['lastSector'] ?? null);
    $errors = $number($record['errors'] ?? null);
    $duration = $number($record['duration'] ?? null);
    $monitor = $number($record['monitor'] ?? null);
    $correct = $record['correct'] ?? null;
    $stop = $record['stopConfirmed'] ?? null;
    $mode = $correct === true ? ['Correcting', pctT('Correcting')] :
        ($correct === false ? ['Non-correcting', pctT('Non-Correcting')] : ['-', '-']);
    $confirmed = $stop === true ? ['Plus stop confirmed', pctT('Plus stop confirmed')] :
        ($stop === false ? ['No confirmed Plus stop', pctT('No confirmed Plus stop')] : ['-', '-']);
    $outcome = $record['outcome'] ?? null;
    $states = [
        'finished'=>['Completed', pctT('Completed')],
        'canceled'=>['Canceled', pctT('Canceled')],
        'error'=>['Failed', pctT('Failed')],
        'interrupted'=>['Interrupted', pctT('Interrupted')],
        'notStarted'=>['Partial check not started', pctT('Partial check not started')],
        'stopUnconfirmed'=>['Stop unconfirmed', pctT('No confirmed Plus stop')],
    ];
    $status = is_string($outcome) && isset($states[$outcome]) ? $states[$outcome] : ['Unknown', pctT('Unknown')];
    $tone = '#a94a14';
    if ($outcome === 'stopUnconfirmed') {
        $note = ['Automatic stop unconfirmed. Check the operation on Main.', pctT('Automatic stop unconfirmed. Check the operation on Main.')];
    } elseif ($outcome === 'notStarted') {
        $note = ['Verify array status before retrying.', pctT('Start unconfirmed. Check array status before retrying.')];
    } elseif ($outcome === 'error') {
        $note = ['Review the native status and Unraid system log.', pctT('The operation failed. Review the native status and Unraid system log.')];
    } elseif ($errors > 0) {
        $note = ['Errors were reported. Review disk health and the operation history.', pctT('Errors were reported. Review disk health and the operation history.')];
        if ($outcome === 'finished') $status = ['Completed with errors', pctT('Completed with errors')];
    } elseif ($outcome === 'finished' && $errors === 0) {
        $tone = '#00796b';
        $note = ['No errors reported for this partial check.', pctT('The operation finished without reported errors.')];
    } else {
        $note = ['Review the result in Unraid Main and History.', pctT('Review the result in Unraid Main and History.')];
    }
    $valid = $start !== null && $end > $start && (!$size || $end <= $size*2);
    $requested = $valid ? pctPartialRequestedStart($record) : null;
    $sectors = [];
    if ($valid && is_array($record['sectors'] ?? null)) {
        foreach ($record['sectors'] as $sector) {
            if (is_int($sector) && $sector >= ($requested ?? $start) && $sector < $end) $sectors[$sector] = $sector;
            if (count($sectors) === 32) break;
        }
        sort($sectors, SORT_NUMERIC);
    }
    $fraction = null;
    $coverage = '-';
    if ($valid && $last !== null && $last >= $start && (!$size || $last <= $size*2)) {
        $fraction = min(1, ($last-$start)/($end-$start));
        $coverage = ($last >= $end ? '100.0' : number_format(min(99.9,100*$fraction),1,'.','')).'%';
    }
    $metrics = [
        ['Observed coverage', pctT('Observed coverage'), $coverage],
        ['Elapsed time', pctT('Elapsed Time'), $duration === null ? '-' : pctReportTime($duration)],
        ['Errors', pctT('Errors'), $errors ?? '-']
    ];
    $bounds = [
        ['Requested start sector', pctT('Start point for check'), $requested ?? '-'],
        ['Aligned start sector', pctT('Aligned start sector'), $start ?? '-'],
        ['Requested end sector', pctT('Requested end sector'), $end ?? '-'],
        ['Last observed sector', pctT('Last observed sector'), $last ?? '-']
    ];
    $details = [
        ['Correction mode', pctT('Correction mode'), $mode[0], $mode[1]],
        ['Automatic stop', pctT('Status'), $confirmed[0], $confirmed[1]],
        ['Started', pctT('Start date'), $date($record['startedAt'] ?? null)],
        ['Finished', pctT('End date'), $date($record['completedAt'] ?? null)],
        ['Monitor interval', pctT('Monitor interval'), $monitor ? "$monitor min" : '-', $monitor ? $monitor.' '.pctT('min') : '-'],
        ['Checkable capacity', pctT('Checkable capacity'), $size ? "$size KiB" : '-'],
        ['Unraid version', pctT('Unraid version'), pctValidatedVersion($record['version'] ?? null) ?? '-']
    ];
    $prior = [];
    if (is_array($record['previous'] ?? null)) {
        $elapsed = $number($record['previous']['duration'] ?? null);
        $count = $number($record['previous']['errors'] ?? null);
        if ($elapsed !== null) $prior[] = ['Elapsed time', pctT('Elapsed Time'), pctReportTime($elapsed)];
        if ($count !== null) $prior[] = ['Errors', pctT('Errors'), $count];
    }
    $sections = [['Sector range', pctT('Range'), $bounds], ['Operation details', pctT('Operation details'), $details]];
    if ($prior) $sections[] = ['Previous comparable check', pctT('Previous'), $prior];
    $caption = pctT('Up to 32 historical syslog sectors in the requested range.');
    $map = $outcome === 'finished' && $fraction !== null && $start % PCT_PARTIAL_SECTOR_ALIGNMENT === 0
        ? pctAssistantMapSnapshot($start,$end,$last,$sectors) : null;
    return compact('identity','id','status','tone','note','fraction','metrics','sections','sectors','caption','map');
}

function pctAssistantText(array $record, array $mail = []): string {
    $d = pctAssistantReportData($record, $mail);
    $lines = [trim($d['identity'].'  '.pctT('Parity Check Tuning Plus Assistant')), $d['status'][1], $d['note'][1], ''];
    foreach ($d['metrics'] as $row) $lines[] = $row[1].'  '.$row[2];
    foreach ($d['sections'] as [, $title, $rows]) {
        $lines[] = '';
        $lines[] = $title;
        foreach ($rows as $row) $lines[] = $row[1].'  '.($row[3] ?? $row[2]);
    }
    if ($d['sectors']) {
        $lines[] = '';
        $lines[] = $d['caption'];
        foreach (array_chunk($d['sectors'],4) as $group) $lines[] = implode('   ', $group);
    }
    if ($d['map']) $lines[] = pctT('Observed overrun').'  '.$d['map']['extra'].' '.pctT('Sectors');
    if ($d['id']) $lines[] = pctT('Report identification').'  '.$d['id'];
    return implode("\r\n",$lines);
}

function pctAssistantHtml(array $record, array $mail = []): string {
    $d = pctAssistantReportData($record, $mail);
    $locale = pctLocaleDefinition();
    $align = $locale['rtl'] ? 'right' : 'left';
    $end = $locale['rtl'] ? 'left' : 'right';
    $table = 'width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed"';
    $html = '<!doctype html><html lang="'.pctEscape($locale['tag']).'" dir="'.($locale['rtl']?'rtl':'ltr').'">'
        .'<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        .'<body style="margin:0;background:#edf1f6;color:#142137;font:15px/1.5 Arial,sans-serif;padding:12px">'
        .'<div style="max-width:650px;margin:auto;background:white;border-radius:16px;overflow:hidden;overflow-wrap:anywhere;text-align:'.$align.'">'
        .'<div style="background:#101e32;padding:24px;color:#fff"><b style="color:#ffad75">/// &nbsp;'
        .pctH('Parity Check Tuning Plus Assistant').'</b><h1 style="font-size:29px;margin:16px 0 0">'.pctEscape($d['status'][1]).'</h1>'
        .($d['identity'] !== '' ? '<div style="color:#bed0e5">'.pctEscape($d['identity']).'</div>' : '').'</div>'
        .'<div style="background:'.$d['tone'].';color:white;padding:13px 24px">'.pctEscape($d['note'][1]).'</div>'
        .'<div style="padding:18px;background:#f3f6fa"><table role="presentation" '.$table.'><tr>';
    foreach ($d['metrics'] as $row) {
        $html .= '<td valign="top" style="font-size:13px;color:#52647b;padding:4px">'.pctEscape($row[1])
            .'<div dir="ltr" style="font-size:18px;font-weight:bold;color:#101e32">'.pctEscape($row[2]).'</div></td>';
    }
    $html .= '</tr></table>';
    if ($d['fraction'] !== null) {
        $html .= '<div aria-hidden="true" dir="ltr" style="height:8px;background:#d3dfed;margin-top:12px">'
            .'<div style="height:8px;background:#00796b;width:'.$d['metrics'][0][2].'"></div></div>';
    }
    $html .= '</div><div style="padding:0 22px 22px">';
    if ($map = $d['map']) {
        $html .= '<h2 style="font-size:18px;margin:18px 0 6px">'.pctH('Array sector map').'</h2>'
            .'<div style="font-size:13px;color:#52647b">'.pctH('Sectors per block').' &middot; '.$map['width']
            .' &nbsp; '.pctH('Observed overrun').' &middot; '.$map['extra'].' '.pctH('Sectors').'</div>'
            .'<table role="presentation" aria-hidden="true" dir="ltr" '.$table.'><tr>';
        foreach ($map['blocks'] as [$state,$hit]) {
            $html .= '<td height="18" bgcolor="'.$map['colors'][$state].'" style="border:1px solid white;'
                .'border-bottom:4px solid '.($hit?'#792891':'#fff').';font-size:1px">&nbsp;</td>';
        }
        $html .= '</tr></table><div style="font-size:13px;color:#52647b">';
        foreach (['observed'=>pctT('Observed traversal'),'partial'=>pctT('Partly traversed'),'unseen'=>pctT('Unobserved')] as $key=>$label) {
            $html .= '<span style="color:'.$map['colors'][$key].'">&#9632;</span> '.pctEscape($label).' &nbsp; ';
        }
        if ($d['sectors']) $html .= '<span style="color:#792891">&#9644;</span> '.pctH('Historical log entries');
        $html .= '</div><div style="font-size:12px;color:#52647b">'.pctH('The map covers the aligned range. The last block may be smaller.').'</div>';
    }
    foreach ($d['sections'] as $index=>[, $title, $rows]) {
        $html .= '<h2 style="font-size:18px;margin:20px 0 6px"><span style="font:14px monospace;color:#a94a14">0'
            .($index+1).'</span>&nbsp; '.pctEscape($title).'</h2><table '.$table.'>';
        foreach ($rows as $row) {
            $html .= '<tr><th scope="row" width="44%" style="text-align:'.$align.';font:14px/1.5 Arial,sans-serif;color:#52647b;padding:7px 0;padding-'.$end.':8px;border-bottom:1px solid #e3e9f1">'
                .pctEscape($row[1]).'</th><td dir="auto" style="text-align:'.$end.';font:bold 14px/1.5 Arial,sans-serif;padding:7px 0;border-bottom:1px solid #e3e9f1">'
                .pctEscape($row[3] ?? $row[2]).'</td></tr>';
        }
        $html .= '</table>';
    }
    if ($d['sectors']) $html .= '<div style="background:#eef4fa;border-radius:8px;padding:14px;margin-top:18px">'
        .pctEscape($d['caption']).'<div dir="ltr" style="font:14px/1.8 monospace">'.implode(' &nbsp; ', $d['sectors']).'</div></div>';
    if ($d['id']) $html .= '<div style="margin-top:20px;color:#52647b;font-size:12px">'.pctH('Report identification')
        .' &middot; <span dir="ltr">'.$d['id'].'</span></div>';
    return $html.'</div></div></body></html>';
}

// A single A4 sheet. Fixed-width values retain every sector digit, including
// the exclusive end. Keep the sample list physically separate from run errors.
function pctAssistantPdf(array $record, array $mail = []): string {
    $d = pctAssistantReportData($record, $mail);
    $stream = '';
    $color = static function ($hex) {
        return sprintf('%.3F %.3F %.3F rg ',hexdec(substr($hex,1,2))/255,hexdec(substr($hex,3,2))/255,hexdec(substr($hex,5,2))/255);
    };
    $box = static function ($x,$y,$w,$h,$fill) use (&$stream,$color) {
        $stream .= $color($fill)."$x ".(842-$y-$h)." $w $h re f\n";
    };
    $text = static function ($x,$y,$size,$font,$fill,$value) use (&$stream,$color) {
        $value = strtr((string)$value,['\\'=>'\\\\','('=>'\(',')'=>'\)']);
        $stream .= $color($fill)."BT /$font $size Tf $x ".(842-$y)." Td ($value) Tj ET\n";
    };
    $ink = '#101e32';
    $muted = '#4a607b';
    $paper = '#ffffff';
    $box(0,0,595,114,$ink);
    $text(36,31,12,'B','#ffad75','///   Parity Check Tuning Plus Assistant');
    $text(36,68,25,'B',$paper,strtoupper($d['status'][0]));
    $text(36,94,10,'M','#c9d9ed','PARTIAL CHECK'.($d['identity'] !== '' ? '    /    '.$d['identity'] : ''));
    $box(0,114,595,31,$d['tone']);
    $text(36,134,11,'B',$paper,$d['note'][0]);
    $box(0,145,595,88,'#f1f5fa');
    foreach ($d['metrics'] as $index=>$row) {
        $x = 36+180*$index;
        $text($x,168,9,'B',$muted,strtoupper($row[0]));
        $text($x,194,min(18,(int)floor(260/strlen((string)$row[2]))),'M',$ink,$row[2]);
    }
    if ($d['fraction'] !== null) {
        $box(36,211,523,7,'#d3dfed');
        $box(36,211,(int)floor(523*$d['fraction']),7,'#00796b');
    }
    $y = 261;
    if ($map = $d['map']) {
        $text(36,252,12,'B',$ink,'Array sector map');
        $text(168,252,9,'M',$muted,'Sectors per block: '.$map['width']);
        $text(382,252,9,'M',$muted,'Overrun: +'.$map['extra'].' sectors');
        $count = count($map['blocks']);
        foreach ($map['blocks'] as $i=>[$state,$hit]) {
            $x = intdiv($i*523,$count);
            $w = intdiv(($i+1)*523,$count)-$x-1;
            $box(36+$x,259,$w,12,$map['colors'][$state]);
            if ($hit) $box(36+$x,272,$w,3,'#792891');
        }
        $keys = [[36,'Observed','#00796b'],[129,'Partial','#4682bb'],[214,'Unobserved','#d3dfed']];
        if ($d['sectors']) $keys[] = [318,'Historical syslog sector','#792891'];
        foreach ($keys as [$x,$label,$fill]) {
            $box($x,281,8,8,$fill);
            $text($x+13,288,9,'R',$muted,$label);
        }
        $text(36,301,9,'R',$muted,'Aligned range only. The last block may be smaller. Progress does not indicate disk health.');
        $y = 323;
    }
    foreach ($d['sections'] as $index=>[$heading, , $rows]) {
        $text(36,$y,11,'M','#a94a14','0'.($index+1));
        $text(60,$y,14,'B',$ink,$heading);
        if ($index === 0) $text(361,$y,9,'M',$muted,'512 B PER SECTOR   /   EXCLUSIVE END');
        $y += 11;
        foreach ($rows as $i=>$row) {
            if ($i % 2 === 0) $box(36,$y,523,18,'#f1f5fa');
            $text(44,$y+14,10,'R',$muted,$row[0]);
            $text(229,$y+14,10,'M',$ink,$row[2]);
            $y += 18;
        }
        $y += 16;
    }
    if ($d['sectors']) {
        $text(36,$y,11,'B',$ink,'Up to 32 historical syslog sectors in the requested range.');
        $y += 9;
        foreach (array_chunk($d['sectors'],4) as $i=>$group) {
            if ($i % 2 === 0) $box(36,$y,523,16,'#eef4fa');
            foreach ($group as $column=>$sector) $text(44+130*$column,$y+11,9,'M',$ink,$sector);
            $y += 16;
        }
    }
    $box(36,786,523,1,'#d3dfed');
    $text(36,804,9,'R',$muted,'Coverage uses the last observed position relative to the aligned range. A dash means no measurement.');
    if ($d['id']) $text(36,821,9,'M',$muted,'REPORT ID   '.$d['id']);
    return pctPdfDocument([$stream]);
}
