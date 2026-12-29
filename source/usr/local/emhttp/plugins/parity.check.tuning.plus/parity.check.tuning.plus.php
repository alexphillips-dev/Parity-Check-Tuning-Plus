#!/usr/bin/php
<?PHP
/*
 * Script parity.check.tuning.plus.php that is run to carry out support tasks for the parity.check.tuning.plus plugin.
 *
 * It can be triggered in a variety of ways such as an Unraid event; a cron job;
 * a page file command; or from another script.
 *
 * It takes a parameter describing the action required.
 *
 * It can also be called via CLI as the command 'parity.check.plus' to expose functionality
 * that relates to parity checking.
 *
 * Copyright 2019-2026, Dave Walker (itimpi).
 * Modified 2026-11-04 by alexphillips-dev for Parity Check Tuning Plus.
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License version 2,
 * as published by the Free Software Foundation.
 *
 * Limetech is given explicit permission to use thfis code in any way they like.
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * Useful site for checking php sytax: https://phphub.net/linter/
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (strtolower(trim($argv[1] ?? '')) === 'status') define('PCT_PLUS_READ_ONLY', true);
// Do not assign fallback ownership before validating a native check start.
if (in_array(strtolower(trim($argv[1] ?? '')), ['monitor', 'started', 'partial-watch'], true)
    || (in_array($argv[1] ?? '', ['mdcmd', 'mdcmd_prepare'], true) && strtolower($argv[3] ?? '') === 'check'
        && strtolower($argv[4] ?? '') !== 'resume')) define('PCT_PLUS_OBSERVING_START', true);
require_once '/usr/local/emhttp/plugins/parity.check.tuning.plus/parity.check.tuning.plus.helpers.php';
require_once __DIR__ . '/parity.check.tuning.plus.background.php';
require_once __DIR__ . '/parity.check.tuning.plus.completion.php';
require_once __DIR__ . '/parity.check.tuning.plus.history.store.php';
require_once __DIR__ . '/parity.check.tuning.plus.temperature.php';
require_once __DIR__ . '/parity.check.tuning.plus.status.php';
require_once __DIR__ . '/parity.check.tuning.plus.wait.php';
require_once __DIR__ . '/parity.check.tuning.plus.mail.php';
require_once __DIR__ . '/parity.check.tuning.plus.report.php';

// Work out what type of action triggered calling this script
if (empty($argv)) {
  parityTuningPlusLoggerDebug(pctT("ERROR") . ": " . pctT("No action specified"));
  exit(0);
}

$command = (count($argv) > 1) ? strtolower(trim($argv[1])) : '?';
spacerDebugLine(true, $command);

// Normally cron triggers actions on minute boundaries and this can lead to two different
// invocations of this script running in parallel.  Adding a random delay to the monitor 
// tasks which are not time critical is an attempt to stop simultaneous calls interleaving
// although if they do things should still operate OK, but the logs look a lot tidier 
// and are easier to interpret.

$parityTuningPlusCLI = isset($argv)?(basename($argv[0]) == 'parity.check.plus'):false;
// Capture the firing minute before the random delay. Legacy jobs have no revision.
$pctScheduledWindow = null;
if (!$parityTuningPlusCLI && in_array($command, ['pause', 'resume'], true)) {
    $pctFiredAt = intdiv(time(), 60) * 60;
    $pctScheduledWindow = $argv[2] ?? pctWindowRevision($parityTuningPlusCfg);
}
if (!$parityTuningPlusCLI && !in_array(strtolower($command), ['mdcmd', 'mdcmd_prepare', 'partial-watch'], true)) {
	$sleepTime = rand(5,10);
	parityTuningPlusLoggerTesting (sprintf('waiting %d seconds to minimnise chance of race conditions', $sleepTime));
	sleep ($sleepTime);		// Desynchonize calls via cron
	loadVars();					// Allow for fact these might have changed while sleeping.
}

// Show the start of the action in the logs requested via the command line argument(s)
// Effectively each command line option is like an event type1

if ($parityTuningPlusCLI) parityTuningPlusLoggerTesting("CLI Mode active");

// Some useful constants local to this file
// Marker files are used to try and inicate state type information
define('UNRAID_PARITY_SYNC_FILE',      '/boot/config/forcesync');		        // Presence of file used by Unraid to detect unclean Shutdown (we currently ignore)
define('UNRAID_PARITY_HISTORY_FILE',   '/boot/config/parity-checks.log');		// File that holds history of array operations  
define('PARITY_TUNING_PLUS_CRON_FILE',      PARITY_TUNING_PLUS_FILE_PREFIX . 'cron');	    // File created to hold current cron settings for this plugin
define('PARITY_TUNING_PLUS_PROGRESS_SAVE',  PARITY_TUNING_PLUS_FILE_PREFIX . 'progress.save');// Created when analysis completed
define('PARITY_TUNING_PLUS_CRITICAL_FILE',  PARITY_TUNING_PLUS_FILE_PREFIX . 'critical'); // Created when parused besause at least one drive found to reach critical temperature
define('PARITY_TUNING_PLUS_DISKS_FILE',     PARITY_TUNING_PLUS_FILE_PREFIX . 'disks');    // Copy of disks.ini  info saved to allow check if disk configuration changed
define('PARITY_TUNING_PLUS_TIDY_FILE',      PARITY_TUNING_PLUS_FILE_PREFIX . 'tidy');	    // Create when we think there was a tidy shutdown
define('PARITY_TUNING_PLUS_SHUTDOWN_FILE',  PARITY_TUNING_PLUS_FILE_PREFIX . 'shutdown');	// Create when shutdown required after array operation


// check for presence of any plugin marker files that can
// (optionally) exist on flash drive indicating status (useful 
// to know when testing the plugin

$filesToCheck = array(UNRAID_PARITY_SYNC_FILE,
   					  PARITY_TUNING_PLUS_TIDY_FILE,
					  PARITY_TUNING_PLUS_PROGRESS_FILE,
					  PARITY_TUNING_PLUS_AUTOMATIC_FILE,
					  PARITY_TUNING_PLUS_MANUAL_FILE,
					  PARITY_TUNING_PLUS_SCHEDULED_FILE,
					  PARITY_TUNING_PLUS_INCREMENT_FILE,
					  PARITY_TUNING_PLUS_RESTART_FILE,
		  			  PARITY_TUNING_PLUS_BACKUP_FILE,
					  PARITY_TUNING_PLUS_PARTIAL_FILE, 	
					  PARITY_TUNING_PLUS_DISKS_FILE,
					  PARITY_TUNING_PLUS_HOT_FILE,
					  PARITY_TUNING_PLUS_CRITICAL_FILE,
					  PARITY_TUNING_PLUS_STOPPING_FILE,
					  PARITY_TUNING_PLUS_SHUTDOWN_FILE, 
					  PARITY_TUNING_PLUS_MOVER_FILE);
foreach ($filesToCheck as $filename) {
	if ($parityTuningPlusCfg['parityTuningPlusLogging'] > 1) {
		// For effeciency only do these checks in Testing logging mode
		if (file_exists($filename)) {
			$tidyname=str_replace(PARITY_TUNING_PLUS_FILE_PREFIX,'',$filename);
			parityTuningPlusLoggerTesting("$tidyname marker file present");
		}
	}
}


$exitStatus = 0;
switch (strtolower($command)) {

	//--------------------------------- PHP triggered ----------------------------
	//						Options triggered by PHP of shell scripts
	
    case 'apply-settings':
    case 'defaults':
        $ok = pctApplySettings($command === 'defaults' ? null : ($argv[2] ?? ''));
        $message = !$ok ? pctT('Settings could not be activated. Check the current schedule and system log.')
            : ($command === 'defaults' ? pctT('Settings reset to default values') : pctT('Settings saved and schedule activated'));
        parityTuningPlusLogger($message);
        echo str_replace('\\', '&#92;', pctEscape($message)) . "\n";
        exit($ok ? 0 : 1);
	case 'config':
		// The installer publishes its version file only after cron activation succeeds.
		$incoming = $argv[0] === PARITY_TUNING_PLUS_PHP_FILE ? getenv('PCT_PLUS_INSTALL_VERSION') : null;
		parityTuningPlusLogger(sprintf(pctT('Versions: Unraid %s, Plugin %s'), $parityTuningPlusUnraidVersion,
			pctVersion(PARITY_TUNING_PLUS_VERSION_FILE, $incoming)));
		parityTuningPlusLogger(pctT('Configuration'));
		parityTuningPlusLogger(print_r($parityTuningPlusCfg,true));
		// FALLTHRU
	case 'updatecron':
		// set up cron entries based on current configuration values
		if (!updateCronEntries(true)) exit(1);
        break;

    case 'mdcmd_prepare':
        if (parityTuningPlusPartial()) break;
        if (strtolower($argv[3] ?? '') === 'check' && strtolower($argv[4] ?? '') !== 'resume'
            && !$parityTuningPlusActive && file_exists(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
            parityTuningPlusProgressAnalyze();
        }
        break;

    case 'mdcmd':
        // This case is aimed at telling when a scheduled call to
		// 'mdcmd' was made so that we can detect if a parity check
		// was started on a schedule or whether it was manually
		// started.
        $cmd = 'mdcmd '; for ($i = 3; $i < count($argv) ; $i++)  $cmd .= $argv[$i] . ' ';
        parityTuningPlusLoggerDebug(sprintf(pctT('detected that mdcmd had been called from %s with command %s'), $argv[2], $cmd));
        $source = strtolower($argv[2] ?? '');
        $nativeAction = strtolower($argv[3] ?? '');
        $nativeMode = strtolower($argv[4] ?? '');
        $observedTransition = $source !== 'plus_internal'
            && (($nativeAction === 'nocheck' && $nativeMode === 'pause') || ($nativeAction === 'check' && $nativeMode === 'resume'));
        if ($observedTransition) {
            loadVars(5);
            $dispatch = getenv('PCT_PLUS_DISPATCH');
            if (!$parityTuningPlusActive || ($dispatch !== false && !pctCurrentDispatch($dispatch))) break;
            $pause = $nativeAction === 'nocheck';
            if ($pause !== (bool)$parityTuningPlusPaused) break;
            if (parityTuningPlusPartial()) {
                pctMonitorPartial($pause ? null : $dispatch);
                if (!$pause) pctLaunchPartialWatch();
            } else {
                if ($pause) {
                    if (!in_array($source, ['crond','array_started'], true)) pctRecordManualPause(pctPauseIdentity($var));
                    if (!pctProgressTracksCurrentRun($var)) parityTuningPlusProgressWrite(operationTriggerType(), PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
                } else {
                    $previous = getenv('PCT_PLUS_RESUME_FROM');
                    if ($previous !== false) {
                        $fields = explode('|', $previous);
                        if (count($fields) !== 6 || $fields[2] !== $var['mdResyncAction']
                            || $fields[3] !== $var['mdResyncSize'] || $fields[4] !== $var['mdResyncCorr']) break;
                        $last = explode('|', (string)pctLastProgressLine(PARITY_TUNING_PLUS_PROGRESS_FILE));
                        if (!pctProgressTracksCurrentRun($var) && (!isset($last[12]) || $last[3] !== $fields[0]
                            || $last[10] !== $fields[3] || $last[11] !== $fields[4] || $last[12] !== $fields[2])) break;
                    }
                    pctClearPauseMarkers();
                }
                parityTuningPlusLoggerDebug(sprintf($pause ? pctT('Pause %s') : pctT('Resume %s'), $parityTuningPlusDescription));
                parityTuningPlusProgressWrite($pause ? 'PAUSE' : 'RESUME', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
                if ($pause) updateCronEntries();
            }
            pctObserveWaits();
            break;
        }
        switch (strtolower($argv[2])) {
            case 'plus_internal':
                break;
            case 'emhttpd':
                if ($nativeAction !== 'check') break;
                // A Main start has the same locked dispatch evidence as a shell start.
                // fall through
			case 'crond':
			case 'sh':
			case 'bash':
				switch (strtolower($argv[3])) {
					case 'check':
                        $dispatch = getenv('PCT_PLUS_DISPATCH');
                        $previous = getenv('PCT_PLUS_PREVIOUS_START');
                        if (!ctype_digit((string)$previous)
                            || !pctWaitForCheckStart($nativeMode, (int)$previous, $dispatch)) break;
                        if (!$parityTuningPlusActive) {
                            parityTuningPlusLoggerTesting('Native check command did not leave an active operation');
                            break;
                        }
                        if (pctPartialJournal($var, false)) break;
                        if (parityTuningPlusPartial()) {
                            $partial = pctPartialState();
                            if (!pctPartialUncertain() && $partial && pctPartialOwner($var)) break;
                            pctMonitorPartial(null, $dispatch);
                            if (parityTuningPlusPartial()) break;
                        }
                        if (file_exists(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
                            $observedRun = pctPauseOperation($var);
                            parityTuningPlusProgressAnalyze();
                            if (!$parityTuningPlusActive || $parityTuningPlusPaused || pctPauseOperation($var) !== $observedRun) {
                                parityTuningPlusLoggerDebug('Native check changed during progress reconciliation');
                                break;
                            }
                        }
                        $triggerType = $source === 'crond' ? 'SCHEDULED' : 'MANUAL';
                        if (!pctRecordCheckStart($triggerType, $dispatch)) break;
                        parityTuningPlusLoggerTesting($source === 'crond'
                            ? pctT('appears to be a regular scheduled check')
                            : sprintf(pctT('Appears to be a %s array operation'), $triggerType));
                        break;
                    case 'nocheck':
                        loadVars(5);
                        if (!$parityTuningPlusStateValid || parityTuningPlusPartial() || $parityTuningPlusActive) break;
                        parityTuningPlusProgressWrite('CANCELLED');
                        parityTuningPlusProgressAnalyze();
                        parityTuningPlusInactiveCleanup();
                        updateCronEntries();
                        break;
					}  // end of 'crond/sh' 
					break;
				
			case 'started':
					updateCronEntries();
					parityTuningPlusLoggerTesting('Must be part of restart operation so nothing further to do!');
					break;
					
					
			case 'mover':
					parityTuningPlusLoggerTesting('... ignore as generated by mover');
					break; 	
					
			default:
					parityTuningPlusLoggerDebug(pctT('Option not currently recognized').': '.$argv[2]);
					break;
		}  // end of operation type switch
		break;

	//-------------------------------- cron options ------------------------------
	//				Options set up to be run via cron at specified intervals
	
    case 'monitor':
        try {
        // Critical protection applies to all available disks, even while idle,
        // stopped, restarting, or running an assistant check.
        if ($parityTuningPlusCfg['parityTuningPlusHeatShutdown'] && is_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE)) {
            $criticalDrives = pctReadCriticalDrives($parityTuningPlusCfg);
            if ($criticalDrives) {
                $drives = listDrives($criticalDrives);
                $msg = pctT('Following drives overheated') . ': ' . $drives;
                parityTuningPlusShutdown($msg, true);
                break;
            }
        }
        if (is_file(PARITY_TUNING_PLUS_SETTINGS_PENDING)) pctRefreshCronSettings();
        updateCronEntries();
        pctRecoverCustomWindow();
        // This is invoked at regular intervals to try and detect
		// some sort of relevant status change that we need to take
		// some action on.  In particular disks overheating 
		// (or cooling back down).
        //
        // This is also the place where we can detect manual checks
		// have been started.
        //
        // The monitor frequency varies according to whether
		// temperatures are being checked or partial parity checks
		// are active as then we do it more often.

		if (! file_exists(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE)) {
			parityTuningPlusLoggerTesting('System appears to still be initializing - disk information not available');
			break;
		}	
        if (!pctAwaitCheckObserver()) break;
        if (!$parityTuningPlusStarted) {
			parityTuningPlusLoggerTesting('Array not yet started so nothing to monitor');
			break;
		}
		// See if array operation is being restarted
		// Apply some consistency checks here as well for safety reasons
		if (file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
			if (file_exists(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
				if ($parityTuningPlusActive) {
					parityTuningPlusLoggerTesting (pctT('no action taken as appears restart outstanding'));
				} else {
					loadVars(30);
					if (!$parityTuningPlusActive) {
						parityTuningPlusLoggerTesting (pctT('Restart requested - but appears to not be happening'));
						parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_RESTART_FILE);	// Tidy up
					}
				}
				break;
			} else {
				// This condition should never happen if things are working as expected
				parityTuningPlusLogger (pctT('Inconsisten state information - Restart requested but no progress file'));
				loadVars(30);			// Just in case STARTING is still running
				parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_RESTART_FILE);	// Tidy up
			}
		}

        if (parityTuningPlusPartial() || pctPartialJournal($var)) {
            pctMonitorPartial();
            pctLaunchPartialWatch();
            if (parityTuningPlusPartial() || !$parityTuningPlusActive || pctPartialJournal($var)) break;
        }
        // Capture errors before journal recovery can defer this pass or a background task can pause it.
        if ($parityTuningPlusActive && !$parityTuningPlusPaused) pctRecordRunningErrors($var);
        if ($parityTuningPlusActive && !parityTuningPlusProgressSave(true, (int)$var['sbSynced'])) break;
        if ($parityTuningPlusActive) parityTuningPlusProgressAnalyze(true);

        if (is_file(PARITY_TUNING_PLUS_HOT_FILE) && (!$parityTuningPlusPaused || !pctOwnsHeatPause())) {
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_HOT_FILE);
        }
		$backgroundBlocked = backGroundTaskRunning();
        if (!$parityTuningPlusStateValid) break;

		// See if no array operation in progress so that we no longer need to consider pause/resume
		if (!isArrayOperationActive()) {
			parityTuningPlusLoggerTesting (pctT('no array operation in progress'));
			parityTuningPlusProgressAnalyze();
			parityTuningPlusInactiveCleanup();
			break;
		}

		// Consistency checks
		$trigger = operationTriggerType();
		if (!pctProgressTracksCurrentRun($var)) {
			parityTuningPlusLoggerTesting (pctT('appears there is a running array operation but no Progress file yet created'));
			parityTuningPlusLogger ($parityTuningPlusDescription.' '.pctT('detected'));
			parityTuningPlusProgressWrite ($trigger);
			updateCronEntries();    // ensure reasonably frequent monitor checks
		}
		// Record manual transitions not already captured by the verified native-command hooks.
        if ($parityTuningPlusPaused && $trigger !== 'MANUAL' && (int)$var['sbSynced2'] > (int)$var['sbSynced']) {
            parityTuningPlusProgressWrite('PAUSE', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
        }
        if ($trigger === 'MANUAL') {
            $tail = explode('|', (string)pctLastProgressLine(PARITY_TUNING_PLUS_PROGRESS_FILE));
            $wasPaused = pctProgressTracksCurrentRun($var, $tail) && (int)$tail[8] === 0 && (int)$tail[9] > 0;
            if (($parityTuningPlusPaused || $wasPaused)
                && parityTuningPlusProgressWrite($parityTuningPlusPaused?'PAUSE (MANUAL)':'RESUME (MANUAL)', PARITY_TUNING_PLUS_PROGRESS_FILE, $var)) {
				ParityTuningPlusLogger($parityTuningPlusDescription.': '.($parityTuningPlusPaused?pctT('Manually paused'):pctT('Manually resumed')));
			}
		}

		// Added Shutdown marker file if required
        if ($parityTuningPlusCfg['parityTuningPlusShutdown']) {
            $shutdownRecords = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
            if ($shutdownRecords && !pctPartialProgress($shutdownRecords) && !pctRecoverErrorCheckpoint($shutdownRecords)
                && (int)end($shutdownRecords)[3] === (int)$var['sbSynced'] && (int)$var['sbSynced'] > 0) {
                $owner = hash('sha256', implode('|', $shutdownRecords[0]));
                if ($owner !== trim((string)@file_get_contents(PARITY_TUNING_PLUS_SHUTDOWN_FILE))
                    && file_put_contents(PARITY_TUNING_PLUS_SHUTDOWN_FILE, "$owner\n", LOCK_EX) === strlen($owner) + 1) {
                    $msg = pctT('Server will be shutdown when array operation completes');
                    parityTuningPlusLogger($msg);
                    sendNotificationWithCompletion($msg);
                }
            }
        } else {
            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
        }

        pctReconcileMonitorPause($backgroundBlocked);
        } finally {
            pctObserveWaits();
        }
        break;

    // A resume of an array operation has been requested.
	// This could be via a scheduled cron task or a CLI command
		
    case 'resume':
        $exitStatus = $parityTuningPlusCLI ? 1 : 0;
        if (!$parityTuningPlusCLI && !pctRecordWindowEdge('resume', $pctFiredAt, $pctScheduledWindow)) break;
        if (!$parityTuningPlusActive || file_exists(PARITY_TUNING_PLUS_RESTART_FILE) || parityTuningPlusPartial()) break;
        if (!$parityTuningPlusPaused) {
            $exitStatus = 0;
            break;
        }
        $expected = pctPauseIdentity($var);
        $position = (int)$var['mdResyncPos'];
        if (backGroundTaskRunning($backgroundResumed)) break;
        if (!$parityTuningPlusPaused && $parityTuningPlusActive) {
            if ($backgroundResumed && pctObservedResume($expected, $position)) $exitStatus = 0;
            pctObserveWaits();
            break;
        }
        if (!$parityTuningPlusCLI) {
            pctReconcileMonitorPause(false);
            break;
        }
        $resumed = parityTuningPlusResume($parityTuningPlusCfg['parityTuningPlusNotify'], true, $expected);
        if ($resumed) $exitStatus = 0;
        pctObserveWaits();
        break;

    // A pause of an array operation has been requested.
	// This could be via a scheduled cron task or a CLI command
	
    case 'pause':
        $exitStatus = $parityTuningPlusCLI ? 1 : 0;
        if (!$parityTuningPlusCLI && !pctRecordWindowEdge('pause', $pctFiredAt, $pctScheduledWindow)) break;
        if (!$parityTuningPlusActive || file_exists(PARITY_TUNING_PLUS_RESTART_FILE) || parityTuningPlusPartial()) break;
        if (!pctProgressTracksCurrentRun($var)) parityTuningPlusProgressWrite(operationTriggerType());
        $owner = $parityTuningPlusCLI ? PARITY_TUNING_PLUS_MANUAL_PAUSE : PARITY_TUNING_PLUS_WINDOW_PAUSE;
        if ($parityTuningPlusPaused) {
            if ($parityTuningPlusCLI && pctRecordManualPause(pctPauseIdentity($var))) $exitStatus = 0;
        } elseif ($parityTuningPlusCLI || configuredAction()) {
            if (parityTuningPlusPause($parityTuningPlusDescription, $parityTuningPlusCfg['parityTuningPlusNotify'], $owner)) $exitStatus = 0;
        }
        pctObserveWaits();
        break;

	// Set up partial array parity checks for Parity Check Tuning Plus Assistant mode
	
    case 'partial-watch':
        pctWatchPartial($argv[2] ?? '');
        break;

    case 'partial':
        $request = isset($argv[2]) ? json_decode($argv[2], true) : $parityTuningPlusCfg;
        if (is_array($request)) {
            $result = pctStartPartial($request, isset($argv[2]));
            $exitStatus = pctPartialExitStatus($result);
            if ($exitStatus === 3) parityTuningPlusLoggerCLI(pctT('Native start accepted, awaiting confirmation'));
        } else {
            pctPartialNotStarted();
            $exitStatus = 1;
        }
        if ($exitStatus === 0 || $exitStatus === 3) pctLaunchPartialWatch();
        break;

    //	------------------------------ Unraid Events --------------------------------------
	//							Options that are triggered by Unraid events


	case 'starting':		// Button to start the array has been used (or auto-start)
		parityTuningPlusLoggerDebug (pctT('Array is being started'));

		
		// consistency check
		if (! file_exists(UNRAID_PARITY_SYNC_FILE)) {
			createMarkerFile(PARITY_TUNING_PLUS_TIDY_FILE);
		} else {
			// Not sure this condition can actually arise but lets play safe 
			if (file_exists(PARITY_TUNING_PLUS_TIDY_FILE)) {
				parityTuningPlusLoggerDebug('plugin and Unraid disagree on whether unclean shutdown');
				parityTuningPlusDeleteFile (PARITY_TUNING_PLUS_TIDY_FILE);
			}
			parityTuningPlusLogger(pctT('Unclean shutdown detected'));
			sendNotification(pctT('Unclean shutdown detected') , (file_exists(PARITY_TUNING_PLUS_STOPPING_FILE)? pctT('Unable to stop array'): pctT('System crashed')),'alert'); 
			// Remove any state files that applied before the Unclean shutdown.
			parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_MANUAL_FILE);
			parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SCHEDULED_FILE);
		}
		break;


	// runs with 'md' devices valid and when array is about to be started
	// Other services dependent on array active are not yet started
	
    case 'array_started':
    	if (file_exists(PARITY_TUNING_PLUS_CRITICAL_FILE) && ($drives=file_get_contents(PARITY_TUNING_PLUS_CRITICAL_FILE))) {
			$reason = pctT('Detected shutdown that was due to following drives reaching critical temperature');
			parityTuningPlusLogger ("$reason\n$drives");
		}
		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_CRITICAL_FILE);

		if (file_exists(PARITY_TUNING_PLUS_HOT_FILE) && $drives=file_get_contents(PARITY_TUNING_PLUS_HOT_FILE)) {
            $drives = json_decode($drives, true)['drives'] ?? $drives;
			$reason = pctT('Detected that array had been paused due to following drives getting hot');
			parityTuningPlusLogger ("$reason\n$drives");
	    }
		if (!is_file(PARITY_TUNING_PLUS_RESTART_FILE)) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_HOT_FILE);
    	if (!file_exists(PARITY_TUNING_PLUS_TIDY_FILE)) {
    		parityTuningPlusLoggerTesting(sprintf(pctT('Tidy shutdown file not present in %s event'), $command));

			if (file_exists(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
				if (file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
					sendNotification (pctT('Array operation will not be restarted'), pctT('Unclean shutdown detected'), 'warning');
					parityTuningPlusProgressWrite('RESTART CANCELLED');
					parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_RESTART_FILE);
				}
			}
			parityTuningPlusProgressWrite('ABORTED');
			parityTuningPlusProgressAnalyze();
			parityTuningPlusInactiveCleanup();
			createMarkerFile(PARITY_TUNING_PLUS_AUTOMATIC_FILE);	// Expect automatic check 
    	} 
    	break;

	// runs with when system startup complete and array is fully started
	
	case 'started':
        if (!$parityTuningPlusStarted) break;
        $restartPending = is_file(PARITY_TUNING_PLUS_RESTART_FILE);
        $restartOutcome = 'skipped';
        parityTuningPlusLoggerDebug (pctT('Array has just been started'));

		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_STOPPING_FILE);

		// Sanity Checks on restart that mean restart will not be possible if they fail
		// (not sure these are all really necessary - but better safe than sorry!)
		if (file_exists(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
			if (! file_exists(PARITY_TUNING_PLUS_DISKS_FILE)) {
				parityTuningPlusLogger(pctT('Something wrong: progress information present without disks file present'));
				goto end_started;
			}
        } else if (file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
			parityTuningPlusLogger(pctT('Something wrong: restart information present without progress present'));
		    goto end_started;
		}

		if (! file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
			parityTuningPlusLogger (pctT('No restart information present'));
			goto end_started;
		}
	
		// Get restart information
        if (!$parityTuningPlusCfg['parityTuningPlusRestart'] || !file_exists(PARITY_TUNING_PLUS_TIDY_FILE)) {
            parityTuningPlusLogger('Saved restart requires an enabled policy and a clean array stop');
            goto end_norestart;
        }

        $restart = @parse_ini_file(PARITY_TUNING_PLUS_RESTART_FILE);
        $restartRange = pctRestartRange($restart);
        $restartRecords = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
        $savedTrigger = $restart['triggerType'] ?? '';
        if ($restartRange === false || !$restartRecords || parityTuningPlusPartial() || pctPartialProgress($restartRecords)
            || !is_string($savedTrigger) || !in_array(strtoupper($savedTrigger), ['MANUAL','SCHEDULED','AUTOMATIC'], true)
            || !preg_match('/^check(?: [PQ](?: [PQ])?)?$/D', $restartRange['action'])) {
            parityTuningPlusLogger('Invalid saved restart state; native restart command rejected');
            sendNotification(pctT('Array operation will not be restarted'), '', 'alert');
            goto end_norestart;
        }
		parityTuningPlusLoggerTesting('restart information:');
		foreach ($restart as $key => $value) parityTuningPlusLoggerTesting("$key=$value");	
        $restartPos = $restartRange['sector'];
        $restartCorrect = $restartRange['correct'];
        $restartAction = $restartRange['action'];
        // Never advance beyond the last corroborated checkpoint, even when the
        // saved position is in bounds and the aligned command would be legal.
        $lastProgress = pctLastActiveProgress($restartRecords);
        $tail = end($restartRecords);
        if (!$lastProgress || !pctRestartEvidenceMatches($restart, $restartRecords, $lastProgress)
            || (int)$restart['mdResyncPos'] > (int)$lastProgress[9]
            || in_array($tail[0], ['COMPLETED','CANCELLED','RESTART CANCELLED','ABORTED'], true)) {
            parityTuningPlusLogger('Saved restart position or phase does not match progress');
            sendNotification(pctT('Array operation will not be restarted'), '', 'alert');
            goto end_norestart;
        }
        $restartStart = (int)($restart['sbSynced'] ?? $lastProgress[3]);
        if ($restartStart <= 0 || $restartStart !== (int)$lastProgress[3]
            || $restartAction !== $lastProgress[12] || (int)$restart['mdResyncSize'] !== (int)$lastProgress[10]
            || $restartCorrect !== (int)$lastProgress[11]) {
            parityTuningPlusLogger('Saved restart identity does not match progress');
            sendNotification(pctT('Array operation will not be restarted'), '', 'alert');
            goto end_norestart;
        }
        pctSetOperationTrigger(strtoupper($savedTrigger));
		$restartDescription = actionDescription($restartAction, $restartCorrect);	
		$restartPaused = ($restart['mdResync'] == 0);
		parityTuningPlusLoggerTesting("restartPos: $restartPos, paused: $restartPaused");
		switch (disksChanged()) {
			case 0:			
				parityTuningPlusLoggerTesting ('Disk configuration appears to be unchanged');
				break;
			case 1:
				$msg = pctT('Detected a change to the disk configuration');
				parityTuningPlusLogger ($msg);
				sendNotification (sprintf(pctT('%s will not be restarted'), $restartDescription), $msg, 'alert');
				goto end_norestart;
			case -1:
				$msg = pctT('Detected disk configuration reset');
				parityTuningPlusLogger ($msg);
				sendNotification (sprintf(pctT('%s will not be restarted'), $restartDescription), $msg, 'alert');
				goto end_norestart;
		}

        // Handle restarting array operations

		parityTuningPlusLogger('restart to be attempted');
		loadVars(5);
        if (!$parityTuningPlusStarted || $parityTuningPlusActive || (int)$var['mdResync'] !== 0) {
            sendNotification(sprintf(pctT('%s will not be restarted'), $restartDescription), $parityTuningPlusDescription, 'alert');
            goto end_norestart;
        }
		// set up restart command
        $cmd = pctMdCommand('check ' . ($restartCorrect ? 'correct' : 'nocorrect') . ' ' . $restartPos, $var);
        $priorTerminalStart = (int)$var['sbSynced2'] > 0 ? (int)$var['sbSynced'] : 0;

		parityTuningPlusLoggerTesting('restart command: ' . $cmd);
        exec($cmd, $restartOutput, $restartStatus);
        for ($attempt = 0; !$parityTuningPlusActive && $restartStatus === 0 && $attempt < 6; $attempt++) loadVars(5);
        if ($restartStatus !== 0 || !$parityTuningPlusActive || $parityTuningPlusPaused
            || (int)$var['sbSynced'] <= $priorTerminalStart || $parityTuningPlusAction !== $restartAction
            || $parityTuningPlusCorrecting !== $restartCorrect || $parityTuningPlusSize !== (int)$restart['mdResyncSize']
            || $parityTuningPlusPos < intdiv($restartPos, 2) || $parityTuningPlusPos >= $parityTuningPlusSize) {
            parityTuningPlusLogger('Native restart did not reach the saved operation type, mode, size and offset');
            sendNotification(sprintf(pctT('%s will not be restarted'), $restartDescription), $parityTuningPlusDescription, 'alert');
            goto end_norestart;
        }
        removeHistoryCancelEntry($restartStart, null, $restartAction);
        $restartOutcome = 'restarted';
		// notification now array operation running

		parityTuningPlusProgressWrite('RESUME (RESTART)');
		$actionDescription =  $restartDescription . parityTuningPlusCompleted();
		sendNotification(pctT('Array operation restarted'),  $actionDescription, 'normal');
		updateCronEntries();		// Make sure cron entries reflect operation in progress.
		
		if ($restartPaused) {
			parityTuningPlusLogger(pctT('operation was paused when reboot initiated so pause it immediately'));
            if (parityTuningPlusPause($restartDescription, $parityTuningPlusCfg['parityTuningPlusNotify'])) {
                pctRestoreRestartPauseOwner($restart['pauseOwner'] ?? '');
            } else {
                $restartOutcome = 'restarted_pause_failed';
            }
			goto end_started;			
		}
		// NOTE:  Monitor process can pause it later as well if conditions for that are met.
		if (!isIncrementActive($restartAction)) {
			parityTuningPlusLogger(pctT('Outside time slot for running operation type'));
			parityTuningPlusPause($restartAction,$parityTuningPlusCfg['parityTuningPlusNotify'], PARITY_TUNING_PLUS_WINDOW_PAUSE);
		}
		goto end_started;

end_norestart:
  		if (file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
			// This means we got here without attempting restart
  			parityTuningPlusLogger(pctT('Restart will not be attempted'));
 			parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_RESTART_FILE);
 			if (file_exists(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
 			    parityTuningPlusProgressWrite('RESTART CANCELLED');
				parityTuningPlusProgressWrite('ABORTED');
                if ($parityTuningPlusActive) parityTuningPlusProgressSave();
 			}
 		}
 		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_DISKS_FILE);
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SCHEDULED_FILE);
		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_MANUAL_FILE);
		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_AUTOMATIC_FILE);
end_started:
        if ($restartPending) pctRecordRestartResult($restartOutcome);
		parityTuningPlusProgressAnalyze();
		if (file_exists(PARITY_TUNING_PLUS_TIDY_FILE)) {
			parityTuningPlusLoggerTesting(pctT("does not appear to be an unclean shutdown"));
			parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_TIDY_FILE);
		} else {
			// Unclean shutdown processing
			parityTuningPlusLoggerTesting(pctT("appears to be an unclean shutdown"));
			parityTuningPlusInactiveCleanup();
			if ($parityTuningPlusNoParity) {
				parityTuningPlusLoggerTesting(pctT("No parity present, so no automatic parity check"));
			} else {	
				loadVars(30);				// give time for any array operation to start
				if (!isArrayOperationActive()) {
					parityTuningPlusLoggerTesting("array operation not actually Started by Unraid");
				} else {
					parityTuningPlusLoggerTesting("array operation started by Unraid ($parityTuningPlusAction)");
                    // array_started anticipates an automatic check. Resolve that provisional
                    // marker under the same lock used by scheduled and manual starts.
                    $expected = pctPauseOperation($var);
                    $automatic = pctWithStateLock(PCT_PLUS_MDCMD_LOCK, static function () use ($expected) {
                        global $var, $parityTuningPlusActive, $parityTuningPlusAction;
                        loadVars();
                        if (!$expected || !$parityTuningPlusActive || pctPauseOperation($var) !== $expected
                            || parityTuningPlusPartial()) return false;
                        if (!startsWith($parityTuningPlusAction, 'check')) {
                            parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_AUTOMATIC_FILE);
                            return false;
                        }
                        if (pctProgressTracksCurrentRun($var)
                            && (is_file(PARITY_TUNING_PLUS_SCHEDULED_FILE) || is_file(PARITY_TUNING_PLUS_MANUAL_FILE))) {
                            return false;
                        }
                        return pctSetOperationTrigger('AUTOMATIC');
                    });
                    if (!$automatic) {
                        parityTuningPlusLoggerTesting(sprintf(pctT('Not automatic check (%s)'), $parityTuningPlusAction));
                    } else {
                        parityTuningPlusLoggerTesting("array operation appears to be automatic check");
						if (! $parityTuningPlusCfg['parityTuningPlusAutomatic']) {
							parityTuningPlusLoggerTesting(pctT('Automatic parity check pause not configured'));
						} else {
							parityTuningPlusLoggerTesting(pctT('Pausing Automatic parity check configured'));
							if (isActivePeriod()) {
								parityTuningPlusLoggerTesting(pctT('... but in active period so leave running'));
							} else{
								parityTuningPlusLoggerTesting(pctT('... outside active period so needs pausing'));
								parityTuningPlusPause(actionDescription(),$parityTuningPlusCfg['parityTuningPlusNotify'], PARITY_TUNING_PLUS_WINDOW_PAUSE);
								parityTuningPlusLoggerTesting(pctT('Pausing automatic parity check'));
							}
						}
					}
				}
			}
		}
		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_RESTART_FILE);
        pctObserveWaits();
		break;

	case 'stopping_array':	// The disks and user shares have been unmounted, 
		parityTuningPlusLoggerDebug(pctT('Array stopping'));

		createMarkerFile(PARITY_TUNING_PLUS_STOPPING_FILE);
		break;

	//	Runs when the Stop button is used to stop the array 
	//	OR when the shutdown/reboot buttons are used.
	
    case 'stopping':
        parityTuningPlusLoggerDebug(pctT('Array stopping'));

		createMarkerFile(PARITY_TUNING_PLUS_STOPPING_FILE);
        // A pending restart is not native activity. A second stop must leave its checkpoint intact.
        if (!$parityTuningPlusActive) {
			if (! file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
				parityTuningPlusLoggerDebug (pctT('No array operation in progress and no restart information saved'));
				parityTuningPlusProgressAnalyze();
			} else {
				parityTuningPlusLoggerDebug (pctT('No array operation in progress but restart information saved'));
			}
        } else {
			parityTuningPlusLoggerDebug (sprintf(pctT('Array stopping while %s was in progress %s'), $parityTuningPlusDescription, parityTuningPlusCompleted()));
            // A native pause stamp can arrive after the last monitor pass. Pin it
            // while the dispatch and the paused position can still be verified.
            if ($parityTuningPlusPaused && !pctConfirmPauseTimestamp()) {
                sendNotification(pctT('Array operation will not be restarted'), pctT('The operation failed. Review the native status and Unraid system log.'), 'alert');
                $exitStatus = 1;
                break;
            }
            if (parityTuningPlusPartial()) pctCheckpointPartial($var);
            parityTuningPlusProgressWrite('STOPPING', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
			sleep(1);
            $stopRecords = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
            if (!$parityTuningPlusCfg['parityTuningPlusRestart'] || parityTuningPlusPartial()
                || !$stopRecords || pctPartialProgress($stopRecords)
                || !preg_match('/^check(?: [PQ](?: [PQ])?)?$/D', $parityTuningPlusAction)) {
                parityTuningPlusLoggerTesting('Operation is ineligible for offset restart');
				parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_RESTART_FILE);
			} else {
				parityTuningPlusLoggerTesting('Restart option set');
				parityTuningPlusLoggerTesting("parityTuningPlusAction=$parityTuningPlusAction");
				$restart = 'mdResync=' . $var['mdResync'] . "\n"
						   .'mdResyncPos=' . $var['mdResyncPos'] . "\n"
						   .'mdResyncSize=' . $var['mdResyncSize'] . "\n"
						   .'mdResyncAction=' . $var['mdResyncAction'] . "\n"
						   .'mdResyncCorr=' . $var['mdResyncCorr'] . "\n"
                           .'sbSynced=' . $var['sbSynced'] . "\n"
						   .'startMode=' . ($var['startMode'] ?? '') . "\n"
						   .'triggerType=' . operationTriggerType() . "\n"
                           .'pauseOwner=' . pctRestartPauseOwner() . "\n";
                if (!pctAtomicStateWrite(PARITY_TUNING_PLUS_RESTART_FILE, $restart)) {
                    parityTuningPlusLogger('Unable to save restart information. Check the boot device.');
                    $subject = is_file(PARITY_TUNING_PLUS_RESTART_FILE)
                        ? pctT('Array stopping') : pctT('Array operation will not be restarted');
                    sendNotification($subject, pctT('The operation failed. Review the native status and Unraid system log.'), 'alert');
                    $exitStatus = 1;
                    break;
                }
                parityTuningPlusLoggerTesting('Restart information saved to '
                    . parityTuningPlusMarkerTidy(PARITY_TUNING_PLUS_RESTART_FILE));
                parityTuningPlusProgressWrite('PAUSE (RESTART)', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
                pctObserveWaits();
				sendNotification(pctT('Array stopping: Restart will be attempted on next array start'), $parityTuningPlusDescription
				.parityTuningPlusCompleted());	
			}

        }
    	break;


	//	Runs when system stopped.
	//	Occurs at end of cmdStop execution, or if cmdStart failed.
	//	The array has been stopped.
	
	case 'stopped':
        if (!$parityTuningPlusStateValid || $var['mdState'] !== 'STOPPED'
            || (int)$var['mdResyncPos'] !== 0 || (int)$var['mdResync'] !== 0) break;
	    createMarkerFile(PARITY_TUNING_PLUS_TIDY_FILE);
		parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_STOPPING_FILE);
		sleep(1);  // Give some time for file operations to complete
		if (!file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
			parityTuningPlusProgressAnalyze();
			parityTuningPlusInactiveCleanup();
		}

		break;

//-------------------------------- CLI Options ---------------------------------------
// 					Options that are only currently for CLI use

    case 'analyze':
        parityTuningPlusProgressAnalyze();
        break;

CLI_Status:
    case 'status':
        $snapshot = pctStatusSnapshot(pctScheduleNow());
        if ($command === 'status' && ($argv[2] ?? '') === '--json') {
            echo json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        } else {
            parityTuningPlusLoggerCLI(pctT('Status') . ': ' . implode("\n", pctStatusLines($snapshot)));
        }
		break;

    case 'check':
	    $dynamixCfg = parse_ini_file('/boot/config/plugins/dynamix/dynamix.cfg', true);
        $setting = strtolower($dynamixCfg['parity']['write'] ?? 'NOCORRECT');
        $command = $setting === '' ? 'correct' : 'nocorrect';
        parityTuningPlusLoggerCLI(sprintf(pctT('Using scheduled correction setting: %s'),
            $command === 'correct' ? pctT('Correcting') : pctT('Non-Correcting')), PARITY_TUNING_PLUS_LOGGING_DEBUG);
        // fallthru now we know the mode to use
    case 'correct':
    case 'nocorrect':
        if (!$parityTuningPlusStarted) {
            parityTuningPlusLoggerCLI(pctT('Array not yet started'));
            exit(1);
        }
        if (!pctCanStartFullCheck()) {
            parityTuningPlusLoggerCLI(sprintf(pctT('Not allowed as %s already running'), $parityTuningPlusDescription));
            exit(1);
        }
        parityTuningPlusProgressAnalyze();
        // Hold through the final ownership write. Native commands use a separate lock.
        $observer = @fopen(PCT_PLUS_MDCMD_LOCK . '.observing', 'c');
        if (!$observer || !flock($observer, LOCK_SH)) {
            parityTuningPlusLogger('Unable to coordinate check startup. No native request sent.');
            parityTuningPlusLoggerCLI(pctT('Native check command failed'));
            exit(1);
        }
        $dispatch = bin2hex(random_bytes(16));
        // Serialize with Assistant requests until the native write completes.
        $checkStatus = pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'partial.lock', static function () use ($dispatch, $command, &$previousStart) {
            global $var;
            loadVars();
            if (!pctCanStartFullCheck()) return 1;
            $previousStart = (int)$var['sbSynced2'] > 0 ? (int)$var['sbSynced'] : 0;
            exec('PCT_PLUS_START_ID=' . $dispatch . ' PCT_PLUS_FULL_START_GUARD=' . escapeshellarg(PARITY_TUNING_PLUS_FILE_PREFIX)
                . ' ' . pctMdCommand('check ' . $command, $var), $output, $status);
            return $status;
        });
        if ($checkStatus !== 0) {
            parityTuningPlusLoggerDebug('Native check command exit status: ' . $checkStatus);
            parityTuningPlusLoggerCLI(pctT('Native check command failed'));
            exit(1);
        }
        if (!pctWaitForCheckStart($command, $previousStart, $dispatch) || !pctRecordCheckStart('MANUAL', $dispatch)) {
            parityTuningPlusLoggerCLI(pctT('Check start unconfirmed. Verify array status before retrying.'));
            exit(1);
        }
        $readCheck = $parityTuningPlusAction === 'check';
        parityTuningPlusLoggerCLI(sprintf(pctT('%s started'), actionDescription($parityTuningPlusAction, null, 'MANUAL')));
        if ($readCheck && $command === 'correct') {
            parityTuningPlusLoggerCLI($parityTuningPlusNoParity ? pctT('Only able to start a Read-Check as no parity drive present')
                : pctT('Only able to start a Read-Check due to number of disabled drives'));
        }
        goto CLI_Status;

    case 'cancel':
        parityTuningPlusLoggerCLI(pctT('Cancel request'));
        $exitStatus = 1;
        if (!$parityTuningPlusActive || is_file(PARITY_TUNING_PLUS_RESTART_FILE)) goto CLI_Status;
        $before = $var;
        $cancelDescription = $parityTuningPlusDescription;
        if (parityTuningPlusPartial()) pctCheckpointPartial($before);
        elseif (!pctProgressTracksCurrentRun($var)) parityTuningPlusProgressWrite(operationTriggerType());
        exec(pctMdCommand('nocheck cancel', $before), $cancelOutput, $cancelStatus);
        if ($cancelStatus !== 0) goto CLI_Status;
        loadVars(5);
        if (!$parityTuningPlusStateValid || $parityTuningPlusActive || (int)$var['sbSynced'] !== (int)$before['sbSynced']
            || (int)$var['sbSyncExit'] !== -4 || (int)$var['sbSynced2'] <= (int)$before['sbSynced']) goto CLI_Status;
        $exitStatus = 0;
        parityTuningPlusLoggerCLI(sprintf(pctT('%s Cancelled'), $cancelDescription));
        if (parityTuningPlusPartial()) pctMonitorPartial();
        else parityTuningPlusProgressAnalyze();
        goto CLI_Status;

    case 'stop':
    case 'start':
        if (!$parityTuningPlusStartStop) {
            parityTuningPlusLoggerCLI(pctT('Requires Unraid 6.10.3 or later'));
            exit(1);
        }
        $start = $command === 'start';
        $target = $start ? 'STARTED' : 'STOPPED';
        if ($parityTuningPlusStateValid && $var['mdState'] === $target) goto CLI_Status;
        exec($start ? 'emcmd cmdStart=Start' : 'emcmd cmdStop=Stop', $output, $status);
        for ($attempt = 0; $status === 0 && $attempt < 6; $attempt++) {
            loadVars(5);
            if ($parityTuningPlusStateValid && $var['mdState'] === $target) goto CLI_Status;
        }
        parityTuningPlusLoggerCLI(pctT('Native command did not reach the requested state'));
        exit(1);

    // Finally the error/usage case.   Hopefully we never get here in normal running when not using CLI
    case 'help':
    case '--help':
    default:
        parityTuningPlusLoggerCLI ('');       // Blank line to help break up debug sequences
        if (!in_array(strtolower($command), ['help','--help'], true)) {
            $exitStatus = 2;
            parityTuningPlusLoggerCLI (pctT('ERROR') . ': ' . pctT('Unrecognized option').' '.$command);
        }
        parityTuningPlusLoggerCLI (pctT('Usage') . ': ' . basename($argv[0]) . ' <' . pctT('action') . '>');
		parityTuningPlusLoggerCLI (pctT('where action is one of'));
		parityTuningPlusLoggerCLI ('  pause            ' . pctT('Pause a running array operation'));
		parityTuningPlusLoggerCLI ('  resume           ' . pctT('Resume a paused array operation'));
		parityTuningPlusLoggerCLI ('  analyze          ' . pctT('Analyze results from an array operation'));
		parityTuningPlusLoggerCLI ('  check            ' . pctT('Start a parity check with scheduled settings'));
		parityTuningPlusLoggerCLI ('  correct          ' . pctT('Start a correcting parity check'));
		parityTuningPlusLoggerCLI ('  nocorrect        ' . pctT('Start a non-correcting parity check'));
		parityTuningPlusLoggerCLI ('  status           ' . pctT('Show the status of a running parity check'));
		parityTuningPlusLoggerCLI ('  cancel           ' . pctT('Cancel a running parity check'));
		parityTuningPlusLoggerCLI ('  start            ' . pctT('Start the array'));
		parityTuningPlusLoggerCLI ('  stop             ' . pctT('Stop the array'));

		if ($parityTuningPlusCfg['parityTuningPlusLogging'] > 1) {
			parityTuningPlusLoggerCLI ('');
			parityTuningPlusLoggerCLI(pctT('The following are also available for testing purposes only'));
			parityTuningPlusLoggerCLI ('  updatecron      ' . pctT('Update cron table entries'));
			parityTuningPlusLoggerCLI ('  defaults        ' . pctT('Reset settings to defaults'));
			parityTuningPlusLoggerCLI ('  config          ' . pctT('Write current settings to syslog'));
			parityTuningPlusLoggerCLI ('  partial         ' . pctT('Start a partial parity check'));
		}

		parityTuningPlusLoggerCLI ($parityTuningPlusVersion);
		if (! $parityTuningPlusCLI) {
        	parityTuningPlusLogger (pctT('Command Line was') . ':');
        	$cmd = ''; for ($i = 0; $i < count($argv) ; $i++) $cmd .= $argv[$i] . ' ';
        	parityTuningPlusLoggerDebug($cmd);
        	parityTuningPlusProgressWrite('UNKNOWN');
        }
        break;
} // End of $command switch
if ($exitStatus && $parityTuningPlusCLI && in_array($command, ['pause', 'resume', 'cancel'], true)) {
    parityTuningPlusLoggerCLI(pctT('Native command did not reach the requested state'));
}
spacerDebugLine(false, $command);
exit($exitStatus);

// Critical heat protection runs before this bounded wait. Never hold the native write lock here.
function pctAwaitCheckObserver() {
    $file = PCT_PLUS_MDCMD_LOCK . '.observing';
    if (!is_file($file)) return true;
    $lock = @fopen($file, 'r');
    if (!$lock) return true;
    try {
        for ($i = 0; $i <= 30; $i++) {
            if (flock($lock, LOCK_EX | LOCK_NB)) {
                loadVars();
                return true;
            }
            if ($i < 30) sleep(1);
        }
        parityTuningPlusLoggerDebug('Deferring monitor while check startup is still pending');
        return false;
    } finally {
        fclose($lock);
    }
}

function pctCanStartFullCheck() {
    global $parityTuningPlusStarted, $parityTuningPlusActive, $var;
    return $parityTuningPlusStarted && !$parityTuningPlusActive && (int)$var['mdResync'] === 0
        && !parityTuningPlusPartial() && !is_file(PARITY_TUNING_PLUS_RESTART_FILE)
        && !is_file(PARITY_TUNING_PLUS_STOPPING_FILE);
}

function pctCurrentDispatch($dispatch) {
    return is_string($dispatch) && $dispatch !== ''
        && trim((string)@file_get_contents(PCT_PLUS_MDCMD_LOCK)) === $dispatch;
}

// Observe only. The wrapper records every successful check transition under its write lock.
function pctWaitForCheckStart($mode, $previousStart, $dispatch) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusStarted, $parityTuningPlusActive;
    global $parityTuningPlusPaused, $parityTuningPlusAction, $parityTuningPlusCorrecting;
    $candidate = $sample = null;
    $consistent = 0;
    $limit = 30;
    for ($attempt = 0; $attempt <= $limit; $attempt++) {
        loadVars($attempt ? 1 : 0);
        if (!pctCurrentDispatch($dispatch)) {
            $reason = 'command superseded';
            break;
        }
        $start = (int)$var['sbSynced'];
        if (!$parityTuningPlusStateValid) $reason = 'invalid native state';
        elseif (!$parityTuningPlusStarted) {
            $reason = 'array not started';
            break;
        } elseif ($candidate !== null && $start !== $candidate) {
            $reason = 'operation changed';
            break;
        } elseif ($start <= $previousStart) {
            $reason = $parityTuningPlusActive ? 'no new start timestamp' : 'no positive position';
        } elseif ((int)$var['sbSynced2'] > 0) {
            if ((int)$var['sbSynced2'] >= $start) {
                $reason = 'operation ended or paused';
                break;
            }
            // The previous run's finish can remain visible while the new fields settle.
            $candidate = $start;
            $reason = 'stale finish timestamp';
        } elseif (!$parityTuningPlusActive && (int)$var['mdResync'] === 0) {
            $reason = 'no positive position';
        } else {
            $candidate = $start;
            $identity = pctPauseOperation($var);
            // emhttp may publish action, mode and size in separate refreshes. Require three
            // consecutive matching samples, allowing position to arrive on the last poll.
            if ((int)$var['mdResync'] === 0) $reason = $parityTuningPlusPaused ? 'operation paused' : 'no positive position';
            elseif ($identity['size'] <= 0 || (int)$var['mdResyncPos'] > $identity['size']) $reason = 'invalid size';
            elseif ($parityTuningPlusAction === '') $reason = 'missing operation';
            elseif (!preg_match('/^check(?: [PQ](?: [PQ])?)?$/D', $parityTuningPlusAction)) {
                $reason = 'different operation';
                break;
            } elseif (!in_array($parityTuningPlusCorrecting, [0, 1], true)
                || ($parityTuningPlusAction !== 'check' && in_array($mode, ['correct','nocorrect'], true)
                    && $parityTuningPlusCorrecting !== (int)($mode === 'correct'))) {
                $reason = 'different correction mode';
            } else {
                $consistent = $identity === $sample ? $consistent + 1 : 1;
                $sample = $identity;
                if ($parityTuningPlusActive && $consistent >= 3) return true;
                $reason = $parityTuningPlusActive ? 'metadata still changing' : 'no positive position';
                continue;
            }
        }
        $consistent = 0;
    }
    parityTuningPlusLoggerDebug('Check start unconfirmed after ' . min($attempt, $limit) . ' seconds: ' . $reason);
    return false;
}

// Serialize only the final ownership check and journal update. Never repeat the native write.
function pctRecordCheckStart($trigger, $dispatch) {
    global $var, $parityTuningPlusCLI;
    $expected = pctPauseOperation($var);
    $journal = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);
    $tracked = false;
    try {
        $confirmed = pctWithStateLock(PCT_PLUS_MDCMD_LOCK, static function () use ($trigger, $dispatch, $expected, $journal, &$tracked) {
            global $var, $parityTuningPlusActive, $parityTuningPlusPaused;
            loadVars();
            if (!pctCurrentDispatch($dispatch) || !$parityTuningPlusActive || $parityTuningPlusPaused
                || (int)$var['sbSynced2'] !== 0 || (int)$var['mdResyncPos'] > (int)$var['mdResyncSize']
                || pctPauseOperation($var) !== $expected) return false;
            if (pctProgressTracksCurrentRun($var)) {
                $records = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
                foreach ($records ?: [] as $record) {
                    if (in_array($record[0], ['MANUAL','SCHEDULED','AUTOMATIC','PARTIAL'], true)
                        && $record[0] !== $trigger) return false;
                }
            }
            $marked = pctSetOperationTrigger($trigger);
            $tracked = $journal && pctProgressWriteLocked($trigger, PARITY_TUNING_PLUS_PROGRESS_FILE, $var) !== false && $marked;
            return true;
        });
    } finally {
        if ($journal) fclose($journal);
    }
    if (!$confirmed) {
        parityTuningPlusLoggerDebug('Check ownership unconfirmed after rechecking dispatch, operation and progress');
        return false;
    }
    if (!updateCronEntries() || !$tracked) {
        $warning = pctT('Check running. Plus could not initialize tracking.');
        if ($parityTuningPlusCLI) parityTuningPlusLoggerCLI($warning);
        else parityTuningPlusLogger($warning);
    }
    return true;
}

// Output a message to the console if running in CLI mode.
// An optional parameter specifies if it should also be written to the log file (and at what level)

//       ~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusLoggerCLI($string, $logging=PARITY_TUNING_PLUS_LOGGING_BASIC) {
//       ~~~~~~~~~~~~~~~~~~~~~~~
	global $parityTuningPlusCLI;
	$msg = 'CLI: ' . $string;
	switch ($logging) {
		case PARITY_TUNING_PLUS_LOGGING_BASIC:
			parityTuningPlusLogger($msg); break;
		case PARITY_TUNING_PLUS_LOGGING_DEBUG:
			parityTuningPlusLoggerDebug($msg); break;
		case PARITY_TUNING_PLUS_LOGGING_TESTING:
			parityTuningPlusLoggerTesting($msg); break;
		default:
	}
	if (($parityTuningPlusCLI)) echo $string . "\n";
}

// -------------------------------- Support Functions  -------------------------------------


// Helps break debug information into blocks to identify entries for a given entry point

//       ~~~~~~~~~~~~~~~
function spacerDebugLine($start, $cmd) {
//       ~~~~~~~~~~~~~~~
    // Not sure if this should be active at DEBUG level or only at TESTING level?
    parityTuningPlusLoggerTesting ('----------- ' . strtoupper($cmd) . ($start ? ' begin' : ' end') . ' ------');
}

// Convert an array of drive names/temperatures into a simple list for display.
//       ~~~~~~~~~~
function listDrives($drives) {
//       ~~~~~~~~~~
	global $parityTuningPlusTempUnit;
	$msg = '';
	foreach ($drives as $key => $value) {
		$msg .= $key . '(' . ($value=='*'?'*':tempInDisplayUnit($value) . $parityTuningPlusTempUnit) . ') ';
	}
    return $msg;
}

// Get the temperature in display units from Celsius

//		 ~~~~~~~~~~~~~~~~~
function tempInDisplayUnit($temp) {
//		 ~~~~~~~~~~~~~~~~~
	global $parityTuningPlusTempUnit;
	if ($parityTuningPlusTempUnit == 'C') {
		return $temp;
	}
	return round(($temp * 1.8) + 32);
}

// Write an entry to the progress file that is used to track increments
// This file is created (or added to) any time we detect a running array operation
// It is removed any time we detect there is no active operation so it contents track the operation progress.
// 
// Return values
//    1 (true)  Write was OK
//    0 (false)	Write was ignored or failed

//       ~~~~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusProgressWrite($msg, $filename=PARITY_TUNING_PLUS_PROGRESS_FILE, $snapshot = null) {
    $lock = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);
    if (!$lock) return false;
    try {
        $written = pctProgressWriteLocked($msg, $filename, $snapshot);
        if ($written === true && $filename === PARITY_TUNING_PLUS_PROGRESS_FILE
            && in_array($msg, ['PAUSE','PAUSE (MANUAL)'], true) && !parityTuningPlusPartial()
            && pctMailEnabled('increment', $revision)) {
            try {
                $records = pctProgressRecords(@file($filename));
                if ($records) pctMailIncrement($records, $revision);
            } catch (Throwable $error) {
                parityTuningPlusLogger('SMTP increment report unavailable');
            }
        }
        return $written;
    } finally {
        fclose($lock);
    }
}

function pctLastProgressLine($path) {
    $file = @fopen($path, 'rb');
    if (!$file) return false;
    try {
        if (fseek($file, 0, SEEK_END) !== 0) return false;
        $offset = max(0, ftell($file) - 8192);
        if (fseek($file, $offset) !== 0) return false;
        $tail = rtrim((string)stream_get_contents($file), "\r\n");
        $newline = strrpos($tail, "\n");
        if ($newline === false && $offset !== 0) return false;
        return substr($tail, $newline === false ? 0 : $newline + 1);
    } finally {
        fclose($file);
    }
}

function pctProgressTracksCurrentRun(array $var, $last = null) {
    $last = $last ?? explode('|', (string)pctLastProgressLine(PARITY_TUNING_PLUS_PROGRESS_FILE));
    return count($last) >= 14 && (int)$last[3] > 0 && (int)$last[3] === (int)$var['sbSynced']
        && !in_array($last[0], ['COMPLETED', 'CANCELLED', 'ABORTED', 'RESTART CANCELLED'], true)
        && $last[12] === $var['mdResyncAction'] && (int)$last[10] === (int)$var['mdResyncSize']
        && (int)$last[11] === (int)$var['mdResyncCorr'];
}

// A running sample is evidence for this segment, never a pause or resume.
function pctRecordRunningErrors(array $snapshot) {
    $start = (int)$snapshot['sbSynced'];
    $errors = (int)$snapshot['sbSyncErrs'];
    if ($errors <= 0 || $start <= 0 || ((int)$snapshot['sbSynced2'] > 0 && (int)$snapshot['sbSynced2'] < $start)) return;
    $lock = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);
    try {
        $records = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
        if (!$records || pctPartialProgress($records) || !pctProgressTracksCurrentRun($snapshot, end($records))) return;
        $recovered = pctRecoverErrorCheckpoint($records);
        if (($recovered['start'] ?? null) === $start && $recovered['errors'] >= $errors) return;
        foreach (array_reverse($records) as $row) {
            if ((int)$row[3] !== $start) break;
            if (pctProgressCheckpointErrors($row) >= $errors) return;
        }
        if ($lock && pctProgressWriteLocked('CHECKPOINT', PARITY_TUNING_PLUS_PROGRESS_FILE, $snapshot)) return;
        // A failed flash append must not turn an observed error into a clean shutdown.
        $owner = hash('sha256', implode('|', $records[0]));
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
        if (!$recovered || $errors > $recovered['errors']) {
            pctAtomicStateWrite(PCT_PLUS_MDCMD_LOCK . '.errors', json_encode(compact('owner','start','errors')));
        }
        parityTuningPlusLogger('Could not persist the running error count. Completion shutdown disabled.');
    } finally {
        if ($lock) fclose($lock);
    }
}

function pctRecoverErrorCheckpoint(array $records) {
    $path = PCT_PLUS_MDCMD_LOCK . '.errors';
    if (!is_file($path)) return false;
    $saved = json_decode((string)@file_get_contents($path), true);
    if (($saved['owner'] ?? '') !== hash('sha256', implode('|', $records[0]))
        || !is_int($saved['errors'] ?? null) || $saved['errors'] <= 0) return false;
    foreach ($records as $row) {
        if ((int)$row[3] === ($saved['start'] ?? null) && (int)$row[9] > 0) return $saved;
    }
    return false;
}

// Only active observations count. Replaying a pending journal on a newer OS must not relabel it.
function pctProgressVersions(array $records) {
    $versions = [];
    foreach ($records as $row) {
        if ($row[7] !== 'STARTED' || (int)$row[9] <= 0) continue;
        if (!preg_match('/ \[Unraid ([^\]]+)\]$/D', $row[13], $match) || !pctValidatedVersion($match[1])) return null;
        if (end($versions) !== $match[1]) $versions[] = $match[1];
    }
    return $versions ?: null;
}

function pctRetirePreviousProgress(array $records) {
    $active = pctLastActiveProgress($records);
    $last = end($records);
    $id = hash('sha256', implode('|', $records[0]));
    if ($active && pctRecordedTerminalMatches($last, $active) && !pctPartialProgress($records)) {
        $saved = @rename(PARITY_TUNING_PLUS_PROGRESS_FILE, PARITY_TUNING_PLUS_FILE_PREFIX . 'progress.pending.' . $id);
    } else {
        $saved = pctProgressSaveLocked();
    }
    if ($saved && trim((string)@file_get_contents(PARITY_TUNING_PLUS_SHUTDOWN_FILE)) === $id) {
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
    }
    return $saved;
}

function pctProgressWriteLocked($msg, $filename, $snapshot = null) {
    global $var, $parityTuningPlusStateValid, $parityTuningPlusUnraidVersion;
    if ($snapshot === null) {
        loadVars();
        if (!$parityTuningPlusStateValid) return false;
        $snapshot = $var;
    }
    $progressFields = ['sbSynced','sbSynced2','sbSyncErrs','sbSyncExit','mdState','mdResync','mdResyncPos','mdResyncSize','mdResyncCorr','mdResyncAction'];
    $tail = is_file($filename) ? pctLastProgressLine($filename) : null;
    $newStart = in_array($msg, ['MANUAL', 'SCHEDULED', 'AUTOMATIC', 'PARTIAL'], true);
    $terminal = in_array($msg, ['COMPLETED', 'CANCELLED'], true);
    if ($tail === false && !$newStart) return false;
    $last = explode('|', (string)$tail);
    $retire = $newStart && $tail !== null && $last[0] !== 'type'
        && !pctProgressTracksCurrentRun($snapshot, $last);
    if ($terminal || $retire) {
        $records = pctProgressRecords(@file($filename));
        if ($terminal) {
            $active = $records ? pctLastActiveProgress($records) : null;
            if (!$active || !pctNativeTerminalMatches($snapshot, $active)) return false;
        } elseif ($retire) {
            if ($filename !== PARITY_TUNING_PLUS_PROGRESS_FILE) return false;
            if ($records) {
                if (!pctRetirePreviousProgress($records)) return false;
            } else {
                if (!@rename($filename, PARITY_TUNING_PLUS_FILE_PREFIX . 'progress.damaged')) return false;
                parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
            }
            $last = [];
        }
    }
    if (!is_file($filename)) {
        if ($filename === PARITY_TUNING_PLUS_PROGRESS_FILE && $snapshot['mdState'] === 'STARTED' && (int)$snapshot['mdResyncPos'] > 0) {
            @copy(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, PARITY_TUNING_PLUS_DISKS_FILE);
        }
        $header = 'type|date|time|' . implode('|', $progressFields) . "|Description\n";
        if (@file_put_contents($filename, $header) !== strlen($header)) return false;
    }
    $phase = static function ($value) { return preg_replace('/ \([A-Z]+\)$/', '', $value); };
    if (count($last) >= 14 && $phase($last[0]) === $phase($msg)
        && $last[3] === (string)$snapshot['sbSynced'] && $last[4] === (string)$snapshot['sbSynced2']
        && $last[5] === (string)$snapshot['sbSyncErrs'] && $last[6] === (string)$snapshot['sbSyncExit'] && $last[8] === (string)$snapshot['mdResync']) return 0;
    $observed = time();
    $line = $msg . '|' . pctScheduleNow($observed)->format(PARITY_TUNING_PLUS_DATE_FORMAT) . '|' . $observed . '|';
    foreach ($progressFields as $name) $line .= $snapshot[$name] . '|';
    $line .= actionDescription($snapshot['mdResyncAction'], (int)$snapshot['mdResyncCorr'], $newStart ? $msg : null, true, false);
    // Keep the journal's field layout and trailing delimiter readable by earlier releases.
    $version = pctValidatedVersion($parityTuningPlusUnraidVersion);
    if ($version && $snapshot['mdState'] === 'STARTED' && (int)$snapshot['mdResyncPos'] > 0) {
        $line .= " [Unraid $version]";
    }
    $line .= "|\n";
    $written = @file_put_contents($filename, $line, FILE_APPEND) === strlen($line);
    if ($written && $filename === PARITY_TUNING_PLUS_PROGRESS_FILE && ($newStart || $terminal) && $msg !== 'PARTIAL') {
        $samples = pctProgressRecords(@file($filename));
        if ($samples && !pctPartialProgress($samples)) pctTraceObserve($samples);
    }
    return $written;
}

//  Function that looks to see if a previously running array operation has finished.
//  If it has analyze the progress file to create a history record.
//  Store Plus timing data alongside the native history.

//       ~~~~~~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusProgressAnalyze($pendingOnly = false) {
    $pendingRuns = glob(PARITY_TUNING_PLUS_FILE_PREFIX . 'progress.pending.*') ?: [];
    if ($pendingOnly && !$pendingRuns) return;
    $lock = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);
    if (!$lock) {
        parityTuningPlusLoggerDebug('Completion analysis deferred: unable to acquire completion lock');
        return;
    }
    try {
        loadVars();
        global $parityTuningPlusStateValid;
        if (!$parityTuningPlusStateValid) return;
        $reports = [];
        foreach ($pendingRuns as $pending) {
            parityTuningPlusProgressAnalyzeLocked($pending, $reports);
        }
        $shutdownState = $pendingOnly ? null : parityTuningPlusProgressAnalyzeLocked(PARITY_TUNING_PLUS_PROGRESS_FILE, $reports);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    // Finish the caller's cleanup and release state locks before waiting for SMTP.
    // An armed shutdown must still deliver before requesting power-off.
    foreach ($reports as $report) {
        if ($shutdownState) pctMailDeliver($report);
        else register_shutdown_function('pctMailDeliver', $report);
    }
    if ($shutdownState) parityTuningPlusShutdown(pctT('Array operation completed'), false, $shutdownState);
}

function parityTuningPlusProgressAnalyzeLocked($filename, array &$reports) {
    global $var, $parityTuningPlusSizeInHistory;
    $live = $filename === PARITY_TUNING_PLUS_PROGRESS_FILE;
    if (($live && (is_file(PARITY_TUNING_PLUS_RESTART_FILE) || (int)$var['mdResyncPos'] !== 0)) || !is_file($filename)) return;
    $records = pctProgressRecords(@file($filename));
    if (!$records) {
        parityTuningPlusLoggerTesting('Invalid progress protocol; preserving evidence and native notification fallback');
        return;
    }
    if (pctPartialProgress($records) || ($live && parityTuningPlusPartial() && (pctPartialUncertain() || pctPartialOwner($var)))) {
        if (pctProgressSaveLocked($filename)) updateCronEntries();
        return;
    }
    $last = end($records);
    if (in_array($last[0], ['ABORTED', 'RESTART CANCELLED'], true)) {
        if (pctProgressSaveLocked($filename) && $live) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
        return;
    }
    $active = pctLastActiveProgress($records);
    if (!$active) return;
    $verifiedTerminal = $live && pctNativeTerminalMatches($var, $active);
    if (in_array($last[0], ['COMPLETED', 'CANCELLED'], true)) {
        // Never append over a conflicting saved terminal or let it override
        // the native operation on retry. Pending journals belong to older runs.
        if (!pctRecordedTerminalMatches($last, $active)) return;
        $offline = $var['mdState'] === 'STOPPED' && (int)$var['mdResync'] === 0 && (int)$var['sbSynced2'] === 0;
        if ($live && !$offline && (!$verifiedTerminal || (int)$last[4] !== (int)$var['sbSynced2'])) return;
    } else {
        if (!$verifiedTerminal || !pctProgressWriteLocked((int)$var['sbSyncExit'] === -4 ? 'CANCELLED' : 'COMPLETED', $filename, $var)) return;
        $terminal = pctProgressRecords([pctLastProgressLine($filename) ?: '']);
        if (!$terminal) return;
        $last = $terminal[0];
        $records[] = $last;
    }
    $shutdownOwner = $live ? trim((string)@file_get_contents(PARITY_TUNING_PLUS_SHUTDOWN_FILE)) : '';
    $shutdownState = null;
    $duration = $increments = $size = 0;
    $thisStart = $thisFinish = 0;
    $exitCode = $reachedSector = 0;
    $errorRecovery = pctRecoverErrorCheckpoint($records);
    $corrected = max(pctProgressPeakErrors($records), $errorRecovery['errors'] ?? 0);
    $operationStart = 0;
    $segmentEnds = pctProgressSegmentEnds($records);
    $countedSegments = $resumedSegments = [];

	$triggerType = '';
    $mdResyncAction = '';
	$startAction = '';		// This is to handle case where COMPLETE record has wrong type
    foreach ($records as $row) {
        // Epoch fields identify native segments even across a timezone change or a DST fold.
        list($op,,$timestamp,$sbSynced,$sbSynced2,,$sbSyncExit,,
             ,$mdResyncPos,$mdResyncSize,$mdResyncCorr,$mdResyncAction) = $row;
		if ($mdResyncSize > $size) {
			parityTuningPlusLoggerTesting("Size reset from $size to $mdResyncSize");
			$size = $mdResyncSize;
		}
		if (! isset($correcting)) {
			parityTuningPlusLoggerTesting("correcting set to $mdResyncCorr");
			$correcting = $mdResyncCorr;
		}
		if ($startAction == '') $startAction = $mdResyncAction;
	
        // Legacy journals may have only a trigger row for the first paused segment.
        if (pctPausedTrigger($row)) {
            $triggerType = $op;
            $op = 'PAUSE';
        }
        switch ($op) {
        	case 'SCHEDULED':
        			$triggerType = $op;
        			break;
        	case 'AUTOMATIC':
			        $triggerType = $op;
					break;
        	case 'MANUAL':
        	        $triggerType = $op;
        	        break;
        	case 'UNKNOWN':
            case 'CHECKPOINT':
        			break;
            case 'STARTED': // Older journals can include an explicit start row.
                    if (!$operationStart) $operationStart = (int)($sbSynced ?: $timestamp);
                    $increments = 1;
                    break;

            // Preserve legacy annotations without counting the following transition twice.
			case 'RESUME (COOL)':
					break;
            case 'RESUME':
			case 'RESUME (MANUAL)':
            case 'RESUME (RESTART)':
                    if (isset($resumedSegments[$sbSynced])) break;
                    $resumedSegments[$sbSynced] = true;
                    $increments++;
                    break;

            // Preserve legacy annotations without counting the following transition twice.
			case 'PAUSE (HOT)':
					break;
			case 'COMPLETED':
			case 'CANCELLED':
            case 'PAUSE':
			case 'PAUSE (MANUAL)':
            case 'PAUSE (RESTART)':

            case 'STOPPING':
					if ($reachedSector != $mdResyncPos) {
						parityTuningPlusLoggerTesting("changing reachedSector from $reachedSector to $mdResyncPos");
						$reachedSector = $mdResyncPos;
            		}
                    if ($increments == 0) $increments = 1;			// can only happen if we did not see start so assume first increment
                    $thisStart = (int)$sbSynced;
                    if (!$operationStart) $operationStart = $thisStart;
                    $thisFinish = (int)($sbSynced2 ?: ($segmentEnds[(int)$sbSynced] ?? $timestamp));
                    $activeEnd = $segmentEnds[(int)$sbSynced] ?? ($sbSynced2 ?: $timestamp);
                    $segmentDuration = max(0, $activeEnd - $sbSynced);
                    $thisDuration = max(0, $segmentDuration - ($countedSegments[$sbSynced] ?? 0));
                    $countedSegments[$sbSynced] = max($segmentDuration, $countedSegments[$sbSynced] ?? 0);
                    parityTuningPlusLoggerTesting("increment duration = $thisDuration seconds");
                    $duration += $thisDuration;
                    $exitCode = $sbSyncExit;
                    break;

            case 'RESTART CANCELLED':
            case 'ABORTED':
                    // Internal bookkeeping is not a native terminal exit code.
                    if (pctProgressSaveLocked($filename) && $live) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
                    return;
            default :
                    parityTuningPlusLoggerDebug ("unexpected progress record type: $op");
                    break;
        } // end switch
    }  // end foreach
    // A resume may be observed seconds after the kernel actually resumed.
    $elapsed = $thisFinish - $operationStart;
    if ($verifiedTerminal) {
        $exitCode = (int)$var['sbSyncExit'];
    }
    // A row inside the operation window may be an unrelated failure.
    // Only the matching terminal record may be folded into this summary.
    if (is_file(UNRAID_PARITY_HISTORY_FILE)) {
        $lines = file(UNRAID_PARITY_HISTORY_FILE, FILE_SKIP_EMPTY_LINES);
        if ($lines === false) goto exit_analyze;
    } else {
        $lines = [];
    }
    $observedPauses = [];
    $nativeSuccessStatus = null;
    foreach ($lines as $line) {
        $fields = array_map('trim', explode('|', trim($line)));
        if (!pctHistoryMatchesNative($fields, $thisFinish, $startAction, $size)) continue;
        $corrected = max($corrected, (int)$fields[4]);
        if ($fields[3] === '0' && ($fields[5] ?? '') === $startAction) $nativeSuccessStatus = 0;
        $exitCode = pctHistoryStatus($exitCode, $fields[3], true);
        if ((int)$fields[3] === -4) $observedPauses[hash('sha256', trim($line))] = true;
    }
    if ($verifiedTerminal) {
        $corrected = max($corrected, (int)($var['sbSyncErrs'] ?? 0));
    }
    switch ($exitCode) {
    	case 0:  $exitStatus = pctT("finished");
    			 break;
        case -4: $exitStatus = pctT("canceled");
                 break;
        case -5: $exitStatus = pctT("aborted");
        		 break;
        default: $exitStatus = pctT("exit code") . ": " . $exitCode;
        		 break;
    }
		
	if ($increments == 0) {
    	parityTuningPlusLoggerTesting('no increments found so no need to patch history file');
    } else {
        parityTuningPlusLoggerTesting("ProgressFile start:" . pctScheduleNow($thisStart)->format(PARITY_TUNING_PLUS_DATE_FORMAT)
            . ", finish:" . pctScheduleNow($thisFinish)->format(PARITY_TUNING_PLUS_DATE_FORMAT) . ", $exitStatus");
		$unit='';
        // The driver can clear both fields on completion. A cancellation does not establish full coverage.
        if ((int)$exitCode === 0 && (int)$reachedSector === 0) $reachedSector = (int)$active[10];
		global $display, $dynamixCfg;
		$display = $dynamixCfg['display'];
        if ($duration <= 0 || $thisFinish <= 0 || $elapsed < 0) {
            parityTuningPlusLoggerDebug('Incomplete completion timing; native notification remains available');
            goto exit_analyze;
        }
		$speed = my_scale(($reachedSector * (1024 / $duration)), $unit,1);
		$speed .= " $unit/s";
		parityTuningPlusLoggerTesting("totalSectors: $mdResyncSize, duration: $duration, speed: $speed");
        $gendate = pctScheduleNow($thisFinish)->format(PARITY_TUNING_PLUS_DATE_FORMAT);
        if ($gendate[9] == '0') $gendate[9] = ' ';
		// generate replacement parity history record
		$generatedRecord = $gendate.'|'.$duration.'|'.$speed.'|'.$exitCode.'|'.$corrected.'|'.$startAction;
		// Extra field included as standard on Unraid 6.11 or later
		if ($parityTuningPlusSizeInHistory) {
			parityTuningPlusLoggerTesting('add size to history record: '. $size); 
			$generatedRecord .= '|'.$size;
		}
		$storedAction = actionDescription($startAction, $correcting, $triggerType, true, false);
		$pluginExtra='|'.$elapsed.'|'.$increments.'|'.$storedAction;
		parityTuningPlusLoggerTesting('add plugin specific fields history record: '.$pluginExtra); 
		$generatedRecord .= $pluginExtra."\n";
		parityTuningPlusLoggerTesting('log record generated from progress: '. $generatedRecord);    
        $context = [];
        try {
            $context = pctReportContext($records,$thisFinish,false,(int)$exitCode,(int)$reachedSector);
            if ($errorRecovery) {
                foreach ($context['segments'] as $i => $segment) {
                    if ($segment['start'] === $errorRecovery['start']) {
                        $context['segments'][$i]['errors'] = max($segment['errors'], $errorRecovery['errors']);
                    }
                }
            }
        } catch (Throwable $error) {
            parityTuningPlusLoggerDebug('Report measurements unavailable');
        }
        $snapshot = $context;
        $snapshot['segments'] = array_slice($context['segments'] ?? [],-128);
        $snapshot['size'] = (int)$size;
        $snapshot['position'] = (int)$exitCode === 0 ? (int)$reachedSector : null;
        if (!pctStoreHistoryAnnotation($thisFinish.'|'.$startAction,
            ['finish'=>(int)$thisFinish, 'action'=>$startAction, 'row'=>rtrim($generatedRecord, "\n"),
             'sizeKiB'=>(int)$size,
             'report'=>$snapshot,'layout'=>$context['layout']['key'] ?? '', 'unraidVersions'=>pctProgressVersions($records),
             'waits'=>pctAccumulateWaits(pctReadWaitState($records), (int)$thisFinish),
             'source'=>array_keys($observedPauses)])) {
            parityTuningPlusLoggerDebug('Completion history write failed; native notification remains available');
            goto exit_analyze;
        }
        if (!pctProgressSaveLocked($filename)) goto exit_analyze;
        if ($live) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
        if ($verifiedTerminal && !$errorRecovery && (int)$exitCode === 0 && $corrected === 0 && (int)$sbSynced > 0
            && $shutdownOwner === hash('sha256', implode('|', $records[0]))
            && !file_exists(PARITY_TUNING_PLUS_STOPPING_FILE)) {
            $shutdownState = [
                'snapshot' => array_intersect_key($var, array_flip(['sbSynced', 'sbSynced2', 'sbSyncExit',
                    'sbSyncErrs', 'mdResync', 'mdResyncPos', 'mdResyncAction', 'mdResyncSize', 'mdResyncCorr'])),
                'finish' => (int)$thisFinish, 'action' => $startAction, 'size' => $size,
            ];
        }
		// send Notification about operation
		$actionType = actionDescription($startAction, $correcting, $triggerType, true);
		$msg  = sprintf(pctT('%s %s (%d %s)'),
						$actionType, $exitStatus, $corrected, pctT('errors'));
		$desc = sprintf(pctT('%s %s, %s %s, %s %d, %s %s'),
						pctT('Elapsed Time'),this_duration($elapsed),
						pctT('Runtime'), this_duration($duration),
						pctT('Increments'), $increments,
						pctT('Average Speed'),$speed);
		parityTuningPlusLogger($msg);
		parityTuningPlusLogger($desc);
        if (sendNotification($msg, $desc, (($exitCode == 0 && $corrected == 0) ? 'normal' : 'alert'), '/Settings/Scheduler', true) && $verifiedTerminal) {
            pctCompletionReceipt(PARITY_TUNING_PLUS_BOOT_DIR, $var, $active, $exitCode, $corrected, $nativeSuccessStatus);
        }
        // Snapshot only persisted results. SMTP runs after releasing the completion lock.
        if (pctMailEnabled('completion', $revision)) {
            try {
                $reports[] = pctReportData('completion', $startAction, (int)$correcting, $triggerType,
                    (int)$exitCode, (int)$corrected, (int)$size, (int)$exitCode === 0 ? (int)$reachedSector : null,
                    (int)$operationStart, (int)$thisFinish, (int)$duration,
                    (int)$increments, pctProgressVersions($records), $context) + ['revision'=>$revision];
            } catch (Throwable $error) {
                parityTuningPlusLogger('SMTP completion report unavailable');
            }
        }
	}
    if ($increments === 0 && pctProgressSaveLocked($filename) && $live) {
        parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
    }
	updateCronEntries();
exit_analyze:
	spacerDebugLine(false, 'PROGRESS_ANALYZE');
    return $shutdownState;
}

// This function renames the current progress file in preperation to analyzing it.
// It can also be useful for support purposes to have a recovrd of the actions 
// detected during the previous array operation.

//       ~~~~~~~~~~~~~~~~~~~~~~~~	
function parityTuningPlusProgressSave($partialOnly = false, $currentStart = null) {
    $lock = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);
    if (!$lock) return false;
    try {
        if ($partialOnly) {
            $records = pctProgressRecords(@file(PARITY_TUNING_PLUS_PROGRESS_FILE));
            if (!$records || !pctPartialProgress($records)) return true;
            if ($currentStart !== null) {
                $last = pctLastActiveProgress($records);
                if ($last && (int)$last[3] === $currentStart) return true;
            }
        }
        return pctProgressSaveLocked();
    } finally {
        fclose($lock);
    }
}

function pctProgressSaveLocked($filename = PARITY_TUNING_PLUS_PROGRESS_FILE) {
//       ~~~~~~~~~~~~~~~~~~~~~~~~
	if (@rename($filename, PARITY_TUNING_PLUS_PROGRESS_SAVE)) {
		parityTuningPlusLoggerDebug('Old progress file available as ' . PARITY_TUNING_PLUS_PROGRESS_SAVE);
		return 1;
	} else {
		// I think This should only happen if there is a race condition occuring?
		parityTuningPlusLoggerDebug('rename of progress file failed');
		return 0;
	}
}

// Hide the matched restart cancellation in the Plus view while preserving native history.

//       ~~~~~~~~~~~~~~~~~~~~~~~~
function removeHistoryCancelEntry($expectedStart = 0, $expectedFinish = null, $expectedAction = null) {
    $lines = @file(UNRAID_PARITY_HISTORY_FILE, FILE_SKIP_EMPTY_LINES);
    if (!$lines || $expectedStart <= 0) return false;
    $row = trim(end($lines));
    $fields = explode('|', $row);
    if (count($fields) < 5 || $fields[3] !== '-4' || !ctype_digit($fields[1])) return false;
    $finish = pctHistoryTimestamp($fields[0]);
    if ($finish === false) return false;
    if ($expectedFinish !== null) {
        if ($finish !== (int)$expectedFinish) return false;
    } elseif ($finish - (int)$fields[1] !== (int)$expectedStart) return false;
    if ($expectedAction !== null && !empty($fields[5]) && trim($fields[5]) !== trim($expectedAction)) return false;
    return pctStoreHistoryAnnotation('hide:' . hash('sha256', $row), ['hide'=>true]);
}

function opWithErrorCount ($op) {
	global $parityTuningPlusErrors;
	return ($op . ($parityTuningPlusErrors > 0 ? " ($parityTuningPlusErrors " . pctT('errors') . ')' : ''));
}

// send a notification without checking if enabled in plugin settings
// (assuming even enabled at the system level)

//       ~~~~~~~~~~~~~~~~
function sendNotification($msg, $desc = '', $type='normal', $link='/Settings/Scheduler', $confirmBrowser = false) {
//       ~~~~~~~~~~~~~~~~
	global $dynamixCfg, $docroot;
	global $parityTuningPlusServer;
    parityTuningPlusLogger (pctT('Send notification') . ': ' . "$msg: $desc (type=$type link=$link)");
    if (($dynamixCfg['notify']['system'] ?? '') == "" ) {
    	parityTuningPlusLogger (pctT('... but suppressed as system notifications do not appear to be enabled'));
        return false;
    } else {
        $event = parityTuningPlusPartial() ? 'Parity Check Tuning Plus Assistant' : 'Parity Check Tuning Plus';
        $subject = '[' . $parityTuningPlusServer . "] $msg";
        $notify = $dynamixCfg['notify'];
        $started = time();
        $initialPath = $confirmBrowser ? pctBrowserNoticePath($notify, $event, $started) : null;
        $existing = $initialPath !== null && is_file($initialPath) ? $initialPath : null;
        $cmd = escapeshellarg($docroot . '/webGui/scripts/notify')
            . ' -e ' . escapeshellarg($event)
            . ' -i ' . escapeshellarg($type)
            . ($link == '' ? '' : ' -l ' . escapeshellarg($link))
            . ' -s ' . escapeshellarg($subject)
            . ($desc == '' ? '' : ' -d ' . escapeshellarg($desc));
    	parityTuningPlusLoggerTesting (pctT('... using ') . $cmd);
        exec($cmd, $output, $status);
        return $status === 0 && (!$confirmBrowser || pctBrowserNoticeRecorded($notify,
            ['event' => $event, 'subject' => $subject, 'description' => $desc, 'importance' => $type], $started, $existing));
    }
}

// send a notification without checking if enabled.  Always add point reached.

//       ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
function sendNotificationWithCompletion($op, $desc = '', $type = 'normal') {
//       ~~~~~~~~~~~~~~~~~~~~~~~~~~~~~~
	global $parityTuningPlusDescription;
    sendNotification ($op, $desc . (strlen($desc) > 0 ? '<br>' : '') . $parityTuningPlusDescription . parityTuningPlusCompleted(), $type);
}

// Send a notification if increment notifications enabled

//       ~~~~~~~~~~~~~~~~~~~~~
function sendArrayNotification ($op, $type='normal') {
//       ~~~~~~~~~~~~~~~~~~~~~
	global $parityTuningPlusCfg, $parityTuningPlusDescription;
    parityTuningPlusLoggerTesting("ArrayNotification($op)");
    if ($parityTuningPlusCfg['parityTuningPlusNotify'] == 0) {
        parityTuningPlusLoggerTesting (pctT('... but suppressed as notifications do not appear to be enabled for pause/resume'));
        parityTuningPlusLogger($op . ": " . $parityTuningPlusDescription
    							 	  . parityTuningPlusCompleted());		// Simply log message if not notifying
        return;
    }
    sendNotificationWithCompletion($op,'',$type);
}

// Send a notification if temperature related notifications enabled

//       ~~~~~~~~~~~~~~~~~~~~
function sendTempNotification ($op, $desc, $type='normal') {
//       ~~~~~~~~~~~~~~~~~~~~
	global $parityTuningPlusCfg;
    parityTuningPlusLoggerTesting("Heat notification message: $op: $desc");
    if ($parityTuningPlusCfg['parityTuningPlusHeatNotify'] == '0') {
        parityTuningPlusLogger($op);			// Simply log message if not notifying
        parityTuningPlusLogger($desc);
        return;
    }
    sendNotificationWithCompletion($op, $desc, $type);
}

// Remove the files (if present) that are used to indicate trigger type for array operation

//       ~~~~~~~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusInactiveCleanup() {
    global $var;
    $start = $var['sbSynced'];
    // Serialize with the final check-start ownership write. A stale idle
    // observation must never clear a newer operation's markers.
    $changed = pctWithStateLock(PCT_PLUS_MDCMD_LOCK, static function () use ($start) {
        global $var, $parityTuningPlusStateValid;
        loadVars();
        if (!$parityTuningPlusStateValid || $var['sbSynced'] !== $start
            || !in_array($var['mdState'], ['STARTED','STOPPED'], true)
            || (int)$var['mdResyncPos'] !== 0 || (int)$var['mdResync'] !== 0
            || is_file(PARITY_TUNING_PLUS_RESTART_FILE)) return false;
        $removed = pctDiscardStoppedPartial();
        foreach ([PARITY_TUNING_PLUS_SCHEDULED_FILE, PARITY_TUNING_PLUS_MANUAL_FILE,
                  PARITY_TUNING_PLUS_AUTOMATIC_FILE, PARITY_TUNING_PLUS_HOT_FILE,
                  PARITY_TUNING_PLUS_MANUAL_PAUSE,
                  PARITY_TUNING_PLUS_WINDOW_PAUSE] as $file) {
            $removed |= parityTuningPlusDeleteFile($file);
        }
        if (!is_file(PARITY_TUNING_PLUS_PROGRESS_FILE)) {
            $removed |= parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SHUTDOWN_FILE);
        }
        return $removed;
    });
    if ($changed) updateCronEntries();
    return $changed;
}

//       ~~~~~~~~~~~~~~~~~~~~~
function parityTuningPlusCompleted() {
//       ~~~~~~~~~~~~~~~~~~~~~
	global $parityTuningPlusSize, $parityTuningPlusPos;

    $ret = ' ('
    	   . (($parityTuningPlusSize > 0)
    				? sprintf ("%.1f", ($parityTuningPlusPos/$parityTuningPlusSize*100)) : '0' )
    	   . '% ' .  pctT('completed') . ')';
	parityTuningPlusLoggerTesting("pos= parityTuningPlusPos, size=$parityTuningPlusSize, $ret");
	return $ret;
}

// Confirm that a pause or resume is valid according to user settings
// and the type of array operation currently in progress

//       ~~~~~~~~~~~~~~~~
function configuredAction() {
    global $parityTuningPlusAction;
    return (bool)isRunInIncrements($parityTuningPlusAction);
}
																																		
// Check if an array operation is currently in progress
// Returns true even if it is currently paused

//       ~~~~~~~~~~~~~~~~~~~~~~
function isArrayOperationActive() {
//       ~~~~~~~~~~~~~~~~~~~~~~
	global $parityTuningPlusActive;
	global $parityTuningPlusPos;

	parityTuningPlusLoggerTesting("isArrayOperationActive - parityTuningPlusActive:$parityTuningPlusActive, parityTuningPlusPos:$parityTuningPlusPos");
	if (file_exists(PARITY_TUNING_PLUS_RESTART_FILE)) {
		parityTuningPlusLoggerTesting('  restart pending so treat as array operation active');
	} else if (!$parityTuningPlusActive) {
		parityTuningPlusLoggerTesting(pctT('No action outstanding'));
		parityTuningPlusLoggerTesting('isArrayOperationActive()=false');
		return false;
	} 
	parityTuningPlusLoggerTesting('isArrayOperationActive()=true');
	return true;
}

// Determine if the current time is within a period specified for increments to be active
// Daily/weekly windows use their actual clock interval; custom windows follow cron markers.

//       ~~~~~~~~~~~~~~
function isActivePeriod($action = null) {
    global $parityTuningPlusCfg, $parityTuningPlusAction, $parityTuningPlusActive;
    $action = $action ?? $parityTuningPlusAction;
    if (!isRunInIncrements($action)) return 1;
    if (!$parityTuningPlusActive) return 0;
    $now = pctScheduleNow();
    return (int)pctScheduleWindowOpen($parityTuningPlusCfg, is_file(PARITY_TUNING_PLUS_INCREMENT_FILE),
        (int)$now->format('w'), (int)$now->format('G'), (int)$now->format('i'));
}

// Determine if the given operation type is set to be run in run in increments.

//       ~~~~~~~~~~~~~~~~~
function isRunInIncrements($action) {
    global $parityTuningPlusCfg, $parityTuningPlusCumulative;
    if ($parityTuningPlusCumulative) return 0;
    return (int)pctOperationUsesSchedule($parityTuningPlusCfg, $action, operationTriggerType(), false);
}

// Check if the operation type is being run in increments and if so if we are in that period.

//		 ~~~~~~~~~~~~~~~~~
function isIncrementActive($action) {
//		 ~~~~~~~~~~~~~~~~~
	parityTuningPlusLoggerTesting("isIncrementActive($action)");
	return isActivePeriod($action);
}


//       ~~~~~~~~~~~~~~~~~
function pctClearWindowObservation() {
    parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_INCREMENT_FILE);
    parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_FILE_PREFIX . 'window-edge');
}

function pctWindowObservation() {
    $path = PARITY_TUNING_PLUS_FILE_PREFIX . 'window-edge';
    $record = json_decode((string)@file_get_contents($path), true);
    return is_int($record['at'] ?? null) && $record['at'] > 0 && $record['at'] <= time()
        && in_array($record['edge'] ?? null, ['pause', 'resume'], true) ? $record : [];
}

function pctWindowRevision(array $config) {
    $edges = pctScheduleEdges($config, false);
    $types = pctScheduleTypes($config);
    if (!$edges || !$types) return false;
    return hash('sha256', json_encode([$config['parityTuningPlusFrequency'], $types, $edges]));
}

function pctRecordWindowEdge($edge, $at, $revision, $recovered = false) {
    return pctWithStateLock(PARITY_TUNING_PLUS_CRON_FILE . '.lock', static function () use ($at, $edge, $revision, $recovered) {
        global $parityTuningPlusCfg, $parityTuningPlusCumulative, $argv;
        if (!pctReloadCronSettingsLocked() || $parityTuningPlusCumulative || !$revision
            || $revision !== pctWindowRevision($parityTuningPlusCfg)) return false;
        // An unversioned job must not act once its legacy cron file was replaced.
        if (!$recovered && !isset($argv[2])
            && preg_match('/"(?:pause|resume)" [a-f0-9]{64} /', (string)@file_get_contents(PARITY_TUNING_PLUS_CRON_FILE))) return false;
        if ($edge === 'resume') {
            $edges = pctScheduleEdges($parityTuningPlusCfg, false);
            $now = pctScheduleNow($at);
            if (pctCronOccurrences($edges['pause'], $now, 1, true) === [$at]
                && pctCronOccurrences($edges['resume'], $now, 1, true) === [$at]) return false;
        }
        $path = PARITY_TUNING_PLUS_FILE_PREFIX . 'window-edge';
        $prior = pctWindowObservation();
        if ($prior === ['at' => $at, 'edge' => $edge]
            && is_file(PARITY_TUNING_PLUS_INCREMENT_FILE) === ($edge === 'resume')) return false;
        if (($prior['at'] ?? 0) > $at || ($recovered && ($prior['at'] ?? 0) === $at
            && ($prior['edge'] ?? '') === 'pause' && $edge === 'resume')) return false;
        if ($edge === 'resume') {
            createMarkerFile(PARITY_TUNING_PLUS_INCREMENT_FILE);
            if (!is_file(PARITY_TUNING_PLUS_INCREMENT_FILE)) return false;
        } elseif (is_file(PARITY_TUNING_PLUS_INCREMENT_FILE) && !parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_INCREMENT_FILE)) {
            return false;
        }
        return pctAtomicStateWrite($path, json_encode(['at' => $at, 'edge' => $edge]));
    });
}

function pctRecoverCustomWindow() {
    global $parityTuningPlusCfg, $parityTuningPlusCumulative;
    if ($parityTuningPlusCumulative || ($parityTuningPlusCfg['parityTuningPlusFrequency'] ?? '') !== '1'
        || !pctScheduleTypes($parityTuningPlusCfg) || is_file(PARITY_TUNING_PLUS_SETTINGS_PENDING)) return;
    $latest = pctLatestScheduleEdge($parityTuningPlusCfg, pctScheduleNow());
    $record = pctWindowObservation();
    $observedAt = $record['at'] ?? (@filemtime(PARITY_TUNING_PLUS_INCREMENT_FILE) ?: @filemtime(PARITY_TUNING_PLUS_CFG_FILE));
    if ($latest && $latest['at'] > $observedAt) {
        pctRecordWindowEdge($latest['edge'], $latest['at'], pctWindowRevision($parityTuningPlusCfg), true);
    }
}

function pctReconcileMonitorPause($backgroundBlocked) {
    global $var, $parityTuningPlusCfg, $parityTuningPlusPaused, $parityTuningPlusDescription;
    $thermal = $parityTuningPlusCfg['parityTuningPlusHeat'] ? pctReadArrayTemperatures($parityTuningPlusCfg) : null;
    if (!$parityTuningPlusPaused) {
        if (!empty($thermal['hot'])) {
            $drives = listDrives($thermal['hot']);
            $message = pctT('Following drives overheated') . ': ' . $drives;
            if (parityTuningPlusPause($message, false) && pctRecordHeatPause($drives)) {
                parityTuningPlusLogger(sprintf('%s %s %s: %s', pctT('Paused'), $parityTuningPlusDescription, parityTuningPlusCompleted(), $message));
                sendTempNotification(opWithErrorCount(pctT('Pause')), $message);
            }
        } elseif (configuredAction() && !isActivePeriod()) {
            $clock = pctLatestScheduleEdge($parityTuningPlusCfg, pctScheduleNow());
            $observed = pctWindowObservation();
            $lastEdge = ($observed['at'] ?? 0) > ($clock['at'] ?? 0) ? $observed : $clock;
            // Native scheduled starts can begin their first increment before the first Plus closing edge.
            if (($lastEdge['edge'] ?? '') === 'pause' && $lastEdge['at'] >= (int)$var['sbSynced']) {
                parityTuningPlusPause($parityTuningPlusDescription, $parityTuningPlusCfg['parityTuningPlusNotify'], PARITY_TUNING_PLUS_WINDOW_PAUSE);
            }
        }
        return;
    }
    $owner = pctRestartPauseOwner();
    // Remember a hot sample even while another blocker prevents a resume.
    if (in_array($owner, ['window', 'backup', 'mover'], true) && !empty($thermal['hot'])
        && pctRecordHeatPause(listDrives($thermal['hot']))) $owner = 'heat';
    if ($thermal && $owner === 'heat') {
        $wait = pctHeatReminderDue($thermal, $parityTuningPlusCfg['parityTuningPlusHeatTooLong']);
        if ($wait !== false) {
            sendTempNotification(opWithErrorCount(pctT('Waiting')), sprintf(pctT('Drives been above resume temperature threshold for %s minutes'), $wait));
        }
    }
    if ($backgroundBlocked || !in_array($owner, ['window', 'heat'], true)
        || ($thermal && pctThermalResumeBlocked($thermal, $owner === 'heat', false))) return;
    $notify = $owner === 'window' && $parityTuningPlusCfg['parityTuningPlusNotify'];
    if (parityTuningPlusResume($notify, false, pctPauseIdentity($var), $owner) && $owner === 'heat' && $thermal) {
        parityTuningPlusLogger(sprintf('%s %s %s %s', pctT('Resumed'), $parityTuningPlusDescription, parityTuningPlusCompleted(), pctT('Drives cooled down')));
        sendTempNotification(opWithErrorCount(pctT('Resume')), pctT('Drives cooled down'));
    }
}

function updateCronEntries($force = false) {
    return pctWithStateLock(PARITY_TUNING_PLUS_CRON_FILE . '.lock', static function () use ($force) {
        global $parityTuningPlusCfg;
        if (!pctRecoverSchedule() || pctSavedConfig() === false) return false;
        $parityTuningPlusCfg = pctLoadConfig();
        return pctUpdateCronEntriesLocked(null, $force);
    });
}

// update.php reloads the page even when the child command fails. Keep only
// the last activation failure in RAM, ordered by the same lock as the save.
function pctApplySettings(?string $payload) {
    $entered = false;
    $ok = pctWithStateLock(PARITY_TUNING_PLUS_CRON_FILE . '.lock', static function () use ($payload, &$entered) {
        $entered = true;
        try {
            $request = $payload === null ? null : json_decode($payload, true);
            $saved = ($payload === null || is_array($request)) && pctApplySettingsLocked($request);
        } catch (Throwable $error) {
            parityTuningPlusLogger('Settings activation failed: ' . get_class($error));
            $saved = false;
        }
        if ($saved) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SETTINGS_FAILED);
        else pctAtomicStateWrite(PARITY_TUNING_PLUS_SETTINGS_FAILED, "1\n");
        return $saved;
    });
    if (!$entered) pctAtomicStateWrite(PARITY_TUNING_PLUS_SETTINGS_FAILED, "1\n");
    return $ok;
}

function pctApplySettingsLocked(?array $request) {
    global $parityTuningPlusCfg;
    if (!pctRecoverSchedule()) return false;
    $defaultsText = @file_get_contents(PARITY_TUNING_PLUS_DEFAULTS_FILE);
    if ($defaultsText === false) return false;
    $defaults = parse_ini_string($defaultsText);
    if (!is_array($defaults)) return false;

    $text = $defaultsText;
    $candidate = $defaults;
    if ($request !== null) {
        $text = is_file(PARITY_TUNING_PLUS_CFG_FILE) ? @file_get_contents(PARITY_TUNING_PLUS_CFG_FILE) : '';
        if ($text === false || !$request) return false;
        $saved = pctParseSettings($text);
        if (!is_array($saved)) return false;
        $candidate = array_replace($defaults, $saved);
        $settings = pctSettingsInput($request, $defaults, $candidate);
        if ($settings === false) return false;
        $text = pctConfigWithSettings($text, $settings);
        $candidate = array_replace($candidate, $settings);
    }

    $previous = $parityTuningPlusCfg;
    $parityTuningPlusCfg = pctNormalizeConfig($candidate);
    if (pctUpdateCronEntriesLocked($text)) return true;
    $parityTuningPlusCfg = $previous;
    return false;
}

function pctConfigWithSettings($text, array $settings) {
    foreach ($settings as $key => $value) {
        $text = preg_replace('/^[ \t]*' . preg_quote($key, '/') . '[ \t]*=.*(?:\r?\n|$)/m', '', $text);
        $text = rtrim($text, "\r\n") . "\n" . $key . '="' . $value . '"';
    }
    return ltrim($text, "\r\n") . "\n";
}

function pctAssistantPreferences(array $request) {
    if (!in_array($request['parityProblemPlusType'] ?? null, ['sector', 'percent'], true)) return [];
    // Corrections belong to the accepted operation only, never the next form or CLI invocation.
    $settings = ['parityProblemPlusType' => $request['parityProblemPlusType'], 'parityProblemPlusCorrect' => '0'];
    foreach (['Start', 'End'] as $edge) {
        foreach (['Sector' => PCT_PARTIAL_SECTOR_FORMAT, 'Percent' => PCT_PARTIAL_PERCENT_FORMAT] as $unit => $format) {
            $key = 'parityProblemPlus' . $edge . $unit;
            $value = $request[$key] ?? null;
            if (is_scalar($value) && strlen((string)$value) <= 40 && preg_match('~^' . $format . '$~D', (string)$value)) {
                $settings[$key] = rtrim((string)$value, '.');
            }
        }
    }
    return $settings;
}

function pctSaveAssistantSettings(array $request, array $range) {
    $settings = pctAssistantPreferences($request);
    try {
        $saved = pctPartialCheckRange($settings, $range['size'] * 2, $requestedStart);
    } catch (InvalidArgumentException $error) {
        return false;
    }
    if ($saved['startSector'] !== $range['startSector'] || $saved['endSector'] !== $range['endSector']
        || $requestedStart !== ($range['requestedStart'] ?? null)) return false;
    return pctWithStateLock(PARITY_TUNING_PLUS_CRON_FILE . '.lock', static function () use ($settings) {
        if (!pctRecoverSchedule()) return false;
        $text = is_file(PARITY_TUNING_PLUS_CFG_FILE) ? @file_get_contents(PARITY_TUNING_PLUS_CFG_FILE) : '';
        return $text !== false && pctAtomicStateWrite(PARITY_TUNING_PLUS_CFG_FILE, pctConfigWithSettings($text, $settings));
    });
}

function pctCronText(array $config, $active, $cumulative, $partial, $validateOverlap) {
    $lines = ['# Generated schedules for ' . PARITY_TUNING_PLUS_PLUGIN . "\n"];
    if (pctScheduleTypes($config, $cumulative)) {
        $edges = pctScheduleEdges($config, $validateOverlap);
        if ($edges === false) return false;
        $revision = pctWindowRevision($config);
        foreach ($edges as $edge => $expression) {
            foreach (pctCronJobExpressions($expression) as $job) {
                $lines[] = "$job " . PARITY_TUNING_PLUS_PHP_FILE . ' "' . $edge . '" ' . $revision . " &> /dev/null\n";
            }
        }
    }
    $interval = $partial ? 'Partial' : ($active ? 'Busy' : (($config['parityTuningPlusHeat'] || $config['parityTuningPlusHeatShutdown']) ? 'Heat' : 'Default'));
    $frequency = $config['parityTuningPlusMonitor'.$interval] ?? '';
    if (!ctype_digit((string)$frequency) || (int)$frequency < 1 || (int)$frequency > 59) return false;
    $lines[] = "*/$frequency * * * * " . PARITY_TUNING_PLUS_PHP_FILE . ' "monitor" &>/dev/null' . "\n\n";
    return implode('', $lines);
}

function pctUpdateCronEntriesLocked($settingsText = null, $force = false) {
    global $parityTuningPlusCfg, $parityTuningPlusActive, $parityTuningPlusCumulative;
    $next = pctCronText($parityTuningPlusCfg, $parityTuningPlusActive, $parityTuningPlusCumulative,
        parityTuningPlusPartial(), $settingsText !== null);
    if ($next === false) {
        parityTuningPlusLoggerTesting('Invalid schedule or monitor interval; preserving existing cron jobs');
        return false;
    }
    $hadPrevious = is_file(PARITY_TUNING_PLUS_CRON_FILE);
    $previous = $hadPrevious ? @file_get_contents(PARITY_TUNING_PLUS_CRON_FILE) : '';
    if ($previous === false) return false;
    if (!$force && $settingsText === null && $hadPrevious && $previous === $next) return true;
    preg_match_all('/^[^\\r\\n]* "(?:resume|pause)"[^\\r\\n]*$/m', $previous, $oldWindow);
    preg_match_all('/^[^\\r\\n]* "(?:resume|pause)"[^\\r\\n]*$/m', $next, $newWindow);
    // Adding revision arguments on upgrade must not close an unchanged Custom window.
    $windowChanged = preg_replace('/ [a-f0-9]{64} &>/', ' &>', $oldWindow[0])
        !== preg_replace('/ [a-f0-9]{64} &>/', ' &>', $newWindow[0]);
    if ($settingsText !== null) {
        $pending = ['previous' => $hadPrevious ? $previous : null,
                    'settings' => hash('sha256', $settingsText), 'cron' => hash('sha256', $next), 'windowChanged' => $windowChanged];
        if (!pctAtomicStateWrite(PARITY_TUNING_PLUS_SETTINGS_PENDING, json_encode($pending))) return false;
    }
    if (!pctAtomicStateWrite(PARITY_TUNING_PLUS_CRON_FILE, $next)) {
        if ($settingsText !== null) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SETTINGS_PENDING);
        return false;
    }

    exec('/usr/local/sbin/update_cron', $output, $status);
    if ($status !== 0 || ($settingsText !== null && !pctAtomicStateWrite(PARITY_TUNING_PLUS_CFG_FILE, $settingsText))) {
        $restored = pctRestoreCron($hadPrevious ? $previous : null, $rollbackStatus);
        if ($settingsText !== null && $restored) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SETTINGS_PENDING);
        $failure = $status !== 0 ? "Native cron update failed ($status)" : 'Unable to persist settings';
        parityTuningPlusLogger("$failure, previous schedule restored: " . (int)$restored
            . ', activation status: ' . ($rollbackStatus ?? '-'));
        return false;
    }
    if ($windowChanged && ($hadPrevious || $settingsText !== null)) pctClearWindowObservation();
    if ($settingsText !== null) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SETTINGS_PENDING);
    parityTuningPlusLoggerDebug(sprintf(pctT('Updated cron settings are in %s'), PARITY_TUNING_PLUS_CRON_FILE));
    return true;
}

function pctRestoreCron($previous, &$status) {
    $restored = $previous === null
        ? (!is_file(PARITY_TUNING_PLUS_CRON_FILE) || @unlink(PARITY_TUNING_PLUS_CRON_FILE))
        : pctAtomicStateWrite(PARITY_TUNING_PLUS_CRON_FILE, $previous);
    if (!$restored) return false;
    exec('/usr/local/sbin/update_cron', $output, $status);
    return $status === 0;
}

// Called under the cron lock. Saved settings are the commit point for Apply and Defaults.
function pctValidSavedCron($text) {
    if (!is_string($text)) return false;
    $header = '# Generated schedules for ' . PARITY_TUNING_PLUS_PLUGIN;
    $lines = explode("\n", trim($text));
    if (array_shift($lines) !== $header) return false;
    $seen = [];
    $path = preg_quote(PARITY_TUNING_PLUS_PHP_FILE, '~');
    foreach ($lines as $line) {
        if (!preg_match('~^(.+) ' . $path . ' "(pause|resume|monitor)"(?: ([a-f0-9]{64}))? &> ?/dev/null$~D', $line, $parts)
            || ($parts[2] === 'monitor' && isset($parts[3]))) return false;
        $expression = pctCronExpression($parts[1]);
        $edge = $parts[2];
        if ($expression === false || isset($seen[$edge][$expression])
            || count($seen[$edge] ?? []) >= ($edge === 'monitor' ? 1 : 2)) return false;
        $seen[$edge][$expression] = true;
    }
    return isset($seen['monitor']);
}

function pctRecoverSchedule() {
    global $parityTuningPlusActive, $parityTuningPlusCumulative;
    if (!is_file(PARITY_TUNING_PLUS_SETTINGS_PENDING)) return true;
    $pending = json_decode((string)@file_get_contents(PARITY_TUNING_PLUS_SETTINGS_PENDING), true);
    if (!is_array($pending) || !array_key_exists('previous', $pending)
        || ($pending['previous'] !== null && !pctValidSavedCron($pending['previous']))
        || !is_string($pending['settings'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $pending['settings'])
        || !is_string($pending['cron'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $pending['cron'])) {
        $current = @file_get_contents(PARITY_TUNING_PLUS_CRON_FILE);
        $recovered = pctSavedConfig() === false ? false
            : pctCronText(pctLoadConfig(), $parityTuningPlusActive, $parityTuningPlusCumulative, parityTuningPlusPartial(), false);
        if ($recovered === false) {
            $defaults = @parse_ini_file(PARITY_TUNING_PLUS_DEFAULTS_FILE);
            $recovered = pctValidSavedCron($current) ? $current : (is_array($defaults)
                ? pctCronText($defaults, $parityTuningPlusActive, true, parityTuningPlusPartial(), true) : false);
        }
        if (!$recovered || !pctRestoreCron($recovered, $status)) return false;
        if ($current !== $recovered) pctClearWindowObservation();
        if (!@rename(PARITY_TUNING_PLUS_SETTINGS_PENDING, PARITY_TUNING_PLUS_FILE_PREFIX . 'settings-damaged')) return false;
        parityTuningPlusLogger('Recovered cron from saved configuration after an invalid settings journal');
        return true;
    }
    $committed = @hash_file('sha256', PARITY_TUNING_PLUS_CFG_FILE) === $pending['settings']
        && @hash_file('sha256', PARITY_TUNING_PLUS_CRON_FILE) === $pending['cron'];
    if (!$committed && !pctRestoreCron($pending['previous'], $status)) return false;
    if ($committed && !empty($pending['windowChanged'])) pctClearWindowObservation();
    return parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_SETTINGS_PENDING) || !is_file(PARITY_TUNING_PLUS_SETTINGS_PENDING);
}

function pctRefreshCronSettings() {
    return pctWithStateLock(PARITY_TUNING_PLUS_CRON_FILE . '.lock', 'pctReloadCronSettingsLocked');
}

function pctReloadCronSettingsLocked() {
    global $parityTuningPlusCfg, $parityTuningPlusCumulative;
    if (!pctRecoverSchedule() || pctSavedConfig() === false) return false;
    $parityTuningPlusCfg = pctLoadConfig();
    pctRefreshDiskAssignments();
    $native = @parse_ini_file('/boot/config/plugins/dynamix/dynamix.cfg', true);
    $parityTuningPlusCumulative = $native['parity']['cumulative'] ?? '0';
    return true;
}

// Apply can run between recording the edge and obtaining the transition lock.
// Keep the schedule stable only through the native write, never the emhttp wait.
function pctDispatchTransition($command, &$output) {
    global $pctScheduledWindow;
    $send = static function () use ($command, &$output) {
        global $pctScheduledWindow, $parityTuningPlusCfg, $parityTuningPlusCumulative;
        if ($pctScheduledWindow !== null && (!pctReloadCronSettingsLocked() || $parityTuningPlusCumulative
            || $pctScheduledWindow !== pctWindowRevision($parityTuningPlusCfg))) return 1;
        exec($command, $output, $status);
        return $status;
    };
    return $pctScheduledWindow === null ? $send() : pctWithStateLock(PARITY_TUNING_PLUS_CRON_FILE . '.lock', $send);
}

//		 ~~~~~~~~~~~~~~~~~
function pctRecordManualPause(array $expected) {
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'transition.lock', static function () use ($expected) {
        global $var, $parityTuningPlusPaused;
        loadVars();
        return $parityTuningPlusPaused && pctPauseIdentity($var) === $expected
            && pctRecordPauseOwner(PARITY_TUNING_PLUS_MANUAL_PAUSE, $var);
    });
}

function parityTuningPlusPause($reason, $notifyFlag, $owner = null) {
    global $var;
    $operation = pctPauseOperation($var);
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'transition.lock', static function () use ($reason, $notifyFlag, $owner, $operation) {
        global $parityTuningPlusErrors, $parityTuningPlusActive, $parityTuningPlusPaused, $var;
        loadVars();
        if (!$operation || !$parityTuningPlusActive || $parityTuningPlusPaused || $operation !== pctPauseOperation($var)
            || parityTuningPlusPartial() || is_file(PARITY_TUNING_PLUS_STOPPING_FILE)) return false;
        // Background work can require a pause on the first active observation.
        if (!pctProgressTracksCurrentRun($var)) {
            parityTuningPlusProgressWrite(operationTriggerType(), PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
        }
        $dispatch = 'pause-' . bin2hex(random_bytes(16));
        $status = pctDispatchTransition('PCT_PLUS_START_ID=' . $dispatch . ' ' . pctMdCommand('"nocheck" "PAUSE"', $var), $output);
        loadVars(5);
        if ($status === 0 && $parityTuningPlusPaused && (int)$var['sbSynced2'] === 0) loadVars(1);
        if ($status !== 0 || !pctCurrentDispatch($dispatch) || !$parityTuningPlusActive || !$parityTuningPlusPaused
            || $operation !== pctPauseOperation($var)) {
            parityTuningPlusLoggerTesting('Pause request did not reach the paused state');
            return false;
        }
        if ($owner !== null && !pctRecordPauseOwner($owner, $var)) return false;
        parityTuningPlusProgressWrite('PAUSE', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
        if ($notifyFlag) sendArrayNotification(pctT('Paused').': '.ucwords($reason), $parityTuningPlusErrors == 0 ? 'normal' : 'warning');

        return true;
    });
}

function pctClearPauseMarkers($expected = null) {
    foreach ([PARITY_TUNING_PLUS_MANUAL_PAUSE, PARITY_TUNING_PLUS_WINDOW_PAUSE, PARITY_TUNING_PLUS_HOT_FILE,
              PARITY_TUNING_PLUS_MOVER_FILE, PARITY_TUNING_PLUS_BACKUP_FILE] as $path) {
        $state = $expected === null ? null : json_decode((string)@file_get_contents($path), true);
        if ($expected === null || (($state['paused'] ?? null) === $expected['paused']
            && (!isset($state['pausedAt']) || $state['pausedAt'] === $expected['pausedAt']))) parityTuningPlusDeleteFile($path);
    }
}

function parityTuningPlusResume($notifyFlag, $explicit, array $expected, $owner = null) {
    return pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX . 'transition.lock', static function () use ($notifyFlag, $explicit, $expected, $owner) {
        global $parityTuningPlusCfg, $parityTuningPlusCumulative, $parityTuningPlusErrors, $parityTuningPlusActive, $parityTuningPlusPaused, $var;
        $parityTuningPlusCfg = pctLoadConfig();
        $native = @parse_ini_file('/boot/config/plugins/dynamix/dynamix.cfg', true);
        $parityTuningPlusCumulative = $native['parity']['cumulative'] ?? '0';
        loadVars();
        if (!$expected['paused'] || !$parityTuningPlusActive || !$parityTuningPlusPaused || pctPauseIdentity($var) !== $expected
            || !pctResumeAllowed($explicit, $owner)) return false;
        // Task and sensor inspection can take time. Confirm the same pause immediately before dispatch.
        loadVars();
        if (!$parityTuningPlusPaused || pctPauseIdentity($var) !== $expected) return false;
        $before = (int)$var['mdResyncPos'];
        $dispatch = 'resume-' . bin2hex(random_bytes(16));
        $status = pctDispatchTransition('PCT_PLUS_START_ID=' . $dispatch . ' ' . pctMdCommand('"check" "resume"', $var), $output);
        loadVars(5);
        if ($status !== 0 || !pctCurrentDispatch($dispatch) || !pctObservedResume($expected, $before)) {
            parityTuningPlusLoggerTesting('Resume request did not reach the running state');
            return false;
        }
        parityTuningPlusProgressWrite('RESUME', PARITY_TUNING_PLUS_PROGRESS_FILE, $var);
        pctClearPauseMarkers($expected);
        if ($notifyFlag) sendArrayNotification(pctT('Resumed'), $parityTuningPlusErrors == 0 ? 'normal' : 'warning');

        return true;
    });
}

function pctObservedResume(array $expected, $position) {
    global $var, $parityTuningPlusActive, $parityTuningPlusPaused;
    $running = pctPauseOperation($var);
    $paused = $expected['paused'];
    return $parityTuningPlusActive && !$parityTuningPlusPaused && $running && $paused
        && $running['start'] >= $paused['start'] && $running['action'] === $paused['action']
        && $running['size'] === $paused['size'] && $running['correct'] === $paused['correct']
        && (int)$var['mdResyncPos'] >= $position - 3;
}

function pctResumeAllowed($explicit, $owner) {
    global $parityTuningPlusCfg, $parityTuningPlusAction;
    if (pctSavedConfig() === false || is_file(PARITY_TUNING_PLUS_SETTINGS_PENDING) || is_file(PARITY_TUNING_PLUS_STOPPING_FILE)
        || is_file(PARITY_TUNING_PLUS_RESTART_FILE) || parityTuningPlusPartial()) return false;
    if (!$explicit && (!in_array($owner, ['window', 'mover', 'backup', 'heat'], true)
        || pctRestartPauseOwner() !== $owner || !isIncrementActive($parityTuningPlusAction))) return false;
    if (($parityTuningPlusCfg['parityTuningPlusMover'] === '1' && isMoverRunning())
        || ($parityTuningPlusCfg['parityTuningPlusBackup'] === '1' && isBackupRunning())) return false;
    if (!$parityTuningPlusCfg['parityTuningPlusHeat']) return true;
    return !pctThermalResumeBlocked(pctReadArrayTemperatures($parityTuningPlusCfg), pctOwnsHeatPause(), $explicit);
}

//	Function to initiate a tidy (hopefully) shutdown of the server
//  (as a safety check make sure option has not been uinset).

//		 ~~~~~~~~~~~~~~~~~~~~	
function pctCleanCompletion(array $completion) {
    global $var, $parityTuningPlusStarted, $parityTuningPlusActive;
    loadVars();
    if (!$completion || !$parityTuningPlusStarted || $parityTuningPlusActive
        || is_file(PARITY_TUNING_PLUS_STOPPING_FILE) || parityTuningPlusPartial()
        || (int)$var['sbSyncErrs'] !== 0 || (int)$var['sbSyncExit'] !== 0) return false;
    foreach ($completion['snapshot'] as $key => $value) {
        if (($var[$key] ?? null) !== $value) return false;
    }
    if (!is_file(UNRAID_PARITY_HISTORY_FILE)) return true;
    $lines = @file(UNRAID_PARITY_HISTORY_FILE, FILE_SKIP_EMPTY_LINES);
    if ($lines === false) return false;
    foreach ($lines as $line) {
        $fields = array_map('trim', explode('|', trim($line)));
        if (pctHistoryBlocksShutdown($fields, $completion['finish'], $completion['action'], $completion['size'])) return false;
    }
    return true;
}

function parityTuningPlusShutdown($msg, $critical = false, array $completion = []) {
    global $parityTuningPlusCfg;
    $policy = $critical ? 'parityTuningPlusHeatShutdown' : 'parityTuningPlusShutdown';
    $parityTuningPlusCfg = pctLoadConfig();
    if ($parityTuningPlusCfg[$policy] !== '1' || (!$critical && !pctCleanCompletion($completion))) {
        sendNotification(pctT('Shutdown aborted'), $msg, 'alert');
        return;
    }
    sendNotification(pctT('Array shutdown'), $msg, 'alert');
    sleep (30);
    $parityTuningPlusCfg = pctLoadConfig();
    $drives = $critical ? pctReadCriticalDrives($parityTuningPlusCfg) : [];
    if ($parityTuningPlusCfg[$policy] !== '1' || ($critical ? !$drives : !pctCleanCompletion($completion))) {
        sendNotification(pctT('Shutdown aborted'), $msg, 'alert');
        return;
    }
    parityTuningPlusLogger(pctT('Starting Shutdown'));
    exec('/sbin/shutdown -h -P now', $output, $status);
    if ($status !== 0) {
        sendNotification(pctT('Shutdown aborted'), $msg, 'alert');
    } elseif ($critical) {
        pctAtomicStateWrite(PARITY_TUNING_PLUS_CRITICAL_FILE, listDrives($drives) . "\n");
    }
}

// Check the stored disk information against the current assignments
//		0 (false)	Disks appear unchanged
//		-1			New disk present (New Config used?)
//		1			Disks changed in some other way

function disksChanged() {
    $normalize = function ($values) {
        if (!is_array($values)) return null;
        $result = [];
        foreach ($values as $key => $drive) {
            $name = $drive['name'] ?? $key;
            if (!preg_match('/^(parity[0-9]*|disk[0-9]+)$/D', $name)) continue;
            if (startsWith($drive['status'] ?? '', 'DISK_NP')) continue;
            if (!isset($drive['id'], $drive['size'], $drive['status']) || $drive['id'] === '') return null;
            $result[$name] = [(string)$drive['id'], (string)$drive['size'], (string)$drive['status']];
        }
        ksort($result);
        return $result ?: null;
    };
    $current = $normalize(@parse_ini_file(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, true));
    $old = $normalize(@parse_ini_file(PARITY_TUNING_PLUS_DISKS_FILE, true));
    $changed = $current === null || $old === null || $current !== $old ? 1 : 0;
    foreach (($current ?? []) as $drive) if ($drive[2] === 'DISK-NEW') $changed = -1;
    if ($changed) parityTuningPlusDeleteFile(PARITY_TUNING_PLUS_AUTOMATIC_FILE);
    return $changed;
}
