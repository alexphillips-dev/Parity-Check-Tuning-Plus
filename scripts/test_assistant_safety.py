"""Assistant request, one-time correction and result contracts in an isolated host."""
import json
import os
import shutil
import unittest
import time
from unittest.mock import patch

import test_audit


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class AssistantSafety(unittest.TestCase):
    def setUp(self):
        a = self.a = test_audit.Audit()
        a.setUp()
        self.addCleanup(a.doCleanups)
        a.disk(30)
        a.native_state(mdState='STARTED')
        a.host.simulate_kernel()
        self.receipt = a.root/'var/run/parity.check.tuning.plus.assistant-request'
        self.request = {'parityProblemPlusType': 'sector', 'parityProblemPlusStartSector': '83',
                        'parityProblemPlusEndSector': '400', 'parityProblemPlusCorrect': '1',
                        'expectedSectors': 2000, 'requestId': 'ab01' * 8}

    def submit(self, status=0, **overrides):
        request = dict(self.request, **overrides)
        self.a.host.command('partial', expected_status=status, arguments=(json.dumps(request),))

    def enable_watcher(self):
        # Only the owned symlink enables the detached observer. Replace its target
        # in this private fixture with the synthetic kernel and no host actions.
        a = self.a
        cmd = a.root/'usr/local/sbin/mdcmd'
        target = a.host.plugin/'parity.check.tuning.plus.mdcmd'
        target.write_bytes(cmd.read_bytes())
        target.chmod(0o755)
        cmd.unlink()
        cmd.symlink_to(target)
        self.watch = a.root/'var/run/parity.check.tuning.plus.partial-watch'

    def wait_for(self, condition, timeout=7):
        deadline = time.monotonic()+timeout
        while time.monotonic()<deadline:
            if condition(): return
            time.sleep(.05)
        self.fail('Timed out awaiting synthetic watcher state')

    def watching(self):
        import fcntl
        if not self.watch.is_file(): return False
        with self.watch.open() as f:
            try:
                fcntl.flock(f,fcntl.LOCK_SH | fcntl.LOCK_NB)
            except BlockingIOError:
                return len(f.read()) == 64
        return False

    def test_endpoint_watch_stops_without_web_or_cron_and_preserves_peak(self):
        a = self.a
        self.enable_watcher()
        self.submit(parityProblemPlusCorrect='0')
        self.wait_for(self.watching)
        self.assertTrue(a.host.helper('pctPartialWatchActive(pctPartialState())'))
        self.assertFalse(a.host.helper('pctPartialWatchActive(array_replace(pctPartialState(), ["endSector"=>402]))'))
        a.native_state(mdResyncPos=199,sbSyncErrs=7)
        a.host.command('partial-watch',arguments=(self.watch.read_text(),))
        self.assertTrue(self.watching())
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check nocorrect 80\n')
        a.native_state(mdResyncPos=200,sbSyncErrs=1)
        self.wait_for(lambda: not self.watching())
        row=json.loads(a.marker('partial-result').read_text())
        self.assertEqual((row['lastSector'],row['errors'],row['stopConfirmed']),(400,7,True))
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check nocorrect 80\nnocheck\n')
        self.assertFalse(a.marker('partial').exists())
        self.assertFalse(a.host.history_rows())
        self.assertFalse((a.root/'shutdown-calls').exists())

    def test_watch_exits_on_changed_owner_pause_stop_or_removal(self):
        a = self.a
        self.enable_watcher()
        self.submit()
        self.wait_for(self.watching)
        for change in [dict(sbSynced=1793700444),dict(mdResync=0),dict(mdResyncCorr=0),dict(mdResyncSize=1200),
                       dict(mdResyncAction='recon P'),dict(mdResync='invalid'),dict(mdState='STOPPED')]:
            a.native_state(**change,mdResyncPos=220)
            self.wait_for(lambda: not self.watching())
            a.native_state(mdResyncPos=42,mdState='STARTED',mdResync=1,mdResyncAction='check P',
                           mdResyncSize=1000,mdResyncCorr=1,sbSynced=1793700000)
            a.host.command('monitor')
            self.wait_for(self.watching)
        for action in ('stopping','restart'):
            a.marker(action).touch()
            a.native_state(mdResyncPos=220)
            self.wait_for(lambda: not self.watching())
            a.marker(action).unlink()
            a.native_state(mdResyncPos=42)
            a.host.command('monitor')
            self.wait_for(self.watching)
        (a.root/'usr/local/sbin/mdcmd').unlink()
        self.wait_for(lambda: not self.watching())
        self.assertTrue(a.marker('partial').is_file())
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check correct 80\n')

    def test_new_install_uses_ten_gib_without_corrections(self):
        a=self.a
        a.native_state(mdResyncSize=9766350000)
        a.host.cfg.write_bytes((a.host.plugin/'default.cfg').read_bytes())
        a.host.command('partial')
        row=json.loads(a.marker('partial').read_text())
        self.assertEqual((row['endSector']-row['startSector'])*512,10*1024**3)
        self.assertFalse(row['correct'])
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check nocorrect 0\n')

    def test_watcher_confirms_delayed_receipt_without_cron(self):
        a=self.a
        cmd=a.root/'usr/local/sbin/mdcmd'
        original=cmd.read_text()
        cmd.write_text(original.replace("var.write_text(''.join", "receipt = (''.join").replace(
            "print(var.read_text(), end='')", "print(receipt, end='')"))
        self.enable_watcher()
        self.submit(3)
        self.wait_for(self.watching)
        time.sleep(1.2)
        self.assertTrue(self.watching())
        self.assertNotIn('kernelStart',json.loads(a.marker('partial').read_text()))
        cmd.write_text(original)
        a.native_state(mdResync=1,mdResyncPos=210,mdResyncAction='check P',mdResyncCorr=1)
        self.wait_for(lambda: not self.watching())
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check correct 80\nnocheck\n')
        self.assertTrue(json.loads(a.marker('partial-result').read_text())['stopConfirmed'])
        self.assertIn('parityProblemPlusCorrect="0"',a.host.cfg.read_text())

    def test_failed_watch_stop_returns_to_cron(self):
        a=self.a
        self.enable_watcher()
        self.submit()
        self.wait_for(self.watching)
        cmd=a.root/'usr/local/sbin/mdcmd'
        original=cmd.read_text()
        cmd.write_text('#!/bin/sh\nexit 1\n')
        a.native_state(mdResyncPos=250)
        self.wait_for(lambda: not self.watching())
        self.assertTrue(json.loads(a.marker('partial').read_text())['stopFailed'])
        self.assertFalse(a.marker('partial-result').exists())
        cmd.write_text(original)
        a.host.command('monitor')
        self.assertTrue(json.loads(a.marker('partial-result').read_text())['stopConfirmed'])
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check correct 80\nnocheck\n')

    def test_new_default_and_saved_legacy_boundary(self):
        a=self.a
        a.native_state(mdResyncSize=9766350000)
        html = a.render('Parity.check.tuning.plus.problems.page')
        self.assertIn('value="20971520"',html)
        a.configure({'parityProblemPlusEndSector':'100'})
        a.host.command('partial')
        self.assertEqual(json.loads(a.marker('partial').read_text())['endSector'],100)

    def test_rejected_request_cannot_overwrite_earlier_preferences(self):
        a = self.a
        a.configure({'parityProblemPlusEndSector': '256'})
        before = a.host.cfg.read_bytes()
        a.native_state(mdState='STOPPED')
        self.submit(1)
        self.assertEqual(a.host.cfg.read_bytes(), before)
        a.native_state(mdState='STARTED')
        native = a.root/'usr/local/sbin/mdcmd'
        native.write_text('#!/bin/sh\nexit 1\n')
        self.submit(1)
        self.assertEqual(a.host.cfg.read_bytes(), before)
        self.assertFalse(a.marker('partial').exists())
        self.assertEqual(json.loads(self.receipt.read_text()), {'id': self.request['requestId'], 'status': 1})

    def test_array_stopping_blocks_correcting_start_while_still_started(self):
        a = self.a
        a.command_hook('stopping')
        self.assertTrue(a.marker('stopping').exists())
        before = a.host.cfg.read_bytes()
        self.submit(1)
        self.assertEqual(a.host.cfg.read_bytes(), before)
        self.assertFalse((a.root/'mdcmd-calls').exists())
        self.assertFalse(a.marker('partial').exists())

    def test_optional_marker_damage_and_result_write_retry_keep_journal(self):
        a = self.a
        self.submit()
        marker = a.marker('partial')
        marker.write_text(json.dumps(dict(json.loads(marker.read_text()), monitor='bad', version=[],
                                          sectors=['invalid'], lastSector=99999)))
        result = a.marker('partial-result')
        result.mkdir()
        a.native_state(mdResyncPos=210, sbSyncErrs=4)
        a.host.command('monitor')
        self.assertTrue(marker.is_file())
        journal = a.marker('progress.save').read_bytes()
        self.assertIn(b'PARTIAL STOP', journal)
        result.rmdir()
        a.host.command('monitor')
        self.assertEqual(a.marker('progress.save').read_bytes(), journal)
        self.assertFalse(marker.exists())
        row = json.loads(result.read_text())
        self.assertEqual((row['monitor'],row['version'],row['sectors']), (None,None,[]))
        self.assertEqual((row['errors'],row['lastSector']), (4,420))
        self.assertEqual((a.root/'mdcmd-calls').read_text().count('nocheck'), 1)
        self.assertFalse(a.host.history_rows())
        self.assertFalse((a.root/'shutdown-calls').exists())

    def test_stale_capacity_and_malformed_receipt_ids(self):
        a = self.a
        before = a.host.cfg.read_bytes()
        for capacity in (1000, None, [], True, '02000', '2000\n'):
            self.submit(1, expectedSectors=capacity)
            self.assertEqual(a.host.cfg.read_bytes(), before)
            self.assertFalse((a.root/'mdcmd-calls').exists())
        self.assertEqual(json.loads(self.receipt.read_text())['status'], 1)
        self.receipt.unlink()
        for invalid in (None, [], 'f' * 31, 'F' * 32, 'f' * 32 + '\n'):
            self.submit(1, expectedSectors=999, requestId=invalid)
            self.assertFalse(self.receipt.exists())

    def test_correction_is_one_time_and_an_active_range_is_immutable(self):
        a = self.a
        self.submit(expectedSectors='2000')
        self.assertIn('parityProblemPlusCorrect="0"', a.host.cfg.read_text())
        self.assertIn('parityProblemPlusStartSector="83"', a.host.cfg.read_text())
        self.assertEqual(json.loads(self.receipt.read_text()), {'id': self.request['requestId'], 'status': 0})
        self.assertNotIn('requestId', a.host.cfg.read_text())
        saved = a.host.cfg.read_bytes()
        state = a.marker('partial').read_bytes()
        self.submit(1, parityProblemPlusEndSector='600')
        self.assertEqual(a.host.cfg.read_bytes(), saved)
        self.assertEqual(a.marker('partial').read_bytes(), state)
        a.native_state(mdResyncPos=200)
        a.host.command('monitor')
        result = a.host.helper('pctReadPartialResult()')
        self.assertEqual((result['requestedStart'], result['startSector'], result['correct']), (83, 80, True))
        a.host.command('partial')
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check correct 80\nnocheck\ncheck nocorrect 80\n')

    def test_delayed_receipt_saves_only_after_native_confirmation(self):
        a = self.a
        before = a.host.cfg.read_bytes()
        native = a.root/'usr/local/sbin/mdcmd'
        original = native.read_text()
        native.write_text(original.replace("var.write_text(''.join", "receipt = (''.join").replace(
            "print(var.read_text(), end='')", "print(receipt, end='')"))
        self.submit(3)
        self.assertEqual(a.host.cfg.read_bytes(), before)
        self.assertEqual(json.loads(self.receipt.read_text())['status'], 3)
        a.native_state(mdResync=1, mdResyncPos=42, mdResyncAction='check P', mdResyncCorr=1)
        a.host.command('monitor')
        self.assertIn('parityProblemPlusStartSector="83"', a.host.cfg.read_text())
        self.assertIn('parityProblemPlusCorrect="0"', a.host.cfg.read_text())

    def test_elapsed_time_and_peak_errors_survive_pause_resume_and_terminal_reset(self):
        a = self.a
        self.submit(parityProblemPlusCorrect='0')
        a.native_state(mdResyncPos=46, sbSyncErrs=3)
        a.host.command('monitor')
        a.native_state(sbSyncErrs=9)
        a.host.command('monitor')
        a.native_state(mdResync=0, mdResyncPos=50, sbSynced2=1793700012, sbSyncErrs=4)
        a.host.command('monitor')
        a.native_state(mdResync=1, mdResyncPos=60, sbSynced=1793700090, sbSynced2=0, sbSyncErrs=1)
        with patch.dict(os.environ, PCT_PLUS_RESUME_FROM='1793700000|1793700012|check P|1000|0|50'):
            a.command_hook('mdcmd', 'emhttpd', 'check', 'resume')
        a.native_state(mdResyncPos=220, sbSyncErrs=0)
        a.host.command('monitor')
        result = a.host.helper('pctReadPartialResult()')
        self.assertEqual((result['errors'], result['lastSector']), (9, 440))
        self.assertEqual((result['startedAt'], result['completedAt'], result['duration']),
                         (1793700000, 1793700690, 690))
        self.assertIn('Errors 9', a.marker('log').read_text())

    def test_interrupted_cli_run_preserves_verified_progress_without_inventing_end(self):
        a = self.a
        a.configure({'parityProblemPlusStartSector': '83', 'parityProblemPlusEndSector': '400',
                     'parityProblemPlusCorrect': '1'})
        before = a.host.cfg.read_bytes()
        a.host.command('partial')
        self.assertFalse(self.receipt.exists())
        self.assertEqual(a.host.cfg.read_bytes(), before)
        a.native_state(mdResyncPos=65, sbSyncErrs=6)
        a.command_hook('stopping')
        a.native_state(mdState='STOPPED', mdResync=0, mdResyncPos=0, sbSyncErrs=0)
        a.command_hook('stopped')
        result = a.host.helper('pctReadPartialResult()')
        self.assertEqual((result['outcome'], result['lastSector'], result['errors']), ('interrupted', 130, 6))
        self.assertEqual((result['startedAt'], result['completedAt'], result['duration']), (1793700000, None, None))
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check correct 80\n')

    def test_legacy_result_and_corrupt_optional_values_stay_readable(self):
        a = self.a
        legacy = dict(startSector=80, endSector=400, lastSector=None, correct=False,
                      outcome='interrupted', errors=None, stopConfirmed=False)
        for record in (legacy, dict(legacy, requestedStart=101, startedAt=-1, completedAt=999, duration=100)):
            a.marker('partial-result').write_text(json.dumps(record))
            result = a.host.helper('pctReadPartialResult()')
            self.assertEqual({k: result[k] for k in legacy}, legacy)
            for field in ('requestedStart', 'startedAt', 'completedAt', 'duration'):
                self.assertIsNone(result[field])

    def test_cli_cancel_checkpoints_only_current_segment(self):
        a = self.a
        a.native_state(sbSynced2=1793699500, sbSynced=1793699000, sbSyncErrs=90)
        native = a.root/'usr/local/sbin/mdcmd'
        native.write_text(native.read_text().replace("sbSynced2='0'", "sbSynced2='1793699500'"))
        self.submit()
        a.native_state(mdResyncPos=65, sbSynced2=0, sbSyncErrs=5)
        native.write_text(native.read_text().replace("sbSyncExit='-4'", "sbSyncExit='-4',sbSyncErrs='0'"))
        a.host.command('cancel')
        result = a.host.helper('pctReadPartialResult()')
        self.assertEqual((result['outcome'], result['lastSector'], result['errors']), ('canceled', 130, 5))
        self.assertFalse(result['stopConfirmed'])

    def test_history_retry_preserves_terminal_error_peak(self):
        a = self.a
        self.submit()
        overlay = a.marker('history.overlay')
        overlay.write_text('invalid')
        a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700040, sbSyncErrs=11)
        a.host.command('monitor')
        self.assertTrue(a.marker('partial').exists())
        self.assertFalse(a.marker('partial-result').exists())
        overlay.write_text('{}')
        a.native_state(sbSyncErrs=0)
        a.host.command('monitor')
        self.assertEqual(a.host.helper('pctReadPartialResult()')['errors'], 11)
