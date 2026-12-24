<?PHP
/*
 * Script that is run to display any error parity check related entries from syslog
 *
 * Copyright 2019-2025, Dave Walker (itimpi).
 * Modified 2026-11-04 by alexphillips-dev for Parity Check Tuning Plus.
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License version 2,
 * as published by the Free Software Foundation.
 *
 * Limetech is given explicit permission to use this code in any way they like.
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * Useful site for checking php sytax: https://phphub.net/linter/
 */
if (!defined('PCT_PLUS_READ_ONLY')) define('PCT_PLUS_READ_ONLY', true);
require_once '/usr/local/emhttp/plugins/parity.check.tuning.plus/parity.check.tuning.plus.helpers.php';

require_once PARITY_TUNING_PLUS_EMHTTP_DIR . '/parity.check.tuning.plus.assistant.syslog.php';
header('Cache-Control: no-store');
$log = pctAssistantLog();
if (($_GET['format'] ?? '') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($log, JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
    return;
}
?>
<!DOCTYPE html>
<html dir="<?=pctLocaleDefinition()['rtl'] ? 'rtl' : 'ltr'?>" lang="<?=pctEscape(pctLocaleDefinition()['tag'])?>">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta http-equiv="Content-Security-Policy" content="block-all-mixed-content">
<meta name="format-detection" content="telephone=no">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="same-origin">
<title><?=pctH('Parity check entries from syslog')?></title>
<style>table {width:100%;table-layout:fixed} td {overflow-wrap:anywhere}</style>
<link type="text/css" rel="stylesheet" href="<?autov("/webGui/styles/default-fonts.css")?>">
</head>
<body>

<table class='share_status'><tbody>
<?php if ($log['limited']): ?><tr><td><?=pctH('Only recent entries are shown')?></td></tr><?php endif; ?>
<?php if (!$log['entries']): ?>
  <tr><td><?=$log['available'] ? pctH('No parity check entries found in syslog') : pctH('Syslog is unavailable')?></td></tr>
<?php endif; ?>
<?php foreach ($log['entries'] as $line): ?>
  <tr><td dir="ltr"><bdi><?=pctEscape($line)?></bdi></td></tr>
<?php endforeach; ?>
</tbody></table>
<div style="text-align:center;margin-top:12px"><input type="button" value="<?=pctH('Done')?>" onclick="window.close()"></div>
</body>
</html>
