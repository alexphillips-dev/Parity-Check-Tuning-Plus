<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

function pctReportSample() {
    $end = time();
    return pctReportData('test','check P',0,'SCHEDULED',0,0,7812500000,7812500000,
        $end-54000,$end,40000,3, ['7.2.0']);
}

function pctReportTime($seconds) {
    return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds,60)%60,$seconds%60);
}

// Share the measured values between the localized email and the printable technical sheet.
function pctReportData($event,$action,$correct,$trigger,$exit,$errors,$size,$position,$start,$end,
                       $duration,$increments,$versions) {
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
        [pctT('Start date'),'Started',date('Y-m-d H:i:s P',$start)],
        [$pause ? pctT('Paused') : pctT('End date'),$pause ? 'Paused' : 'Finished',date('Y-m-d H:i:s P',$end)],
        [pctT('Elapsed Time'),'Elapsed time',$elapsed >= 0 ? pctReportTime($elapsed) : '-'],
        [pctT('Inactive time'),'Inactive time',$timed ? pctReportTime($elapsed-$duration) : '-'],
        [pctT('Increments'),'Increments',(string)$increments],
        [pctT('Size'),'Operation size',$size > 0 ? $capacity.'  /  '.number_format($size).' KiB' : '-'],
        [pctT('Position'),'Position',$fraction !== null ? number_format($position).' KiB' : '-'],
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
    return compact('event','title','status','tone','label','technical','metrics','details','note','percent','fraction','end');
}

function pctReportText(array $r) {
    $text = [$r['title'],$r['label'],$r['note'],'',pctT('Progress').'  '.$r['percent']];
    foreach (array_merge($r['metrics'],$r['details']) as $row) $text[] = $row[0].'  '.$row[2];
    return implode("\r\n",$text);
}

function pctReportHtml(array $r) {
    $locale = pctLocaleDefinition();
    $tone = $r['tone'];
    $cell = 'padding:10px 18px;border-bottom:1px solid #e1e8ef;vertical-align:top;';
    $meter = $r['fraction'] === null ? '' : '<div style="height:7px;background:#35455a;border-radius:4px">'
        .'<div style="height:7px;border-radius:4px;background:#5ee1c1;width:'.$r['percent'].'"></div></div>';
    $html = '<!doctype html><html lang="'.pctEscape($locale['tag']).'" dir="'.($locale['rtl']?'rtl':'ltr').'">'
        .'<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<style>@media(max-width:520px){.metric{display:block!important;width:auto!important}.detail{padding:8px!important}}</style>'
        .'</head><body style="margin:0;background:#eef3f7;color:#14243c;font:15px/1.45 Arial,sans-serif">'
        .'<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td style="padding:18px 8px">'
        .'<table align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="max-width:640px;background:white;border-radius:14px;overflow:hidden">'
        .'<tr><td style="padding:26px 24px;background:#10223b;color:white;border-top:5px solid #fb843f">'
        .'<b style="font-size:13px;letter-spacing:1px;color:#ffab72">Parity Check Tuning Plus</b>'
        .'<h1 style="margin:18px 0 4px;font-size:29px;line-height:1.2">'.pctEscape($r['title']).'</h1>'
        .pctEscape($r['label']).'<p style="margin:22px 0 7px">'.pctH('Progress').' &nbsp; <b dir="ltr">'.$r['percent'].'</b></p>'.$meter
        .'</td></tr><tr><td style="padding:14px 22px;background:'.$tone.';color:white">'.pctEscape($r['note']).'</td></tr>'
        .'<tr><td style="padding:14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="5"><tr>';
    foreach ($r['metrics'] as $row) {
        $html .= '<td class="metric" width="33%" style="padding:12px;background:#eff5fa;border-radius:7px;color:#435570;font-size:13px">'
            .pctEscape($row[0]).'<br><b dir="ltr" style="font-size:19px;color:#10223b">'.pctEscape($row[2]).'</b></td>';
    }
    $html .= '</tr></table></td></tr><tr><td style="padding:0 10px 16px"><table width="100%" cellpadding="0" cellspacing="0">';
    foreach ($r['details'] as $row) {
        $html .= '<tr><th class="detail" scope="row" style="'.$cell.'text-align:start;font-size:14px;color:#4e627b">'
            .pctEscape($row[0]).'</th><td class="detail" dir="ltr" style="'.$cell.'text-align:right;overflow-wrap:anywhere">'
            .pctEscape($row[2]).'</td></tr>';
    }
    return $html.'</table></td></tr><tr><td style="padding:15px 24px;background:#e2ebf4;color:#354964;font-size:13px">'
        .pctH('The attached PDF contains the technical report.').'</td></tr></table></td></tr></table></body></html>';
}

// One self-contained A4 sheet. Use standard PDF fonts, fixed English technical labels and numeric units.
function pctReportPdf(array $r) {
    $ink = '#10223b';
    $muted = '#516581';
    $paper = '#ffffff';
    $accent = '#fa8642';
    $tone = $r['tone'];
    $stream = '';
    $color = static function ($hex) {
        return implode(' ',array_map(static function ($pair) {
            return number_format(hexdec($pair)/255,3,'.','');
        },str_split(substr($hex,1),2))).' rg ';
    };
    $box = static function ($x,$y,$w,$h,$fill) use (&$stream,$color) {
        $stream .= $color($fill)."$x ".(842-$y-$h)." $w $h re f\n";
    };
    $text = static function ($x,$y,$size,$font,$fill,$value) use (&$stream,$color) {
        $value = preg_replace('/[^\x20-\x7e]/','?',(string)$value);
        $value = strtr($value,['\\'=>'\\\\','('=>'\(',')'=>'\)']);
        $stream .= $color($fill)."BT /$font $size Tf $x ".(842-$y)." Td ($value) Tj ET\n";
    };
    $box(0,0,595,842,'#f2f6fa');
    $box(0,0,595,193,$ink);
    $box(0,0,595,6,$accent);
    foreach ([9,17,25] as $i=>$height) $box(35+8*$i,44-$height,5,$height,$accent);
    $text(67,39,13,'B',$paper,'Parity Check Tuning Plus');
    $text(431,38,9,'M','#bbcedf',date('Y-m-d  H:i:s',$r['end']));
    $text(35,88,26,'B',$paper,$r['status']);
    $text(35,113,14,'R','#cfdeef',$r['technical']);
    $text(35,148,10,'B','#cfdeef','OPERATION PROGRESS');
    $text(502,148,13,'M',$paper,$r['percent']);
    $box(35,160,525,8,'#3c516d');
    if ($r['fraction'] > 0) $box(35,160,(int)round(525*$r['fraction']),8,'#54dec1');
    foreach ($r['metrics'] as $i=>$item) {
        $x=35+179*$i;
        $box($x,213,167,75,$paper);
        $box($x,213,167,3,$i === 2 && (int)$item[2] > 0 ? '#b53c27' : $tone);
        $text($x+13,239,10,'B',$muted,strtoupper($item[1]));
        $text($x+13,269,strlen($item[2])>13 ? 12 : 17,'B',$ink,$item[2]);
    }
    $text(35,324,15,'B',$ink,'Operation details');
    $text(411,324,9,'M',$muted,'TIME FORMAT  HH:MM:SS');
    foreach ($r['details'] as $i=>$item) {
        $top = 339+$i*33;
        $box(35,$top,525,33,$i%2 ? '#e8eff7' : $paper);
        $text(48,$top+21,11,'B',$muted,$item[1]);
        $value = strlen($item[2]) > 55 ? substr($item[2],0,24).' ... '.substr($item[2],-24) : $item[2];
        $text(201,$top+21,strlen($value)>48 ? 10 : 11,'M',$ink,$value);
    }
    $box(35,722,525,55,$paper);
    $box(35,722,4,55,$tone);
    $note = $r['event']==='test' ? 'Sample data only. No array operation was started.' :
        ($r['event']==='increment' ? 'Paused at the end of an increment. This is not the final result.' :
        ($r['status']==='COMPLETED' ? 'The operation finished without reported errors.' : 'Review the result in Unraid Main and History.'));
    $text(50,744,11,'B',$tone,$note);
    $text(50,763,10,'R',$muted,'1 KiB = 1,024 bytes. Speed uses active time. A dash indicates an unavailable value.');
    $text(35,810,10,'B',$muted,'UNRAID    /    ARRAY OPERATIONS');
    $text(498,810,10,'M',$muted,'01 / 01');

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Count 1 /Kids [3 0 R] >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /R 4 0 R /B 5 0 R /M 6 0 R >> >> /Contents 7 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>',
        '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream'
    ];
    $pdf = "%PDF-1.4\n";
    $count = count($objects)+1;
    $xref = "xref\n0 $count\n0000000000 65535 f \n";
    foreach ($objects as $i=>$object) {
        $xref .= sprintf("%010d 00000 n \n",strlen($pdf));
        $pdf .= ($i+1)." 0 obj\n$object\nendobj\n";
    }
    return $pdf.$xref."trailer\n<< /Size $count /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
}
