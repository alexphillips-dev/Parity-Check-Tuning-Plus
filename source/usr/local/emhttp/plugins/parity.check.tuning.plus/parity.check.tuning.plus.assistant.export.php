<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('{"ok":false}');
}
define('PCT_PLUS_READ_ONLY', true);
require_once __DIR__.'/parity.check.tuning.plus.helpers.php';
require_once __DIR__.'/parity.check.tuning.plus.assistant.history.php';

// Unraid's local_prepend.php may have already verified and removed the body token.
$token = $var['csrf_token'] ?? null;
$header = $_SERVER['HTTP_X_PCT_TOKEN'] ?? null;
if (!is_string($token) || $token === '' || !is_string($header) || !hash_equals($token, $header)
    || (array_key_exists('csrf_token', $_POST)
        && (!is_string($_POST['csrf_token']) || !hash_equals($token, $_POST['csrf_token'])))) {
    http_response_code(403);
    exit('{"ok":false}');
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$action = $_POST['action'] ?? '';
$id = $_POST['id'] ?? '';
if (!in_array($action, ['delete','clear','pdf'], true) || !pctAssistantRecordId($id)) {
    http_response_code(400);
    exit('{"ok":false}');
}

try {
    $status = pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($action, $id, &$record) {
        $rows = pctAssistantHistory($available);
        if (!$available) return 500;
        if ($action === 'clear') {
            if (($rows[0]['id'] ?? null) !== $id) return 409;
            return pctStoreAssistantHistory([]) ? 200 : 500;
        }
        foreach ($rows as $index=>$row) {
            if ($row['id'] !== $id) continue;
            if ($action === 'pdf') {
                $record = $row;
                return 200;
            }
            array_splice($rows, $index, 1);
            return pctStoreAssistantHistory($rows) ? 200 : 500;
        }
        return 404;
    }, true, $wouldBlock);
    if ($status === false) $status = $wouldBlock ? 503 : 500;
    // Release the operation lock before rendering the selected immutable snapshot.
    if ($status === 200 && $action === 'pdf') {
        require_once __DIR__.'/parity.check.tuning.plus.assistant.report.php';
        $pdf = pctAssistantPdf($record);
        if (is_string($pdf) && strncmp($pdf, '%PDF-', 5) === 0) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="assistant-' . $id . '.pdf"');
            echo $pdf;
            exit;
        }
        $status = 500;
    }
} catch (Throwable $error) {
    $status = 500;
}
http_response_code($status);
echo json_encode(['ok'=>$status === 200]);
