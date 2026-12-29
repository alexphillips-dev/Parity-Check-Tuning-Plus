<?PHP
/*
 * Helper routines used by the parity.check.tuning.plus plugin
 *
 * Copyright 2019-2026, Dave Walker (itimpi).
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

// useful for testing outside Gui
$docroot = $docroot ?? $_SERVER['DOCUMENT_ROOT'] ?: '/usr/local/emhttp';

require_once __DIR__ . "/parity.check.tuning.plus.assistant.php";
require_once __DIR__ . "/parity.check.tuning.plus.completion.php";
require_once "$docroot/webGui/include/Helpers.php";
require_once "$docroot/plugins/dynamix/include/Wrappers.php";

// Set up some useful constants used in multiple files
define('EMHTTP_DIR' ,               '/usr/local/emhttp');
define('CONFIG_DIR' ,               '/boot/config');
define('PLUGINS_DIR' ,              CONFIG_DIR . '/plugins');
define('PARITY_TUNING_PLUS_PLUGIN',      'parity.check.tuning.plus');
$plugin = PARITY_TUNING_PLUS_PLUGIN;		// required by security guidelines
define('PARITY_TUNING_PLUS_EMHTTP_DIR',  EMHTTP_DIR . '/plugins/' . $plugin);
define('PARITY_TUNING_PLUS_VERSION_FILE',PARITY_TUNING_PLUS_EMHTTP_DIR . "/$plugin.version");
define('PARITY_TUNING_PLUS_PHP_FILE',    PARITY_TUNING_PLUS_EMHTTP_DIR . '/' . PARITY_TUNING_PLUS_PLUGIN . '.php');  
define('PARITY_TUNING_PLUS_BOOT_DIR',    PLUGINS_DIR . '/' . PARITY_TUNING_PLUS_PLUGIN);
define('PARITY_TUNING_PLUS_FILE_PREFIX', PARITY_TUNING_PLUS_BOOT_DIR . '/' . PARITY_TUNING_PLUS_PLUGIN . '.');

define('PARITY_TUNING_PLUS_DEFAULTS_FILE', PARITY_TUNING_PLUS_EMHTTP_DIR . '/default.cfg');
define('PARITY_TUNING_PLUS_SCHEDULE_FIELDS', '^parityTuningPlus(?:Scheduled|Manual|Automatic|Recon|Clear|Frequency|(?:Resume|Pause)(?:Day|Hour|Minute|Custom))$');
define('PARITY_TUNING_PLUS_CFG_FILE',    PARITY_TUNING_PLUS_FILE_PREFIX . 'cfg');
define('PARITY_TUNING_PLUS_LOG_FILE',    PARITY_TUNING_PLUS_FILE_PREFIX . 'log');
define('PARITY_TUNING_PLUS_HISTORY_OVERLAY', PARITY_TUNING_PLUS_FILE_PREFIX . 'history.overlay');
define('PARITY_TUNING_PLUS_PARTIAL_FILE',PARITY_TUNING_PLUS_FILE_PREFIX . 'partial');  // Create when partial check in progress (contains end sector value)
define('EMHTTP_VAR_DIR' ,           '/var/local/emhttp/');
define('PARITY_TUNING_PLUS_EMHTTP_VAR_FILE',  EMHTTP_VAR_DIR . 'var.ini');
define('PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE',EMHTTP_VAR_DIR . 'disks.ini');
define('PARITY_TUNING_PLUS_CABACKUP2_FILE',   PLUGINS_DIR . '/ca.backup2.plg'); 
define('PARITY_TUNING_PLUS_APPBACKUP_FILE',   PLUGINS_DIR . '/appdata.backup.plg'); 
define('PARITY_TUNING_PLUS_RESTART_FILE',   PARITY_TUNING_PLUS_FILE_PREFIX . 'restart');  // Created if array stopped with array operation active to hold restart info
define('PARITY_TUNING_PLUS_SCHEDULED_FILE', PARITY_TUNING_PLUS_FILE_PREFIX . 'scheduled');// Created when we detect an array operation started by cron
define('PARITY_TUNING_PLUS_MANUAL_FILE',    PARITY_TUNING_PLUS_FILE_PREFIX . 'manual');   // Created when we detect an array operation started manually
define('PARITY_TUNING_PLUS_MANUAL_PAUSE', PARITY_TUNING_PLUS_FILE_PREFIX . 'manual-pause');
define('PARITY_TUNING_PLUS_WINDOW_PAUSE', PARITY_TUNING_PLUS_FILE_PREFIX . 'window-pause');
define('PARITY_TUNING_PLUS_SETTINGS_PENDING', PARITY_TUNING_PLUS_FILE_PREFIX . 'settings-pending');
define('PARITY_TUNING_PLUS_SETTINGS_FAILED', '/var/run/parity.check.tuning.plus.settings-failed');
define('PARITY_TUNING_PLUS_INCREMENT_FILE',  PARITY_TUNING_PLUS_FILE_PREFIX . 'increment');// Present when within increment times
define('PARITY_TUNING_PLUS_MOVER_FILE',     PARITY_TUNING_PLUS_FILE_PREFIX . 'mover');	 // Present when paused because mover is running
define('PARITY_TUNING_PLUS_BACKUP_FILE',    PARITY_TUNING_PLUS_FILE_PREFIX . 'backup');	// Present when paused because CA Backup is running
define('PARITY_TUNING_PLUS_HOT_FILE',       PARITY_TUNING_PLUS_FILE_PREFIX . 'hot');	    // Present when paused because at least one drive found to have reached 'hot' temperature
define('PARITY_TUNING_PLUS_STOPPING_FILE',  PARITY_TUNING_PLUS_FILE_PREFIX . 'stopping');	// Create when array stop is initiated
define('PARITY_TUNING_PLUS_PROGRESS_FILE',  PARITY_TUNING_PLUS_FILE_PREFIX . 'progress'); // Created when array operation active to hold increment info
define('PARITY_TUNING_PLUS_AUTOMATIC_FILE', PARITY_TUNING_PLUS_FILE_PREFIX . 'automatic');// Created when we detect an array operation started automatically after unclean shutdown
define('PARITY_TUNING_PLUS_DATE_FORMAT', 'Y M d H:i:s');
// Logging modes supported
define('PARITY_TUNING_PLUS_LOGGING_BASIC' , '0');
define('PARITY_TUNING_PLUS_LOGGING_DEBUG' , '1');
define('PARITY_TUNING_PLUS_LOGGING_TESTING' ,'2');
// Log destinations are independent of verbosity.
define('PARITY_TUNING_PLUS_LOGGING_SYSLOG' ,'0');
define('PARITY_TUNING_PLUS_LOGGING_BOTH' ,'1');
define('PARITY_TUNING_PLUS_LOGGING_FLASH' ,'2');

// Configuration information
// (automatically merge defauls with current settings)
$parityTuningPlusCfg = pctLoadConfig();

function pctLoadConfig() {
    $defaults = @parse_ini_file(PARITY_TUNING_PLUS_DEFAULTS_FILE);
    return pctNormalizeConfig(array_replace($defaults ?: [], pctSavedConfig() ?: []));
}

function pctSavedConfig() {
    if (!is_file(PARITY_TUNING_PLUS_CFG_FILE)) return [];
    $text = @file_get_contents(PARITY_TUNING_PLUS_CFG_FILE);
    return $text === false ? false : pctParseSettings($text);
}

function pctParseSettings($text) {
    $values = @parse_ini_string($text);
    $literal = @parse_ini_string($text, false, INI_SCANNER_RAW);
    if (!is_array($values) || !is_array($literal)) return false;
    // PHP normally converts unquoted yes, on and true to "1". Require a literal opt-in.
    foreach (['parityTuningPlusShutdown','parityTuningPlusHeatShutdown','parityTuningPlusRestart','parityProblemPlusCorrect',
              'parityTuningPlusLogTarget',
              'parityTuningPlusMonitorDefault','parityTuningPlusMonitorBusy','parityTuningPlusMonitorHeat','parityTuningPlusMonitorPartial'] as $policy) {
        if (isset($values[$policy])) $values[$policy] = $literal[$policy] ?? '0';
    }
    return $values;
}

function pctNormalizeConfig(array $config) {
    if (!in_array($config['parityTuningPlusLogTarget'] ?? null, ['0', '1', '2'], true)) {
        $config['parityTuningPlusLogTarget'] = '0';
    }
    foreach (['parityTuningPlusShutdown','parityTuningPlusHeatShutdown','parityTuningPlusRestart'] as $policy) {
        $config[$policy] = ($config[$policy] ?? null) === '1' ? '1' : '0';
    }
    foreach (['Default'=>'17', 'Busy'=>'6', 'Heat'=>'7', 'Partial'=>'1'] as $mode => $default) {
        $key = 'parityTuningPlusMonitor'.$mode;
        $value = $config[$key] ?? '';
        $config[$key] = is_string($value) && ctype_digit($value) && (int)$value >= 1 && (int)$value <= 59
            ? (string)(int)$value : $default;
    }
    // Hand-edited or damaged offsets must not stop the monitor with PHP arithmetic errors.
    $offsetDefaults = ['parityTuningPlusHeatHigh'=>'3','parityTuningPlusHeatLow'=>'8',
                       'parityTuningPlusHeatCritical'=>'2','parityTuningPlusHeatTooLong'=>'30'];
    foreach ($offsetDefaults as $key => $fallback) {
        $value = $config[$key] ?? null;
        if (!is_numeric($value) || !is_finite((float)$value) || $value < 0 || $value > PHP_INT_MAX) {
            $config[$key] = $fallback;
        }
    }
    if (!pctHeatOffsetsValid($config)) {
        $config['parityTuningPlusHeatLow'] = (string)max(8, (float)$config['parityTuningPlusHeatHigh'] + 1);
        if (!pctHeatOffsetsValid($config)) {
            $config['parityTuningPlusHeatHigh'] = $offsetDefaults['parityTuningPlusHeatHigh'];
            $config['parityTuningPlusHeatLow'] = $offsetDefaults['parityTuningPlusHeatLow'];
        }
    }
    return $config;
}

function pctHeatOffsetsValid(array $config) {
    $pause = (string)($config['parityTuningPlusHeatHigh'] ?? 3);
    $resume = (string)($config['parityTuningPlusHeatLow'] ?? 8);
    // Preserve the historical interpretation of hand-edited scientific notation.
    if (strpbrk($pause.$resume, 'eE') !== false) return (float)$resume - (float)$pause >= 1;
    // Compare decimal fractions as digits: 4.1 - 3.1 rounds below one in binary.
    [$high, $highFraction] = array_pad(explode('.', $pause, 2), 2, '');
    [$low, $lowFraction] = array_pad(explode('.', $resume, 2), 2, '');
    $gap = (int)$low - (int)$high;
    return $gap > 1 || ($gap === 1 && strcmp(rtrim($lowFraction, '0'), rtrim($highFraction, '0')) >= 0);
}

// Only want this line active while debugging to help clear up all PHP errors.
if ($parityTuningPlusCfg['parityTuningPlusLogging'] > 1) {
	error_reporting(E_ERROR | E_WARNING | E_PARSE | E_NOTICE);
}

$dynamixCfg = @parse_ini_file('/boot/config/plugins/dynamix/dynamix.cfg', true);
$parityTuningPlusTempUnit      = @$dynamixCfg['display']['unit'] ?? 'C'; // Use Celsius if not set
	
// Multi-Language support code enabler for non-GUI usage

$plugin = PARITY_TUNING_PLUS_PLUGIN;
if (!array_key_exists('locale', $_SESSION ?? [])) {
    $_SESSION['locale'] = $dynamixCfg['display']['locale'] ?? '';
}
$login_locale = $_SESSION['locale'];
require_once __DIR__ . '/parity.check.tuning.plus.i18n.php';
require_once __DIR__ . '/parity.check.tuning.plus.schedule.php';
if (file_exists(EMHTTP_DIR . '/webGui/include/Translations.php')) {
    require_once "$docroot/webGui/include/Translations.php";
    parse_plugin('paritychecktuningplus');
} else {
    require_once __DIR__ . '/Legacy.php';
}

// Unraid version dependencies

function pctValidatedVersion($value) {
    return is_string($value) && strlen($value) <= 48 && preg_match('/^[0-9]+(?:\.[0-9]+)+(?:-(?:rc|beta)[0-9]+)?$/D', $value) ? $value : null;
}

$parityTuningPlusVersion = pctT('Version') . ': ' . pctVersion(PARITY_TUNING_PLUS_VERSION_FILE);
// Handle Unraid version dependencies
$parityTuningPlusUnraidVersion = @parse_ini_file("/etc/unraid-version", false, INI_SCANNER_RAW)['version'] ?? '';
if (!is_string($parityTuningPlusUnraidVersion)) $parityTuningPlusUnraidVersion = '';
$parityTuningPlusStartStop = version_compare($parityTuningPlusUnraidVersion,'6.10.3','>=');
$parityTuningPlusSizeInHistory = version_compare($parityTuningPlusUnraidVersion,'6.11.0','>=');

// Determine if parity drive installed

function pctRefreshDiskAssignments() {
    global $disks, $parityTuningPlusParity1, $parityTuningPlusParity2, $parityTuningPlusNoParity;
    $disks = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, true) ?: [];
    $parityTuningPlusParity1 = is_string($disks['parity']['status'] ?? null) && !startsWith($disks['parity']['status'], 'DISK_NP');
    $parityTuningPlusParity2 = is_string($disks['parity2']['status'] ?? null) && !startsWith($disks['parity2']['status'], 'DISK_NP');
    $parityTuningPlusNoParity = !($parityTuningPlusParity1 || $parityTuningPlusParity2);
}
pctRefreshDiskAssignments();

// Re-read assignments on both sides of cron activation. Temperature and I/O
// counters may change between reads, so compare only membership and identity.
function pctAssistantParityMembership() {
    $current = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, true, INI_SCANNER_RAW);
    if (!is_array($current)) return false;
    $members = [];
    foreach ($current as $slot => $drive) {
        if (!preg_match('/^(?:parity2?|disk[0-9]+)$/D', $slot)) continue;
        if (!is_array($drive) || ($drive['name'] ?? $slot) !== $slot || !is_string($drive['status'] ?? null)) return false;
        if (startsWith($drive['status'], 'DISK_NP')) continue;
        if ($drive['status'] !== 'DISK_OK') return false;
        if (isset($drive['size']) && (!is_string($drive['size']) || !ctype_digit($drive['size']) || (int)$drive['size'] <= 0)) return false;
        if (isset($drive['id']) && (!is_string($drive['id']) || trim($drive['id']) === '')) return false;
        $members[$slot] = [$drive['id'] ?? null, $drive['size'] ?? null];
    }
    if (!isset($members['parity']) && !isset($members['parity2'])) return false;
    ksort($members);
    return $members;
}

// Plugin cannot handle increments if standard Unbraid setting set to cumulative
$parityTuningPlusCumulative = $dynamixCfg['parity']['cumulative'] ?? '0';  // Assume 0 if not set
if ($parityTuningPlusCumulative) {
	parityTuningPlusLoggerTesting ("Cumulative option set at Unraid level");
}

// Decide if backup plugin installed

$parityTuningPlusNoBackup = !(file_exists(PARITY_TUNING_PLUS_CABACKUP2_FILE)||file_exists(PARITY_TUNING_PLUS_APPBACKUP_FILE));
if ($parityTuningPlusNoBackup) {
	parityTuningPlusLoggerTesting ("No appdata backupo plugin installed");
}

// load some state information into global variables for directly referencing elsewhere.
// (written as a function to facilitate reloads)
function loadVars($delay = 0) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusDescription;
    global $parityTuningPlusServer, $parityTuningPlusStarted, $parityTuningPlusPos, $parityTuningPlusSize;
    global $parityTuningPlusAction, $parityTuningPlusActive, $parityTuningPlusPaused;
    global $parityTuningPlusCorrecting, $parityTuningPlusErrors;
    if ($delay > 0) sleep($delay);
    $read = @parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, false, INI_SCANNER_RAW);
    $defaults = ['NAME'=>'', 'mdState'=>'STOPPED', 'mdResyncPos'=>'0', 'mdResyncSize'=>'0',
                 'mdResyncAction'=>'', 'mdResync'=>'0', 'mdResyncCorr'=>'0',
                 'sbSyncErrs'=>'0', 'sbSynced'=>'0', 'sbSynced2'=>'0', 'sbSyncExit'=>'0'];
    $parityTuningPlusStateValid = is_array($read) && !array_diff_key($defaults, $read);
    $var = array_replace($defaults, is_array($read) ? $read : []);
    foreach (array_keys($defaults) as $key) {
        if (!is_scalar($var[$key])) { $var[$key] = $defaults[$key]; $parityTuningPlusStateValid = false; }
    }
    foreach (['mdResyncPos','mdResyncSize','mdResync','mdResyncCorr','sbSyncErrs','sbSynced','sbSynced2','sbSyncExit'] as $key) {
        $value = (string)$var[$key];
        $valid = $key === 'sbSyncExit' ? preg_match('/^-?[0-9]+$/D', $value) : ctype_digit($value);
        $canonical = ltrim($value, '0');
        if (substr($value, 0, 1) === '-') $canonical = '-'.ltrim(substr($value, 1), '0');
        if (!$valid || (string)(int)$value !== ($canonical === '' || $canonical === '-' ? '0' : $canonical)) {
            $var[$key] = $defaults[$key]; $parityTuningPlusStateValid = false;
        }
    }
    if ($var['mdState'] === 'STARTED' && (int)$var['mdResyncPos'] > 0
        && !pctActiveFieldsValid($var['mdResyncPos'], $var['mdResyncSize'], $var['mdResyncAction'], $var['mdResyncCorr'])) {
        $parityTuningPlusStateValid = false;
    }
    $parityTuningPlusServer = strtoupper((string)$var['NAME']);
    $parityTuningPlusStarted = $parityTuningPlusStateValid && $var['mdState'] === 'STARTED' ? 1 : 0;
    $parityTuningPlusPos = (int)$var['mdResyncPos'];
    $parityTuningPlusSize = (int)$var['mdResyncSize'];
    $parityTuningPlusAction = (string)$var['mdResyncAction'];
    $parityTuningPlusActive = $parityTuningPlusStarted && $parityTuningPlusPos > 0 ? 1 : 0;
    $parityTuningPlusPaused = $parityTuningPlusActive && (int)$var['mdResync'] === 0 ? 1 : 0;
    $parityTuningPlusCorrecting = (int)$var['mdResyncCorr'];
    $parityTuningPlusErrors = (int)$var['sbSyncErrs'];
    $trigger = '';
    foreach (['SCHEDULED'=>PARITY_TUNING_PLUS_SCHEDULED_FILE,'AUTOMATIC'=>PARITY_TUNING_PLUS_AUTOMATIC_FILE,'MANUAL'=>PARITY_TUNING_PLUS_MANUAL_FILE] as $type=>$path) {
        if (is_file($path)) { $trigger = $type; break; }
    }
    if (defined('PARITY_TUNING_PLUS_PARTIAL_FILE') && is_file(PARITY_TUNING_PLUS_PARTIAL_FILE)) $trigger = 'PARTIAL';
    $parityTuningPlusDescription = $parityTuningPlusActive
        ? actionDescription($parityTuningPlusAction, $parityTuningPlusCorrecting, $trigger, true)
        : pctT('No array operation in progress');
}

loadVars();

function pctMdCommand($arguments, array $expected, $captureStart = false) {
    $position = (int)$expected['mdResyncPos'];
    $running = (int)$expected['mdResync'] > 0;
    $phase = $position > 0 ? ($running ? 'running' : 'paused') : ($running ? 'starting' : 'idle');
    $state = implode('|', [$expected['mdState'], $phase, $expected['sbSynced'], $expected['sbSynced2'],
                          $expected['mdResyncAction'], $expected['mdResyncSize'], $expected['mdResyncCorr']]);
    return 'PCT_PLUS_INTERNAL_TRANSITION=1 PCT_PLUS_EXPECTED_NATIVE=' . escapeshellarg($state)
        . ($captureStart ? ' PCT_PLUS_CAPTURE_START=1' : '') . ' /usr/local/sbin/mdcmd ' . $arguments;
}


// Establish fallback trigger markers for an operation detected during initial loading.
if ($parityTuningPlusActive && !defined('PCT_PLUS_READ_ONLY') && !defined('PCT_PLUS_OBSERVING_START')) {
	$parityTuningPlusDescription = actionDescription($parityTuningPlusAction, $parityTuningPlusCorrecting);
	parityTuningPlusLoggerDebug($parityTuningPlusDescription.' '.($parityTuningPlusPaused ? pctT('paused') : pctT('running')));
}

// ----------------------- Support/Utility  Functions ----------------------------

// Tidy up the name of a marker file for logging purposes
//       ~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusMarkerTidy($name) {
//       ~~~~~~~~~~~~~~~~~~~~~~
	if (startsWith($name, PARITY_TUNING_PLUS_FILE_PREFIX)) {
		$name = str_replace(PARITY_TUNING_PLUS_FILE_PREFIX, '', $name) . ' marker file';
	}
	return $name;
}

// Set marker file to remember some state information we have detected
// (put date/time into file so can tie it back to syslog if needed)
//       ~~~~~~~~~~~~~~~~
function pctSetOperationTrigger($trigger) {
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'trigger.lock', static function () use ($trigger) {
        return pctSetTriggerLocked($trigger);
    });
}

function pctSetTriggerLocked($trigger) {
    $markers = ['SCHEDULED'=>PARITY_TUNING_PLUS_SCHEDULED_FILE, 'MANUAL'=>PARITY_TUNING_PLUS_MANUAL_FILE,
                'AUTOMATIC'=>PARITY_TUNING_PLUS_AUTOMATIC_FILE, 'PARTIAL'=>null];
    if (!array_key_exists($trigger, $markers)) return false;
    if ($markers[$trigger] !== null && !createMarkerFile($markers[$trigger])) return false;
    foreach ($markers as $type => $path) {
        if ($path !== null && $type !== $trigger && file_exists($path) && !parityTuningPlusDeleteFile($path)) return false;
    }
    return true;
}

function pctWithStateLock($path, callable $callback, $nonblocking = false, &$wouldBlock = null) {
    $wouldBlock = 0;
    $lock = @fopen($path, 'c');
    if ($lock === false) return false;
    try {
        if (!@flock($lock, LOCK_EX | ($nonblocking ? LOCK_NB : 0), $wouldBlock)) return false;
        return $callback();
    } finally {
        fclose($lock);
    }
}

function pctAtomicStateWrite($path, $text) {
    $directory = dirname($path);
    $temporary = @tempnam($directory, '.pct-');
    if ($temporary === false) return false;
    try {
        return dirname($temporary) === realpath($directory)
            && @file_put_contents($temporary, $text) === strlen($text)
            && @rename($temporary, $path);
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}

function pctCronGrammar() {
    return [
        'alias' => '(^|[,-])([a-z]+)(?=$|[-,/])',
        'bounds' => [[0,59],[0,23],[1,31],[1,12],[0,7]],
        'names' => [[], [], [],
            ['jan'=>1,'feb'=>2,'mar'=>3,'apr'=>4,'may'=>5,'jun'=>6,'jul'=>7,'aug'=>8,'sep'=>9,'oct'=>10,'nov'=>11,'dec'=>12],
            ['sun'=>0,'mon'=>1,'tue'=>2,'wed'=>3,'thu'=>4,'fri'=>5,'sat'=>6]],
        'part' => '(\\*|[0-9]+(?:-[0-9]+)?)(?:\\/([0-9]+))?',
    ];
}

/** Return a normalized five-field cron expression, or false without accepting commands. */
function pctCronExpression($expression) {
    if (!is_string($expression) || preg_match('/[\r\n\x00]/', $expression)) return false;
    ['bounds' => $bounds, 'names' => $names, 'part' => $partPattern, 'alias' => $alias] = pctCronGrammar();
    $fields = preg_split('/[ \t]+/', trim($expression, " \t"));
    if (count($fields) !== count($bounds)) return false;
    foreach ($fields as $index => &$field) {
        $field = preg_replace_callback('~'.$alias.'~D', static function ($match) use ($names, $index) {
            return $match[1].($names[$index][$match[2]] ?? $match[2]);
        }, strtolower($field));
        foreach (explode(',', $field) as $part) {
            if (!preg_match('~^' . $partPattern . '$~D', $part, $match)) return false;
            if (isset($match[2]) && ((int)$match[2] < 1 || (int)$match[2] > $bounds[$index][1])) return false;
            if (isset($match[2]) && $match[1] !== '*' && strpos($match[1], '-') === false) return false;
            if ($match[1] === '*') continue;
            $range = explode('-', $match[1]);
            foreach ($range as $value) if ((float)$value < $bounds[$index][0] || (float)$value > $bounds[$index][1]) return false;
            if (count($range) === 2 && (int)$range[0] > (int)$range[1]) return false;
        }
    }
    unset($field);
    return implode(' ', $fields);
}

function pctRestartRange($state) {
    if (!is_array($state)) return false;
    $numbers = [];
    foreach (['mdResyncPos', 'mdResyncSize', 'mdResync', 'mdResyncCorr'] as $key) {
        if (!is_scalar($state[$key] ?? null)) return false;
        $value = (string)($state[$key] ?? '');
        $canonical = ltrim($value, '0');
        if (!ctype_digit($value) || (string)(int)$value !== ($canonical === '' ? '0' : $canonical)) return false;
        $numbers[$key] = (int)$value;
    }
    if ($numbers['mdResyncPos'] <= 0 || $numbers['mdResyncPos'] >= $numbers['mdResyncSize']
        || $numbers['mdResyncPos'] > intdiv(PHP_INT_MAX, 2) || $numbers['mdResyncCorr'] > 1) return false;
    if (!is_string($state['mdResyncAction'] ?? null)) return false;
    $action = trim($state['mdResyncAction']);
    if (!preg_match('/^(check|recon|clear)(?: [A-Za-z0-9]+)*$/D', $action)) return false;
    $sector = $numbers['mdResyncPos'] * 2;
    return ['sector'=>$sector - $sector % 8, 'correct'=>$numbers['mdResyncCorr'], 'action'=>$action];
}

function createMarkerFile ($filename) {
//       ~~~~~~~~~~~~~~~~
    if (file_exists($filename)) return is_file($filename);
    $stamp = date(PARITY_TUNING_PLUS_DATE_FORMAT);
    if (@file_put_contents($filename, $stamp, LOCK_EX) !== strlen($stamp)) {
        parityTuningPlusLogger('Unable to create ' . basename($filename));
        return false;
    }
    parityTuningPlusLoggerTesting(parityTuningPlusMarkerTidy($filename) . " created");
    return true;
}

// Remove a file and if TESTING logging active then log it has happened
// For marker files sanitize the name to a friendlier form.
// Return true if file was deleted, and false if did not exist.

//       ~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusDeleteFile($name) {
//       ~~~~~~~~~~~~~~~~~~~~~~
  if (file_exists($name) || is_link($name)) {
        if (!@unlink($name)) {
            parityTuningPlusLogger('Unable to remove ' . basename($name));
            return false;
        }
		parityTuningPlusLoggerTesting('Deleted ' . parityTuningPlusMarkerTidy($name));
		return true;
	}
	return false;
}


// Status and runtime use the same selection. Only the runtime repairs conflicting markers.
function pctSelectTrigger($action, array $var, $log = false) {
    if (!startsWith($action, 'check')) return 'AUTOMATIC';
    $scheduled = is_file(PARITY_TUNING_PLUS_SCHEDULED_FILE);
    $automatic = is_file(PARITY_TUNING_PLUS_AUTOMATIC_FILE);
    $manual = is_file(PARITY_TUNING_PLUS_MANUAL_FILE);
    if ($scheduled || $automatic) {
        $conflict = $scheduled + $automatic + $manual > 1;
        if ($log && $conflict) {
            $pair = $scheduled ? ($automatic ? 'scheduled and automatic' : 'scheduled and manual') : 'automatic and manual';
            parityTuningPlusLogger("WARNING: marker file found for both $pair $action");
        }
        $records = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
        $last = $records ? pctLastActiveProgress($records) : null;
        // A lost hook must not lend a running predecessor's schedule to a
        // replacement. Pauses, restart checkpoints and provisional markers
        // without a journal can legitimately precede a new segment.
        if ($last && (int)$last[8] > 0 && (int)$var['sbSynced'] > (int)$last[3]
            && !is_file(PARITY_TUNING_PLUS_RESTART_FILE) && !parityTuningPlusPartial()
            && (($scheduled && $records[0][0] === 'SCHEDULED') || ($automatic && $records[0][0] === 'AUTOMATIC'))) {
            return 'MANUAL';
        }
        if ($conflict && $last && !pctPartialProgress($records) && (int)$last[3] === (int)$var['sbSynced']
            && $last[12] === $action && (int)$last[10] === (int)$var['mdResyncSize']
            && (int)$last[11] === (int)$var['mdResyncCorr']) {
            foreach (array_reverse($records) as $row) {
                if (in_array($row[0], ['SCHEDULED','AUTOMATIC','MANUAL'], true)) return $row[0];
            }
        }
    }
    if ($automatic) return 'AUTOMATIC';
    if ($scheduled) return 'SCHEDULED';
    if ($manual) return 'MANUAL';
    return parityTuningPlusPartial() ? 'PARTIAL' : 'MANUAL';
}

function operationTriggerType($action = null, $active = null) {
    global $parityTuningPlusAction, $parityTuningPlusActive, $var;
    $action = $action ?? $parityTuningPlusAction;
    if (!($active ?? $parityTuningPlusActive) && !is_file(PARITY_TUNING_PLUS_RESTART_FILE)) return '';
    if (defined('PCT_PLUS_READ_ONLY')) return pctSelectTrigger($action, $var);
    $trigger = pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'trigger.lock', static function () use ($action, $var) {
        $type = pctSelectTrigger($action, $var, true);
        switch ($type) {
            case 'AUTOMATIC':
                $reason = startsWith($action, 'check') ? pctT('appears to be marked as automatic parity check')
                    : pctT('not a parity check so always treat it as an automatic operation');
                break;
            case 'SCHEDULED': $reason = pctT('appears to be marked as scheduled parity check'); break;
            case 'PARTIAL': $reason = pctT('appears to be partial parity check'); break;
            default:
                $reason = is_file(PARITY_TUNING_PLUS_MANUAL_FILE)
                    ? pctT('appears to be manual parity check') : pctT('trigger unknown - assume manual');
        }
        parityTuningPlusLoggerTesting('... ' . $reason);
        pctSetTriggerLocked($type);
        return $type;
    });
    return $trigger ?: pctSelectTrigger($action, $var);
}

// Get the long text description of an active array operation
// if $correcting is omitted, then the mdstat values will be assumed
// if $trigger is omitted, then the presenced of marked files will be used
// if $active is omitted or false, then the mdstat active state will be used

//       ~~~~~~~~~~~~~~~~
function actionDescription($action = null, $correcting = null, $trigger = null, $active = null, $translate = true) {
    global $parityTuningPlusAction, $parityTuningPlusActive, $parityTuningPlusCorrecting;
    $action = $action ?? $parityTuningPlusAction;
    $correcting = $correcting ?? $parityTuningPlusCorrecting;
    $active = $active ?? $parityTuningPlusActive;
    $trigger = $trigger ?? operationTriggerType($action, $active);
    $act = preg_split('/\s+/', trim((string)$action));
    switch (strtolower($act[0])) {
        case 'recon': $parts = ['Parity Sync / Data Rebuild']; break;
        case 'clear': $parts = ['Disk Clear']; break;
        case 'check':
            $prefixes = ['MANUAL'=>'Manual', 'SCHEDULED'=>'Scheduled', 'AUTOMATIC'=>'Automatic', 'PARTIAL'=>'Partial'];
            $parts = isset($prefixes[strtoupper($trigger)]) ? [$prefixes[strtoupper($trigger)]] : [];
            if (count($act) === 1) $parts[] = 'Read-Check';
            else {
                $parts[] = $correcting ? 'Correcting' : 'Non-Correcting';
                $parts[] = 'Parity-Check';
            }
            break;
        default:
            return sprintf($translate ? pctT('Unknown action: %s') : 'Unknown action: %s', $action);
    }
    return implode(' ', $translate ? array_map('pctT', $parts) : $parts);
}


//	test if partial parity check in progress
//       ~~~~~~~~~~~~~~~~~~~
function parityTuningPlusPartial() {
//       ~~~~~~~~~~~~~~~~~~~
    return file_exists(PARITY_TUNING_PLUS_PARTIAL_FILE) || pctPartialUncertain();
}

// Logging functions

// Write message to syslog and also to console if in CLI mode
// Change source according to whether doing partial check or not

//       ~~~~~~~~~~~~~~~~
function parityTuningPlusLogger($string) {  
//       ~~~~~~~~~~~~~~~~
  if (defined('PCT_PLUS_READ_ONLY')) return;
  global $parityTuningPlusCfg, $parityTuningPlusServer;	
  $logTarget = $parityTuningPlusCfg['parityTuningPlusLogTarget'];
  $logName = parityTuningPlusPartial() ? "Parity Check Tuning Plus Assistant" : "Parity Check Tuning Plus";
  if ($logTarget > 0) {
	 $line = date(PARITY_TUNING_PLUS_DATE_FORMAT) . ' ' . $parityTuningPlusServer . " $logName: $string\n";
     pctWithStateLock(PARITY_TUNING_PLUS_LOG_FILE . '.lock', static function () use ($line) {
         clearstatcache(true, PARITY_TUNING_PLUS_LOG_FILE);
         $size = @filesize(PARITY_TUNING_PLUS_LOG_FILE) ?: 0;
         if ($size && $size + strlen($line) > 4 * 1024 * 1024
             && !@rename(PARITY_TUNING_PLUS_LOG_FILE, PARITY_TUNING_PLUS_LOG_FILE . '.1')) return false;
         return @file_put_contents(PARITY_TUNING_PLUS_LOG_FILE, $line, FILE_APPEND) === strlen($line);
     });
  }
  if ($logTarget < 2)  {
	$cmd = 'logger -t ' . escapeshellarg($logName) . ' -- ' . escapeshellarg($string);
	shell_exec($cmd);
  }
}

function pctDurationPart($value, $label, $last) {
    return $value > 0 ? $value . ' ' . $label . ($last ? '' : ', ') : '';
}

function this_duration($time) {
    if (!is_numeric($time) || !is_finite((float)$time) || $time < 1 || $time > PHP_INT_MAX) return pctT('Unavailable');
    $remaining = (int)$time;
    $days = intdiv($remaining, 86400);
    $remaining %= 86400;
    $hours = intdiv($remaining, 3600);
    $remaining %= 3600;
    $minutes = intdiv($remaining, 60);
    $seconds = $remaining % 60;
    return pctDurationPart($days, pctT('day'), ($hours | $minutes | $seconds) === 0)
        . pctDurationPart($hours, pctT('hr'), ($minutes | $seconds) === 0)
        . pctDurationPart($minutes, pctT('min'), $seconds === 0)
        . pctDurationPart($seconds, pctT('sec'), true);
}

// Write message to syslog if debug or testing logging active

//       ~~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusLoggerDebug($string) {
//       ~~~~~~~~~~~~~~~~~~~~~~~
  global $parityTuningPlusCfg;
  if ($parityTuningPlusCfg['parityTuningPlusLogging'] > 0) parityTuningPlusLogger('DEBUG:   ' . $string);
}

// Write message to syslog if testing logging active

//       ~~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusLoggerTesting($string) {
//       ~~~~~~~~~~~~~~~~~~~~~~~
  global $parityTuningPlusCfg, $command;
  if ($parityTuningPlusCfg['parityTuningPlusLogging'] > 1) {
	parityTuningPlusLogger('TESTING:'.(is_null($command)?'':strtoupper($command))." $string");
  }
}



// Useful matching functions

//       ~~~~~~~~~~
function startsWith($haystack, $beginning){
//       ~~~~~~~~~~
	if (is_null($haystack)) {
		parityTuningPlusLoggerTesting("haystack=null on call to startsWith()");
		return false;
	}
	if (is_null($beginning)) {
		parityTuningPlusLoggerTesting("beginning=null on call to startsWith()");
		return false;
	}
    return strncmp($haystack, $beginning, strlen($beginning)) === 0;
}

?>
