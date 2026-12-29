<?php
// SPDX-License-Identifier: GPL-2.0-only
// Copyright 2026 alexphillips-dev.

// Match native Unraid inheritance: explicit nonnegative per-disk value (zero disables),
// NVMe-reported limits, SSD global override, then the general global setting.
function pctDiskTemperatureLimit(array $disk, array $display, $field) {
    if (array_key_exists($field, $disk)) {
        if (!is_numeric($disk[$field]) || !is_finite((float)$disk[$field])) return null;
        if ((float)$disk[$field] >= 0) return (float)$disk[$field];
    }
    if (($disk['transport'] ?? '') === 'nvme' && function_exists('get_nvme_info')) {
        $limits = get_nvme_info($disk['device'] ?? '', 'temp');
        $value = $limits[$field === 'hotTemp' ? 0 : 1] ?? -1;
        if (is_numeric($value) && $value >= 0) return (float)$value;
    }
    $key = $field === 'hotTemp' ? 'hot' : 'max';
    if (($disk['rotational'] ?? '1') == '0' && isset($display[$key.'ssd'])) {
        $ssd = $display[$key.'ssd'];
        if (!is_numeric($ssd) || !is_finite((float)$ssd)) return null;
        if ($ssd >= 0) return (float)$ssd;
    }
    $value = $display[$key] ?? ($key === 'hot' ? 45 : 55);
    return is_numeric($value) && is_finite((float)$value) ? (float)$value : null;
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

// A later change to native limits can make saved offsets impossible. Preserve
// a reachable pause and use the usual 3/8 °C offsets where they still fit.
function pctHeatThresholds($limit, array $config) {
    if ($limit <= 0) return [null, null];
    $pause = $limit - (float)($config['parityTuningPlusHeatHigh'] ?? 3);
    $resume = $limit - (float)($config['parityTuningPlusHeatLow'] ?? 8);
    if ($pause <= 0) $pause = $limit > 3 ? $limit - 3 : $limit;
    if ($resume <= 0 || $resume >= $pause) {
        $resume = $limit > 8 && $limit - 8 <= $pause - 1 ? $limit - 8 : $pause - min(1, $pause / 2);
    }
    return [$pause, $resume];
}

function pctMinimumHeatLimit() {
    [$disks, $display] = pctTemperatureInputs();
    if (!is_array($display)) return false;
    $limits = [];
    foreach (pctDiskEntries(is_array($disks) ? $disks : []) as $name => $disk) {
        if (!preg_match('/^(?:parity[0-9]*|disk[0-9]+)$/D', (string)$name)) continue;
        $limits[] = pctDiskTemperatureLimit($disk, $display, 'hotTemp');
    }
    // An offline array can expose no slots. Use the configured global warning.
    if (!$limits) $limits[] = pctDiskTemperatureLimit([], $display, 'hotTemp');
    if (in_array(null, $limits, true)) return false;
    $limits = array_filter($limits, static function ($limit) { return $limit > 0; });
    return $limits ? min($limits) : null;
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
        if ($limit === null) {
            $result['unknown'] = true;
            continue;
        }
        [$pause, $resume] = pctHeatThresholds($limit, $config);
        if ($pause === null) continue;
        $temperature = pctDiskTemperature($disk);
        if ($temperature === null) {
            $result['unknown'] = true;
        } elseif ($temperature >= $pause) {
            $result['hot'][$name] = $temperature;
        } elseif ($temperature > $resume) {
            $result['warm'][$name] = $temperature;
        }
    }
    $result['unknown'] = $result['unknown'] || !$seen;
    return $result;
}

function pctTemperatureInputs() {
    // CustomMerge.php expects the webGUI's populated variables. smart-all.cfg
    // changes $var, not disk limits. Read only the two per-device overrides
    // into this snapshot, including on the second check before shutdown.
    $nativePath = CONFIG_DIR . '/plugins/dynamix/dynamix.cfg';
    $smartPath = CONFIG_DIR . '/smart-one.cfg';
    clearstatcache(true, $nativePath);
    clearstatcache(true, $smartPath);
    $native = file_exists($nativePath) ? @parse_ini_file($nativePath, true) : [];
    $smart = file_exists($smartPath) ? @parse_ini_file($smartPath, true, INI_SCANNER_RAW) : [];
    $disks = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, true);
    if (!is_array($native) || !is_array($native['display'] ?? []) || !is_array($smart) || !is_array($disks)) {
        return [$disks, null];
    }
    foreach ($disks as $key => $disk) {
        $id = $disk['id'] ?? null;
        if (!is_string($id) || $id === '' || !isset($smart[$id])) continue;
        if (!is_array($smart[$id])) return [$disks, null];
        foreach (['hotTemp','maxTemp'] as $field) {
            if (isset($smart[$id][$field])) $disks[$key][$field] = $smart[$id][$field];
        }
    }
    return [$disks, $native['display'] ?? []];
}

function pctReadArrayTemperatures(array $config) {
    [$disks, $display] = pctTemperatureInputs();
    if ($display === null) return ['hot'=>[], 'warm'=>[], 'unknown'=>true];
    return pctArrayTemperatures($disks, $display, $config);
}

function pctCriticalOffsetValid($offset) {
    [$disks, $display] = pctTemperatureInputs();
    if (!is_array($display)) return false;
    $entries = pctDiskEntries(is_array($disks) ? $disks : []);
    foreach ($entries ?: [[]] as $disk) {
        $limit = pctDiskTemperatureLimit($disk, $display, 'maxTemp');
        if ($limit === null || ($limit > 0 && (float)$offset >= $limit)) return false;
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
