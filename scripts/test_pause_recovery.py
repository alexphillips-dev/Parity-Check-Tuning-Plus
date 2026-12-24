"""Pause ownership across overlapping blockers and delayed native metadata."""
import json
import os
import shutil
import unittest

import test_audit


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class PauseRecovery(unittest.TestCase):
    def fixture(self, running=True):
        audit = test_audit.Audit()
        self.addCleanup(audit.doCleanups)
        audit.setUp()
        audit.active(running)
        audit.enable_history_scaling()
        audit.disk(30)
        audit.configure({'parityTuningPlusHeat': '1'})
        audit.host.simulate_kernel()
        return audit

    def assert_commands(self, audit, *commands):
        path = audit.root/'mdcmd-calls'
        self.assertEqual(path.read_text().splitlines() if path.exists() else [], list(commands))
        speed = int(bool(commands) and commands[-1] == 'check resume')
        self.assertIn(f'mdResync="{speed}"', (audit.root/'var/local/emhttp/var.ini').read_text())

    def test_heat_during_background_pause_must_clear_resume_threshold(self):
        for task in ('backup', 'mover'):
            for first in ('task', 'heat', 'both'):
                with self.subTest(task=task, first=first):
                    a = self.fixture()
                    if first == 'heat':
                        a.disk(43)
                        a.host.command('monitor')
                    if task == 'backup':
                        worker = a.backup_task()
                    else:
                        worker = a.root/'var/run/mover.pid'
                        a.host.write(worker, '711\n')
                        a.host.write(a.root/'proc/711/cmdline', '/usr/local/sbin/mover\0')
                    if first == 'task':
                        a.host.command('monitor')
                    a.disk(43)
                    a.host.command('monitor')
                    self.assertTrue(a.marker('hot').is_file())
                    worker.unlink()
                    a.disk(40)
                    a.host.command('monitor')
                    self.assert_commands(a, 'nocheck PAUSE')
                    a.disk(37)
                    a.host.command('monitor')
                    self.assert_commands(a, 'nocheck PAUSE', 'check resume')
                    self.assertFalse(a.marker('hot').exists())

    def test_heat_and_backup_leave_manual_and_unowned_pauses_alone(self):
        for manual in (False, True):
            with self.subTest(manual=manual):
                a = self.fixture(running=manual)
                if manual:
                    a.host.command('pause')
                worker = a.backup_task()
                a.disk(43)
                a.host.command('monitor')
                self.assertFalse(a.marker('hot').exists())
                worker.unlink()
                a.disk(37)
                a.host.command('monitor')
                self.assert_commands(a, *(['nocheck PAUSE'] if manual else []))

    def delayed_pause(self, owner):
        a = self.fixture()
        command = a.root/'usr/local/sbin/mdcmd'
        publish = "str(max(int(state['sbSynced'])+600,int(state['sbSynced2'])+1))"
        self.assertIn(publish, command.read_text())
        command.write_text(command.read_text().replace(publish, "'0'"))
        if owner == 'window-pause':
            a.configure({'parityTuningPlusManual': '1', 'parityTuningPlusFrequency': '1'})
            a.command_hook('pause')
        else:
            if owner == 'backup':
                a.backup_task()
            else:
                a.disk(43)
            a.host.command('monitor')
        self.assert_commands(a, 'nocheck PAUSE')
        self.assertEqual(json.loads(a.marker(owner).read_text())['pausedAt'], 0)
        return a

    def test_delayed_timestamp_rebinds_only_once_and_resumes(self):
        for owner in ('backup', 'hot', 'window-pause'):
            with self.subTest(owner=owner):
                a = self.delayed_pause(owner)
                if owner == 'hot':
                    os.utime(a.marker(owner), (1793700600, 1793700600))
                a.native_state(sbSynced2=1793700600)
                a.host.command('monitor')
                self.assert_commands(a, 'nocheck PAUSE')
                self.assertEqual(json.loads(a.marker(owner).read_text())['pausedAt'], 1793700600)
                if owner == 'backup':
                    (a.root/'tmp/appdata.backup/running').unlink()
                elif owner == 'hot':
                    self.assertEqual(json.loads(a.marker(owner).read_text())['heatSince'], 1793700600)
                    a.disk(37)
                else:
                    a.command_hook('resume')
                a.host.command('monitor')
                self.assert_commands(a, 'nocheck PAUSE', 'check resume')
                self.assertFalse(a.marker(owner).exists())

    def test_delayed_timestamp_cannot_claim_a_different_or_manual_pause(self):
        for change in ('position', 'operation', 'dispatch', 'missing-dispatch', 'manual', 'second-stamp'):
            with self.subTest(change=change):
                a = self.delayed_pause('hot')
                if change == 'position':
                    a.native_state(mdResyncPos=101)
                elif change == 'operation':
                    a.native_state(sbSynced=1793700100)
                elif change == 'dispatch':
                    (a.root/'var/run/parity.check.tuning.plus.mdcmd.lock').write_text('pause-' + 'a' * 32)
                elif change == 'missing-dispatch':
                    (a.root/'var/run/parity.check.tuning.plus.mdcmd.lock').unlink()
                elif change == 'manual':
                    a.host.command('pause')
                else:
                    a.native_state(sbSynced2=1793700500)
                    a.host.command('monitor')
                a.native_state(sbSynced2=1793700600)
                a.disk(37)
                a.host.command('monitor')
                self.assert_commands(a, 'nocheck PAUSE')
