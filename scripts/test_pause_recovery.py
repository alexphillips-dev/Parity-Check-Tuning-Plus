"""Pause ownership across overlapping blockers and delayed native metadata."""
import json
import os
import shutil
import time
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

    def test_background_release_uses_current_smart_limit_for_heat_ownership(self):
        for limit, reading, hold in [(50,44,False), (0,50,False), (37,34,True)]:
            with self.subTest(limit=limit):
                a = self.fixture()
                worker = a.backup_task()
                a.host.command('monitor')
                self.assert_commands(a, 'nocheck PAUSE')
                worker.unlink()
                a.disk(reading)
                (a.root/'boot/config/smart-one.cfg').write_text(f'[fixture-disk]\nhotTemp={limit}\n')
                a.host.command('monitor')
                self.assertEqual(a.marker('hot').exists(), hold)
                if hold:
                    a.disk(32)
                    a.host.command('monitor')
                    self.assert_commands(a, 'nocheck PAUSE')
                    a.disk(29)
                    a.host.command('monitor')
                self.assert_commands(a, 'nocheck PAUSE', 'check resume')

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

    def test_stop_before_next_monitor_pins_only_the_dispatched_pause(self):
        for marker, changed, expected in [('hot', False, 'heat'), ('backup', False, 'backup'),
                                          ('window-pause', False, 'window'), ('hot', True, 'manual')]:
            with self.subTest(marker=marker, superseded=changed):
                a = self.delayed_pause(marker)
                a.configure({'parityTuningPlusRestart':'1'})
                a.native_state(sbSynced2=1793700600)
                dispatch = a.root/'var/run/parity.check.tuning.plus.mdcmd.lock'
                if changed:
                    dispatch.write_text('pause-'+'f'*32)
                a.command_hook('stopping')
                self.assertIn('pauseOwner='+expected+'\n', a.marker('restart').read_text())
                if not changed:
                    pinned = json.loads(a.marker(marker).read_text())
                    self.assertEqual(pinned['pausedAt'], 1793700600)
                    self.assertNotIn('dispatch', pinned)
                a.native_state(mdState='STOPPED', mdResync=0, mdResyncPos=0)
                a.command_hook('stopped')
                dispatch.unlink(missing_ok=True)
                a.host.simulate_kernel()
                a.native_state(mdState='STARTED')
                a.command_hook('started')
                self.assertEqual(json.loads(a.marker('restart-result').read_text())['outcome'], 'restarted')
                status = json.loads(a.host.command('status', arguments=('--json',)))
                self.assertEqual((status['state'], status['pause_owner']), ('paused', expected))
                a.disk(30)
                if marker == 'backup':
                    (a.root/'tmp/appdata.backup/running').unlink()
                if expected == 'window':
                    a.command_hook('resume')
                a.host.command('monitor')
                commands = ['nocheck PAUSE', 'check nocorrect 200', 'nocheck PAUSE']
                if not changed:
                    commands.append('check resume')
                self.assert_commands(a, *commands)

    def test_cooling_ends_thermal_wait_during_backup_and_closed_window(self):
        a = self.fixture()
        a.configure({'parityTuningPlusManual':'1','parityTuningPlusFrequency':'1'})
        a.disk(43)
        a.host.command('monitor')
        worker = a.backup_task()
        for temp, hot in [(43, True), (40, True), ('N/A', True), (37, False), (30, False)]:
            a.disk(temp)
            a.host.command('monitor')
            status = json.loads(a.host.command('status', arguments=('--json',)))
            self.assertEqual(status['pause_owner'], 'heat')
            reasons = {'backup','window'} | ({'heat'} if hot else set())
            self.assertEqual(set(status['blockers']), reasons)
            self.assertEqual(set(json.loads(a.marker('waits').read_text())['blockers']), reasons)
        worker.unlink()
        a.host.command('monitor')
        self.assertEqual(json.loads(a.marker('waits').read_text())['blockers'], ['window'])
        self.assert_commands(a, 'nocheck PAUSE')
        a.command_hook('resume')
        self.assert_commands(a, 'nocheck PAUSE', 'check resume')

    def test_excessive_heat_reminder_is_once_per_pause_even_after_late_poll(self):
        a = self.fixture()
        native = a.root/'usr/local/emhttp/webGui/scripts/notify'
        a.host.write(native, '#!/bin/sh\nprintf "%s\\n" "$*" >> "$PCT_PLUS_FIXTURE/notices"\n')
        native.chmod(0o755)
        with (a.root/'boot/config/plugins/dynamix/dynamix.cfg').open('a') as cfg:
            cfg.write('\n[notify]\nsystem="1"\n')
        for expected, (temp, minutes) in enumerate([(43, 32), (40, 32), (43, 90)], 1):
            a.disk(43)
            a.host.command('monitor')
            hot = a.marker('hot')
            self.assertFalse(json.loads(hot.read_text()).get('heatReminded'))
            a.disk(temp)
            stamp = time.time() - minutes * 60
            os.utime(hot, (stamp, stamp))
            for _ in range(2):
                a.host.command('monitor')
            self.assertTrue(json.loads(hot.read_text())['heatReminded'])
            self.assertEqual((a.root/'notices').read_text().count('above resume temperature threshold'), expected)
            a.disk(37)
            a.host.command('monitor')
            self.assertFalse(hot.exists())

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
