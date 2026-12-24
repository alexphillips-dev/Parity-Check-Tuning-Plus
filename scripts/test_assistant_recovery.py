"""Synthetic Assistant and restart event regressions against isolated plugin copies."""
import html
import json
import os
import re
import shutil
import time
import unittest
from unittest.mock import patch

import test_audit


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class AssistantRecovery(unittest.TestCase):
    def setUp(self):
        self.a = test_audit.Audit()
        self.a.setUp()
        self.addCleanup(self.a.doCleanups)
        self.a.disk(30)
        self.a.host.simulate_kernel()

    def pending(self, start_sector='80', end_sector='400'):
        a = self.a
        a.native_state(mdState='STARTED')
        a.configure({'parityTuningPlusShutdown': '1', 'parityProblemPlusStartSector': start_sector,
                     'parityProblemPlusEndSector': end_sector})
        native = a.root/'usr/local/sbin/mdcmd'
        original = native.read_text()
        # The driver returns its receipt before emhttp updates var.ini.
        native.write_text(original.replace("var.write_text(''.join", "receipt = (''.join").replace(
            "print(var.read_text(), end='')", "print(receipt, end='')"))
        a.host.command('partial', expected_status=3)
        native.write_text(original)
        receipt = json.loads(a.marker('partial').read_text())
        self.assertEqual(receipt['observedStart'], 1793700000)
        return receipt

    def test_paused_first_observation_preserves_partial_bound_on_resume(self):
        a = self.a
        self.pending('83')
        a.native_state(mdResyncPos=45, mdResyncAction='check P', sbSynced2=1793700012, sbSyncExit=-4)
        a.command_hook('mdcmd', 'emhttpd', 'nocheck', 'PAUSE')
        a.host.command('monitor')
        self.assertFalse(a.marker('shutdown').exists())
        self.assertIn('PARTIAL|', a.marker('progress').read_text())
        self.assertEqual(json.loads(a.marker('partial').read_text())['pausedPosition'], 45)
        self.resume_past_bound()

    def test_verified_resume_before_first_poll_preserves_bound(self):
        self.pending()
        self.resume_past_bound()

    def test_unrelated_resume_before_first_poll_is_never_stopped(self):
        self.pending()
        self.resume_past_bound(prior=1793700001)

    def resume_past_bound(self, prior=1793700000):
        a = self.a
        a.native_state(mdResync=1, mdResyncPos=220, mdResyncAction='check P', sbSynced=1793700090, sbSynced2=0, sbSyncExit=0)
        with patch.dict(os.environ, PCT_PLUS_RESUME_FROM=f'{prior}|1793700012|check P|1000|0|45'):
            a.command_hook('mdcmd', 'emhttpd', 'check', 'resume')
        a.host.command('monitor')
        if prior != 1793700000:
            self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect 80\n')
            self.assertFalse(a.marker('partial').exists())
            self.assertTrue(a.marker('partial-uncertain').exists())
            self.assertFalse(a.marker('shutdown').exists())
            return
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect 80\nnocheck\n')
        self.assertTrue(json.loads(a.marker('partial-result').read_text())['stopConfirmed'])
        self.assertFalse((a.root/'shutdown-calls').exists())
        self.assertFalse(a.host.history_rows())

    def test_finished_before_confirmation_marks_native_history_partial(self):
        a = self.a
        receipt = self.pending('1800', '2000')
        receipt['issuedAt'] = int(time.time()) - 40
        a.marker('partial').write_text(json.dumps(receipt))
        a.native_state(mdResyncAction='', mdResyncSize=0, sbSynced2=1793700018)
        history = a.root/'boot/config/parity-checks.log'
        row = '2026 Nov 03 10:00:18|18|1000000|0|0|check P|1000\n'
        history.write_text(row)
        a.host.command('monitor')
        self.assertFalse(a.marker('partial').exists())
        self.assertEqual(json.loads(a.marker('partial-result').read_text())['outcome'], 'finished')
        self.assertEqual(history.read_text(), row)
        data = re.findall(r'data-record="([^"]+)"', a.render('parity.check.tuning.plus.history.php'))
        self.assertEqual([json.loads(html.unescape(item))['fullCheck'] for item in data], [False])
        self.assertFalse((a.root/'shutdown-calls').exists())

    def test_conflicting_first_sample_never_stops_another_operation(self):
        a = self.a
        self.pending()
        a.native_state(mdResync=1, mdResyncPos=250, mdResyncAction='check Q')
        a.host.command('monitor')
        self.assertFalse(a.marker('shutdown').exists())
        self.assertTrue(a.marker('partial').exists())
        a.native_state(mdResyncAction='check P', sbSynced=1793700600)
        a.host.command('monitor')
        self.assertFalse(a.marker('partial').exists())
        self.assertTrue(a.marker('partial-uncertain').exists())
        self.assertFalse(a.marker('progress').exists())
        self.assertFalse(a.marker('shutdown').exists())
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect 80\n')

    def test_stale_terminal_past_startup_wait_cannot_release_known_dispatch(self):
        a = self.a
        receipt = self.pending()
        receipt['issuedAt'] = int(time.time()) - 40
        a.marker('partial').write_text(json.dumps(receipt))
        a.native_state(sbSynced=1793690000, sbSynced2=1793690100)
        a.host.command('monitor')
        guard = a.marker('partial-uncertain')
        self.assertTrue(guard.exists())
        a.native_state(mdResync=1, mdResyncPos=250, sbSynced=1793700000, sbSynced2=0, mdResyncAction='check P')
        a.host.command('monitor')
        self.assertTrue(guard.exists())
        self.assertFalse(a.marker('shutdown').exists())
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect 80\n')
        a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700600)
        a.host.command('monitor')
        self.assertFalse(guard.exists())
        self.assertFalse(a.host.history_rows())
        self.assertFalse((a.root/'shutdown-calls').exists())

    def track_restart(self):
        self.a.active()
        self.a.configure({'parityTuningPlusRestart': '1', 'parityTuningPlusManual': '0'})
        self.a.host.command('monitor')

    def test_duplicate_stopping_preserves_restart_checkpoint_and_journal(self):
        a = self.a
        self.track_restart()
        a.command_hook('stopping')
        checkpoint = a.marker('restart').read_bytes()
        journal = a.marker('progress').read_bytes()
        for state in ('STARTED', 'STOPPED'):
            a.native_state(mdState=state, mdResync=0, mdResyncPos=0, sbSynced2=1793700600)
            a.command_hook('stopping')
            self.assertEqual(a.marker('restart').read_bytes(), checkpoint)
            self.assertEqual(a.marker('progress').read_bytes(), journal)
        a.command_hook('stopped')
        a.native_state(mdState='STARTED')
        for event in ('starting', 'array_started', 'started'):
            a.command_hook(event)
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect 200\n')

    def test_active_check_can_replace_prior_restart_checkpoint(self):
        a = self.a
        self.track_restart()
        a.command_hook('stopping')
        a.native_state(mdResyncPos=160, mdResyncCorr=1, sbSynced=1793700600)
        a.command_hook('stopping')
        current = a.marker('restart').read_text()
        self.assertIn('mdResyncPos=160\n', current)
        self.assertIn('mdResyncCorr=1\n', current)
        self.assertIn('sbSynced=1793700600\n', current)

    def test_failed_checkpoint_has_no_restart_claim_and_can_retry(self):
        a = self.a
        self.track_restart()
        path = a.marker('restart')
        path.mkdir()
        a.host.command('stopping', expected_status=1)
        self.assertTrue(path.is_dir())
        self.assertNotIn('PAUSE (RESTART)', a.marker('progress').read_text())
        self.assertNotIn('Restart will be attempted', a.marker('log').read_text())
        self.assertIn('Array operation will not be restarted', a.marker('log').read_text())
        path.rmdir()
        a.command_hook('stopping')
        self.assertIn('mdResyncPos=100\n', path.read_text())
        self.assertIn('PAUSE (RESTART)', a.marker('progress').read_text())
        self.assertEqual(a.marker('log').read_text().count('Restart will be attempted'), 1)

    def test_short_write_preserves_earlier_restart_checkpoint(self):
        a = self.a
        self.track_restart()
        a.command_hook('stopping')
        checkpoint = a.marker('restart').read_bytes()
        helper = a.host.plugin/'parity.check.tuning.plus.helpers.php'
        original = helper.read_text()
        helper.write_text(original.replace('@file_put_contents($temporary, $text)',
            '@file_put_contents($temporary, $path === PARITY_TUNING_PLUS_RESTART_FILE ? substr($text, 0, 8) : $text)'))
        a.native_state(mdResyncPos=156)
        a.host.command('stopping', expected_status=1)
        self.assertEqual(a.marker('restart').read_bytes(), checkpoint)
        self.assertEqual(a.marker('progress').read_text().count('PAUSE (RESTART)'), 1)
        self.assertEqual(a.marker('log').read_text().count('Restart will be attempted'), 1)
        self.assertEqual(list(a.config.glob('.pct-*')), [])

    def test_percentage_form_round_trip_and_cli_reuse(self):
        a = self.a
        a.native_state(mdState='STARTED')
        a.configure({'parityProblemPlusStartPercent': '2', 'parityProblemPlusEndPercent': '6'})
        request = {'parityProblemPlusType': 'percent', 'parityProblemPlusStartSector': '20',
                   'parityProblemPlusEndSector': '100', 'parityProblemPlusStartPercent': '1.',
                   'parityProblemPlusEndPercent': '5.', 'parityProblemPlusCorrect': '0'}
        before = a.host.cfg.read_bytes()
        for value in ('5..', '5.' + '0' * 39):
            invalid = dict(request, parityProblemPlusEndPercent=value)
            a.host.command('partial', expected_status=1, arguments=(json.dumps(invalid),))
            self.assertEqual(a.host.cfg.read_bytes(), before)
            self.assertFalse((a.root/'mdcmd-calls').exists())
        a.host.command('partial', arguments=(json.dumps(request),))
        state = json.loads(a.marker('partial').read_text())
        self.assertEqual((state['startSector'], state['endSector']), (16, 100))
        a.native_state(mdResyncPos=50)
        a.host.command('monitor')
        page = a.render('Parity.check.tuning.plus.problems.page')
        for edge, value in [('Start', '1'), ('End', '5')]:
            key = 'parityProblemPlus' + edge + 'Percent'
            self.assertIn(f'{key}="{value}"', a.host.cfg.read_text())
            self.assertRegex(page, fr'name="{key}"\s+value="{value}"')
        a.host.command('partial')
        state = json.loads(a.marker('partial').read_text())
        self.assertEqual((state['startSector'], state['endSector']), (16, 100))
        self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect 16\nnocheck\ncheck nocorrect 16\n')
