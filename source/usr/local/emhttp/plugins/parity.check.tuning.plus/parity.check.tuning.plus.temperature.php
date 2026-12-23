<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// Match native Unraid inheritance: explicit nonnegative per-disk value (zero disables),
// NVMe-reported limits, SSD global override, then the general global setting.
function pctDiskTemperatureLimit(array $disk, array $display, $field) {
    if (is_numeric($disk[$field] ?? null) && (float)$disk[$field] >= 0) return (float)$disk[$field];
    if (($disk['transport'] ?? '') === 'nvme' && function_exists('get_nvme_info')) {
        $limits = get_nvme_info($disk['device'] ?? '', 'temp');
        $value = $limits[$field === 'hotTemp' ? 0 : 1] ?? -1;
        if (is_numeric($value) && $value >= 0) return (float)$value;
    }
    $key = $field === 'hotTemp' ? 'hot' : 'max';
    if (($disk['rotational'] ?? '1') == '0' && is_numeric($display[$key.'ssd'] ?? null) && $display[$key.'ssd'] >= 0) {
        return (float)$display[$key.'ssd'];
    }
    return is_numeric($display[$key] ?? null) ? (float)$display[$key] : ($key === 'hot' ? 45 : 55);
}

function pctDiskTemperature(array $disk) {
    $reading = $disk['temp'] ?? null;
    return is_numeric($reading) && is_finite((float)$reading) ? (float)$reading : null;
}

function pctDiskEntries(array $disks) {
    $entries = [];
    foreach ($disks as $key => $disk) {
        if (!is_array($disk)) continue;
        $name = $disk['name'] ?? $key;
        $status = $disk['status'] ?? '';
        if (!is_string($name) || !is_string($status) || $name === 'flash' || strpos($status, 'DISK_NP') === 0) continue;
        $entries[$name] = $disk;
    }
    return $entries;
}

function pctArrayTemperatures($disks, array $display, array $config) {
    $result = ['hot' => [], 'warm' => [], 'unknown' => false];
    $arrayName = '/^(?:parity[0-9]*|disk[0-9]+)$/D';
    $seen = false;
    foreach (is_array($disks) ? $disks : [] as $name => $disk) {
        if (preg_match($arrayName, (string)$name) && (!is_array($disk) || !is_string($disk['status'] ?? ''))) {
            $result['unknown'] = true;
        }
    }
    foreach (pctDiskEntries(is_array($disks) ? $disks : []) as $name => $disk) {
        if (!preg_match($arrayName, (string)$name)) continue;
        $seen = true;
        if (($disk['temp'] ?? null) === '*') continue;
        $limit = pctDiskTemperatureLimit($disk, $display, 'hotTemp');
        if ($limit <= 0) continue;
        $temperature = pctDiskTemperature($disk);
        if ($temperature === null) {
            $result['unknown'] = true;
        } elseif ($temperature >= $limit - (float)($config['parityTuningPlusHeatHigh'] ?? 3)) {
            $result['hot'][$name] = $temperature;
        } elseif ($temperature > $limit - (float)($config['parityTuningPlusHeatLow'] ?? 8)) {
            $result['warm'][$name] = $temperature;
        }
    }
    $result['unknown'] = $result['unknown'] || !$seen;
    return $result;
}

function pctTemperatureInputs() {
    global $docroot;
    $merge = "$docroot/webGui/include/CustomMerge.php";
    if (is_file($merge)) require_once $merge;
    $nativePath = '/boot/config/plugins/dynamix/dynamix.cfg';
    $native = @parse_ini_file($nativePath, true);
    $display = $native === false && is_file($nativePath) ? null : ($native['display'] ?? []);
    $disks = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, true);
    return [$disks, $display];
}

function pctReadArrayTemperatures(array $config) {
    [$disks, $display] = pctTemperatureInputs();
    $result = pctArrayTemperatures($disks, $display ?? [], $config);
    if ($display === null) $result['unknown'] = true;
    return $result;
}

function pctCriticalOffsetValid($offset) {
    [$disks, $display] = pctTemperatureInputs();
    if (!is_array($display)) return false;
    $entries = pctDiskEntries(is_array($disks) ? $disks : []);
    foreach ($entries ?: [[]] as $disk) {
        $limit = pctDiskTemperatureLimit($disk, $display, 'maxTemp');
        if ($limit > 0 && (float)$offset >= $limit) return false;
    }
    return true;
}

function pctCriticalTemperatureDrives(array $disks, array $display, $offset) {
    $critical = [];
    foreach (pctDiskEntries($disks) as $name => $disk) {
        $temperature = pctDiskTemperature($disk);
        if ($temperature === null) continue;
        $limit = pctDiskTemperatureLimit($disk, $display, 'maxTemp');
        // A changed per-drive limit can invalidate a previously safe offset.
        $threshold = (float)$offset < $limit ? $limit - (float)$offset : $limit;
        if ($limit > 0 && $temperature >= $threshold) $critical[$name] = $temperature;
    }
    return $critical;
}

function pctReadCriticalDrives(array $config) {
    [$disks, $display] = pctTemperatureInputs();
    return is_array($disks) && is_array($display)
        ? pctCriticalTemperatureDrives($disks, $display, $config['parityTuningPlusHeatCritical']) : [];
}
