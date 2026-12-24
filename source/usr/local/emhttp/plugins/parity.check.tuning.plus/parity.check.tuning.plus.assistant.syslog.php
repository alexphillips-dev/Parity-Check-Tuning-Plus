<?php
// SPDX-License-Identifier: GPL-2.0-only
function pctAssistantLog() {
    $unavailable = ['available'=>false, 'limited'=>false, 'entries'=>[]];
    $path = '/var/log/syslog';
    if (!is_file($path) || !($stream = @fopen($path, 'rb'))) return $unavailable;
    try {
        $info = @fstat($stream);
        if (!$info || $info['size'] < 0) return $unavailable;
        // Take a fixed snapshot, even if syslog is still growing. Read the
        // preceding byte so a line starting exactly at the limit is retained.
        $start = max(0, $info['size'] - 2 * 1024 * 1024);
        $offset = max(0, $start - 1);
        if (@fseek($stream, $offset) !== 0) return $unavailable;
        $length = $info['size'] - $offset;
        $text = @stream_get_contents($stream, $length);
        if ($text === false || strlen($text) !== $length) return $unavailable;
    } finally {
        fclose($stream);
    }
    $limited = $start > 0;
    $entries = [];
    $cursor = 0;
    if ($limited) {
        $newline = strpos($text, "\n");
        $cursor = $newline === false ? $length : $newline + 1;
    }
    while ($cursor < $length) {
        $end = strpos($text, "\n", $cursor);
        if ($end === false) $end = $length;
        $bytes = $end - $cursor;
        $line = substr($text, $cursor, min($bytes,4096));
        $cursor = $end + 1;
        if ($bytes > 4096) {
            $limited = true;
            continue;
        }
        if (strpos($line, 'kernel: md: recovery thread: ') === false || strpos($line, 'TESTING') !== false) continue;
        $entries[] = rtrim($line);
        if (count($entries) > 500) {
            $limited = true;
            array_shift($entries);
        }
    }
    return ['available'=>true, 'limited'=>$limited, 'entries'=>$entries];
}

// Snapshot only bounded numeric evidence. No log text goes into History or mail.
function pctAssistantSectors(array $range) {
    $found = [];
    foreach (pctAssistantLog()['entries'] as $line) {
        if (!preg_match('/\bkernel:\s+md:\s+recovery thread:\s+[PQ]\s+(?:incorrect|corrected),\s*sector=(\d+)(?=$|[\s,])/', $line, $match)) continue;
        $sector = (int)$match[1];
        if ($sector >= ($range['requestedStart'] ?? $range['startSector']) && $sector < $range['endSector']) $found[$sector] = true;
    }
    ksort($found, SORT_NUMERIC);
    return array_slice(array_keys($found), 0, 32);
}
