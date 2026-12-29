"""Exercise native command correlation and monitor safety in an isolated array."""
import json
import os
import shutil
import subprocess
import unittest

from test_completion_safety import fixture


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class CoreSafety(unittest.TestCase):
    def test_hook_status_reports_unowned_backups_without_replacing_files(self):
        with fixture() as a:
            def hooks():
                return json.loads(a.host.command('status', arguments=('--json',)))['hooks']

            for name, location, target in [
                ('mdcmd', 'usr/local/sbin/mdcmd', '.mdcmd'),
                ('notify', 'usr/local/emhttp/webGui/scripts/notify', '.notify.php'),
                ('history', 'usr/local/emhttp/plugins/dynamix/include/ParityHistory.php', '.history.php'),
            ]:
                with self.subTest(hook=name):
                    hook = a.root/location
                    original = hook.with_name(hook.name+'.parity.check.tuning.plus.orig')
                    runtime = a.host.plugin/('parity.check.tuning.plus'+target)
                    runtime.chmod(0o755)
                    a.host.write(hook, 'native worker\n')
                    hook.chmod(0o755)
                    self.assertEqual(hooks()[name], 'native')
                    original.symlink_to(a.root/'missing')
                    self.assertEqual(hooks()[name], 'conflict')
                    original.unlink()
                    a.host.write(original, 'backup worker\n')
                    original.chmod(0o755)
                    self.assertEqual(hooks()[name], 'conflict')
                    self.assertEqual((hook.read_text(), original.read_text()), ('native worker\n', 'backup worker\n'))
                    hook.unlink()
                    self.assertEqual(hooks()[name], 'conflict')
                    hook.symlink_to(runtime)
                    self.assertEqual(hooks()[name], 'owned')
                    original.unlink()
                    self.assertEqual(hooks()[name], 'missing_backup')
                    hook.unlink()
            script = a.root/'usr/local/emhttp/plugins/dynamix/scripts/parity_history'
            a.host.write(script, 'history launcher\n')
            script.chmod(0o755)
            self.assertEqual(hooks()['history'], 'native')
            a.host.write(original, 'unclaimed legacy backup\n')
            self.assertEqual(hooks()['history'], 'conflict')

    def test_lifecycle_and_pending_operations_block_all_full_starts(self):
        with fixture() as a:
            a.native_state(mdState='STARTED', sbSynced=0)
            a.host.simulate_kernel()
            for marker in ('stopping', 'restart', 'partial', 'partial-uncertain'):
                a.marker(marker).touch()
                for mode in ('check', 'correct', 'nocorrect'):
                    a.host.command(mode, expected_status=1)
                self.assertFalse((a.root/'mdcmd-calls').exists())
                a.marker(marker).unlink()
            a.command_hook('stopping_array')
            a.command_hook('stopped')  # stale state still says STARTED
            self.assertTrue(a.marker('stopping').exists())
            a.native_state(mdState='STOPPED')
            a.command_hook('started')
            self.assertTrue(a.marker('stopping').exists())
            a.command_hook('stopped')
            self.assertFalse(a.marker('stopping').exists())
            a.native_state(mdState='STARTED')
            a.command_hook('started')
            a.host.command('nocorrect')
            self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check nocorrect\n')

    def test_stop_during_native_preparation_vetoes_write(self):
        with fixture() as a:
            wrapper, kernel = a.isolated_mdcmd()
            prefix = str(a.marker(''))
            a.host.write(a.root/'bin/php', '#!/bin/sh\ntouch "${PCT_PLUS_FULL_START_GUARD}stopping"\n')
            (a.root/'bin/php').chmod(0o755)
            env = dict(os.environ, PATH=str(a.root/'bin')+os.pathsep+os.environ['PATH'],
                       PCT_PLUS_INTERNAL_TRANSITION='1', PCT_PLUS_FULL_START_GUARD=prefix)
            result = subprocess.run(['bash', str(wrapper), 'check', 'correct'], env=env, timeout=10)
            self.assertEqual(result.returncode, 1)
            self.assertTrue(a.marker('stopping').is_file())
            self.assertFalse(kernel.exists())

    def test_superseded_resume_never_claims_replacement(self):
        for owner in ('manual-pause', 'backup'):
            with self.subTest(owner=owner), fixture() as a:
                a.active(False)
                a.disk(30)
                a.native_state(sbSynced2=1793700600)
                a.record_pause(owner)
                a.host.simulate_kernel()
                native = a.root/'usr/local/sbin/mdcmd'
                script = native.read_text().replace("os.environ.get('PCT_PLUS_START_ID','other')", "'superseded'")
                script = script.replace("state.update(mdResync='1',sbSynced=str(int(state['sbSynced'])+300)",
                                        "state.update(mdResyncPos='500',mdResync='1',sbSynced='1793790000'")
                native.write_text(script)
                a.host.command('resume', expected_status=1)
                self.assertEqual((a.root/'mdcmd-calls').read_text(), 'check resume\n')
                self.assertTrue(a.marker(owner).exists())
                self.assertFalse(a.marker('progress').exists())

    def test_impossible_active_observations_never_prove_completion(self):
        for bad in [dict(mdResyncPos=1050), dict(mdResyncSize=0), dict(mdResyncCorr=3),
                    dict(mdResyncAction=''), dict(mdResyncAction='unknown'),
                    dict(mdResyncAction='recon unknown'), dict(mdResyncAction='clear invalid')]:
            with self.subTest(bad=bad), fixture() as a:
                a.active()
                a.disk(30)
                a.enable_history_scaling()
                a.configure({'parityTuningPlusShutdown':'1'})
                a.native_state(**bad)
                a.host.command('monitor')
                self.assertFalse(a.marker('shutdown').exists())
                self.assertFalse(a.marker('progress').exists())
                a.host.command('correct', expected_status=1)
                self.assertFalse((a.root/'mdcmd-calls').exists())
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700600,
                               mdResyncSize=0, mdResyncAction='', mdResyncCorr=0)
                a.host.command('monitor')
                self.assertFalse((a.root/'shutdown-calls').exists())
                self.assertFalse(a.marker('history.overlay').exists())

    def test_missed_hook_cannot_lend_old_trigger_to_new_operation(self):
        for marker in ('scheduled', 'automatic'):
            with self.subTest(marker=marker), fixture() as a:
                a.active()
                a.disk(30)
                a.marker(marker).touch()
                a.configure({'parityTuningPlusScheduled':'0', 'parityTuningPlusAutomatic':'0'})
                a.host.command('monitor')
                self.assertIn(marker.upper()+'|', a.marker('progress').read_text())
                a.native_state(sbSynced=1793700900, mdResyncPos=60)
                status = lambda: json.loads(a.host.command('status', arguments=('--json',)))['trigger']
                self.assertEqual(status(), 'MANUAL')
                self.assertTrue(a.marker(marker).exists())
                a.host.command('monitor')
                self.assertEqual(status(), 'MANUAL')
                self.assertIn('MANUAL|', a.marker('progress').read_text())
                self.assertFalse(a.marker(marker).exists())
                a.native_state(sbSynced=1793701800, mdResyncPos=50)
                a.command_hook('mdcmd', 'crond', 'check', 'nocorrect', previous=1793700900)
                a.host.command('monitor')
                self.assertEqual(status(), 'SCHEDULED')
                self.assertIn('SCHEDULED|', a.marker('progress').read_text())

    def test_same_segment_manual_resume_requires_previous_pause(self):
        with fixture() as a:
            a.active()
            a.disk(30)
            a.host.command('monitor')
            a.host.command('monitor')
            self.assertNotIn('RESUME', a.marker('progress').read_text())
            a.native_state(mdResync=0, sbSynced2=1793700600, sbSyncExit=-4)
            a.host.command('monitor')
            a.native_state(mdResync=1, sbSynced2=0, sbSyncExit=0)
            a.host.command('monitor')
            a.host.command('monitor')
            self.assertEqual(a.marker('progress').read_text().count('RESUME (MANUAL)|'), 1)

    def test_invalid_saved_active_evidence_cannot_authorize_shutdown(self):
        with fixture() as a:
            a.arm_completion_shutdown()
            progress = a.marker('progress')
            bad = progress.read_text().replace('|100|1000|', '|1001|1000|')
            self.assertNotEqual(bad, progress.read_text())
            progress.write_text(bad)
            a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700600)
            a.host.command('monitor')
            self.assertFalse((a.root/'shutdown-calls').exists())
            self.assertFalse(a.marker('history.overlay').exists())
            self.assertEqual(progress.read_text(), bad)

    def test_running_peaks_all_triggers_and_journal_failure(self):
        for trigger, action, failed in [('scheduled', 'check P', False), ('automatic', 'check P', False),
                                        ('automatic', 'recon D1', False), ('manual', 'check P', True)]:
            with self.subTest(trigger=trigger, action=action, failed=failed), fixture() as a:
                a.marker(trigger).touch()
                # Keep the scheduled trigger but prevent the wall clock from
                # pausing the operation before the running samples are taken.
                a.configure({'parityTuningPlusScheduled':'0'})
                a.active()
                a.native_state(mdResyncAction=action)
                a.arm_completion_shutdown()
                self.assertIn('mdResync="1"', (a.root/'var/local/emhttp/var.ini').read_text())
                if failed:
                    lock = a.marker('completion.lock')
                    lock.unlink()
                    lock.mkdir()
                for n, errors in enumerate([7, 7, 2, 0], 2):
                    a.native_state(mdResyncPos=n*100, sbSyncErrs=errors)
                    a.host.command('monitor')
                    if failed and n == 3:
                        lock.rmdir()
                progress = a.marker('progress').read_text()
                self.assertEqual(progress.count('CHECKPOINT|'), 0 if failed else 1)
                self.assertNotIn('RESUME', progress)
                self.assertNotIn('Manually resumed', a.marker('log').read_text())
                if failed:
                    self.assertFalse(a.marker('shutdown').exists())
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600)
                a.host.command('monitor')
                self.assertFalse((a.root/'shutdown-calls').exists())
                saved, = json.loads(a.marker('history.overlay').read_text()).values()
                self.assertEqual(saved['report']['segments'][-1]['errors'], 7)
                fields = saved['row'].split('|')
                self.assertEqual((fields[4], fields[5], fields[-2]), ('7', action, '1'))

    def test_scheduled_error_peak_survives_counter_reset_and_resume(self):
        with fixture() as a:
            a.marker('scheduled').touch()
            a.configure({'parityTuningPlusScheduled':'0'})
            a.arm_completion_shutdown()
            a.native_state(mdResyncPos=200, sbSyncErrs=7)
            a.host.command('monitor')
            a.native_state(mdResync=0, sbSynced2=1793700600, sbSyncExit=-4, sbSyncErrs=0)
            a.host.command('monitor')
            a.native_state(mdResync=1, sbSynced=1793700900, sbSynced2=0, sbSyncExit=0)
            a.command_hook('mdcmd', 'emhttpd', 'check', 'resume')
            a.native_state(mdResyncPos=700, sbSyncErrs=2)
            a.host.command('monitor')
            a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600, sbSyncErrs=0)
            a.host.command('monitor')
            saved, = json.loads(a.marker('history.overlay').read_text()).values()
            self.assertEqual([s['errors'] for s in saved['report']['segments']], [7, 2])
            self.assertEqual(saved['row'].split('|')[4], '7')
            self.assertFalse((a.root/'shutdown-calls').exists())
