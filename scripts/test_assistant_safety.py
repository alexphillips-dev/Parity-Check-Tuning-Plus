"""Assistant request, one-time correction and result contracts in an isolated host."""
from concurrent.futures import ThreadPoolExecutor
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
                        'expectedSectors': 2000}
        self.sequence = 0
        self.endpoint = a.host.plugin/'parity.check.tuning.plus.assistant.status.php'
        self.status_source = self.endpoint.read_text().replace('__DIR__', json.dumps(str(self.endpoint.parent)))

    def submit(self, status=0, **overrides):
        self.sequence += 1
        request = dict(self.request, requestId=f'{self.sequence:032x}')
        request.update(overrides)
        self.a.host.command('partial', expected_status=status, arguments=(json.dumps(request),))
        return request['requestId']

    def poll(self, key):
        self.endpoint.write_text(self.status_source.replace('<?php','<?php $_GET["requestId"]='+json.dumps(key)+';',1))
        return json.loads(self.a.render(self.endpoint.name))['status']

    def test_reverse_polling_and_duplicate_ids_never_repeat_a_start(self):
        a = self.a
        first = self.submit()
        second = self.submit(1)
        before = self.receipt.read_bytes()
        self.assertEqual([self.poll(second), self.poll(first)], [1, 0])
        self.assertEqual(self.receipt.read_bytes(), before)
        a.native_state(mdResyncPos=200)
        a.host.command('monitor')
        self.assertFalse(a.marker('partial').exists())
        for key in (first, second):
            self.submit(1, requestId=key)
        self.submit(1, requestId=first, parityProblemPlusEndSector='600')
        self.assertEqual(self.receipt.read_bytes(), before)
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check correct 80\nnocheck\n')

    def test_concurrent_rejections_preserve_all_receipts(self):
        self.a.native_state(mdState='STOPPED')
        keys = [f'{i:032x}' for i in range(8)]
        def reject(key):
            payload = json.dumps(dict(self.request, requestId=key))
            self.a.host.command('partial', expected_status=1, arguments=(payload,))
        with ThreadPoolExecutor(max_workers=4) as pool:
            list(pool.map(reject, keys))
        self.assertEqual([self.poll(key) for key in keys], [1]*len(keys))
        self.assertFalse((self.a.root/'mdcmd-calls').exists())

    def test_pending_or_unwritable_receipt_prevents_start(self):
        self.receipt.mkdir()
        self.submit(1)
        self.receipt.rmdir()
        key = 'a'*32
        self.receipt.write_text(json.dumps({key:dict(at=int(time.time()),status=None)}))
        self.submit(1, requestId=key)
        self.assertIsNone(self.poll(key))
        self.assertFalse((self.a.root/'mdcmd-calls').exists())
        self.assertFalse(self.a.marker('partial').exists())

    def test_failed_result_write_preserves_reservation_and_stop(self):
        a = self.a
        helpers = a.host.plugin/'parity.check.tuning.plus.helpers.php'
        signature = 'function pctAtomicStateWrite($path, $text) {'
        helpers.write_text(helpers.read_text().replace(signature, signature + '''
            if ($path === PCT_ASSISTANT_RECEIPTS && strpos($text, '"status":0') !== false) return false;
        '''))
        key = self.submit()
        self.assertIsNone(self.poll(key))
        a.native_state(mdResyncPos=200)
        a.host.command('monitor')
        self.submit(1, requestId=key)
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check correct 80\nnocheck\n')

    def test_receipts_are_bounded_expire_and_ignore_damaged_data(self):
        self.a.native_state(mdState='STOPPED')
        now = int(time.time())
        first, second = 'a'*32, 'b'*32
        self.receipt.write_text(json.dumps(dict(id=first,status=0)))
        self.submit(1, requestId=second)
        self.assertEqual([self.poll(first), self.poll(second)], [0, 1])
        self.receipt.write_text(json.dumps(dict(id=first,status=0)))
        os.utime(self.receipt,(now-301,now-301))
        self.assertIsNone(self.poll(first))
        for data in ('{', '0', '[]', '{"id":[],"status":0}', ' '*16385):
            self.receipt.write_text(data)
            self.assertIsNone(self.poll(first))
        self.submit(1, requestId=first)
        record = json.loads(self.receipt.read_text())[first]
        for invalid in (dict(at=now-301), dict(at=now+300), dict(status=True), dict(status=2), dict(status='0')):
            self.receipt.write_text(json.dumps({first:dict(record, **invalid), second:record}))
            self.assertIsNone(self.poll(first))
            self.assertEqual(self.poll(second), 1)
        keys = [f'{i:032x}' for i in range(64)]
        rows = dict.fromkeys(keys, record)
        rows[first] = dict(record, at=now-301)
        rows['not-an-id'] = record
        self.receipt.write_text(json.dumps(rows))
        self.submit(1, requestId=second)
        self.assertEqual(list(json.loads(self.receipt.read_text())), keys[1:]+[second])
        self.assertEqual([self.poll(keys[0]), self.poll(keys[1]), self.poll(second)], [None, 1, 1])

    def test_decimal_percentages_preserve_exact_correcting_offsets(self):
        a = self.a
        for size, start, end, expected, target in (
                (1000, '2.8', '3.6', 56, 72),
                (9766350000, '8.2', '100', 1601681400, 19532700000)):
            with self.subTest(size=size):
                a.native_state(mdResyncSize=size)
                self.submit(expectedSectors=size*2, parityProblemPlusType='percent',
                            parityProblemPlusStartPercent=start, parityProblemPlusEndPercent=end)
                state = json.loads(a.marker('partial').read_text())
                self.assertEqual((state['requestedStart'], state['startSector'], state['endSector']),
                                 (expected, expected, target))
                self.assertEqual((a.root/'mdcmd-calls').read_text().splitlines()[-1], f'check correct {expected}')
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=state['kernelStart']+10, sbSyncExit=-4)
                a.host.command('monitor')

    def test_membership_must_remain_valid_through_dispatch(self):
        a = self.a
        disks = a.root/'var/local/emhttp/disks.ini'
        one = disks.read_text()
        two = one + one.replace('parity', 'parity2').replace('fixture-disk', 'fixture-second')
        callback = a.root/'usr/local/sbin/update_cron'
        callback.write_text(callback.read_text() + 'cp "$PCT_PLUS_FIXTURE/next" "$PCT_PLUS_FIXTURE/var/local/emhttp/disks.ini"\n')
        for old, new in ((one, ''), (one, one.replace('DISK_OK','DISK_NP_DSBL')),
                         (one, one.replace('fixture-disk','replacement')), (two, one),
                         (one, two), (two, two.replace('DISK_OK','DISK_DSBL'))):
            disks.write_text(old)
            (a.root/'next').write_text(new)
            self.submit(1)
            self.assertFalse(a.marker('partial').exists())
            self.assertFalse((a.root/'mdcmd-calls').exists())
        disks.unlink()
        disks.mkdir()
        self.submit(1)
        self.assertFalse((a.root/'mdcmd-calls').exists())
        disks.rmdir()
        disks.write_text(two)
        (a.root/'next').write_text(two.replace('temp="30"', 'temp="31"'))
        self.submit()
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check correct 80\n')

    def test_same_second_terminal_needs_owned_accepted_bound_stop(self):
        a = self.a
        native = a.root/'usr/local/sbin/mdcmd'
        native.write_text(native.read_text().replace("str(max(int(state['sbSynced'])+600,int(state['sbSynced2'])+1))",
                                                    "state['sbSynced']"))
        self.submit()
        a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700000, sbSyncExit=-4)
        a.host.command('monitor')
        self.assertTrue(a.marker('partial').exists())
        self.assertFalse(a.marker('partial-result').exists())
        a.native_state(mdResync=1, mdResyncPos=220, sbSynced2=0, sbSyncExit=0)
        a.host.command('monitor')
        self.assertFalse(a.marker('partial').exists())
        row = json.loads(a.marker('partial-result').read_text())
        self.assertEqual((row['outcome'], row['stopConfirmed'], row['lastSector']), ('finished', True, 440))
        self.assertIsNone(row['duration'])
        self.assertFalse(a.host.history_rows())

    def test_uncertain_partial_cannot_cancel_or_become_full_completion(self):
        a = self.a
        a.enable_history_scaling()
        a.configure({'parityTuningPlusShutdown':'1'})
        native = a.root/'usr/local/sbin/mdcmd'
        command = native.read_text()
        for case in ('truncated', 'missing', 'no receipt'):
            with self.subTest(case=case):
                if case == 'no receipt':
                    native.write_text(command.replace("print(var.read_text(), end='')", "pass"))
                    self.submit(1)
                else:
                    self.submit()
                    if case == 'truncated':
                        a.marker('partial').write_text('{')
                    else:
                        a.marker('partial').unlink()
                a.native_state(mdResyncPos=250)
                a.host.command('monitor')
                self.assertFalse(a.marker('partial').exists())
                guard = a.marker('partial-uncertain')
                self.assertTrue(guard.exists())
                start = json.loads(guard.read_text())['start']
                if case != 'no receipt':
                    self.assertIn('PARTIAL|', a.marker('progress').read_text())
                    guard.unlink()  # Losing the secondary marker must still respect the journal.
                a.host.command('monitor')
                self.assertFalse(a.marker('shutdown').exists())
                self.assertNotIn('nocheck', (a.root/'mdcmd-calls').read_text())
                a.native_state(mdResync=0, mdResyncPos=0, mdResyncAction='', mdResyncCorr=0,
                               sbSynced2=start+60, sbSyncExit=0)
                a.host.command('monitor')
                a.host.command('analyze')
                self.assertFalse(guard.exists())
                self.assertFalse(a.marker('progress').exists())
                self.assertFalse(a.marker('partial-result').exists())
                self.assertFalse(a.host.history_rows())
                self.assertFalse((a.root/'shutdown-calls').exists())
                self.assertIn('Automatic stop unconfirmed', a.marker('log').read_text())

    def test_partial_resume_missed_between_monitors_vetoes_full_completion(self):
        a = self.a
        a.enable_history_scaling()
        a.configure({'parityTuningPlusShutdown':'1'})
        for lost in (None, 'partial', 'progress'):
            with self.subTest(lost=lost):
                self.submit()
                start = json.loads(a.marker('partial').read_text())['kernelStart']
                if lost:
                    a.marker(lost).unlink()
                # Neither the callback nor a scheduled sample recorded the pause.
                a.native_state(mdResyncPos=90, mdResync=0, sbSynced2=start+60)
                a.native_state(mdResyncPos=220, mdResync=1, sbSynced=start+100, sbSynced2=0)
                a.host.command('monitor')
                a.host.command('monitor')
                self.assertTrue(a.marker('partial-uncertain').exists())
                self.assertFalse(a.marker('shutdown').exists())
                self.assertNotIn('nocheck', (a.root/'mdcmd-calls').read_text())
                a.native_state(mdResyncPos=0, mdResync=0, sbSynced2=start+700, sbSyncExit=0,
                               mdResyncAction='', mdResyncCorr=0)
                a.host.command('monitor')
                a.host.command('analyze')
                self.assertFalse(a.marker('partial-uncertain').exists())
                self.assertFalse(a.marker('progress').exists())
                self.assertFalse(a.host.history_rows())
                self.assertFalse((a.root/'shutdown-calls').exists())
                overlay = json.loads(a.marker('history.overlay').read_text())
                self.assertTrue(overlay[f'partial:{start+700}|check P']['partial'])

    def test_verified_main_replacement_respects_exact_partial_journal(self):
        a = self.a
        self.submit()
        journal = a.marker('progress')
        initial = journal.read_bytes()
        a.marker('partial').unlink()
        a.command_hook('mdcmd', 'emhttpd', 'check', 'correct', previous=0)
        self.assertEqual(journal.read_bytes(), initial)
        self.assertFalse(a.marker('manual').exists())
        a.native_state(mdResyncPos=250, sbSynced=1793700200)
        a.command_hook('mdcmd', 'emhttpd', 'check', 'correct', previous=1793700000)
        a.host.command('monitor')
        self.assertEqual(a.marker('progress.save').read_bytes(), initial)
        self.assertIn('MANUAL|', journal.read_text())
        self.assertFalse(a.marker('partial-uncertain').exists())

    def test_only_verified_new_dispatch_supersedes_guard(self):
        a = self.a
        self.submit()
        a.marker('partial').write_text('{')
        a.host.command('monitor')
        a.native_state(mdResyncPos=250, sbSynced=1793700200)
        a.host.command('monitor')
        self.assertTrue(a.marker('partial-uncertain').exists())
        self.assertIn('PARTIAL|', a.marker('progress').read_text())
        a.command_hook('mdcmd', 'crond', 'check', 'correct', previous=1793700000)
        self.assertFalse(a.marker('partial-uncertain').exists())
        self.assertIn('PARTIAL|', a.marker('progress.save').read_text())
        self.assertIn('SCHEDULED|', a.marker('progress').read_text())
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check correct 80\n')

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
        key = self.submit(1)
        self.assertEqual(a.host.cfg.read_bytes(), before)
        self.assertFalse(a.marker('partial').exists())
        self.assertEqual(self.poll(key), 1)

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
            key = self.submit(1, expectedSectors=capacity)
            self.assertEqual(a.host.cfg.read_bytes(), before)
            self.assertFalse((a.root/'mdcmd-calls').exists())
        self.assertEqual(self.poll(key), 1)
        self.receipt.unlink()
        for invalid in (None, [], 'f' * 31, 'F' * 32, 'f' * 32 + '\n'):
            self.submit(1, requestId=invalid)
            self.assertFalse(self.receipt.exists())
            self.assertFalse((a.root/'mdcmd-calls').exists())

    def test_correction_is_one_time_and_an_active_range_is_immutable(self):
        a = self.a
        key = self.submit(expectedSectors='2000')
        self.assertIn('parityProblemPlusCorrect="0"', a.host.cfg.read_text())
        self.assertIn('parityProblemPlusStartSector="83"', a.host.cfg.read_text())
        self.assertEqual(self.poll(key), 0)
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
        key = self.submit(3)
        self.assertEqual(a.host.cfg.read_bytes(), before)
        self.assertEqual(self.poll(key), 3)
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
