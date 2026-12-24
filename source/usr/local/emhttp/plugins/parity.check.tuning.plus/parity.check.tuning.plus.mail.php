<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// Separate from normal settings, CLI arguments, previews, support snapshots and config logging.
function pctMailDefaults() {
    return ['events'=>'off', 'host'=>'', 'port'=>'587', 'security'=>'starttls',
            'username'=>'', 'password'=>'', 'from'=>'', 'to'=>''];
}

function pctMailValidate(array $input, array $saved = []) {
    $mail = [];
    foreach (pctMailDefaults() as $key => $default) {
        $value = $input[$key] ?? null;
        if (!is_string($value) || strlen($value) > 512 || preg_match('/[\x00-\x1f\x7f]/', $value)) return false;
        $mail[$key] = $key === 'password' ? $value : trim($value);
    }
    if (!in_array($mail['events'], ['off','completion','increment','both'], true)
        || !in_array($mail['security'], ['starttls','tls'], true)
        || !preg_match('/^[1-9][0-9]{0,4}$/D', $mail['port']) || (int)$mail['port'] > 65535
        || (!filter_var($mail['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var($mail['host'], FILTER_VALIDATE_IP))
        || strpos($mail['username'], ':') !== false) return false;
    foreach (['from','to'] as $field) {
        if (!filter_var($mail[$field], FILTER_VALIDATE_EMAIL) || preg_match('/[<>"\\\\\s]/', $mail[$field])) return false;
    }
    if ($mail['username'] !== '' && $mail['password'] === '') {
        // Never send a saved secret to a changed endpoint or account.
        foreach (['host','port','security','username'] as $key) {
            if (($saved[$key] ?? null) !== $mail[$key]) return false;
        }
        $mail['password'] = $saved['password'];
    }
    if (($mail['username'] === '') !== ($mail['password'] === '')) return false;
    $options = pctMailOptions($input);
    return $options === false ? false : $mail + $options;
}

function pctMailOptionDefaults() {
    return ['identity'=>'off','alias'=>'','format'=>'detailed','pdf'=>'detailed','compare'=>'1','depth'=>'5',
        'segments'=>'1','thermal'=>'1','drives'=>'0','waits'=>'1','eta'=>'1','appendix'=>'1','link'=>'',
        'partialFinished'=>'0','partialErrors'=>'0','partialInterrupted'=>'0','partialFailed'=>'0',
        'partialStop'=>'0','partialPdf'=>'0'];
}

// Shared by previews and delivery. Never derive links from the inbound Host header.
function pctMailOptions(array $input) {
    $defaults = pctMailOptionDefaults();
    $mail = [];
    $choices = ['format'=>['summary','detailed'],'pdf'=>['off','summary','detailed'],'depth'=>['3','5','10']];
    foreach ($defaults as $field=>$default) {
        if (in_array($field,['identity','alias','link'],true)) continue;
        $value = $input[$field] ?? $default;
        if (!in_array($value,$choices[$field] ?? ['0','1'],true)) return false;
        if ($value !== $default) $mail[$field] = $value;
    }
    $link = $input['link'] ?? '';
    if ($link !== '') {
        if (!is_string($link) || strlen($link)>270
            || !preg_match('~^https://([a-zA-Z0-9.-]+)(?::([1-9][0-9]{0,4}))?/?$~D',$link,$matches)
            || !filter_var($matches[1],FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
            || !preg_match('/(?:^|\.)[a-zA-Z][a-zA-Z0-9-]*$/D',$matches[1])
            || (int)($matches[2] ?? 443)>65535) return false;
        $mail['link'] = rtrim($link,'/');
    }
    $identity = $input['identity'] ?? 'off';
    if (!in_array($identity,['off','alias','server'],true)) return false;
    if ($identity !== 'off') $mail['identity'] = $identity;
    if ($identity === 'alias') {
        $alias = $input['alias'] ?? '';
        if (!is_string($alias) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,39}$/D',trim($alias))) return false;
        $mail['alias'] = trim($alias);
    }
    return $mail;
}

// Read the settings and revision together from one atomic file snapshot. Existing
// configurations acquire a random save ID on their next edit. Never expose a
// password-derived fingerprint in page markup or endpoint responses.
function pctMailSettings(&$revision = null) {
    $file = PARITY_TUNING_PLUS_FILE_PREFIX . 'smtp.json';
    $revision = 'none';
    if (!is_file($file)) return false;
    $revision = 'invalid';
    $raw = @file_get_contents($file, false, null, 0, 8193);
    if (!$raw || strlen($raw) > 8192) return false;
    $input = json_decode($raw, true);
    $mail = is_array($input) ? pctMailValidate($input) : false;
    if (!$mail) return false;
    $visible = $mail;
    unset($visible['password']);
    $revision = hash('sha256', json_encode([$input['revision'] ?? '', $visible]));
    return $mail;
}

function pctMailMessage(array $mail, array $report) {
    $mixed = 'pct-'.bin2hex(random_bytes(16));
    $alternative = 'pct-'.bin2hex(random_bytes(16));
    if ($report['event'] === 'assistant') {
        require_once __DIR__.'/parity.check.tuning.plus.assistant.report.php';
        $record = $report['record'];
        $identity = pctReportIdentity($mail);
        $subject = ($identity !== '' ? '['.$identity.'] ' : '').pctT('Partial check').' | '.$report['label'];
        if (isset($record['errors'])) $subject .= ' | '.pctT('Errors').' '.$record['errors'];
        $parts = ['plain'=>pctAssistantText($record,$mail),'html'=>pctAssistantHtml($record,$mail)];
        $pdf = ($mail['partialPdf'] ?? '0') === '1' ? pctAssistantPdf($record,$mail) : null;
    } else {
        $report = pctReportEnrich($report,$mail);
        $identity = $report['identity'];
        $subject = ($identity !== '' ? '['.$identity.'] ' : '').$report['title'].' | '.$report['label'];
        if ($report['event'] === 'increment') $subject .= ' #'.$report['increments'].' | '.$report['percent'];
        if ($report['event'] !== 'test') $subject .= ' | '.pctT('Errors').' '.$report['errors'].' | '.$report['metrics'][0][2];
        $parts = ['plain'=>pctReportText($report),'html'=>pctReportHtml($report)];
        $pdf = $report['pdf'] === 'off' ? null : pctReportPdf($report);
    }
    $subject .= ' | Parity Check Tuning Plus';
    $encoded = [];
    // Keep encoded words under the MIME line limit without splitting a UTF-8 sequence.
    preg_match_all('/.{1,12}/us', $subject, $words);
    foreach ($words[0] as $word) $encoded[] = '=?UTF-8?B?'.base64_encode($word).'?=';
    $headers = ['Date: '.date(DATE_RFC2822), 'From: '.$mail['from'], 'To: '.$mail['to'],
        'Message-ID: <'.bin2hex(random_bytes(16)).'@'.substr(strrchr($mail['from'],'@'),1).'>',
        'Subject: '.implode("\r\n ",$encoded), 'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="'.$mixed.'"', '', '--'.$mixed,
        'Content-Type: multipart/alternative; boundary="'.$alternative.'"', ''];
    $body = implode("\r\n",$headers)."\r\n";
    foreach ($parts as $type=>$text) {
        $body .= "--$alternative\r\nContent-Type: text/$type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .chunk_split(base64_encode($text));
    }
    if ($pdf === null) return $body."--$alternative--\r\n--$mixed--\r\n";
    $file = ($identity !== '' ? str_replace(' ','-',$identity).'-' : '').'parity-'.$report['event'].'-'.pctScheduleNow($report['end'])->format('Ymd-His').'.pdf';
    return $body."--$alternative--\r\n--$mixed\r\nContent-Type: application/pdf; name=\"$file\"\r\n"
        ."Content-Disposition: attachment; filename=\"$file\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        .chunk_split(base64_encode($pdf))."--$mixed--\r\n";
}

// curl reads its private configuration from stdin. No mail data enters argv, the shell or the web root.
function pctMailSend(array $mail, array $report) {
    if (!is_executable('/usr/bin/curl') || !function_exists('proc_open')) return 'transport';
    $host = $mail['host'];
    if (strpos($host, ':') !== false) $host = '['.$host.']';
    $scheme = $mail['security'] === 'tls' ? 'smtps' : 'smtp';
    $options = ['url'=>$scheme.'://'.$host.':'.$mail['port'].'/', 'mail-from'=>$mail['from'], 'mail-rcpt'=>$mail['to']];
    if ($mail['username'] !== '') $options['user'] = $mail['username'].':'.$mail['password'];
    $config = '';
    foreach ($options as $option=>$value) $config .= $option.' = "'.addcslashes($value,"\\\"")."\"\n";
    $message = pctMailMessage($mail,$report);
    $stream = @tmpfile();
    if (!$stream) return 'transport';
    try {
        if (@fwrite($stream,$message) !== strlen($message) || !rewind($stream)) return 'transport';
        $cmd = ['/usr/bin/curl','-q','--silent','--noproxy','*','--proto','=smtp,smtps','--ssl-reqd',
                '--tlsv1.2','--connect-timeout','6','--max-time','15','--config','-','--upload-file','/dev/fd/3'];
        $process = @proc_open($cmd, [0=>['pipe','r'], 1=>['file','/dev/null','w'],
            2=>['file','/dev/null','w'], 3=>$stream], $pipes);
        if (!is_resource($process)) return 'transport';
        $written = @fwrite($pipes[0],$config);
        fclose($pipes[0]);
        $status = proc_close($process);
        if ($written !== strlen($config)) return 'transport';
        if ($status === 0) return 'sent';
        if ($status === 67) return 'auth';
        if (in_array($status,[35,60,64,77,83,90,91],true)) return 'tls';
        return 'failed';
    } finally {
        fclose($stream);
    }
}

function pctMailEnabled($event, &$revision) {
    $mail = pctMailSettings($revision);
    return $mail && in_array($mail['events'],[$event,'both'],true);
}

// Only the journal writer that appended the confirmed pause can enqueue this segment.
function pctMailIncrement(array $records, $revision) {
    if (pctPartialProgress($records)) return;
    $last = end($records);
    if ((int)$last[8] !== 0 || $last[7] !== 'STARTED' || (int)$last[9] <= 0
        || (int)$last[9] > (int)$last[10] || (int)$last[3] <= 0 || (int)$last[4] <= (int)$last[3]) return;
    $ends = pctProgressSegmentEnds($records);
    $segments = [];
    $trigger = '';
    $first = 0;
    $running = false;
    foreach ($records as $index=>$row) {
        if (in_array($row[0],['MANUAL','SCHEDULED','AUTOMATIC'],true)) $trigger = $row[0];
        $start = (int)$row[3];
        if ($start <= 0 || $row[7] !== 'STARTED' || (int)$row[9] <= 0) continue;
        if ($row[12] !== $last[12] || (int)$row[10] !== (int)$last[10]) return;
        if (!$first) $first = $start;
        if ($start === (int)$last[3] && (int)$row[8] > 0) $running = true;
        if (!pctPausedTrigger($row) && strpos($row[0],'PAUSE') !== 0 && $row[0] !== 'STOPPING') continue;
        // Native hooks and the monitor can both observe a pause, with different finish timestamps.
        if ($index !== array_key_last($records) && $start === (int)$last[3]
            && (int)$row[4] > $start && in_array($row[0],['PAUSE','PAUSE (MANUAL)'],true)) return;
        $finish = (int)$row[4] ?: ($ends[$start] ?? (int)$row[2]);
        if ($finish < $start) return;
        $segments[$start] = max($segments[$start] ?? 0,$finish-$start);
    }
    if (!$running || !$segments || $finish < $first) return;
    $report = pctReportData('increment',$last[12],(int)$last[11],$trigger,null,pctProgressPeakErrors($records),
        (int)$last[10],(int)$last[9],$first,$finish,array_sum($segments),
        count($segments),pctProgressVersions($records),pctReportContext($records,$finish,true));
    $report['revision'] = $revision;
    // The caller may still hold the transition, background or completion lock.
    register_shutdown_function('pctMailDeliver',$report);
}

// Assistant mail is opt-in and independent of the full-operation event selector.
// Capture a revision, never SMTP credentials. Flush only after releasing operation locks.
function pctQueueAssistantMail(array $record) {
    $mail = pctMailSettings($revision);
    if (!$mail) return;
    $options = [
        'notStarted'=>['partialFailed',pctT('Partial check not started')],
        'stopUnconfirmed'=>['partialStop',pctT('Automatic stop unconfirmed. Check the operation on Main.')],
        'canceled'=>['partialInterrupted',pctT('Canceled')],
        'interrupted'=>['partialInterrupted',pctT('Interrupted')],
        'error'=>['partialErrors',pctT('Error')],
        'finished'=>['partialFinished',pctT('finished')],
    ];
    if (!isset($options[$record['outcome']])) return;
    [$flag,$label] = $options[$record['outcome']];
    $enabled = ($mail[$flag] ?? '0') === '1';
    if ($record['outcome'] === 'finished' && ($record['errors'] ?? 0) > 0) {
        $enabled = $enabled || ($mail['partialErrors'] ?? '0') === '1';
        $label = pctT('Completed with errors');
    }
    if (!$enabled) return;
    register_shutdown_function('pctMailDeliver', ['event'=>'assistant','revision'=>$revision,
        'label'=>$label,'end'=>$record['completedAt'] ?? time(),'record'=>$record]);
}

function pctMailDeliver(array $report) {
    try {
        $mail = pctMailSettings($revision);
        if (!$mail || $revision !== $report['revision']) {
            parityTuningPlusLogger('SMTP '.$report['event'].' report skipped after settings changed');
            return;
        }
        $result = pctMailSend($mail,$report);
    } catch (Throwable $error) {
        $result = 'failed';
    }
    // Never log addresses, server replies, user names or authentication details.
    parityTuningPlusLogger('SMTP '.$report['event'].' report: '.$result);
}
