<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
define('PCT_PLUS_READ_ONLY', true);
require_once __DIR__.'/parity.check.tuning.plus.helpers.php';
require_once __DIR__.'/parity.check.tuning.plus.mail.php';
require_once __DIR__.'/parity.check.tuning.plus.report.php';
require_once __DIR__.'/parity.check.tuning.plus.report.history.php';

$token = $var['csrf_token'] ?? '';
// Unraid's local_prepend.php validates and removes the POST token before dispatch.
// Always verify our separate header against current state, plus any surviving POST token.
$header = $_SERVER['HTTP_X_PCT_TOKEN'] ?? null;
if (!is_string($token) || $token === '' || !is_string($header) || !hash_equals($token, $header)
    || (array_key_exists('csrf_token', $_POST)
        && (!is_string($_POST['csrf_token']) || !hash_equals($token, $_POST['csrf_token'])))) {
    http_response_code(403);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$action = $_POST['action'] ?? '';
$file = PARITY_TUNING_PLUS_FILE_PREFIX.'smtp.json';
try {
    $result = pctWithStateLock($file.'.lock', static function () use ($action,$file,&$nextRevision,&$preview) {
        $saved = pctMailSettings($revision);
        if (($_POST['revision'] ?? null) !== $revision) return 'stale';
        if ($action === 'preview' || $action === 'last') {
            $id = $_POST['record'] ?? '';
            if (!is_string($id) || $id === '') return 'missing';
            if ($action === 'last') {
                if (!$saved) return 'invalid';
                foreach (pctReportChoices() as $key=>$choice) {
                    if ($choice['data']['status'] !== 0) continue;
                    if ($id !== $key) return 'missing';
                    return pctMailSend($saved,pctReportRestore($choice));
                }
                return 'missing';
            }
            $options = pctMailOptions($_POST);
            if ($options === false) return 'options';
            if ($id === 'sample') $report = pctReportSample();
            else {
                $choice = pctReportChoices()[$id] ?? null;
                if (!$choice) return 'missing';
                $report = pctReportRestore($choice);
            }
            $report = pctReportEnrich($report,$options);
            $preview = ['html'=>pctReportHtml($report)];
            if ($report['pdf'] !== 'off') {
                $preview['pages'] = [];
                $preview['pdf'] = base64_encode(pctReportPdf($report,$preview['pages']));
            }
            return 'preview';
        }
        if ($action === 'remove') return !file_exists($file) || @unlink($file) ? 'removed' : 'storage';
        if ($action === 'test') {
            return $saved ? pctMailSend($saved,pctReportSample()) : 'invalid';
        }
        if ($action !== 'save') return 'invalid';
        $mail = pctMailValidate($_POST,$saved ?: []);
        if (!$mail) return pctMailOptions($_POST) === false && !empty($_POST['link']) ? 'options' : 'invalid';
        $data = json_encode($mail + ['revision'=>bin2hex(random_bytes(16))]);
        if ($data === false || !pctAtomicStateWrite($file,$data."\n")) return 'storage';
        @chmod($file,0600);
        return pctMailSettings($nextRevision) === $mail && $nextRevision !== $revision ? 'saved' : 'storage';
    }, true, $wouldBlock);
    if ($result === false) $result = $wouldBlock ? 'busy' : 'storage';
} catch (Throwable $error) {
    $result = 'failed';
}
$response = ['result'=>$result];
if ($result === 'preview') $response += $preview;
if ($result === 'saved') $response['revision'] = $nextRevision;
if ($result === 'removed') $response['revision'] = 'none';
echo json_encode($response);
