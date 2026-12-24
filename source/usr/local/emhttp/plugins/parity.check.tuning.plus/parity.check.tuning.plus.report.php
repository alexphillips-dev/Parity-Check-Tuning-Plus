<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

require_once __DIR__.'/parity.check.tuning.plus.mail.php';
require_once __DIR__.'/parity.check.tuning.plus.status.php';
require_once __DIR__.'/parity.check.tuning.plus.report.history.php';
require_once __DIR__.'/parity.check.tuning.plus.insights.php';
require_once __DIR__.'/parity.check.tuning.plus.trace.php';
require_once __DIR__.'/parity.check.tuning.plus.pdf.php';

function pctReportSample() {
    $end = time();
    return pctReportData('test','check P',0,'SCHEDULED',0,0,7812500000,7812500000,
        $end-54000,$end,40000,3, ['7.2.0'], [
            'id'=>'SAMPLE','layout'=>['key'=>'sample','data'=>8,'parity'=>2],
            'drives'=>['parity'=>['first'=>30,'peak'=>42,'last'=>38,'pause'=>43,'resume'=>38],
                       'disk1'=>['first'=>29,'peak'=>39,'last'=>34,'pause'=>43,'resume'=>38]],
            'waits'=>['window'=>14000],
            'segments'=>[
                ['start'=>$end-54000,'end'=>$end-40000,'position'=>3007812500,'errors'=>0,'speed'=>220,'reason'=>'window'],
                ['start'=>$end-33000,'end'=>$end-19000,'position'=>5742187500,'errors'=>0,'speed'=>200,'reason'=>'window'],
                ['start'=>$end-12000,'end'=>$end,'position'=>7812500000,'errors'=>0,'speed'=>176.67,'reason'=>'complete']
            ]
        ]);
}

function pctReportTime($seconds) {
    return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds,60)%60,$seconds%60);
}

// Share the measured values between the localized email and the printable technical sheet.
function pctReportData($event,$action,$correct,$trigger,$exit,$errors,$size,$position,$start,$end,
                       $duration,$increments,$versions,$context = []) {
    // Use native endpoints for wall time, independent of when the monitor noticed a resume.
    $elapsed = $end - $start;
    $timed = $duration > 0 && $duration <= $elapsed;
    $pause = $event === 'increment';
    $sample = $event === 'test';
    $success = !$pause && $exit === 0;
    $attention = $errors > 0 || (!$pause && !$success);
    $title = $sample ? pctT('Test report') : ($pause ? pctT('Increment paused') :
        ($success ? ($errors ? pctT('Completed with errors') : pctT('Completed')) :
        ($exit === -4 ? pctT('Canceled') : pctT('Failed'))));
    $status = $sample ? 'TEST REPORT' : ($pause ? 'INCREMENT PAUSED' : ($success ?
        ($errors ? 'COMPLETED WITH ERRORS' : 'COMPLETED') : ($exit === -4 ? 'CANCELED' : 'FAILED')));
    $tone = $sample ? '#3956be' : ($attention ? '#b53c27' : ($pause ? '#9e570a' : '#00796b'));
    $fraction = $size > 0 && $position !== null && $position >= 0 && $position <= $size ? $position/$size : null;
    $percent = $fraction === null ? '-' : number_format($fraction < 1 ? min(99.99,100*$fraction) : 100,2,'.','').'%';
    $speed = $timed && $fraction !== null && $position > 0
        ? number_format($position*1024/$duration/1000000,2,'.',',').' MB/s' : '-';
    $capacity = $size > 0 ? number_format($size*1024/1e12,3,'.',',').' TB' : '-';
    $version = $versions ? implode(' > ',$versions) : '-';
    $label = actionDescription($action,$correct,$trigger,true);
    $technical = actionDescription($action,$correct,$trigger,true,false);
    $details = [
        [pctT('Start date'),'Started',pctScheduleNow($start)->format('Y-m-d H:i:s P')],
        [$pause ? pctT('Paused') : pctT('End date'),$pause ? 'Paused' : 'Finished',pctScheduleNow($end)->format('Y-m-d H:i:s P')],
        [pctT('Elapsed Time'),'Elapsed time',$elapsed >= 0 ? pctReportTime($elapsed) : '-'],
        [pctT('Inactive time'),'Inactive time',$timed ? pctReportTime($elapsed-$duration) : '-'],
        [pctT('Increments'),'Increments',(string)$increments],
        [pctT('Size'),'Operation size',$size > 0 ? $capacity.'  /  '.number_format($size).' KiB' : '-'],
        [pctT('Position'),'Position',$fraction !== null ? number_format($position).' KiB' : '-'],
        [pctT('Trigger'),'Trigger',$trigger !== '' ? $trigger : '-'],
        [pctT('Action'),'Native action',$action],
        [pctT('Native status'),'Native exit code',$pause ? '-' : (string)$exit],
        [pctT('Unraid version'),'Unraid version',$version],
        ['Parity Check Tuning Plus','Plugin version',pctVersion(PARITY_TUNING_PLUS_VERSION_FILE)]
    ];
    $metrics = [
        [pctT('Runtime'),'Active time',$timed ? pctReportTime($duration) : '-'],
        [pctT('Average Speed'),'Average speed',$speed],
        [pctT('Errors'),'Errors',number_format($errors)]
    ];
    if ($sample) $note = pctT('Sample data only. No array operation was started.');
    elseif ($pause) $note = pctT('This increment has paused. The operation is incomplete.');
    elseif ($attention) $note = pctT('Review the result in Unraid Main and History.');
    else $note = pctT('The operation finished without reported errors.');
    $share = $timed ? number_format($duration === $elapsed ? 100 : min(99.9,100*$duration/$elapsed),1,'.','').'%' : null;
    $sections = [[pctT('Time breakdown'),array_slice($details,0,5)],
                 [pctT('Operation details'),array_slice($details,5)]];
    $speedMB = $timed && $position > 0 ? $position*1024/$duration/1e6 : null;
    return compact('details','context','action','trigger','correct','exit','errors','size','position','start','duration',
        'increments','versions','timed','speedMB','share','sections','event','title','status','tone','label','technical','metrics','note','percent','fraction','end');
}

function pctReportText(array $r) {
    $text = [trim(($r['identity'] ?? '').'  Parity Check Tuning Plus'), $r['title'], $r['label'], $r['note'], '',
             pctT('Progress').'  '.$r['percent']];
    foreach ($r['metrics'] as $row) $text[] = $row[0].'  '.$row[2];
    foreach ($r['sections'] as [$title,$rows]) {
        $text[] = '';
        $text[] = $title;
        $text[] = str_repeat('-',32);
        foreach ($rows as $row) $text[] = $row[0].'  '.$row[2];
    }
    $text[] = '';
    if (!empty($r['link'])) $text[] = pctT('Open Unraid').'  '.$r['link'].'/Settings/Scheduler';
    if (($r['pdf'] ?? '') !== 'off') $text[] = pctT('The attached PDF contains the technical report.');
    return implode("\r\n",$text);
}

// Inline the essential styles. All measurements remain text when a mail client
// drops media queries, background colors or the decorative bars.
function pctReportHtml(array $r) {
    $locale = pctLocaleDefinition();
    $rtl = $locale['rtl'];
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
    $tone = $r['tone'];
    $table = 'role="presentation" width="100%" cellpadding="0" cellspacing="0"';
    $bar = static function ($value,$fill,$track) {
        if ($value === null) return '';
        return '<div aria-hidden="true" style="height:9px;border-radius:5px;background:'.$track.'">'
            .'<div style="height:9px;border-radius:5px;background:'.$fill.';width:'.$value.'"></div></div>';
    };
    $html = '<!doctype html><html lang="'.pctEscape($locale['tag']).'" dir="'.($rtl?'rtl':'ltr').'">'
        .'<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<style>@media(max-width:540px){.pad{padding:18px!important}.metric{padding:6px 3px!important;font-size:12px!important}'
        .'.metric div{font-size:15px!important}.row th,.row td{padding:7px 0!important;font-size:13px!important}'
        .'.title{font-size:28px!important}.date{display:none}}</style></head>'
        .'<body style="margin:0;background:#edf1f6;color:#142137;font:15px/1.45 Arial,sans-serif">'
        .'<table '.$table.'><tr><td style="padding:20px 8px">'
        .'<table '.$table.' align="center" style="max-width:660px;table-layout:fixed;overflow-wrap:anywhere;'
        .'background:#fff;border-radius:18px;overflow:hidden;text-align:'.$start.'">'
        .'<tr><td class="pad" style="padding:24px 32px 28px;background:#101e32;color:#fff">'
        .'<table '.$table.'><tr><td style="color:#fff;font-size:15px;font-weight:bold">'
        .'<span style="color:#ff995b;letter-spacing:2px" dir="ltr">///</span>&nbsp; Parity Check Tuning Plus</td>'
        .'<td class="date" align="'.$end.'" dir="ltr" style="color:#afc0d7;font:13px monospace">'.pctScheduleNow($r['end'])->format('Y-m-d').'</td></tr></table>'
        .(($r['identity'] ?? '') !== '' ? '<div style="margin-top:14px;color:#ffbb88;font-weight:bold">'.pctEscape($r['identity']).'</div>' : '')
        .'<h1 class="title" style="margin:28px 0 5px;font-size:35px;line-height:1.12;letter-spacing:-.6px">'.pctEscape($r['title']).'</h1>'
        .'<div style="color:#c5d3e8;font-size:16px">'.pctEscape($r['label']).'</div>';
    if ($r['fraction'] !== null) {
        $html .= '<table '.$table.' style="margin:24px 0 7px;color:#ecf5ff"><tr><td style="font-size:14px">'.pctH('Progress')
            .'</td><td dir="ltr" align="'.$end.'"><b>'.$r['percent'].'</b></td></tr></table>'
            .$bar($r['percent'],'#56dec5','#364961');
    }
    $html .= '</td></tr><tr><td style="background:'.$tone.';color:#fff;font-weight:bold;padding:13px 24px;font-size:14px">'
        .pctEscape($r['note']).'</td></tr><tr><td style="padding:15px 10px;background:#f7f9fc">'
        .'<table '.$table.' style="table-layout:fixed"><tr>';
    foreach ($r['metrics'] as $i=>$row) {
        $color = $i === 2 && (int)$row[2] ? '#b53c27' : '#101e32';
        $html .= '<td class="metric" width="33%" valign="top" style="padding:9px 12px;font-size:13px;color:#52647b">'
            .pctEscape($row[0]).'<div dir="ltr" style="text-align:'.$start.';font-size:21px;color:'.$color.'">'
            .'<b>'.pctEscape($row[2]).'</b></div></td>';
    }
    $html .= '</tr></table></td></tr>';
    foreach ($r['sections'] as $i=>[$title,$rows]) {
        $html .= '<tr><td class="pad" style="padding:22px 32px 6px"><h2 style="margin:0 0 12px;font-size:19px">'
            .'<span style="font:15px monospace;color:#ac470b" dir="ltr">0'.($i+1).'</span>&nbsp; '.pctEscape($title).'</h2>';
        if ($i === 0 && $r['share'] !== null) {
            $html .= '<div style="padding:10px 0 8px;font-size:13px;color:#46576e">'
                .$bar($r['share'],'#087a70','#dce4ef').'<div style="margin-top:6px">'
                .pctH('Runtime').' &nbsp;<b dir="ltr">'.$r['share'].'</b></div></div>';
        }
        $html .= '<table class="row" width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed">';
        foreach ($rows as $row) {
            $cell = 'padding:10px 0;border-bottom:1px solid #e3e9f1;vertical-align:top;font-size:14px;';
            $html .= '<tr><th scope="row" width="37%" style="'.$cell.'text-align:'.$start.';color:#51627a;font-weight:normal">'
                .pctEscape($row[0]).'</th><td dir="ltr" style="'.$cell.'text-align:'.$end.';font-weight:bold;color:#162740">'
                .pctEscape($row[2]).'</td></tr>';
        }
        $html .= '</table></td></tr>';
    }
    if (!empty($r['link'])) $html .= '<tr><td class="pad" style="padding:22px 32px"><a style="color:#126357;font-weight:bold" href="'
        .pctEscape($r['link']).'/Settings/Scheduler">'.pctH('Open Unraid').'</a></td></tr>';
    if (($r['pdf'] ?? '') === 'off') return $html.'</table></td></tr></table></body></html>';
    return $html.'<tr><td class="pad" style="padding:22px 32px 26px;color:#52647b;font-size:13px">'
        .'<b style="border:1px solid #becbdc;padding:3px 5px;border-radius:4px;color:#293e57">PDF</b>&nbsp; '
        .pctH('The attached PDF contains the technical report.').'</td></tr></table></td></tr></table></body></html>';
}

// A4 summary with optional detail sheets. All fonts are standard PDF fonts.
// The popup requests a vector copy of the same drawing operations. Normal
// delivery builds only the PDF. Neither path depends on a browser PDF plugin.
function pctReportPdf(array $r, &$sheets = null) {
    $preview = is_array($sheets);
    $svg = '';
    $ink = '#101e32';
    $muted = '#516581';
    $paper = '#ffffff';
    $accent = '#ff995b';
    $tone = $r['tone'];
    $stream = '';
    $color = static function ($hex) {
        return implode(' ',array_map(static function ($pair) {
            return number_format(hexdec($pair)/255,3,'.','');
        },str_split(substr($hex,1),2))).' rg ';
    };
    $box = static function ($x,$y,$w,$h,$fill) use (&$stream,$color,$preview,&$svg) {
        if ($preview) $svg .= '<rect x="'.$x.'" y="'.$y.'" width="'.$w.'" height="'.$h.'" fill="'.$fill.'"/>';
        $stream .= $color($fill)."$x ".(842-$y-$h)." $w $h re f\n";
    };
    $text = static function ($x,$y,$size,$font,$fill,$value) use (&$stream,$color,$preview,&$svg) {
        $value = preg_replace('/[^\x20-\x7e]/','?',(string)$value);
        if ($preview) {
            $family = $font === 'M' ? 'Courier New,monospace' : 'Arial,sans-serif';
            $weight = $font === 'B' ? 'bold' : 'normal';
            $svg .= '<text x="'.$x.'" y="'.$y.'" font-family="'.$family.'" font-weight="'.$weight
                .'" font-size="'.$size.'" fill="'.$fill.'">'.str_replace(' ','&#160;',pctEscape($value)).'</text>';
        }
        $value = strtr($value,['\\'=>'\\\\','('=>'\(',')'=>'\)']);
        $stream .= $color($fill)."BT /$font $size Tf $x ".(842-$y)." Td ($value) Tj ET\n";
    };
    // Courier has a fixed advance of 0.6 em. Keep technical values inside the
    // printable gutter even for long version chains and large numeric values.
    $mono = static function ($x,$y,$width,$size,$fill,$value) use ($text) {
        $limit = (int)floor($width / (0.6 * $size));
        if (strlen($value) > $limit) {
            $half = intdiv($limit-5,2);
            $value = substr($value,0,$half).' ... '.substr($value,-$half);
        }
        $text($x,$y,$size,'M',$fill,$value);
    };
    $box(0,0,595,842,$paper);
    $box(0,0,595,182,$ink);
    $polygon = static function ($points,$fill) use (&$stream,$color,$preview,&$svg) {
        $stream .= $color($fill);
        if ($preview) $svg .= '<polygon fill="'.$fill.'" points="';
        foreach ($points as $j=>[$x,$y]) {
            $coords = is_int($x) && is_int($y) ? "$x $y " : sprintf('%.2F %.2F ',$x,$y);
            $stream .= $coords.($j ? 'l ' : 'm ');
            if ($preview) $svg .= sprintf('%.2F,%.2F ',$x,842-$y);
        }
        $stream .= "f\n";
        if ($preview) $svg .= '"/>';
    };
    // Three diagonal strokes form the same mark as the email masthead.
    foreach ([36,43,50] as $x) {
        $polygon([[$x,804],[$x+6,818],[$x+10,818],[$x+4,804]],$accent);
    }
    $text(68,36,13,'B',$paper,'Parity Check Tuning Plus');
    $text(36,64,10,'M','#b3c6df',pctScheduleNow($r['end'])->format('Y-m-d   H:i:s P'));
    $text(35,102,24,'B',$paper,$r['status']);
    $mono(36,126,374,12,'#d1dff0',$r['technical']);
    $mono(36,157,365,10,$accent,($r['identity'] ?? '') !== '' ? $r['identity'] : 'UNRAID    /    ARRAY OPERATIONS');
    // Use vector ticks instead of embedded images. Unknown coverage stays empty.
    $ticks = $r['fraction'] === null ? 0 : (int)floor(60*$r['fraction']);
    for ($i=0; $i<60; $i++) {
        $angle = $i*M_PI/30;
        $inner = $i % 5 === 0 ? 53 : 57;
        $points = [];
        foreach ([[$inner,-1.5],[65,-1.5],[65,1.5],[$inner,1.5]] as [$radius,$width]) {
            $points[] = [490+$radius*sin($angle)+$width*cos($angle),751+$radius*cos($angle)-$width*sin($angle)];
        }
        $polygon($points,$i < $ticks ? '#56dec5' : '#435873');
    }
    $text(490-5.4*strlen($r['percent']),92,18,'M',$paper,$r['percent']);
    $text(466,111,9,'B','#cad7eb','PROGRESS');
    $box(0,182,595,32,$tone);
    $note = $r['event']==='test' ? 'Sample data only. No array operation was started.' :
        ($r['event']==='increment' ? 'Paused at the end of an increment. The operation is incomplete.' :
        ($r['status']==='COMPLETED' ? 'The operation finished without reported errors.' : 'Review the result in Unraid Main and History.'));
    if ($r['event'] === 'completion' && !$r['exit'] && !$r['correct'] && $r['errors'] && preg_match('/^check [PQ]/',$r['action']))
        $note = 'Non-correcting check. Review disk health and parity history before taking action.';
    if (count($r['history'] ?? []) >= 3 && !$r['errors']) {
        $median = pctReportMedian(array_column($r['history'],'speed'));
        $note = sprintf('Speed %+.1f%% vs median of %d similar checks. ',100*($r['speedMB']/$median-1),count($r['history']))
            .($r['speedMB'] < .85*$median ? 'Review activity and cooling.' : 'No reported errors.');
    }
    $text(36,202,11,'B',$paper,$note);
    $box(0,214,595,78,'#f1f5fa');
    foreach ($r['metrics'] as $i=>$item) {
        $x = 36+180*$i;
        if ($i) $box($x-17,232,1,42,'#cedaea');
        $text($x,241,9,'B',$muted,strtoupper($item[1]));
        $size = min(19, floor(210/max(1,strlen($item[2]))));
        $text($x,267,$size,'B',$i === 2 && (int)$item[2] > 0 ? '#b53c27' : $ink,$item[2]);
    }
    $text(36,328,12,'M','#ab460c','01');
    $text(61,328,16,'B',$ink,'Time breakdown');
    $text(433,328,9,'M',$muted,'TIME FORMAT   HH:MM:SS');
    $time = $r['details'];
    $box(36,348,523,9,'#dce4ef');
    if ($r['share'] !== null) $box(36,348,(int)round(523*(float)$r['share']/100),9,'#087a70');
    $text(36,376,10,'B','#08675e','Active time   '.($r['share'] ?? '-'));
    $text(226,376,10,'B',$muted,'Inactive time   '.$time[3][2]);
    $text(428,376,10,'B',$muted,'Elapsed   '.$time[2][2]);
    foreach (array_slice($time,0,2) as $i=>$row) {
        $x = 36+270*$i;
        $box($x,395,253,53,'#f1f5fa');
        $text($x+12,414,9,'B',$muted,strtoupper($row[1]));
        $text($x+12,434,12,'M',$ink,$row[2]);
    }
    $text(36,485,12,'M','#ab460c','02');
    $text(61,485,16,'B',$ink,'Operation details');
    $rows = array_slice($r['details'],4);
    foreach ($rows as $i=>$row) {
        $top = 500+30*$i;
        $box(36,$top,523,1,'#dee6ef');
        $text(36,$top+19,11,'R',$muted,$row[1]);
        $mono(184,$top+19,375,strlen($row[2])>52 ? 10 : 12,$ink,$row[2]);
    }
    $box(36,740,523,1,'#dee6ef');
    $text(36,764,10,'R',$muted,'1 KiB = 1,024 bytes. Average speed uses active time only. A dash indicates an unavailable value.');
    $pages = [];
    $finishPage = static function () use (&$pages,&$stream,&$svg,&$sheets,$preview) {
        $pages[] = $stream;
        if ($preview) $sheets[] = $svg;
        $stream = $svg = '';
    };
    $finishPage();
    $y = null;
    foreach (pctPdfTables($r) as [$title,$header,$rows]) {
        $heading = true;
        foreach ($rows as $row) {
            $height = count($row)>1 ? 30 : 22;
            if ($y === null || $y + ($heading ? 54 : 0) + $height > 774) {
                if ($y !== null) $finishPage();
                $box(0,0,595,68,$ink);
                $box(36,23,4,24,$accent);
                $text(51,39,14,'B',$paper,'Parity Check Tuning Plus');
                $mono(258,39,300,10,'#d1dff0',(($r['identity'] ?? '') !== '' ? $r['identity'].'  /  ' : '').($r['id'] ?? 'SAMPLE'));
                $y = 87;
                $heading = true;
            }
            if ($heading) {
                $text(36,$y+14,15,'B',$ink,$title);
                $box(36,$y+23,523,23,'#e7eef6');
                $mono(41,$y+38,513,10,$muted,$header);
                $y += 48;
                $heading = false;
            }
            $mono(41,$y+14,513,10,$ink,$row[0]);
            if (count($row)>1) {
                $from = min(1,max(0,$row[1]));
                $to = min(1,max($from,$row[2]));
                $box(41,$y+19,513,4,'#e5ecf3');
                if ($to > $from) $box(41+(int)floor(513*$from),$y+19,max(1,(int)floor(513*($to-$from))),4,'#087a70');
            }
            $y += $height;
        }
        $y += 9;
    }
    if ($y !== null) $finishPage();
    foreach ($pages as $i=>$contents) {
        $stream = $contents;
        if ($preview) $svg = $sheets[$i];
        $box(36,790,523,2,$ink);
        $mono(36,811,390,10,$ink,'PARITY CHECK TUNING PLUS   /   '.($r['id'] ?? 'SAMPLE'));
        $mono(449,811,111,10,$muted,'A4  /  '.($i+1).' OF '.count($pages));
        $pages[$i] = $stream;
        if ($preview) {
            $sheets[$i] = '<svg xmlns="http://www.w3.org/2000/svg" width="595" height="842" viewBox="0 0 595 842" xml:space="preserve">'
                .$svg.'</svg>';
        }
    }
    return pctPdfDocument($pages);
}
