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

$token = $var['csrf_token'] ?? '';
if (!is_string($token) || $token === '' || !is_string($_POST['csrf_token'] ?? null)
    || !hash_equals($token,$_POST['csrf_token']) || !hash_equals($token,$_SERVER['HTTP_X_PCT_TOKEN'] ?? '')) {
    http_response_code(403);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$action = $_POST['action'] ?? '';
$file = PARITY_TUNING_PLUS_FILE_PREFIX.'smtp.json';
try {
    $result = pctWithStateLock($file.'.lock', static function () use ($action,$file) {
        if ($action === 'remove') return !file_exists($file) || @unlink($file) ? 'removed' : 'storage';
        $saved = pctMailSettings();
        if ($action === 'test') {
            return $saved ? pctMailSend($saved,pctReportSample()) : 'invalid';
        }
        if ($action !== 'save') return 'invalid';
        $mail = pctMailValidate($_POST,$saved ?: []);
        if (!$mail) return 'invalid';
        $data = json_encode($mail);
        if ($data === false || !pctAtomicStateWrite($file,$data."\n")) return 'storage';
        @chmod($file,0600);
        return pctMailSettings() === $mail ? 'saved' : 'storage';
    }, true);
} catch (Throwable $error) {
    $result = 'failed';
}
echo json_encode(['result'=>$result ?: 'busy']);
