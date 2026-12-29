"""Repository audit regressions exercising isolated copies of actual runtime code."""
import json
import html
import re
import hashlib
import os
from datetime import datetime
from zoneinfo import ZoneInfo
from pathlib import Path
import shutil
import socket
import subprocess
import time
import unittest
import urllib.error
import urllib.request

import test_runtime
from build_package import ROOT, PLUGIN


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class Audit(unittest.TestCase):
    def setUp(self):
        self.host = test_runtime.Runtime('test_cli_name_catalog_and_log_brand')
        self.host.setUp()
        self.addCleanup(self.host.doCleanups)
        self.root = self.host.root
        self.config = self.host.config
        self.main = self.host.plugin/f'{PLUGIN}.php'
        # All potentially destructive commands and marker paths remain in this fixture.
        for path in self.host.plugin.glob('*.php'):
            text = path.read_text()
            for prefix in ['/sbin/', '/mnt/', '/var/run/', '/proc', '/tmp/appdata.backup/', '/tmp/ca.backup2/']:
                for quote in ['"', "'"]:
                    text = text.replace(quote+prefix, quote+self.root.as_posix()+prefix)
            text = text.replace('sleep (30);', 'usleep(1);').replace('loadVars(5)', 'loadVars(0)').replace('loadVars(10)', 'loadVars(0)').replace('loadVars(30)', 'loadVars(0)')
            text = text.replace('sleep ($sleepTime);', 'usleep(1);')
            text = text.replace('loadVars($attempt ? 1 : 0);', 'loadVars(); // fixture start poll')
            path.write_text(text)
        self.host.write(self.root/'sbin/shutdown', '#!/bin/sh\nprintf "%s\\n" "$*" >> "$PCT_PLUS_FIXTURE/shutdown-calls"\n')
        (self.root/'sbin/shutdown').chmod(0o755)
        self.host.write(self.root/'usr/local/sbin/mdcmd', '#!/bin/sh\necho "$PCT_PLUS_START_ID" > "$PCT_PLUS_FIXTURE/var/run/parity.check.tuning.plus.mdcmd.lock"\nprintf "%s\\n" "$*" >> "$PCT_PLUS_FIXTURE/mdcmd-calls"\n')
        (self.root/'usr/local/sbin/mdcmd').chmod(0o755)
        (self.root/'bin/mdcmd').symlink_to(self.root/'usr/local/sbin/mdcmd')

    def configure(self, values):
        with self.host.cfg.open('a') as file:
            for key,value in values.items():
                value=value.replace('"','\\"')
                file.write(f'{key}="{value}"\n')

    def active(self, running=True):
        path=self.root/'var/local/emhttp/var.ini'
        text=path.read_text().replace('mdState="STOPPED"','mdState="STARTED"').replace('mdResyncPos="0"','mdResyncPos="100"').replace('mdResyncAction="check"','mdResyncAction="check P"')
        path.write_text(text.replace('mdResync="0"',f'mdResync="{1 if running else 0}"'))

    def disk(self, temperature):
        self.host.write(self.root/'var/local/emhttp/disks.ini',f'[parity]\nname="parity"\nstatus="DISK_OK"\ntemp="{temperature}"\nsize="1000"\nhotTemp="45"\nmaxTemp="55"\nid="fixture-disk"\n')

    def backup_task(self):
        self.host.write(self.root/'boot/config/plugins/appdata.backup.plg','fixture')
        marker = self.root/'tmp/appdata.backup/running'
        self.host.write(marker, '712\n')
        worker = self.root/'usr/local/emhttp/plugins/appdata.backup/scripts/backup.php'
        self.host.write(self.root/'proc/712/cmdline',f'/usr/bin/php\0{worker}\0')
        return marker

    def marker(self, suffix):
        return self.config/f'{PLUGIN}.{suffix}'

    def native_state(self, **values):
        path = self.root/'var/local/emhttp/var.ini'
        fields = dict(line.split('=', 1) for line in path.read_text().splitlines())
        fields.update({key: json.dumps(str(value)) for key, value in values.items()})
        path.write_text(''.join(f'{key}={value}\n' for key,value in fields.items()))

    def dispatch_env(self, previous=0):
        (self.root/'var/run'/f'{PLUGIN}.mdcmd.lock').write_text('fixture')
        return dict(PCT_PLUS_DISPATCH='fixture',PCT_PLUS_PREVIOUS_START=str(previous))

    def command_hook(self, *arguments, previous=0):
        # Invoke generated schedule callbacks with their actual configuration revision.
        if arguments in [('pause',), ('resume',)] and self.marker('cron').is_file():
            token = re.search(r'"'+arguments[0]+r'" ([0-9a-f]{64}) ', self.marker('cron').read_text())
            if token:
                arguments += (token[1],)
        env = dict(os.environ, PCT_PLUS_FIXTURE=str(self.root), PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        if arguments[2:3]==('check',):
            env.update(self.dispatch_env(previous))
        result = subprocess.run(['php','-d','short_open_tag=1',str(self.main),*arguments],
                                env=env, capture_output=True, text=True, timeout=15)
        self.assertEqual((result.returncode, result.stderr), (0, ''), result.stdout + result.stderr)

    def record_pause(self, suffix):
        identity = {'start':1793700000, 'action':'check P', 'size':1000, 'correct':0}
        self.marker(suffix).write_text(json.dumps({'paused':identity, 'notified':False}))

    def enable_history_scaling(self):
        with (self.root/'usr/local/emhttp/webGui/include/Helpers.php').open('a') as file:
            file.write('\nfunction my_scale($value,&$unit,$precision){$unit="B";return (string)$value;}\n')

    def test_review_shutdown_requires_explicit_policy(self):
        self.disk(60)
        self.active()
        self.enable_history_scaling()
        with self.host.cfg.open('a') as file:
            file.write('parityTuningPlusHeatShutdown=yes\nparityTuningPlusShutdown=true\n')
        self.host.command('monitor')
        self.assertFalse((self.root/'shutdown-calls').exists())
        self.assertFalse(self.marker('shutdown').exists())
        for value in ['invalid','2']:
            self.configure({'parityTuningPlusHeatShutdown':value, 'parityTuningPlusShutdown':value})
            self.host.command('monitor')
            self.assertFalse((self.root/'shutdown-calls').exists())
            self.assertFalse(self.marker('shutdown').exists())

    def test_review_completion_errors_veto_shutdown(self):
        self.arm_completion_shutdown()
        self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600,sbSyncErrs=9)
        self.host.command('monitor')
        self.assertEqual(self.host.history_rows()[0].split('|')[4],'9')
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_review_late_native_evidence_vetoes_shutdown(self):
        for change in [
            """file_put_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE,str_replace('sbSyncErrs="0"','sbSyncErrs="5"',file_get_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE)));""",
            """file_put_contents(UNRAID_PARITY_HISTORY_FILE,'2026 Nov 03 11:00:00|3600|1000000|-5|9|check P|1000');"""
        ]:
            with self.subTest(change=change):
                a=Audit()
                a.setUp()
                try:
                    a.arm_completion_shutdown()
                    a.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600,sbSyncErrs=0)
                    delay="sendNotification(pctT('Array shutdown'), $msg, 'alert');\n    usleep(1);"
                    self.assertIn(delay,a.main.read_text())
                    a.main.write_text(a.main.read_text().replace(delay,delay+change))
                    a.host.command('analyze')
                    self.assertFalse((a.root/'shutdown-calls').exists())
                finally:
                    a.doCleanups()

    def test_review_critical_settings_and_failed_poweroff(self):
        self.disk(30)
        self.configure({'parityTuningPlusHeatShutdown':'1','parityTuningPlusHeatCritical':'3'})
        request={'parityTuningPlusHeatShutdown':'0','parityTuningPlusHeatCritical':''}
        self.host.command('apply-settings',arguments=(json.dumps(request),))
        self.assertIn('parityTuningPlusHeatCritical="3"',self.host.cfg.read_text())
        self.disk(60)
        self.host.command('monitor')
        self.assertFalse((self.root/'shutdown-calls').exists())
        request.update(parityTuningPlusHeatShutdown='1',parityTuningPlusHeatCritical='55')
        self.host.command('apply-settings',expected_status=1,arguments=(json.dumps(request),))
        self.configure(request)
        self.disk(30)
        self.host.command('monitor')
        self.assertFalse((self.root/'shutdown-calls').exists())
        self.disk(55)
        (self.root/'sbin/shutdown').write_text('#!/bin/sh\ntouch "$PCT_PLUS_FIXTURE/rejected"\nexit 1\n')
        self.host.command('monitor')
        self.assertTrue((self.root/'rejected').exists())
        self.assertFalse(self.marker('critical').exists())

    def test_review_partial_native_history_and_invalid_full_checks(self):
        self.start_assistant()
        self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600,sbSyncExit=0)
        self.host.command('monitor')
        log=self.root/'boot/config/parity-checks.log'
        data=('2026 Nov 03 11:00:00|3600|1000000|0|0|check P|1000\n'
              '2026 Nov 03 11:00:00|3600|1000000|0|0|check P|2000\n'
              '2026 Feb 31 12:00:00|60|1000000|0|0|check P|1000\n'
              '2026 Feb 28 12:00:00|60|1000000|0|0|check unknown|1000\n')
        log.write_text(data)
        rows=[json.loads(html.unescape(v)) for v in re.findall(r'data-record="([^"]+)"',self.render(f'{PLUGIN}.history.php'))]
        self.assertEqual(sorted((r['operation'],r['fullCheck']) for r in rows),
                         [('paritycheck',True),('partial',False),('unknown',False)])
        self.assertEqual(log.read_text(),data)

    def test_review_uncertain_partial_resume_never_stops_replacement_or_arms_power(self):
        self.configure({'parityTuningPlusShutdown':'1'})
        self.start_assistant()
        self.native_state(mdResync=0,mdResyncPos=50,sbSynced2=1793700600)
        self.host.command('monitor')
        self.native_state(mdResync=1,sbSynced=1793700900,sbSynced2=0,mdResyncPos=230)
        self.host.command('monitor')
        self.assertNotIn('nocheck',(self.root/'mdcmd-calls').read_text())
        self.assertFalse(self.marker('shutdown').exists())
        self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600)
        self.host.command('monitor')
        self.assertFalse(self.host.history_rows())
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_review_first_paused_rebuild_retains_segment(self):
        self.active(False)
        self.enable_history_scaling()
        self.disk(30)
        self.native_state(mdResyncAction='recon D1',sbSynced2=1793700600,sbSyncExit=-4,sbSyncErrs=8)
        for _ in range(2):
            self.host.command('monitor')
        self.native_state(mdResync=1,sbSynced=1793700900,sbSynced2=0,sbSyncExit=0,sbSyncErrs=0)
        self.command_hook('mdcmd','emhttpd','check','resume')
        self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600)
        self.host.command('monitor')
        fields=self.host.history_rows()[0].split('|')
        self.assertEqual((fields[1],fields[4],fields[-2]),('3300','8','2'))

    def test_review_tidy_interleaved_monitor_and_trigger_conflict(self):
        self.disk(30)
        self.command_hook('starting')
        self.native_state(mdState='STARTED')
        self.host.command('monitor')
        self.assertTrue(self.marker('tidy').exists())
        self.command_hook('array_started')
        self.active()
        self.command_hook('started')
        status=lambda: json.loads(self.host.command('status',arguments=('--json',)))['trigger']
        self.assertEqual(status(),'MANUAL')
        self.host.command('monitor')
        self.marker('scheduled').touch()
        self.assertEqual(status(),'MANUAL')
        self.assertTrue(self.marker('scheduled').exists())
        self.host.command('monitor')
        self.assertFalse(self.marker('scheduled').exists())

    def test_review_conflicting_triggers_agree_with_journal(self):
        self.active()
        self.disk(30)
        self.configure({'parityTuningPlusScheduled':'0'})
        for suffix in ('manual','scheduled'):
            self.marker(suffix).touch()
        self.host.command('monitor')
        records=self.marker('progress').read_text().splitlines()[1:]
        self.assertEqual([r.split('|')[0] for r in records],['SCHEDULED'])
        self.assertEqual(json.loads(self.host.command('status',arguments=('--json',)))['trigger'],'SCHEDULED')

    def test_review_restart_contradictions(self):
        for old,new in [('mdResync=0','mdResync=45000'),('pauseOwner=manual','pauseOwner=window'),
                        ('triggerType=MANUAL','triggerType=SCHEDULED'),('triggerType=MANUAL','triggerType=bad'),
                        ('mdResyncPos=100','mdResyncPos=80')]:
            with self.subTest(change=new):
                a=Audit()
                a.setUp()
                self.addCleanup(a.doCleanups)
                a.active()
                a.disk(30)
                a.host.simulate_kernel()
                a.configure({'parityTuningPlusRestart':'1','parityTuningPlusManual':'0','parityTuningPlusScheduled':'0'})
                a.host.command('pause')
                a.command_hook('stopping')
                restart=a.marker('restart')
                self.assertIn(old,restart.read_text())
                restart.write_text(restart.read_text().replace(old,new))
                a.native_state(mdState='STOPPED',mdResync=0,mdResyncPos=0)
                a.command_hook('stopped')
                a.native_state(mdState='STARTED')
                for event in ('starting','array_started','started','monitor'):
                    a.command_hook(event)
                state=json.loads(a.host.command('status',arguments=('--json',)))
                if new=='mdResyncPos=80':
                    self.assertEqual((state['state'],state['pause_owner']),('paused','manual'))
                else:
                    self.assertEqual(state['last_restart']['outcome'],'skipped')
                    self.assertEqual((a.root/'mdcmd-calls').read_text().strip().lower(),'nocheck pause')

    def test_review_pending_and_heat_blocker_status(self):
        self.native_state(mdState='STARTED',mdResync=1)
        status=lambda: json.loads(self.host.command('status',arguments=('--json',)))
        self.assertEqual(status()['state'],'unknown')
        self.configure({'parityTuningPlusHeat':'1'})
        self.disk('unknown')
        self.native_state(mdResync=0,mdResyncPos=100,mdResyncAction='check P')
        self.record_pause('backup')
        self.assertIn('heat',status()['blockers'])
        self.native_state(mdResyncAction='recon Q')
        self.assertEqual(status()['operation'],'paritysync')

    def test_review_calendar_validation_and_saved_preferences(self):
        self.disk(30)
        self.configure({'parityTuningPlusBackup':'1','parityTuningPlusScheduled':'1','parityTuningPlusResumeMinute':'17'})
        self.host.command('apply-settings',arguments=('{"parityTuningPlusMover":"1"}',))
        for key,value in [('Backup',1),('Scheduled',1),('ResumeMinute',17)]:
            self.assertIn(f'parityTuningPlus{key}="{value}"',self.host.cfg.read_text())
        request={'parityTuningPlusFrequency':'1','parityTuningPlusPauseCustom':'15 2 * * *'}
        for resume,valid in [('0 2 29 feb *',True),('0 2 30 feb *',False),('0 2 31 feb *',False),
                             ('0,15 2 * * *',False),('0 2 31 feb mon',True)]:
            request['parityTuningPlusResumeCustom']=resume
            original=[p.read_bytes() for p in (self.host.cfg,self.marker('cron'))]
            self.host.command('apply-settings',arguments=(json.dumps(request),),expected_status=0 if valid else 1)
            if not valid:
                self.assertEqual(original,[p.read_bytes() for p in (self.host.cfg,self.marker('cron'))])

    def test_review_wrapper_correlates_paused_driver_before_resume(self):
        self.start_assistant()
        wrapper,kernel=self.isolated_mdcmd()
        start=json.loads(self.marker('partial').read_text())['kernelStart']
        self.native_state(mdResyncPos=50,mdResync=0,sbSynced2=start+600,sbSyncExit=-4)
        before=(self.root/'var/local/emhttp/var.ini').read_text().replace('"','')
        self.native_state(mdResync=1,sbSynced=start+900,sbSynced2=0,sbSyncExit=0)
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        for previous in [start-1,start]:
            kernel.with_name('mdstat').write_text(before.replace(f'sbSynced={start}',f'sbSynced={previous}'))
            result=subprocess.run(['bash',str(wrapper),'check','resume'],env=env,text=True,capture_output=True,timeout=15)
            self.assertEqual((result.returncode,result.stderr),(0,''))
            self.assertEqual(kernel.read_text(),'check resume\n')
            state=json.loads(self.marker('partial').read_text())
            self.assertEqual(state['kernelStart'],start if previous!=start else start+900)
            self.assertEqual((state['startSector'],state['endSector']),(8,400))

    def test_review_critical_offset_uses_lowest_enabled_disk_limit(self):
        self.disk(35)
        with (self.root/'var/local/emhttp/disks.ini').open('a') as disks:
            disks.write('[cache]\nname="cache"\nstatus="DISK_OK"\ntemp="20"\nmaxTemp="40"\n'
                        '[cache2]\nname="cache2"\nstatus="DISK_OK"\ntemp="35"\nmaxTemp="0"\n')
        request={'parityTuningPlusHeatShutdown':'1','parityTuningPlusHeatCritical':'40'}
        self.host.command('apply-settings',expected_status=1,arguments=(json.dumps(request),))
        request['parityTuningPlusHeatCritical']='2'
        self.host.command('apply-settings',arguments=(json.dumps(request),))
        self.host.command('monitor')
        self.assertFalse((self.root/'shutdown-calls').exists())
        self.assertIn('parityTuningPlusHeatShutdown="1"',self.host.cfg.read_text())

    def test_review_partial_replaced_after_pause_uses_confirmed_new_start(self):
        self.start_assistant()
        self.native_state(mdResync=0,mdResyncPos=50,sbSynced2=1793700600)
        self.host.command('monitor')
        self.native_state(mdResync=1,sbSynced=1793700900,sbSynced2=0,mdResyncPos=230)
        self.command_hook('mdcmd','crond','check','nocorrect',previous=1793700000)
        self.assertFalse(self.marker('partial').exists())
        self.assertNotIn('nocheck',(self.root/'mdcmd-calls').read_text())
        self.assertEqual(json.loads(self.host.command('status',arguments=('--json',)))['trigger'],'SCHEDULED')

    def test_review_first_paused_scheduled_legacy_row_vetoes_shutdown(self):
        self.active(False)
        self.disk(30)
        self.enable_history_scaling()
        self.marker('scheduled').touch()
        self.configure({'parityTuningPlusScheduled':'0','parityTuningPlusShutdown':'1'})
        self.native_state(sbSynced2=1793700600,sbSyncExit=-4,sbSyncErrs=8)
        self.host.command('monitor')
        progress=self.marker('progress')
        rows=progress.read_text().splitlines(keepends=True)
        self.assertEqual([r.split('|')[0] for r in rows[1:]],['SCHEDULED','PAUSE'])
        progress.write_text(''.join(rows[:2]))
        self.native_state(mdResync=1,sbSynced=1793700900,sbSynced2=0,sbSyncExit=0,sbSyncErrs=0)
        self.command_hook('mdcmd','emhttpd','check','resume')
        self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600)
        self.host.command('monitor')
        fields=self.host.history_rows()[0].split('|')
        self.assertEqual((fields[1],fields[4],fields[-2]),('3300','8','2'))
        self.assertFalse((self.root/'shutdown-calls').exists())

    def arm_completion_shutdown(self):
        self.active()
        self.disk(30)
        self.enable_history_scaling()
        self.configure({'parityTuningPlusShutdown':'1'})
        self.host.simulate_kernel()
        self.host.command('monitor')
        self.assertTrue(self.marker('shutdown').exists())

    def test_cancel_cannot_trigger_completion_shutdown(self):
        self.arm_completion_shutdown()
        self.host.command('cancel')
        self.assertIn('|-4|', self.host.history_rows()[0])
        self.assertFalse((self.root/'shutdown-calls').exists())
        self.assertFalse(self.marker('shutdown').exists())

    def test_waits_for_terminal_metadata_and_keeps_later_cancellation(self):
        self.arm_completion_shutdown()
        self.native_state(mdResyncPos=0, mdResync=0, sbSynced2=0, sbSyncExit=0)
        self.host.command('monitor')
        self.assertTrue(self.marker('progress').exists())
        self.assertTrue(self.marker('shutdown').exists())
        self.assertEqual(self.host.history_rows(), [])
        self.assertFalse((self.root/'shutdown-calls').exists())
        self.native_state(sbSynced2=1793700600, sbSyncExit=-4)
        self.host.command('monitor')
        self.assertEqual(self.host.history_rows()[0].split('|')[3], '-4')
        self.assertFalse(self.marker('shutdown').exists())
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_completion_cannot_use_unobserved_replacement_run(self):
        self.arm_completion_shutdown()
        original = self.marker('progress').read_bytes()
        self.native_state(mdResyncPos=0, mdResync=0, sbSynced=1793701200, sbSynced2=1793701600)
        self.host.command('analyze')
        self.assertEqual(self.marker('progress').read_bytes(), original)
        self.assertEqual(self.host.history_rows(), [])
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_background_finish_revalidates_pause_after_notification(self):
        self.active(running=False)
        self.disk(30)
        self.configure({'parityTuningPlusBackground':'1'})
        self.record_pause('backup')
        owner = json.loads(self.marker('backup').read_text())
        self.marker('backup').write_text(json.dumps(dict(owner, notified=True)))
        self.host.simulate_kernel()
        cfg=self.root/'boot/config/plugins/dynamix/dynamix.cfg'
        with cfg.open('a') as file:
            file.write('\n[notify]\nsystem="1"\n')
        self.host.write(self.root/'usr/local/emhttp/webGui/scripts/notify', '''#!/bin/sh
sed -i 's/sbSynced="1793700000"/sbSynced="1793702000"/' "$PCT_PLUS_FIXTURE/var/local/emhttp/var.ini"
''')
        (self.root/'usr/local/emhttp/webGui/scripts/notify').chmod(0o755)
        self.host.command('monitor')
        self.assertIn('sbSynced="1793702000"',(self.root/'var/local/emhttp/var.ini').read_text())
        self.assertFalse((self.root/'mdcmd-calls').exists())

    def test_matching_successful_completion_still_requests_shutdown_once(self):
        self.arm_completion_shutdown()
        self.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700600, sbSyncExit=0)
        self.host.command('monitor')
        self.host.command('analyze')
        self.assertEqual((self.root/'shutdown-calls').read_text(), '-h -P now\n')

    def test_completion_shutdown_rejects_new_run_during_notification_delay(self):
        self.arm_completion_shutdown()
        self.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700600, sbSyncExit=0)
        php = 'file_put_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, str_replace(\'mdResyncPos="0"\', \'mdResyncPos="10"\', file_get_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE)));'
        delay = "sendNotification(pctT('Array shutdown'), $msg, 'alert');\n    "
        source = self.main.read_text()
        self.assertIn(delay+'usleep(1);', source)
        self.main.write_text(source.replace(delay+'usleep(1);', delay+php))
        self.host.command('analyze')
        self.assertIn('Shutdown aborted',self.marker('log').read_text())
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_completion_shutdown_requires_persisted_history(self):
        self.arm_completion_shutdown()
        self.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793700600, sbSyncExit=0)
        self.marker('history.overlay').mkdir()
        self.host.command('analyze')
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_completion_shutdown_never_borrows_previous_run_marker(self):
        self.arm_completion_shutdown()
        original = self.marker('shutdown').read_text()
        self.marker('progress').unlink()
        self.native_state(sbSynced=1793701000)
        self.host.command('monitor')
        self.assertNotEqual(self.marker('shutdown').read_text(), original)
        self.marker('shutdown').write_text(original)
        self.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793701600, sbSyncExit=0)
        self.host.command('analyze')
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_critical_heat_shutdown_is_independent_of_completion_shutdown(self):
        self.active()
        self.disk(60)
        self.configure({'parityTuningPlusHeatShutdown':'1','parityTuningPlusShutdown':'0'})
        self.host.command('monitor')
        self.assertEqual((self.root/'shutdown-calls').read_text(),'-h -P now\n')
        self.assertTrue((self.config/f'{PLUGIN}.critical').exists())

    def test_shutdown_temperature_monitoring_does_not_enable_pause_policy(self):
        self.active()
        self.disk(47)
        self.configure({'parityTuningPlusHeatShutdown':'1','parityTuningPlusHeat':'0'})
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_critical_temperature_covers_idle_stopped_partial_and_pool_disks(self):
        for state in ['idle','stopped','partial','pool']:
            with self.subTest(state=state):
                self.active()
                self.disk(60)
                self.configure({'parityTuningPlusHeatShutdown':'1','parityTuningPlusShutdown':'0'})
                var=self.root/'var/local/emhttp/var.ini'
                if state=='idle':var.write_text(var.read_text().replace('mdResyncPos="100"','mdResyncPos="0"'))
                if state=='stopped':var.write_text(var.read_text().replace('mdState="STARTED"','mdState="STOPPED"'))
                if state=='partial':(self.config/f'{PLUGIN}.partial').write_text('{"startSector":0,"endSector":2000,"correct":false}')
                else:(self.config/f'{PLUGIN}.partial').unlink(missing_ok=True)
                if state=='pool':
                    disks=self.root/'var/local/emhttp/disks.ini'
                    disks.write_text(disks.read_text().replace('[parity]','[cache]').replace('name="parity"','name="cache"'))
                (self.root/'shutdown-calls').unlink(missing_ok=True)
                self.host.command('monitor')
                self.assertTrue((self.root/'shutdown-calls').exists(),state)

    def test_temperature_pause_inherits_negative_per_disk_limit(self):
        self.active()
        self.disk(40)
        path=self.root/'var/local/emhttp/disks.ini'
        path.write_text(path.read_text().replace('hotTemp="45"','hotTemp="-1"'))
        self.configure({'parityTuningPlusHeat':'1'})
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())

    def test_marker_timestamp_records_creation_time(self):
        path=json.dumps(str(self.config/'audit-marker'))
        result=self.host.helper('(function(){createMarkerFile('+path+');return [file_get_contents('+path+'),date(PARITY_TUNING_PLUS_DATE_FORMAT)];})()')
        self.assertEqual(result[0],result[1])

    def test_shutdown_rechecks_saved_policy_before_power_command(self):
        self.active()
        self.disk(60)
        self.configure({'parityTuningPlusHeatShutdown':'1'})
        text=self.main.read_text().replace('usleep(1);', 'file_put_contents(PARITY_TUNING_PLUS_CFG_FILE, "parityTuningPlusHeatShutdown=0\\n");')
        self.main.write_text(text)
        self.host.command('monitor')
        self.assertFalse((self.root/'shutdown-calls').exists())

    def test_critical_shutdown_rechecks_smart_override_after_warning(self):
        self.disk(50)
        self.configure({'parityTuningPlusHeatShutdown':'1'})
        smart = self.root/'boot/config/smart-one.cfg'
        smart.write_text('[fixture-disk]\nmaxTemp="51"\n')
        delay = "sendNotification(pctT('Array shutdown'), $msg, 'alert');\n    usleep(1);"
        self.assertIn(delay, self.main.read_text())
        self.main.write_text(self.main.read_text().replace(delay, delay + '\n    file_put_contents('
            + json.dumps(str(smart)) + ', "[fixture-disk]\nmaxTemp=0\n");'))
        self.host.command('monitor')
        self.assertIn('maxTemp=0', smart.read_text(), 'Must reach the warning before disabling the limit')
        self.assertFalse((self.root/'shutdown-calls').exists())
        self.assertFalse(self.marker('critical').exists())

    def test_critical_shutdown_rechecks_native_disk_snapshot_after_warning(self):
        self.active()
        self.configure({'parityTuningPlusHeatShutdown':'1'})
        source = self.main.read_text()
        delay = "sendNotification(pctT('Array shutdown'), $msg, 'alert');\n    usleep(1);"
        disappearing = 'unlink(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE);'
        for reading, change in [
                ('30', None), ('*', None), ('60', None), ('unavailable', disappearing)]:
            with self.subTest(reading=reading):
                self.disk(60)
                target = self.root/'shutdown-calls'
                target.unlink(missing_ok=True)
                self.marker("critical").unlink(missing_ok=True)
                if change is None:
                    change = ("file_put_contents(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE, "
                              "str_replace('temp=\"60\"', 'temp=\"" + reading
                              + "\"', file_get_contents(PARITY_TUNING_PLUS_EMHTTP_DISKS_FILE)));")
                self.assertIn(delay, source)
                self.main.write_text(source.replace(delay, delay + '\n    ' + change))
                self.host.command('monitor')
                self.assertEqual(target.exists(), reading == '60')
                self.assertEqual(self.marker('critical').exists(), reading == '60')

    def test_declared_unraid_feature_version_boundaries(self):
        for version,expected in [('6.10.2',[False,False]),('6.10.3',[True,False]),('6.11.0',[True,True]),('7.2.0',[True,True])]:
            with self.subTest(version=version):
                self.host.write(self.root/'etc/unraid-version',f'version="{version}"\n')
                self.assertEqual(self.host.helper('[$parityTuningPlusStartStop,$parityTuningPlusSizeInHistory]'),expected)

    def test_restart_detects_removed_disk_assignments(self):
        self.disk(30)
        current=(self.root/'var/local/emhttp/disks.ini').read_text()
        snapshot=self.config/f'{PLUGIN}.disks'
        code='(function(){define("PARITY_TUNING_PLUS_DISKS_FILE",'+json.dumps(str(snapshot))+');require '+json.dumps(str(ROOT/'scripts/php_functions.php'))+';eval(pctFixtureFunctions('+json.dumps(str(self.main))+',["disksChanged"]));return disksChanged();})()'
        extra='[disk1]\nname="disk1"\nstatus="DISK_OK"\nsize="1000"\nid="removed-disk"\n'
        for old,now,expected in [(current,current,0),(current+extra,current,1),(current,current+extra,1),(current,current.replace('fixture-disk','replacement'),1),(current,current+'[cache]\nname="cache"\n',0),(current,'',1)]:
            with self.subTest(expected=expected,now=now):
                snapshot.write_text(old)
                (self.root/'var/local/emhttp/disks.ini').write_text(now)
                self.assertEqual(self.host.helper(code),expected)

    def test_custom_increment_window_survives_idle_and_only_schedule_changes_clear_it(self):
        self.active()
        var=self.root/'var/local/emhttp/var.ini'
        var.write_text(var.read_text().replace('mdResyncPos="100"','mdResyncPos="0"'))
        self.configure({'parityTuningPlusFrequency':'1'})
        self.host.command('config')
        self.command_hook('resume')
        marker=self.config/f'{PLUGIN}.increment'
        self.assertTrue(marker.exists())
        self.configure({'parityTuningPlusMonitorDefault':'23'})
        self.host.command('config')
        self.assertTrue(marker.exists())
        self.configure({'parityTuningPlusPauseCustom':'1 1 * * *'})
        self.host.command('config')
        self.assertFalse(marker.exists())

    def isolated_mdcmd(self):
        wrapper=self.root/'wrapper'
        kernel=self.root/'proc/mdcmd';kernel.parent.mkdir()
        lock=self.root/'var/run'/f'{PLUGIN}.mdcmd.lock';lock.parent.mkdir(parents=True, exist_ok=True)
        source=(self.host.plugin/f'{PLUGIN}.mdcmd').read_text()
        wrapper.write_text(source.replace('/proc/mdcmd',str(kernel)).replace('/proc/mdstat',str(kernel.with_name('mdstat')))
                           .replace('/usr/local/emhttp/',str(self.root)+'/usr/local/emhttp/')
                           .replace(f'/var/run/{PLUGIN}.mdcmd.lock',str(lock)))
        return wrapper,kernel

    def test_mdcmd_observer_reads_post_command_state_and_preserves_arguments(self):
        wrapper,kernel=self.isolated_mdcmd()
        self.host.write(self.root/'bin/ps','#!/bin/sh\ncase "$*" in *%c*) echo "   crond  ";; *) echo "   123  ";; esac\n')
        (self.root/'bin/ps').chmod(0o755)
        self.host.write(self.root/'bin/php','''#!/usr/bin/python3
import os,sys,json
from pathlib import Path
r=Path(os.environ['PCT_PLUS_FIXTURE'])
(r/'observer').write_text(json.dumps({'arguments':sys.argv[1:],'state':(r/'proc/mdcmd').read_text() if (r/'proc/mdcmd').exists() else ''}))
''')
        (self.root/'bin/php').chmod(0o755)
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        args=['check','nocorrect','literal name','*']
        result=subprocess.run(['bash',str(wrapper),*args],env=env,text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr)
        observed=json.loads((self.root/'observer').read_text())
        self.assertEqual(observed['state'],' '.join(args)+'\n')
        self.assertEqual(observed['arguments'][-4:],args)
        self.assertEqual(observed['arguments'][3],'crond')
        self.host.write(kernel.with_name('mdstat'), 'mdState=STARTED\nmdResync=0\nmdResyncPos=100\n'
            'sbSynced=1793702000\nsbSynced2=1793702100\nmdResyncAction=check P\nmdResyncSize=1000\nmdResyncCorr=0\n')
        rejected = subprocess.run(['bash',str(wrapper),'check','resume'], env=dict(env,
            PCT_PLUS_EXPECTED_NATIVE='STARTED|paused|1793700000|1793700100|check P|1000|0'),
            text=True, capture_output=True)
        self.assertEqual(rejected.returncode,1)
        self.assertEqual(kernel.read_text(),' '.join(args)+'\n')
        accepted = subprocess.run(['bash',str(wrapper),'check','resume'], env=dict(env,
            PCT_PLUS_EXPECTED_NATIVE='STARTED|paused|1793702000|1793702100|check P|1000|0'),
            text=True, capture_output=True)
        self.assertEqual(accepted.returncode,0,accepted.stderr)
        self.assertEqual(kernel.read_text(),'check resume\n')

    def test_native_schedule_survives_completion_and_history_reload(self):
        wrapper,kernel=self.isolated_mdcmd()
        self.host.write(self.root/'bin/ps', '''#!/bin/sh
case "$*" in
  *ppid=*) echo 123 ;;
  *"%c 123") echo "$GRANDPARENT" ;;
  *%c*) echo "$PARENT" ;;
esac
''')
        (self.root/'bin/ps').chmod(0o755)
        self.host.write(self.root/'bin/php',f'#!/bin/sh\nexec {shutil.which("php")} -d short_open_tag=1 "$@"\n')
        (self.root/'bin/php').chmod(0o755)
        self.active()
        self.disk(30)
        internal=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PARENT='crond',GRANDPARENT='init',
                      PCT_PLUS_INTERNAL_TRANSITION='1',PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        subprocess.run(['bash',str(wrapper),'check','nocorrect'],env=internal,timeout=10,check=True)
        self.assertFalse(self.marker('scheduled').exists())
        self.assertFalse(self.marker('progress').exists())
        kernel.with_name('mdstat').write_text('mdState=STARTED\nmdResync=0\nmdResyncPos=0\nsbSynced=1793690000\n')
        for parent,grandparent,trigger in [('sh','bash','manual'),('sh','crond','scheduled'),('crond','init','scheduled')]:
            with self.subTest(parent=parent,grandparent=grandparent):
                for name in ('scheduled','manual','progress'):
                    self.marker(name).unlink(missing_ok=True)
                env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PARENT=parent,GRANDPARENT=grandparent,
                         PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
                result=subprocess.run(['bash',str(wrapper),'check','nocorrect'],env=env,capture_output=True,text=True,timeout=10)
                self.assertEqual((result.returncode,result.stderr,kernel.read_text()),(0,'','check nocorrect\n'))
                self.assertTrue(self.marker(trigger).exists())
                self.assertIn(trigger.upper()+'|',self.marker('progress').read_text())
        # Reissuing a check against an already active run cannot create a new trigger.
        self.marker('scheduled').unlink()
        kernel.with_name('mdstat').write_text('mdState=STARTED\nmdResync=1\nmdResyncPos=100\nsbSynced=1793700000\n')
        original = self.marker('progress').read_bytes()
        result=subprocess.run(['bash',str(wrapper),'check','nocorrect'],env=dict(env,PARENT='sh',GRANDPARENT='bash'),
                              capture_output=True,text=True,timeout=10)
        self.assertEqual((result.returncode,result.stderr),(0,''))
        self.assertEqual(self.marker('progress').read_bytes(),original)
        self.assertFalse(self.marker('manual').exists())
        self.marker('scheduled').touch()
        # Complete the last observed start and reconcile it against Unraid's native record.
        self.command_hook('monitor')
        self.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600)
        log=self.root/'boot/config/parity-checks.log'
        raw='2026 Nov 03 11:00:00|3600|1000000|0|0|check P|1000\n'
        self.host.write(log,raw)
        self.assertIn('Not recorded',self.render(f'{PLUGIN}.history.php'))
        self.command_hook('monitor')
        self.assertIn('Scheduled Non-Correcting Parity-Check',self.marker('history.overlay').read_text())
        self.assertEqual(log.read_text(),raw)
        for _ in range(2):
            output=self.render(f'{PLUGIN}.history.php')
            self.assertEqual(output.count('data-record="'),1)
            self.assertIn('&quot;trigger&quot;:&quot;scheduled&quot;',output)
            self.assertIn('&quot;unraidVersions&quot;:[&quot;7.2.0&quot;]',output)

    def prepare_restart(self, position='100'):
        self.disk(30)
        self.host.write(self.root/'boot/config/parity-checks.log','2026 Nov 03 10:00:00|3600|1000000|-4|0|check P|1000\n')
        var=self.root/'var/local/emhttp/var.ini'
        var.write_text(var.read_text().replace('mdState="STOPPED"','mdState="STARTED"'))
        self.configure({'parityTuningPlusRestart':'1'})
        (self.config/f'{PLUGIN}.disks').write_text((self.root/'var/local/emhttp/disks.ini').read_text())
        (self.config/f'{PLUGIN}.tidy').write_text('tidy')
        (self.config/f'{PLUGIN}.restart').write_text(f'mdResync="0"\nmdResyncPos="{position}"\nmdResyncSize="1000"\nmdResyncAction="check P"\nmdResyncCorr="0"\ntriggerType="SCHEDULED"\n')
        header='type|date|time|sbSynced|sbSynced2|sbSyncErrs|sbSyncExit|mdState|mdResync|mdResyncPos|mdResyncSize|mdResyncCorr|mdResyncAction|Description\n'
        (self.config/f'{PLUGIN}.progress').write_text(header+'SCHEDULED|2026 Nov 03 10:00:00|1793700000|1793700000|0|0|0|STARTED|1|100|1000|0|check P|Scheduled Non-Correcting Parity-Check|\n')

    def test_restart_cannot_jump_ahead_of_stop_journal(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusRestart':'1'})
        self.host.command('monitor')
        self.command_hook('stopping')
        restart = self.marker('restart')
        self.assertIn('mdResyncPos=100\n', restart.read_text())
        self.native_state(mdState='STOPPED',mdResync=0,mdResyncPos=0,sbSynced2=1793700600)
        self.command_hook('stopped')
        self.native_state(mdState='STARTED')
        self.command_hook('starting')
        restart.write_text(restart.read_text().replace('mdResyncPos=100\n','mdResyncPos=900\n'))
        self.command_hook('started')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertNotEqual(json.loads(self.marker('restart-result').read_text())['outcome'],'restarted')

    def test_invalid_saved_restart_position_is_rejected_without_native_command(self):
        self.prepare_restart('not-a-position')
        self.host.command('started')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse((self.config/f'{PLUGIN}.restart').exists())

    def test_disabling_restart_policy_prevents_pending_restart(self):
        self.prepare_restart()
        self.configure({'parityTuningPlusRestart':'0'})
        self.host.command('started')
        self.assertFalse((self.root/'mdcmd-calls').exists())

    def test_history_cancel_cleanup_handles_missing_and_retains_other_runs(self):
        path=self.root/'boot/config/parity-checks.log'
        code = ('(function(){define("UNRAID_PARITY_HISTORY_FILE",'
                + json.dumps(str(path)) + ');require PARITY_TUNING_PLUS_EMHTTP_DIR . "/' + PLUGIN + '.history.store.php";'
                + 'require ' + json.dumps(str(ROOT/'scripts/php_functions.php'))
                + ';eval(pctFixtureFunctions(' + json.dumps(str(self.main))
                + ',["removeHistoryCancelEntry"]));removeHistoryCancelEntry(1793700000,null,"check P");'
                + 'return pctHistoryRows(UNRAID_PARITY_HISTORY_FILE);})()')
        self.assertEqual(self.host.helper(code), [])
        old='2026 Nov 01 10:00:00|3600|1|-4|0|check P|1000\n'
        path.write_text(old)
        self.assertEqual(self.host.helper(code), [old.strip()])
        matching='2026 Nov 03 11:00:00|3600|1|-4|0|check P|1000\n'
        new='2026 Nov 03 12:00:00|3600|1|0|0|check P|1000\n'
        path.write_text(old+matching)
        store = self.host.plugin/f'{PLUGIN}.history.store.php'
        text = store.read_text()
        point = '    $lock = @fopen('
        store.write_text(text.replace(point, '    file_put_contents(' + json.dumps(str(path)) + ','
                         + json.dumps(new) + ', FILE_APPEND | LOCK_EX);\n' + point, 1))
        self.assertEqual(self.host.helper(code), [old.strip(), new.strip()])
        self.assertEqual(path.read_text(), old+matching+new)
        successful=matching.replace('|-4|','|0|')
        path.write_text(successful)
        self.assertEqual(self.host.helper(code), [successful.strip()])

    def test_restart_does_not_cancel_an_existing_native_operation(self):
        self.prepare_restart()
        var=self.root/'var/local/emhttp/var.ini'
        var.write_text(var.read_text().replace('mdResyncPos="0"','mdResyncPos="100"'))
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        result=subprocess.run(['php','-d','short_open_tag=1',str(self.host.cli),'started'],env=env,text=True,capture_output=True,timeout=3)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse(self.marker('restart').exists())

    def test_failed_restart_start_does_not_announce_restart(self):
        self.prepare_restart()
        self.host.command('started')
        log=(self.config/f'{PLUGIN}.log').read_text()
        self.assertNotIn('Send notification: Array operation restarted',log)

    def test_restart_rejects_legacy_partial_state_even_without_marker(self):
        self.prepare_restart()
        path = self.marker('progress')
        path.write_text(path.read_text().replace('SCHEDULED|', 'PARTIAL|'))
        self.host.command('started')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse(self.marker('restart').exists())
        self.assertIn('PARTIAL|',self.marker('progress.save').read_text())

    def test_interrupted_assistant_check_never_restarts_without_its_bound(self):
        self.disk(30)
        self.configure({'parityTuningPlusRestart':'1','parityProblemPlusStartSector':'8','parityProblemPlusEndSector':'400'})
        self.native_state(mdState='STARTED', startMode='normal')
        self.host.simulate_kernel()
        self.host.command('partial')
        self.native_state(mdResyncPos=100)
        self.host.command('stopping')
        self.assertFalse(self.marker('restart').exists())
        self.native_state(mdState='STOPPED', mdResyncPos=0, mdResync=0)
        self.host.command('stopped')
        self.assertFalse(self.marker('partial').exists())
        self.native_state(mdState='STARTED')
        for event in ('starting','array_started','started','monitor'):
            self.host.command(event)
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 8\n')
        self.assertIn('PARTIAL|',self.marker('progress.save').read_text())

    def test_saved_rebuild_cannot_replace_native_rebuild_with_parity_check(self):
        self.prepare_restart()
        restart = self.marker('restart')
        restart.write_text(restart.read_text().replace('check P', 'recon D1'))
        progress = self.marker('progress')
        progress.write_text(progress.read_text().replace('check P', 'recon D1'))
        self.native_state(mdResyncAction='recon D1', mdResync=1, mdResyncPos=100)
        self.host.simulate_kernel()
        self.host.command('started')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertIn('mdResyncAction="recon D1"', (self.root/'var/local/emhttp/var.ini').read_text())
        self.assertNotIn('Send notification: Array operation restarted', self.marker('log').read_text())

    def test_restart_rejects_observed_check_with_different_native_action(self):
        self.prepare_restart()
        restart = self.marker('restart')
        restart.write_text(restart.read_text().replace('check P', 'check P Q'))
        progress = self.marker('progress')
        progress.write_text(progress.read_text().replace('check P|', 'check P Q|'))
        self.host.simulate_kernel()
        self.host.command('started')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 200\n')
        self.assertNotIn('Send notification: Array operation restarted', self.marker('log').read_text())
        self.assertFalse(self.marker('restart').exists())

    def test_scheduled_native_callback_keeps_explicit_trigger(self):
        self.active()
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        env.update(self.dispatch_env())
        result=subprocess.run(['php','-d','short_open_tag=1',str(self.host.cli),'mdcmd','crond','check','nocorrect'],env=env,text=True,capture_output=True,timeout=5)
        self.assertEqual((result.returncode,result.stderr),(0,''),result.stdout+result.stderr)
        self.assertTrue((self.config/f'{PLUGIN}.scheduled').exists())
        self.assertFalse((self.config/f'{PLUGIN}.manual').exists())

    def test_successful_restart_restores_saved_trigger(self):
        self.prepare_restart()
        self.configure({'parityTuningPlusScheduled':'0'})
        state=self.config/f'{PLUGIN}.restart'
        state.write_text(state.read_text().replace('mdResync="0"','mdResync="1"'))
        self.host.write(self.root/'usr/local/sbin/mdcmd','''#!/usr/bin/python3
from pathlib import Path
import os,sys
r=Path(os.environ['PCT_PLUS_FIXTURE'])
with (r/'mdcmd-calls').open('a') as f:f.write(' '.join(sys.argv[1:])+'\\n')
if sys.argv[1]=='check':
 p=r/'var/local/emhttp/var.ini'
 p.write_text(p.read_text().replace('mdResyncPos="0"','mdResyncPos="100"').replace('mdResync="0"','mdResync="1"').replace('mdResyncAction="check"','mdResyncAction="check P"'))
''')
        (self.root/'usr/local/sbin/mdcmd').chmod(0o755)
        self.host.command('started')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 200\n')
        self.assertIn('Scheduled Non-Correcting Parity-Check',(self.config/f'{PLUGIN}.log').read_text())

    def test_version_history_survives_array_restart(self):
        self.prepare_restart()
        self.enable_history_scaling()
        self.configure({'parityTuningPlusScheduled':'0'})
        restart = self.marker('restart')
        restart.write_text(restart.read_text().replace('mdResync="0"','mdResync="1"'))
        progress = self.marker('progress')
        progress.write_text(progress.read_text().replace('Parity-Check|','Parity-Check [Unraid 7.1.0]|'))
        self.native_state(sbSynced2=1793700900)
        self.host.simulate_kernel()
        self.host.command('started')
        self.assertIn('RESUME (RESTART)|',progress.read_text())
        self.host.command('cancel')
        entries = json.loads(self.marker('history.overlay').read_text())
        self.assertEqual([e['unraidVersions'] for e in entries.values() if 'row' in e],[['7.1.0','7.2.0']])

    def test_late_native_outcomes_reach_history_and_export_data(self):
        page = f'{PLUGIN}.history.php'
        self.render(page)
        self.disk(30)
        self.native_state(mdState='STARTED')
        self.host.simulate_kernel()
        self.host.command('nocorrect')
        self.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600,sbSyncExit=0)
        self.host.command('analyze')
        history = self.root/'boot/config/parity-checks.log'
        saved = self.marker('history.overlay').read_bytes()
        for status, errors, outcome in [(0,9,'errors'),(-4,0,'canceled'),(-5,2,'failed')]:
            with self.subTest(outcome=outcome):
                line = f'2026 Nov 03 11:00:00|3600|1000000|{status}|{errors}|check P|1000\n'
                history.write_text(line)
                row, = re.findall(r'data-record="([^"]+)"',self.render(page))
                record = json.loads(html.unescape(row))
                self.assertEqual((record['result'],record['errors'],record['status']),(outcome,errors,status))
                self.assertEqual(record['unraidVersions'],['7.2.0'])
                self.assertEqual(record['increments'],1)
                self.assertEqual(history.read_text(),line)
                self.assertEqual(self.marker('history.overlay').read_bytes(),saved)

    def test_versions_follow_active_segments_and_survive_history_reload(self):
        self.assertNotIn('data-record="', self.render(f'{PLUGIN}.history.php'))
        self.disk(30)
        self.native_state(mdState='STARTED')
        self.host.simulate_kernel()
        self.host.command('nocorrect')
        self.host.command('pause')
        os_release = self.root/'etc/unraid-version'
        os_release.write_text('version="7.4.0-rc1"\n')
        self.host.command('resume')
        self.host.command('cancel')
        overlay = self.marker('history.overlay')
        entries = json.loads(overlay.read_text())
        entry = next(iter(entries.values()))
        self.assertEqual(entry['unraidVersions'],['7.2.0','7.4.0-rc1'])
        self.assertNotIn('Unraid',entry['row'])
        os_release.write_text('version="7.5.0"\n')
        html = self.render(f'{PLUGIN}.history.php')
        self.assertIn('7.2.0 → 7.4.0-rc1',html)
        self.assertNotIn('7.5.0',html)
        for invalid in [None, ['7.2.0','bad-value'], {'x':'7.2.0'}, ['<script>bad()</script>']]:
            entry['unraidVersions'] = invalid
            overlay.write_text(json.dumps(entries))
            html = self.render(f'{PLUGIN}.history.php')
            self.assertIn('&quot;unraidVersions&quot;:null',html)
            self.assertNotIn('bad-value',html)
            self.assertNotIn('<script>bad()',html)

    def test_cli_check_honors_native_correction_setting(self):
        self.active()
        self.host.simulate_kernel()
        cfg=self.root/'boot/config/plugins/dynamix/dynamix.cfg'
        base=cfg.read_text()
        for setting,expected in [('NOCORRECT','check nocorrect\n'),('','check correct\n')]:
            with self.subTest(setting=setting):
                self.native_state(mdResyncPos=0,mdResync=0)
                self.marker('progress').unlink(missing_ok=True)
                cfg.write_text(base+f'write="{setting}"\n')
                (self.root/'mdcmd-calls').unlink(missing_ok=True)
                self.host.command('check')
                self.assertEqual((self.root/'mdcmd-calls').read_text(),expected)

    def test_failed_background_pause_does_not_claim_ownership_or_send_paused(self):
        self.active()
        self.disk(30)
        self.configure({'parityTuningPlusMover':'0','parityTuningPlusBackup':'1','parityTuningPlusBackground':'1'})
        self.backup_task()
        self.host.command('monitor')
        state=json.loads((self.config/f'{PLUGIN}.backup').read_text())
        self.assertFalse(state['paused'])
        self.assertNotIn('Send notification: Paused:',(self.config/f'{PLUGIN}.log').read_text())

    def test_failed_background_resume_retains_ownership_and_retries(self):
        self.active(running=False)
        self.disk(30)
        self.configure({'parityTuningPlusMover':'0','parityTuningPlusBackup':'1','parityTuningPlusBackground':'1'})
        marker=self.config/f'{PLUGIN}.backup'
        self.record_pause('backup')
        self.host.command('monitor')
        self.assertTrue(marker.exists())
        self.assertTrue(json.loads(marker.read_text())['paused'])
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text().count('check resume'),2)
        self.assertNotIn('Send notification: Resumed:',(self.config/f'{PLUGIN}.log').read_text())

    def test_failed_temperature_pause_does_not_claim_hot_pause(self):
        self.active()
        self.disk(50)
        self.configure({'parityTuningPlusHeat':'1'})
        self.host.command('monitor')
        self.assertFalse((self.config/f'{PLUGIN}.hot').exists())

    def test_failed_temperature_resume_keeps_hot_marker_for_retry(self):
        self.active(running=False)
        self.disk(30)
        self.configure({'parityTuningPlusHeat':'1'})
        marker=self.marker('hot')
        self.record_pause('hot')
        self.host.command('monitor')
        self.assertTrue(marker.exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check resume\n')

    def test_scheduled_resume_honors_thermal_handoff_then_resumes_after_cooling(self):
        self.active(running=False)
        self.disk(44)
        self.configure({'parityTuningPlusHeat':'1','parityTuningPlusManual':'1','parityTuningPlusFrequency':'1'})
        self.record_pause('backup')
        self.host.simulate_kernel()
        self.command_hook('resume')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertTrue(self.marker('hot').exists())
        self.assertFalse(self.marker('backup').exists())
        self.disk(30)
        self.command_hook('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check resume\n')
        self.assertFalse(self.marker('hot').exists())

    def test_ending_backup_cannot_resume_new_manual_pause(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.enable_history_scaling()
        task = self.backup_task()
        self.host.command('monitor')
        self.assertEqual(json.loads(self.marker('backup').read_text())['paused']['start'],1793700000)
        self.host.command('cancel')
        self.native_state(mdResyncPos=100, mdResync=0, sbSynced=1793700900, sbSynced2=0, sbSyncExit=0)
        task.unlink()
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'nocheck PAUSE\nnocheck cancel\n')
        self.assertFalse(self.marker('backup').exists())

    def test_stale_heat_owner_cannot_resume_new_manual_pause(self):
        self.active(running=False)
        self.disk(30)
        self.configure({'parityTuningPlusHeat':'1'})
        self.record_pause('hot')
        self.native_state(sbSynced=1793700900)
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse(self.marker('hot').exists())

    def test_native_cumulative_mode_stops_existing_cron_actions_and_removes_jobs(self):
        self.active()
        self.disk(30)
        self.configure({'parityTuningPlusManual':'1','parityTuningPlusFrequency':'1'})
        self.host.command('config')
        self.assertIn('"pause"', self.marker('cron').read_text())
        native = self.root/'boot/config/plugins/dynamix/dynamix.cfg'
        native.write_text(native.read_text().replace('cumulative="0"', 'cumulative="1"'))
        self.command_hook('pause')
        self.native_state(mdResync=0)
        self.command_hook('resume')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.host.command('updatecron')
        cron = self.marker('cron').read_text()
        self.assertNotIn('"pause"',cron)
        self.assertNotIn('"resume"',cron)
        self.assertIn('"monitor"',cron)
        self.assertIn('parityTuningPlusManual="1"',self.host.cfg.read_text())
        native.write_text(native.read_text().replace('cumulative="1"', 'cumulative="0"'))
        self.host.command('updatecron')
        self.assertIn('"pause"', self.marker('cron').read_text())

    def test_fahrenheit_hosts_show_fixed_celsius_offsets(self):
        native = self.root/'boot/config/plugins/dynamix/dynamix.cfg'
        native.write_text(native.read_text().replace('unit="C"', 'unit="F"'))
        rendered = self.render('Parity.check.tuning.plus.page')
        self.assertEqual(rendered.count('&deg;C'),3)
        self.assertNotIn('&deg;F',rendered)
        self.active()
        self.disk(40)
        self.configure({'parityTuningPlusHeat':'1','parityTuningPlusHeatHigh':'8'})
        self.host.simulate_kernel()
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'nocheck PAUSE\n')

    def test_syslog_popup_has_one_valid_language_attribute(self):
        helpers=self.root/'usr/local/emhttp/webGui/include/Helpers.php'
        with helpers.open('a') as file:file.write('\nfunction autov($path){echo $path;}\n')
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root))
        result=subprocess.run(['php','-d','short_open_tag=1',str(self.host.plugin/f'{PLUGIN}.entries.php')],env=env,text=True,capture_output=True)
        self.assertEqual((result.returncode,result.stderr),(0,''),result.stdout+result.stderr)
        self.assertEqual(result.stdout.count('lang='),1)

    def test_missing_host_state_is_safe_and_reload_updates_description(self):
        var=self.root/'var/local/emhttp/var.ini'
        original=var.read_text();var.unlink()
        self.assertIn('Native array state unavailable',self.host.command('status'))
        var.write_text(original)
        self.assertIn('Array not yet started',self.host.command('status'))
        updated=original.replace('mdState="STOPPED"','mdState="STARTED"').replace('mdResyncPos="0"','mdResyncPos="100"').replace('mdResyncAction="check"','mdResyncAction="check P"')
        code='(function(){file_put_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE,'+json.dumps(updated)+');loadVars();global $parityTuningPlusDescription;return $parityTuningPlusDescription;})()'
        self.assertIn('Parity-Check',self.host.helper(code))

    def poll_states(self, *states):
        # Deliver snapshots in order at the existing poll boundary, without wall-clock sleeps.
        var = self.root/'var/local/emhttp/var.ini'
        original = var.read_text()
        snapshots = []
        for state in states:
            var.write_text(original)
            self.native_state(**state)
            snapshots.append(var.read_text())
        var.write_text(original)
        hook = ('$samples = '+json.dumps(snapshots)+'; if (isset($samples[$attempt])) '
                'file_put_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, $samples[$attempt]); loadVars();')
        self.main.write_text(self.main.read_text().replace('loadVars(); // fixture start poll',hook))

    def test_canceled_start_cannot_claim_later_manual_check(self):
        self.native_state(mdState='STARTED',mdResyncAction='check P',sbSynced=1793690000,sbSynced2=1793691000)
        self.poll_states({},dict(sbSynced=1793700000,sbSynced2=1793700001,sbSyncExit=-4),
                         dict(sbSynced=1793700002,sbSynced2=0,mdResync=4096,mdResyncPos=1))
        self.command_hook('mdcmd','crond','check','nocorrect',previous=1793690000)
        self.assertFalse(self.marker('scheduled').exists())
        self.assertFalse(self.marker('progress').exists())

    def test_real_wrapper_and_monitor_do_not_compete_for_scheduled_start(self):
        self.disk(30)
        self.native_state(mdState='STARTED',sbSynced=1793690000,sbSynced2=1793691000)
        wrapper,kernel=self.isolated_mdcmd()
        kernel.with_name('mdstat').write_text('mdState=STARTED\nmdResync=0\nmdResyncPos=0\nsbSynced=1793690000\n')
        self.host.write(self.root/'bin/ps','#!/bin/sh\necho crond\n')
        # Hold the callback after the kernel write, before PHP has a chance to record ownership.
        self.host.write(self.root/'bin/php',f"""#!/bin/sh
if [ "$3" = mdcmd ]; then
  touch "$PCT_PLUS_FIXTURE/pending"
  sleep 1
fi
exec {shutil.which('php')} -d short_open_tag=1 "$@"
""")
        for name in ('ps','php'):
            (self.root/'bin'/name).chmod(0o755)
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        with subprocess.Popen(['bash',str(wrapper),'check','nocorrect'],env=env,text=True,
                              stdout=subprocess.PIPE,stderr=subprocess.PIPE) as observer:
            for _ in range(300):
                if (self.root/'pending').exists(): break
                time.sleep(.01)
            self.assertTrue((self.root/'pending').exists())
            self.native_state(mdResync=1024,mdResyncPos=1,mdResyncAction='check P',sbSynced=1793700000,sbSynced2=0)
            self.host.command('monitor')
            _,err=observer.communicate(timeout=5)
            self.assertEqual((observer.returncode,err),(0,''))
        self.assertTrue(self.marker('scheduled').is_file())
        self.assertFalse(self.marker('manual').exists())
        rows=self.marker('progress').read_text().splitlines()[1:]
        self.assertEqual([row.split('|')[0] for row in rows],['SCHEDULED'])
        self.assertEqual(kernel.read_text(),'check nocorrect\n')

    def test_observer_loses_dispatch_before_final_assignment(self):
        self.active()
        self.disk(30)
        boundary='$journal = pctCompletionLock(PARITY_TUNING_PLUS_BOOT_DIR);'
        source=self.main.read_text()
        self.assertEqual(source.count(boundary),1)
        self.main.write_text(source.replace(boundary,"file_put_contents(PCT_PLUS_MDCMD_LOCK,'replacement'); "+boundary))
        self.command_hook('mdcmd','crond','check','nocorrect')
        for name in ('manual','scheduled','progress'):
            self.assertFalse(self.marker(name).exists())

    def test_critical_protection_precedes_pending_observer_wait(self):
        import fcntl
        self.active()
        self.disk(60)
        self.configure({'parityTuningPlusHeatShutdown':'1','parityTuningPlusShutdown':'0'})
        with (self.root/'var/run'/f'{PLUGIN}.mdcmd.lock.observing').open('w') as pending:
            fcntl.flock(pending,fcntl.LOCK_SH)
            self.host.command('monitor')
        self.assertEqual((self.root/'shutdown-calls').read_text(),'-h -P now\n')

    def test_repeated_cron_observer_preserves_manual_journal_and_history(self):
        self.disk(30)
        self.enable_history_scaling()
        self.native_state(mdState='STARTED')
        self.host.simulate_kernel()
        self.host.command('nocorrect')
        journal = self.marker('progress').read_bytes()
        self.command_hook('mdcmd','crond','check','nocorrect')
        self.assertEqual(self.marker('progress').read_bytes(),journal)
        self.assertEqual(json.loads(self.host.command('status',arguments=['--json']))['trigger'],'MANUAL')
        self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600)
        self.host.command('analyze')
        self.assertIn('Manual Non-Correcting', self.host.history_rows()[0])

    def test_staggered_start_records_final_metadata_and_history(self):
        for field,early in [('mdResyncAction',''),('mdResyncAction','check'),('mdResyncCorr',1),
                            ('mdResyncSize',0),('mdResyncSize',8),('sbSynced2',1793691000)]:
            with self.subTest(field=field,early=early):
                case=Audit(self._testMethodName)
                case.setUp()
                try:
                    case.disk(30)
                    case.enable_history_scaling()
                    case.native_state(mdState='STARTED',sbSynced=1793690000,sbSynced2=1793691000)
                    final=dict(sbSynced=1793700000,sbSynced2=0,mdResyncPos=10,mdResync=4096,
                               mdResyncSize=1000,mdResyncAction='check P',mdResyncCorr=0)
                    transient={**final,field:early}
                    case.poll_states(transient,transient,final)
                    self.assertIn('Manual Non-Correcting Parity-Check started',case.host.command('check'))
                    self.assertEqual((case.root/'mdcmd-calls').read_text(),'check nocorrect\n')
                    record=case.marker('progress').read_text().splitlines()[1].split('|')
                    self.assertEqual(record[10:13],['1000','0','check P'])
                    case.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600)
                    case.host.command('analyze')
                    entry=next(iter(json.loads(case.marker('history.overlay').read_text()).values()))
                    self.assertEqual(entry['unraidVersions'],['7.2.0'])
                    self.assertIn('Manual Non-Correcting Parity-Check',entry['row'])
                finally:
                    case.doCleanups()

    def test_unsettled_check_cannot_claim_trigger_or_journal(self):
        self.native_state(mdState='STARTED',mdResyncPos=100,mdResync=4096,mdResyncAction='check P')
        for values in [dict(mdResyncSize=0),dict(mdResyncSize=50),dict(mdResyncCorr=1),dict(sbSynced2=1793700002)]:
            with self.subTest(values=values):
                self.native_state(**dict({'mdResyncSize':1000,'mdResyncCorr':0,'sbSynced2':0},**values))
                self.command_hook('mdcmd','crond','check','nocorrect')
                self.assertFalse(self.marker('scheduled').exists())
                self.assertFalse(self.marker('progress').exists())

    def test_trigger_write_failure_warns_without_losing_journal(self):
        self.disk(30)
        self.host.simulate_kernel()
        self.native_state(mdState='STARTED')
        self.marker('manual').mkdir()
        self.assertIn('Check running. Plus could not initialize tracking.',self.host.command('nocorrect'))
        self.assertIn('MANUAL|',self.marker('progress').read_text())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect\n')

    def test_settled_read_check_fallback_is_preserved(self):
        self.native_state(mdState='STARTED')
        self.poll_states(dict(mdResyncPos=1,mdResync=1024,mdResyncAction='check'))
        self.assertIn('Manual Read-Check started',self.host.command('correct'))
        self.assertIn('|check|',self.marker('progress').read_text())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check correct\n')

    def test_start_tracking_failure_warns_and_monitor_recovers_without_restart(self):
        self.disk(30)
        self.host.simulate_kernel()
        self.native_state(mdState='STARTED')
        lock=self.marker('completion.lock')
        lock.mkdir()
        output=self.host.command('nocorrect')
        self.assertIn('Parity-Check started',output)
        self.assertIn('Check running. Plus could not initialize tracking.',output)
        self.assertTrue(self.marker('manual').is_file())
        self.assertFalse(self.marker('progress').exists())
        lock.rmdir()
        self.host.command('monitor')
        self.assertEqual(self.marker('progress').read_text().count('MANUAL|'),1)
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect\n')

    def test_start_reports_failed_cron_activation(self):
        self.disk(30)
        self.host.simulate_kernel()
        self.native_state(mdState='STARTED')
        (self.root/'usr/local/sbin/update_cron').write_text('#!/bin/sh\nexit 1\n')
        self.assertIn('Check running. Plus could not initialize tracking.',self.host.command('check'))
        self.assertTrue(self.marker('progress').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect\n')

    def test_delayed_cli_and_cron_start_wait_for_verified_progress(self):
        self.disk(30)
        self.native_state(mdState='STARTED',mdResyncAction='check P',mdResync=4000)
        pending = (self.root/'var/local/emhttp/var.ini').read_text()
        self.native_state(mdResyncPos=128)
        running = (self.root/'var/local/emhttp/var.ini').read_text()
        original = self.main.read_text()
        for source, delay in [('manual',7), ('scheduled',30)]:
            with self.subTest(source=source):
                for suffix in ['progress','manual','scheduled','cron']:
                    self.marker(suffix).unlink(missing_ok=True)
                # CLI is idle until the single simulated native write.
                (self.root/'var/local/emhttp/var.ini').write_text(pending)
                if source == 'manual':
                    self.native_state(mdResync=0)
                hook = ('if ($attempt === 0) file_put_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, '+json.dumps(pending)+');'
                        'if ($attempt === '+str(delay)+') file_put_contents(PARITY_TUNING_PLUS_EMHTTP_VAR_FILE, '+json.dumps(running)+');'
                        'loadVars();')
                self.main.write_text(original.replace('loadVars(); // fixture start poll',hook))
                if source == 'manual':
                    output = self.host.command('check')
                    self.assertIn('Using scheduled correction setting: Non-Correcting',output)
                    self.assertIn('Manual Non-Correcting Parity-Check started',output)
                else:
                    self.command_hook('mdcmd','crond','check','NOCORRECT')
                self.assertTrue(self.marker(source).exists())
                self.assertEqual(self.marker('progress').read_text().count(source.upper()+'|'),1)
                self.assertIn('*/6 ',self.marker('cron').read_text())
                self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect\n')

    def test_check_rejection_timeout_and_unrelated_native_run(self):
        self.configure({'parityTuningPlusLogging':'1'})
        self.native_state(mdState='STARTED')
        self.assertIn('Check start unconfirmed', self.host.command('check',expected_status=1))
        self.assertIn('30 seconds: no positive position',self.marker('log').read_text())
        (self.root/'usr/local/sbin/mdcmd').write_text('#!/bin/sh\nexit 3\n')
        self.assertIn('Native check command failed',self.host.command('check',expected_status=1))
        self.assertIn('exit status: 3',self.marker('log').read_text())
        self.native_state(mdResync=3000,mdResyncPos=100,mdResyncAction='recon P')
        self.command_hook('mdcmd','crond','check','nocorrect')
        self.assertIn('different operation',self.marker('log').read_text())
        for name in ['progress','manual','scheduled','automatic']:
            self.assertFalse(self.marker(name).exists())

    def test_start_observer_refuses_replaced_operation(self):
        self.configure({'parityTuningPlusLogging':'1'})
        self.native_state(mdState='STARTED',mdResyncAction='check P',mdResync=4000)
        self.main.write_text(self.main.read_text().replace('loadVars(); // fixture start poll',
            "loadVars(); if ($attempt) { $var['sbSynced']++; $parityTuningPlusActive = true; }"))
        self.command_hook('mdcmd','crond','check','nocorrect')
        self.assertIn('operation changed',self.marker('log').read_text())
        self.assertFalse(self.marker('scheduled').exists())
        self.assertFalse(self.marker('progress').exists())

    def test_cli_check_requires_started_array_and_observed_start(self):
        self.host.command('nocorrect', expected_status=1)
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.active()
        self.native_state(mdResyncPos=0,mdResync=0)
        output=self.host.command('nocorrect', expected_status=1)
        self.assertNotIn(' started\n',output)

    def test_cli_rejects_unrelated_full_start_and_checks_array_transition_status(self):
        self.native_state(mdState='STARTED')
        self.host.simulate_kernel()
        command=self.root/'usr/local/sbin/mdcmd'
        native=command.read_text()
        for change in (("mdResyncAction='check P'", "mdResyncAction='recon P'"),
                       ("else '0',sbSynced", "else '1',sbSynced")):
            with self.subTest(change=change):
                self.native_state(mdResync=0,mdResyncPos=0)
                command.write_text(native.replace(*change))
                self.assertNotIn(' started\n',self.host.command('nocorrect',expected_status=1))
                self.assertFalse(self.marker('progress').exists())
        self.native_state(mdState='STOPPED',mdResync=0,mdResyncPos=0)
        emcmd=self.root/'bin/emcmd'
        self.host.write(emcmd,'#!/bin/sh\nexit 1\n')
        emcmd.chmod(0o755)
        self.host.command('start',expected_status=1)
        emcmd.write_text('#!/bin/sh\nexit 0\n')
        self.host.command('start',expected_status=1)
        emcmd.write_text('''#!/bin/sh
sed -i 's/mdState="STOPPED"/mdState="STARTED"/' "$PCT_PLUS_FIXTURE/var/local/emhttp/var.ini"
''')
        self.host.command('start')
        self.assertIn('mdState="STARTED"',(self.root/'var/local/emhttp/var.ini').read_text())

    def test_failed_cancel_does_not_claim_cancellation(self):
        self.active()
        output=self.host.command('cancel', expected_status=1)
        self.assertNotIn(' Cancelled\n',output)
        progress=self.config/f'{PLUGIN}.progress'
        self.assertTrue(not progress.exists() or 'CANCELLED|' not in progress.read_text())

    def test_invalid_cron_configuration_preserves_last_valid_jobs(self):
        self.configure({'parityTuningPlusFrequency':'1'})
        self.host.command('config')
        cron=self.config/f'{PLUGIN}.cron';good=cron.read_bytes()
        for key,value in [('parityTuningPlusResumeCustom','* * * * *\n* * * * * echo injected'),('parityTuningPlusResumeCustom','60 * * * *'),('parityTuningPlusResumeCustom','*/0 * * * *'),('parityTuningPlusResumeCustom','5 0 * janfeb sunmon')]:
            with self.subTest(value=value):
                self.configure({'parityTuningPlusResumeCustom':'5,15,25,35,45,55 * * * *','parityTuningPlusMonitorDefault':'17'})
                self.configure({key:value})
                self.host.command('updatecron', expected_status=1)
                self.assertEqual(cron.read_bytes(),good)

    def test_damaged_monitor_intervals_use_defaults_without_changing_saved_values(self):
        self.configure({'parityTuningPlusMonitorDefault':'0', 'parityTuningPlusMonitorHeat':'bad',
                        'parityTuningPlusMonitorBusy':'60', 'parityTuningPlusMonitorPartial':'1.5'})
        saved = self.host.cfg.read_bytes()
        self.host.command('updatecron')
        self.assertIn('*/17 * * * * ', self.marker('cron').read_text())
        self.assertEqual(self.host.cfg.read_bytes(), saved)
        effective = self.host.helper('pctLoadConfig()')
        for field, interval in [('Default', '17'), ('Heat', '7'), ('Busy', '6'), ('Partial', '1')]:
            self.assertEqual(effective['parityTuningPlusMonitor'+field], interval)
        self.configure({'parityTuningPlusHeat':'1', 'parityTuningPlusHeatNotify':'1'})
        self.host.command('updatecron')
        self.assertIn('*/7 * * * * ', self.marker('cron').read_text())
        self.active(False)
        self.disk(40)
        self.record_pause('hot')
        self.host.command('monitor')
        self.assertTrue(self.marker('hot').exists())
        self.assertFalse((self.root/'mdcmd-calls').exists())

    def render(self, page):
        helpers=self.root/'usr/local/emhttp/webGui/include/Helpers.php'
        with helpers.open('a' if not getattr(self,'render_helpers_added',False) else 'r') as file:
            if getattr(self,'render_helpers_added',False):return self.render_output(page)
            self.render_helpers_added=True
            file.write('''
function _var($a,$k,$d=''){return $a[$k]??$d;}
function my_explode($s,$v,$n){return array_pad(explode($s,trim($v)),$n,'');}
function my_scale($v,&$u,$p){$u='B';return (string)$v;}
function autov($path){echo htmlspecialchars($path,ENT_QUOTES);}
function mk_option($s,$v,$l){return '<option>'.htmlspecialchars((string)$l).'</option>';}
function mk_option_check($s,$v,$l){return mk_option($s,$v,$l);}
''')
        helpers.write_text(helpers.read_text().replace("$root = getenv('PCT_PLUS_FIXTURE');", "$root = getenv('PCT_PLUS_FIXTURE');if($plugin==='dynamix')return ['display'=>['locale'=>'en_US']];"))
        return self.render_output(page)

    def render_output(self, page):
        text=(self.host.plugin/page).read_text()
        if '---\n' in text:text=text.split('---\n',1)[1]
        target=self.root/'render.php';target.write_text('<?php $path="Main";$docroot='+json.dumps(str(self.root/'usr/local/emhttp'))+';?>'+text)
        result=subprocess.run(['php','-d','short_open_tag=1',str(target)],text=True,capture_output=True,env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root)))
        self.assertEqual((result.returncode,result.stderr),(0,''),result.stdout+result.stderr)
        return result.stdout

    def test_settings_and_assistant_escape_saved_attributes(self):
        self.configure({'parityTuningPlusResumeCustom':'x\" autofocus data-injected=\"yes', 'parityProblemPlusStartSector':'x\" autofocus data-injected=\"yes'})
        for page in ['Parity.check.tuning.plus.page','Parity.check.tuning.plus.problems.page']:
            with self.subTest(page=page):
                html=self.render(page)
                self.assertNotIn('autofocus data-injected="yes',html)
                self.assertIn('x&quot; autofocus data-injected=&quot;yes',html)

    def test_history_skips_malformed_arithmetic_and_escapes_text(self):
        self.host.write(self.root/'boot/config/parity-checks.log','2026 Nov 03 10:00:00|3600|<script>bad()</script>|<b>status</b>|<img src=x>|check P|1000\n2026 Nov 03 11:00:00|bad|1000000|0|0|check P|1000\n')
        html=self.render(f'{PLUGIN}.history.php')
        self.assertNotIn('<script>bad()',html)
        self.assertNotIn('<img src=x>',html)
        self.assertIn('&lt;script&gt;',html)

    def test_failed_partial_start_leaves_no_owner_or_started_notice(self):
        self.active()
        self.native_state(mdResyncPos=0,mdResync=0)
        self.configure({'parityProblemPlusType':'percent','parityProblemPlusStartPercent':'10','parityProblemPlusEndPercent':'20'})
        self.host.command('partial', expected_status=3)
        marker = self.marker('partial')
        guard = self.marker('partial-uncertain')
        self.assertNotIn('kernelStart', json.loads(guard.read_text()))
        self.host.command('monitor')
        self.assertFalse(marker.exists())
        self.assertTrue(guard.exists())
        self.host.command('nocorrect', expected_status=1)
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 200\n')
        self.assertNotIn('Send notification: Partial parity check',(self.config/f'{PLUGIN}.log').read_text())

    def test_stale_partial_marker_never_cancels_another_operation(self):
        self.active()
        marker=self.config/f'{PLUGIN}.partial'
        marker.write_text('{"startSector":0,"endSector":100,"correct":false,"kernelStart":1,"size":1000}')
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse(marker.exists())

    def test_partial_success_uses_snapshot_and_failed_stop_retries(self):
        self.active()
        self.native_state(mdResyncPos=0,mdResync=0)
        var=self.root/'var/local/emhttp/var.ini'
        self.configure({'parityProblemPlusType':'percent','parityProblemPlusStartPercent':'10','parityProblemPlusEndPercent':'20'})
        self.host.simulate_kernel()
        self.host.command('partial')
        marker=self.config/f'{PLUGIN}.partial'
        self.assertEqual(json.loads(marker.read_text())['endSector'],400)
        self.configure({'parityProblemPlusEndSector':'1','parityProblemPlusEndPercent':'1'})
        var.write_text(var.read_text().replace('mdResyncPos="100"','mdResyncPos="210"'))
        native=self.root/'usr/local/sbin/mdcmd';accepted=native.read_text()
        native.write_text('#!/bin/sh\nexit 1\n')
        self.host.command('monitor');self.assertTrue(marker.exists())
        native.write_text(accepted)
        self.host.command('monitor');self.assertFalse(marker.exists())
        result = json.loads(self.marker('partial-result').read_text())
        self.assertEqual((result['startSector'], result['endSector'], result['lastSector']), (200, 400, 420))
        self.assertEqual((result['outcome'], result['stopConfirmed'], result['correct']), ('finished', True, False))
        log=(self.config/f'{PLUGIN}.log').read_text()
        self.assertIn('Sectors 200-400',log)
        self.assertIn('Completed partial check',log)

    def start_assistant(self):
        self.native_state(mdState='STARTED')
        self.disk(30)
        self.configure({'parityProblemPlusStartSector':'8','parityProblemPlusEndSector':'400'})
        self.host.simulate_kernel()
        self.host.command('partial')
        self.assertEqual(json.loads(self.marker('partial').read_text())['endSector'],400)

    def test_competing_assistant_submissions_keep_the_accepted_request(self):
        self.native_state(mdState='STARTED')
        self.disk(30)
        self.host.simulate_kernel()
        native=self.root/'usr/local/sbin/mdcmd'
        source=native.read_text()
        native.write_text(source.replace('import os,re,sys','import os,re,sys,time').replace(
            "if args[0]=='check':",
            "if args[0]=='check':\n    (root/'native-entered').touch()\n"
            "    deadline=time.monotonic()+5\n"
            "    while not (root/'release-native').exists() and time.monotonic()<deadline: time.sleep(.01)"))
        assistant=self.host.plugin/f'{PLUGIN}.assistant.php'
        source=assistant.read_text()
        callback='function pctStartPartial(array $cfg, $saveSettings = false) {'
        guard="if (getenv('PCT_OTHER_SUBMIT')) touch("+json.dumps(str(self.root/'other-entered'))+");"
        assistant.write_text(source.replace(callback,callback+'\n    '+guard))
        self.configure({'parityProblemPlusStartSector':'8','parityProblemPlusEndSector':'200'})
        command=['php','-d','short_open_tag=1',str(self.host.cli),'partial']
        env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        fields={'parityProblemPlusType':'sector','parityProblemPlusStartSector':'8',
                'parityProblemPlusEndSector':'400','parityProblemPlusCorrect':'0'}
        def wait(path):
            deadline=time.monotonic()+5
            while not path.exists() and time.monotonic()<deadline: time.sleep(.01)
            self.assertTrue(path.exists(),path.name)
        with subprocess.Popen(command+[json.dumps(fields)],env=env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as first:
            try:
                wait(self.root/'native-entered')
                with subprocess.Popen(command+[json.dumps(dict(fields,parityProblemPlusEndSector='600'))],
                                      env=dict(env,PCT_OTHER_SUBMIT='1'),stdout=subprocess.PIPE,
                                      stderr=subprocess.PIPE,text=True) as second:
                    wait(self.root/'other-entered')
                    (self.root/'release-native').touch()
                    for process, expected in ((first, 0),(second, 1)):
                        output,errors=process.communicate(timeout=10)
                        self.assertEqual((process.returncode,errors),(expected,''),output+errors)
            finally:
                (self.root/'release-native').touch()
        self.assertEqual(json.loads(self.marker('partial').read_text())['endSector'],400)
        self.assertIn('parityProblemPlusEndSector="400"', self.host.cfg.read_text())
        self.assertNotIn('parityProblemPlusEndSector="600"', self.host.cfg.read_text())
        self.native_state(mdResyncPos=220)
        self.host.command('monitor')
        self.assertFalse(self.marker('partial').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 8\nnocheck\n')

    def test_assistant_validates_observed_mode_and_offset_then_accepts_delayed_state(self):
        self.native_state(mdState='STARTED')
        self.disk(30)
        self.configure({'parityProblemPlusStartSector':'80','parityProblemPlusEndSector':'400'})
        self.host.simulate_kernel()
        native=self.root/'usr/local/sbin/mdcmd'
        accepted=native.read_text()
        for changed in (accepted.replace("else '0',sbSynced", "else '1',sbSynced"),
                        accepted.replace('int(args[2])//2','1')):
            self.assertNotEqual(changed,accepted)
            native.write_text(changed)
            self.host.command('partial', expected_status=1)
            self.assertFalse(self.marker('partial').exists())
            self.assertTrue(self.marker('partial-uncertain').exists())
            start = json.loads(self.marker('partial-uncertain').read_text())['start']
            self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=start)
            self.host.command('monitor')
            self.assertTrue(self.marker('partial-uncertain').exists())
            finish = start+10
            self.native_state(sbSynced2=finish)
            self.host.command('monitor')
            self.assertFalse(self.marker('partial-uncertain').exists())
        self.assertNotIn('Send notification: Partial parity check',self.marker('log').read_text())
        native.write_text(accepted.replace("var.write_text(''.join", "receipt = (''.join").replace(
            "print(var.read_text(), end='')", "print(receipt, end='')"))
        self.host.command('partial', expected_status=3)
        self.assertNotIn('kernelStart',json.loads(self.marker('partial').read_text()))
        self.native_state(mdResync=1,mdResyncPos=45,mdResyncAction='check P',mdResyncCorr=0,sbSynced=finish+1,sbSynced2=0)
        self.host.command('monitor')
        self.assertEqual(json.loads(self.marker('partial').read_text())['kernelStart'],finish+1)
        self.assertIn('Send notification: Partial parity check',self.marker('log').read_text())

    def test_partial_waits_for_coherent_terminal_snapshot(self):
        self.start_assistant()
        marker = self.marker('partial')
        initial = marker.read_bytes()
        self.native_state(mdResyncPos=0, sbSynced2=1793700010, sbSyncExit=0)
        for speed, action, size, mode in [(45000,'check P',1000,0), (0,'recon D1',1000,0),
                                          (0,'check P',2000,0), (0,'check P',1000,1)]:
            self.native_state(mdResync=speed,mdResyncAction=action,mdResyncSize=size,mdResyncCorr=mode)
            self.host.command('monitor')
            self.assertEqual(marker.read_bytes(),initial)
            self.assertFalse(self.marker('partial-result').exists())
        self.native_state(mdResyncAction='',mdResyncSize=0,mdResyncCorr=0)
        self.host.command('monitor')
        self.assertFalse(marker.exists())
        self.assertEqual(json.loads(self.marker('partial-result').read_text())['outcome'],'finished')

    def test_partial_already_at_bound_during_start(self):
        self.disk(30)
        self.native_state(mdState='STARTED')
        self.host.simulate_kernel()
        self.configure({'parityProblemPlusEndSector':'1'})
        self.host.command('partial')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 0\nnocheck\n')
        self.assertTrue(json.loads(self.marker('partial-result').read_text())['stopConfirmed'])

    def test_partial_stops_on_first_late_confirmation(self):
        self.configure({'parityProblemPlusEndSector':'100'})
        self.disk(30)
        self.native_state(mdState='STARTED')
        self.host.simulate_kernel()
        native = self.root/'usr/local/sbin/mdcmd'
        original = native.read_text()
        native.write_text(original.replace("var.write_text(''.join", "receipt = (''.join").replace(
            "print(var.read_text(), end='')", "print(receipt, end='')"))
        self.host.command('partial',expected_status=3)
        native.write_text(original)
        self.native_state(mdResync=1,mdResyncPos=55,mdResyncAction='check P')
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 0\nnocheck\n')
        result = json.loads(self.marker('partial-result').read_text())
        self.assertEqual((result['lastSector'],result['stopConfirmed']),(110,True))

    def test_uncorrelated_partial_never_claims_another_native_start(self):
        self.native_state(mdState='STARTED')
        self.disk(30)
        native = self.root/'usr/local/sbin/mdcmd'
        native.write_text('#!/bin/sh\nprintf "%s\\n" "$*" >> "$PCT_PLUS_FIXTURE/mdcmd-calls"\nexit 0\n')
        self.configure({'parityProblemPlusStartSector':'200','parityProblemPlusEndSector':'250','parityTuningPlusShutdown':'1'})
        for position in (101, 300):
            with self.subTest(position=position):
                self.native_state(mdResync=0,mdResyncPos=0)
                self.host.command('partial', expected_status=3)
                start = 1793700000 + position
                self.native_state(mdResync=1,mdResyncPos=position,mdResyncAction='check P',sbSynced=start,sbSynced2=0)
                self.host.command('monitor')
                self.assertFalse(self.marker('partial').exists())
                self.assertTrue(self.marker('partial-uncertain').exists())
                self.assertFalse(self.marker('progress').exists())
                self.host.command('monitor')
                self.assertFalse(self.marker('shutdown').exists())
                self.native_state(mdResync=0,mdResyncPos=0,sbSynced2=start+10)
                self.host.command('monitor')
                self.assertFalse(self.marker('partial-uncertain').exists())
                self.assertFalse(self.host.history_rows())
                self.assertFalse((self.root/'shutdown-calls').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text().splitlines(),['check nocorrect 200']*2)

    def test_disappearing_assistant_marker_cannot_stop_at_zero_or_release_a_valid_stop(self):
        self.start_assistant()
        self.native_state(mdResyncPos=220)
        assistant=self.host.plugin/f'{PLUGIN}.assistant.php'
        original=assistant.read_text()
        point='        $range = pctPartialState();'
        assistant.write_text(original.replace(point,point+'\n        @unlink(PARITY_TUNING_PLUS_PARTIAL_FILE);'))
        bounds=self.marker('partial').read_text()
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 8\n')
        assistant.write_text(original)
        self.marker('partial').write_text(bounds)
        native=self.root/'usr/local/sbin/mdcmd'
        native.write_text('#!/bin/sh\nprintf \'NAME="FIXTURE"\\n\' > "$PCT_PLUS_FIXTURE/var/local/emhttp/var.ini"\nexit 0\n')
        host_state=(self.root/'var/local/emhttp/var.ini').read_text()
        self.host.command('monitor')
        self.assertTrue(json.loads(self.marker('partial').read_text())['stopAccepted'])
        self.assertNotIn('Completed partial check',self.marker('log').read_text())
        (self.root/'var/local/emhttp/var.ini').write_text(host_state)
        self.native_state(mdResync=0,mdResyncPos=0,mdResyncAction='',mdResyncCorr=0,sbSynced2=1793700600,sbSyncExit=-4)
        self.host.command('monitor')
        self.assertFalse(self.marker('partial').exists())
        self.assertIn('Completed partial check',self.marker('log').read_text())
        self.assertIn('PARTIAL STOP|',self.marker('progress.save').read_text())

    def test_assistant_external_cancellation_survives_cleared_action(self):
        self.start_assistant()
        self.native_state(mdResync=0,mdResyncPos=0,mdResyncAction='',sbSynced2=1793700600,sbSyncExit=-4)
        self.host.command('monitor')
        self.assertFalse(self.marker('partial').exists())
        self.assertIn('Send notification: canceled: Range: Sectors 8-400',self.marker('log').read_text())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check nocorrect 8\n')

    def test_stale_assistant_is_archived_before_a_new_full_operation(self):
        self.start_assistant()
        self.enable_history_scaling()
        self.native_state(sbSynced=1793700900, mdResyncPos=100)
        self.command_hook('mdcmd','emhttpd','check','nocorrect',previous=1793700000)
        self.host.command('monitor')
        self.assertFalse(self.marker('partial').exists())
        self.assertIn('PARTIAL|',self.marker('progress.save').read_text())
        self.assertNotIn('PARTIAL|',self.marker('progress').read_text())
        self.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793701500)
        self.host.command('monitor')
        self.assertEqual(len(self.host.history_rows()[0].split('|')),10)

    def test_main_wrapper_supersedes_uncertain_partial_only_after_idle_driver(self):
        self.native_state(mdState='STARTED')
        self.disk(30)
        self.enable_history_scaling()
        self.configure({'parityProblemPlusStartSector':'80','parityProblemPlusEndSector':'400'})
        self.host.command('partial', expected_status=3)
        guard = self.marker('partial-uncertain')
        self.assertTrue(guard.exists())
        wrapper, kernel = self.isolated_mdcmd()
        self.host.write(self.root/'bin/ps', '#!/bin/sh\ncase "$*" in *%c*) echo emhttpd;; *) echo 123;; esac\n')
        (self.root/'bin/ps').chmod(0o755)
        env = dict(os.environ, PCT_PLUS_FIXTURE=str(self.root), PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        self.native_state(mdResyncAction='check P', mdResync=1, mdResyncPos=100, sbSynced=1793700900)
        for position in (100, 0):
            kernel.with_name('mdstat').write_text(f'mdState=STARTED\nmdResync=0\nmdResyncPos={position}\nsbSynced=1793700000\n')
            result = subprocess.run(['bash',str(wrapper),'check','nocorrect'], env=env, text=True, capture_output=True, timeout=15)
            self.assertEqual((result.returncode, result.stderr), (0, ''))
            self.assertEqual(guard.exists(), position > 0)
        self.assertIn('MANUAL|',self.marker('progress').read_text())
        self.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793701500)
        self.host.command('monitor')
        self.assertEqual(len(self.host.history_rows()),1)

    def test_progress_read_ignores_a_disappearing_journal_after_confirmed_pause(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.host.command('monitor')
        original=self.marker('progress').read_bytes()
        source=self.main.read_text()
        target="$file = @fopen($path, 'rb');"
        self.main.write_text(source.replace(target,
            "if (($GLOBALS['parityTuningPlusPaused'] ?? false) && is_file($path)) pctProgressSaveLocked();\n    "+target))
        self.host.command('pause')
        self.assertEqual(self.marker('progress.save').read_bytes(),original)
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'nocheck PAUSE\n')

    def test_manual_resume_and_pause_preserve_cron_window_ownership(self):
        self.active(running=False)
        self.disk(30)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1','parityTuningPlusBackup':'1'})
        self.host.command('config')
        self.backup_task()
        self.record_pause('backup')
        self.host.command('resume', expected_status=1)
        self.assertFalse(self.marker('increment').exists())
        (self.root/'tmp/appdata.backup/running').unlink()
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.command_hook('resume')
        self.assertTrue(self.marker('increment').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check resume\n')
        self.host.command('pause')
        self.assertTrue(self.marker('increment').exists())
        self.command_hook('pause')
        self.assertFalse(self.marker('increment').exists())

    def test_explicit_pause_survives_cron_resume_and_background_completion(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1'})
        self.host.command('config')
        self.host.command('pause')
        self.record_pause('backup')
        self.command_hook('resume')
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(), 'nocheck PAUSE\n')
        self.assertIn('mdResync="0"', (self.root/'var/local/emhttp/var.ini').read_text())
        self.host.command('resume')
        self.assertFalse(self.marker('manual-pause').exists())
        self.assertIn('mdResync="1"', (self.root/'var/local/emhttp/var.ini').read_text())
        self.command_hook('pause')
        self.assertTrue(self.marker('window-pause').exists())
        self.command_hook('resume')
        self.assertFalse(self.marker('window-pause').exists())
        self.assertIn('mdResync="1"', (self.root/'var/local/emhttp/var.ini').read_text())

    def test_native_pause_after_window_pause_claims_explicit_ownership(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1'})
        self.command_hook('pause')
        self.command_hook('mdcmd', 'sh', 'nocheck', 'PAUSE')
        self.assertTrue(self.marker('manual-pause').exists())
        self.command_hook('resume')
        self.assertEqual((self.root/'mdcmd-calls').read_text(), 'nocheck PAUSE\n')
        self.native_state(mdResync=1)
        self.command_hook('mdcmd', 'sh', 'check', 'resume')
        self.assertFalse(self.marker('manual-pause').exists())

    def test_explicit_resume_after_heat_and_manual_hold_requires_cooling(self):
        self.active()
        self.disk(50)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusHeat':'1'})
        self.host.command('monitor')
        self.assertTrue(self.marker('hot').exists())
        self.host.command('pause')
        self.disk(40)
        self.host.command('resume', expected_status=1)
        self.assertEqual((self.root/'mdcmd-calls').read_text(), 'nocheck PAUSE\n')
        self.disk(30)
        self.host.command('monitor')
        self.assertTrue(self.marker('manual-pause').exists())
        self.host.command('resume')
        self.assertIn('mdResync="1"', (self.root/'var/local/emhttp/var.ini').read_text())
        self.assertFalse(self.marker('manual-pause').exists())

    def test_restart_preserves_explicit_pause_for_following_window(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusRestart':'1','parityTuningPlusFrequency':'1','parityTuningPlusManual':'1'})
        self.host.command('pause')
        self.command_hook('stopping')
        self.assertIn('pauseOwner=manual', self.marker('restart').read_text())
        native = self.root/'usr/local/sbin/mdcmd'
        native.write_text(native.read_text().replace('sbSynced=next_start', "sbSynced='1793700900'"))
        self.native_state(mdState='STOPPED', mdResync=0, mdResyncPos=0)
        self.command_hook('stopped')
        self.native_state(mdState='STARTED')
        self.command_hook('started')
        self.assertEqual(json.loads(self.marker('manual-pause').read_text())['paused']['start'], 1793700900)
        self.command_hook('resume')
        self.assertIn('mdResync="0"', (self.root/'var/local/emhttp/var.ini').read_text())
        self.assertNotIn('check resume', (self.root/'mdcmd-calls').read_text())

    def test_verified_restart_rebinds_backup_owned_pause(self):
        self.active(running=False)
        self.disk(30)
        self.configure({'parityTuningPlusRestart':'1','parityTuningPlusBackup':'1','parityTuningPlusManual':'0'})
        self.record_pause('backup')
        self.host.simulate_kernel()
        native=self.root/'usr/local/sbin/mdcmd'
        native.write_text(native.read_text().replace('sbSynced=next_start', "sbSynced='1793700900'"))
        self.backup_task()
        self.command_hook('stopping')
        self.assertIn('pauseOwner=backup',self.marker('restart').read_text())
        self.native_state(mdState='STOPPED',mdResync=0,mdResyncPos=0)
        self.command_hook('stopped')
        self.native_state(mdState='STARTED')
        self.command_hook('started')
        self.assertEqual(json.loads(self.marker('backup').read_text())['paused']['start'],1793700900)
        self.command_hook('monitor')
        self.assertNotIn('check resume',(self.root/'mdcmd-calls').read_text())
        (self.root/'tmp/appdata.backup/running').unlink()
        self.command_hook('monitor')
        self.assertTrue((self.root/'mdcmd-calls').read_text().endswith('check resume\n'))

    def test_unknown_temperature_defers_owned_resume_in_celsius_and_fahrenheit(self):
        self.active()
        self.disk('N/A')
        self.configure({'parityTuningPlusHeat':'1','parityTuningPlusHeatShutdown':'1'})
        self.host.simulate_kernel()
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        config=self.root/'boot/config/plugins/dynamix/dynamix.cfg'
        config.write_text(config.read_text().replace('unit="C"','unit="F"'))
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())
        disks=self.root/'var/local/emhttp/disks.ini'
        with disks.open('a') as file:
            file.write('[disk1]\nname="disk1"\nstatus="DISK_OK"\ntemp="47"\nsize="1000"\n')
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'nocheck PAUSE\n')
        disks.write_text(disks.read_text().replace('temp="47"','temp="30"'))
        self.host.command('monitor')
        self.assertTrue(self.marker('hot').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'nocheck PAUSE\n')
        self.disk(30)
        self.host.command('monitor')
        self.assertTrue((self.root/'mdcmd-calls').read_text().endswith('check resume\n'))

    def test_failed_native_cron_activation_rolls_back_schedule_and_window(self):
        self.native_state(mdState='STARTED')
        self.configure({'parityTuningPlusFrequency':'1'})
        self.host.command('config')
        self.command_hook('resume')
        prior=self.marker('cron').read_bytes()
        native=self.root/'usr/local/sbin/update_cron'
        accepted=native.read_text()
        native.write_text(accepted+'exit 47\n')
        self.configure({'parityTuningPlusPauseCustom':'1 1 * * *'})
        self.host.command('config',expected_status=1)
        self.assertEqual(self.marker('cron').read_bytes(),prior)
        self.assertTrue(self.marker('increment').exists())
        self.assertIn('Native cron update failed (47)',self.marker('log').read_text())
        native.write_text(accepted)
        self.host.command('config')
        self.assertNotEqual(self.marker('cron').read_bytes(),prior)
        self.assertFalse(self.marker('increment').exists())

    def test_settings_error_survives_reload_until_success(self):
        page = 'Parity.check.tuning.plus.page'
        warning = 'Settings could not be activated. Check the current schedule and system log.'
        marker = self.root/'var/run'/f'{PLUGIN}.settings-failed'
        before = self.host.cfg.read_bytes()
        self.assertNotIn(warning, self.render(page))
        for payload in ['null','{"parityTuningPlusResumeMinute":"60"}']:
            self.host.command('apply-settings', expected_status=1, arguments=(payload,))
            self.assertEqual(marker.read_text(), '1\n')
            self.assertEqual(self.host.cfg.read_bytes(), before)
            self.assertIn(warning, self.render(page))
        self.host.command('config')
        self.assertIn(warning, self.render(page))
        self.host.command('defaults')
        self.assertNotIn(warning, self.render(page))
        (self.config/f'{PLUGIN}.cron.lock').unlink()
        (self.config/f'{PLUGIN}.cron.lock').mkdir()
        self.host.command('defaults', expected_status=1)
        self.assertIn(warning, self.render(page))

    def test_apply_and_defaults_commit_only_after_cron_activation(self):
        self.configure({'parityTuningPlusFrequency':'2','parityTuningPlusResumeDay':'2'})
        self.host.command('config')
        prior = self.marker('cron').read_bytes()
        saved = self.host.cfg.read_bytes()
        native = self.root/'usr/local/sbin/update_cron'
        accepted = native.read_text()
        native.write_text(accepted + 'if [ ! -f "$PCT_PLUS_FIXTURE/rejected" ]; then\n'
                          '  touch "$PCT_PLUS_FIXTURE/rejected"\n  exit 47\nfi\n')
        request = (json.dumps({'parityTuningPlusResumeDay':'4'}),)
        self.host.command('apply-settings', expected_status=1, arguments=request)
        self.assertEqual(self.host.cfg.read_bytes(), saved)
        self.assertEqual(self.marker('cron').read_bytes(), prior)
        (self.root/'rejected').unlink()
        self.host.command('defaults', expected_status=1)
        self.assertEqual(self.host.cfg.read_bytes(), saved)
        self.assertEqual(self.marker('cron').read_bytes(), prior)
        self.assertEqual((self.root/'cron-calls').read_text().splitlines(), ['called'] * 5)
        self.assertIn('pct-settings-error', self.render('Parity.check.tuning.plus.page'))
        self.host.command('apply-settings', arguments=request)
        self.assertNotIn('pct-settings-error', self.render('Parity.check.tuning.plus.page'))
        self.assertEqual(self.host.helper('$parityTuningPlusCfg["parityTuningPlusResumeDay"]'), '4')
        self.assertIn('15 0 * * 4 ', self.marker('cron').read_text())
        before = self.host.cfg.read_bytes()
        invalid = (json.dumps({'parityTuningPlusResumeHour':'25'}),)
        self.host.command('apply-settings', expected_status=1, arguments=invalid)
        self.assertEqual(self.host.cfg.read_bytes(), before)
        self.host.command('defaults')
        self.assertEqual(self.host.cfg.read_bytes(), (self.host.plugin/'default.cfg').read_bytes())

    def test_superseded_cron_actions_cannot_change_window_or_array(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        settings = {'parityTuningPlusManual':'1', 'parityTuningPlusFrequency':'1',
                    'parityTuningPlusPauseCustom':'5 * * * *', 'parityTuningPlusResumeCustom':'15 * * * *'}
        self.host.command('apply-settings', arguments=(json.dumps(settings),))
        previous = re.search(r'"resume" ([0-9a-f]{64}) ', self.marker('cron').read_text())[1]
        settings['parityTuningPlusResumeCustom'] = '30 * * * *'
        self.host.command('apply-settings', arguments=(json.dumps(settings),))
        self.assertNotIn(previous, self.marker('cron').read_text())
        self.command_hook('pause', previous)
        self.assertFalse(self.marker('window-edge').exists())
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.command_hook('pause')
        self.assertTrue(self.marker('window-pause').is_file())
        edge = self.marker('window-edge').read_bytes()
        self.command_hook('resume', previous)
        self.assertEqual(self.marker('window-edge').read_bytes(), edge)
        self.assertFalse(self.marker('increment').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(), 'nocheck PAUSE\n')
        self.command_hook('resume')
        self.assertEqual((self.root/'mdcmd-calls').read_text(), 'nocheck PAUSE\ncheck resume\n')

    def test_schedule_change_between_window_record_and_native_write(self):
        import fcntl
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        settings = {'parityTuningPlusManual':'1', 'parityTuningPlusFrequency':'1',
                    'parityTuningPlusPauseCustom':'5 * * * *', 'parityTuningPlusResumeCustom':'15 * * * *'}
        self.host.command('apply-settings', arguments=(json.dumps(settings),))
        revision = re.search(r'"pause" ([0-9a-f]{64}) ', self.marker('cron').read_text())[1]
        env = dict(os.environ, PCT_PLUS_FIXTURE=str(self.root), PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        # Stop the callback after its edge was recorded but before it can dispatch.
        with self.marker('transition.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            with subprocess.Popen(['php', '-d', 'short_open_tag=1', str(self.main), 'pause', revision],
                                  env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) as job:
                try:
                    for _ in range(300):
                        if self.marker('window-edge').exists() or job.poll() is not None:
                            break
                        time.sleep(.01)
                    self.assertTrue(self.marker('window-edge').exists())
                    settings['parityTuningPlusPauseCustom'] = '35 * * * *'
                    self.host.command('apply-settings', arguments=(json.dumps(settings),))
                finally:
                    fcntl.flock(lock, fcntl.LOCK_UN)
                out, err = job.communicate(timeout=15)
                self.assertEqual((job.returncode, err), (0, ''), out+err)
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertFalse(self.marker('window-edge').exists())
        self.assertFalse(self.marker('window-pause').exists())

    def test_legacy_cron_upgrade_keeps_window_and_rejects_already_queued_job(self):
        self.active()
        self.disk(30)
        self.host.simulate_kernel()
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1'})
        self.host.command('config')
        cron = self.marker('cron')
        cron.write_text(re.sub(r' [0-9a-f]{64} &>', ' &>', cron.read_text()))
        self.command_hook('resume')
        self.assertTrue(self.marker('increment').exists())
        self.host.command('updatecron')
        self.assertTrue(self.marker('increment').exists())
        env = dict(os.environ, PCT_PLUS_FIXTURE=str(self.root), PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'])
        subprocess.run(['php','-d','short_open_tag=1',str(self.main),'pause'],env=env,check=True,timeout=10)
        self.assertFalse((self.root/'mdcmd-calls').exists())
        self.assertTrue(self.marker('increment').exists())

    def test_interrupted_schedule_commit_recovers_from_saved_settings(self):
        self.native_state(mdState='STARTED')
        self.configure({'parityTuningPlusFrequency':'1'})
        self.host.command('config')
        previous = self.marker('cron').read_text()
        saved = self.host.cfg.read_bytes()
        next_settings = saved + b'parityTuningPlusResumeCustom="7 * * * *"\n'
        next_cron = previous.replace('5,15,25,35,45,55 * * * *', '7 * * * *')
        pending = {'previous': previous, 'settings': hashlib.sha256(next_settings).hexdigest(),
                   'cron': hashlib.sha256(next_cron.encode()).hexdigest(), 'windowChanged': True}
        self.marker('settings-pending').write_text(json.dumps(pending))
        self.marker('cron').write_text(next_cron)
        self.command_hook('resume')
        self.assertEqual(self.marker('cron').read_text(), previous)
        self.assertEqual(self.host.cfg.read_bytes(), saved)
        self.assertFalse(self.marker('settings-pending').exists())
        self.marker('settings-pending').write_text(json.dumps(pending))
        self.marker('cron').write_text(next_cron)
        self.host.cfg.write_bytes(next_settings)
        self.command_hook('pause')
        self.assertEqual(self.marker('cron').read_text(), next_cron)
        self.assertEqual(self.host.cfg.read_bytes(), next_settings)
        self.assertFalse(self.marker('settings-pending').exists())

    def test_status_export_reports_overlap_hook_health_and_unknown_state(self):
        self.active(running=False)
        self.disk(50)
        self.configure({'parityTuningPlusHeat':'1','parityTuningPlusFrequency':'1','parityTuningPlusManual':'1'})
        self.backup_task()
        self.record_pause('manual-pause')
        self.marker('restart-result').write_text(json.dumps({'outcome':'restarted','time':1793700000,'path':'private-fixture'}))
        before = {path.name:path.read_bytes() for path in self.config.iterdir() if path.is_file()}
        output = self.host.command('status', arguments=('--json',))
        snapshot = json.loads(output)
        self.assertEqual(snapshot['state'], 'paused')
        self.assertEqual(snapshot['pause_owner'], 'manual')
        self.assertEqual(set(snapshot['blockers']), {'manual','backup','heat','window'})
        self.assertEqual(snapshot['hooks']['mdcmd'], 'native')
        self.assertEqual(snapshot['last_restart'], {'outcome':'restarted','time':1793700000})
        self.assertNotIn('private-fixture', output)
        self.assertNotIn('fixture-disk', output)
        self.assertNotIn(str(self.root), output)
        self.assertEqual(before, {path.name:path.read_bytes() for path in self.config.iterdir() if path.is_file()})
        (self.root/'var/local/emhttp/var.ini').unlink()
        self.assertIn('Native array state unavailable', self.host.command('status'))

    def test_short_stepped_range_supports_preview_apply_and_critical_monitoring(self):
        self.active()
        self.disk(60)
        settings = dict(parityTuningPlusResumeCustom='1-2/5 * * * *',
                        parityTuningPlusPauseCustom='3 * * * *',parityTuningPlusFrequency='1',
                        parityTuningPlusHeatShutdown='1')
        self.host.command('apply-settings',arguments=(json.dumps(settings),))
        self.assertIn(settings['parityTuningPlusResumeCustom'], self.host.cfg.read_text())
        self.assertEqual(self.host.helper('array_keys(pctCronValues("1-2/5",0,59))'),[1])
        self.host.command('status')
        self.host.command('monitor')
        self.assertEqual((self.root/'shutdown-calls').read_text(),'-h -P now\n')

    def test_disabled_increments_preserve_saved_custom_fields(self):
        self.configure({'parityTuningPlusResumeCustom':'14 3 * * *'})
        request = dict(parityTuningPlusScheduled='0',parityTuningPlusFrequency='1',
                       parityTuningPlusResumeCustom='invalid')
        self.host.command('apply-settings',arguments=(json.dumps(request),))
        self.assertIn('parityTuningPlusScheduled="0"', self.host.cfg.read_text())
        self.assertIn('14 3 * * *', self.host.cfg.read_text())
        request['parityTuningPlusScheduled']='1'
        self.host.command('apply-settings',expected_status=1,arguments=(json.dumps(request),))
        self.assertIn('parityTuningPlusScheduled="0"', self.host.cfg.read_text())

    def test_preview_uses_server_timezone_when_php_default_differs(self):
        (self.root/'etc/localtime').symlink_to('/usr/share/zoneinfo/America/New_York')
        self.host.write(self.root/'boot/config/plugins/dynamix/parity-check.cron',
                        '12 5 * * * /usr/local/sbin/mdcmd check nocorrect\n')
        result = subprocess.run(['php','-d','short_open_tag=1','-d','date.timezone=UTC',
                                 str(self.host.plugin/f'{PLUGIN}.preview.php')],
                                env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root)),
                                text=True,capture_output=True,check=True)
        preview = json.loads(result.stdout)
        self.assertEqual(preview['timezone'],'America/New_York')
        self.assertRegex(preview['native_start'], r' 05:12 E[DS]T$')
        for event in preview['events']:
            expected = datetime.fromtimestamp(event['time'],ZoneInfo(preview['timezone']))
            self.assertEqual(event['display'],expected.strftime('%Y-%m-%d %H:%M %Z'))

    def test_schedule_preview_endpoint_uses_draft_without_saving(self):
        self.host.write(self.root/'boot/config/plugins/dynamix/parity-check.cron',
                        '# Native Scheduler\n0 0 * * * /usr/local/sbin/mdcmd check NOCORRECT\n')
        source = json.dumps(str(self.host.plugin/f'{PLUGIN}.preview.php'))
        draft = {'parityTuningPlusFrequency':'1','parityTuningPlusResumeCustom':'1 * * * *',
                 'parityTuningPlusPauseCustom':'2 * * * *'}
        body = ('(function(){global $parityTuningPlusCfg,$parityTuningPlusCumulative; $_GET["settings"]='
                +json.dumps(json.dumps(draft))+';ob_start();require '+source+';return json_decode(ob_get_clean(),true);})()')
        saved = self.host.cfg.read_bytes()
        response = self.host.helper(body)
        self.assertEqual(response['state'], 'enabled')
        self.assertEqual(response['types'], ['Scheduled'])
        self.assertIsNotNone(response['native_start'])
        self.assertEqual({event['display'].split(':')[1][:2] for event in response['events']}, {'01','02'})
        self.assertEqual(self.host.cfg.read_bytes(), saved)
        self.assertFalse(self.marker('cron').exists())

    def test_observed_waits_attach_to_matching_history_run(self):
        self.active()
        self.disk(30)
        self.enable_history_scaling()
        self.host.simulate_kernel()
        self.host.command('pause')
        wait_state = json.loads(self.marker('waits').read_text())
        self.assertEqual(wait_state['blockers'], ['manual'])
        self.backup_task()
        wait_state['at'] -= 45
        self.marker('waits').write_text(json.dumps(wait_state))
        self.host.command('monitor')
        wait_state = json.loads(self.marker('waits').read_text())
        self.assertEqual(set(wait_state['blockers']), {'manual','backup'})
        self.assertGreaterEqual(wait_state['totals']['manual'], 45)
        self.native_state(mdResync=0, mdResyncPos=0, sbSynced2=wait_state['at']+60, sbSyncExit=0)
        self.host.command('analyze')
        annotation = next(item for item in json.loads(self.marker('history.overlay').read_text()).values() if 'row' in item)
        self.assertEqual(annotation['waits']['backup'], 60)
        self.assertGreaterEqual(annotation['waits']['manual'], 105)

    def test_confirmed_pause_resume_full_start_and_cancel(self):
        self.active();self.disk(30);self.host.simulate_kernel()
        with (self.root/'usr/local/emhttp/webGui/include/Helpers.php').open('a') as file:file.write('\nfunction my_scale($v,&$u,$p){$u="B";return (string)$v;}\n')
        self.host.command('pause')
        self.assertIn('mdResync="0"',(self.root/'var/local/emhttp/var.ini').read_text())
        self.host.command('resume')
        self.assertIn('mdResync="1"',(self.root/'var/local/emhttp/var.ini').read_text())
        cancelled=self.host.command('cancel')
        self.assertIn('Parity-Check Cancelled',cancelled)
        self.assertIn('mdResyncPos="0"',(self.root/'var/local/emhttp/var.ini').read_text())
        output=self.host.command('nocorrect')
        self.assertIn('started',output)

    def test_malformed_heat_offsets_do_not_crash_monitor(self):
        self.active();self.disk(30)
        self.configure({'parityTuningPlusHeat':'1','parityTuningPlusHeatHigh':'bad','parityTuningPlusHeatLow':'NaN','parityTuningPlusHeatCritical':'-100'})
        self.host.command('monitor')
        self.assertFalse((self.root/'mdcmd-calls').exists())

    def test_inverted_heat_offsets_are_rejected_and_legacy_hot_drives_pause(self):
        self.active()
        self.disk(38)
        self.host.simulate_kernel()
        changes = {'parityTuningPlusHeat':'1', 'parityTuningPlusHeatHigh':'8','parityTuningPlusHeatLow':'2'}
        prior = self.host.cfg.read_bytes()
        self.host.command('apply-settings',expected_status=1,arguments=(json.dumps(changes),))
        self.assertEqual(self.host.cfg.read_bytes(),prior)
        self.configure(changes)
        self.host.command('monitor')
        self.assertIn('mdResync="0"',(self.root/'var/local/emhttp/var.ini').read_text())
        self.assertTrue(self.marker('hot').is_file())

    def test_critical_scan_skips_malformed_records_before_hot_disk(self):
        self.disk(55)
        disks=self.root/'var/local/emhttp/disks.ini'
        disks.write_text('broken="header data"\n'+disks.read_text())
        self.configure({'parityTuningPlusHeatShutdown':'1'})
        self.host.command('monitor')
        self.assertIn('-h -P now',(self.root/'shutdown-calls').read_text())

    def test_monitor_retries_window_close_and_releases_disabled_plus_pauses(self):
        self.active()
        self.disk(30)
        # The explicit pause must not coincide with a default cron resume edge.
        (self.root/'etc/localtime').symlink_to('/usr/share/zoneinfo/UTC')
        minute = int(time.time()) // 60 % 60
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1',
                        'parityTuningPlusPauseCustom':f'{minute} * * * *',
                        'parityTuningPlusResumeCustom':f'{(minute+30)%60} * * * *'})
        self.native_state(sbSynced=int(time.time())-120)
        self.host.command('config')
        self.command_hook('pause')
        self.assertFalse(self.marker('window-pause').exists())
        self.host.simulate_kernel()
        self.host.command('monitor')
        self.assertTrue(self.marker('window-pause').exists())
        self.configure({'parityTuningPlusManual':'0','parityTuningPlusScheduled':'0'})
        self.host.command('config')
        self.host.command('monitor')
        self.assertFalse(self.marker('window-pause').exists())
        self.configure({'parityTuningPlusHeat':'1'})
        self.disk(48)
        self.host.command('monitor')
        self.assertTrue(self.marker('hot').exists())
        self.configure({'parityTuningPlusHeat':'0'})
        self.host.command('monitor')
        self.assertFalse(self.marker('hot').exists())
        self.assertNotIn('heat',json.loads(self.host.command('status',arguments=('--json',)))['blockers'])
        self.assertEqual((self.root/'mdcmd-calls').read_text().splitlines(),
                         ['nocheck PAUSE','nocheck PAUSE','check resume','nocheck PAUSE','check resume'])

    def test_monitor_recovers_missed_custom_opening_edge(self):
        minute=int(time.time()) // 60 * 60
        zone='America/New_York'
        (self.root/'etc/localtime').symlink_to(f'/usr/share/zoneinfo/{zone}')
        ended, reopened = (datetime.fromtimestamp(minute - delay,ZoneInfo(zone)).strftime('%M %H * * *') for delay in (120, 60))
        self.active(running=False)
        self.disk(30)
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1',
                        'parityTuningPlusPauseCustom':ended,'parityTuningPlusResumeCustom':reopened})
        self.host.command('config')
        self.record_pause('window-pause')
        self.marker('window-edge').write_text(json.dumps({'at':minute-120,'edge':'pause'}))
        self.host.simulate_kernel()
        self.host.command('monitor')
        self.assertTrue(self.marker('increment').exists())
        self.assertFalse(self.marker('window-pause').exists())
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check resume\n')

    def test_native_check_updates_cadence_without_reactivating_identical_cron(self):
        self.host.command('config')
        cron = self.marker('cron')
        self.assertIn('*/17 ',cron.read_text())
        self.active()
        self.disk(30)
        self.command_hook('mdcmd','crond','check','nocorrect')
        self.assertIn('*/6 ',cron.read_text())
        calls = (self.root/'cron-calls').read_bytes()
        self.host.command('monitor')
        self.assertEqual((self.root/'cron-calls').read_bytes(),calls)

    def test_malformed_settings_recover_then_defaults_replace_invalid_saved_ini(self):
        self.active()
        self.disk(30)
        self.configure({'parityTuningPlusFrequency':'1','parityTuningPlusManual':'1'})
        self.host.command('config')
        self.host.simulate_kernel()
        self.marker('settings-pending').write_text('{"settings": [], "previous": null, "cron": []}')
        self.command_hook('pause')
        self.assertFalse(self.marker('settings-pending').exists())
        self.assertTrue(self.marker('settings-damaged').exists())
        self.assertTrue(self.marker('window-pause').exists())
        self.host.cfg.write_text('[unclosed section\n')
        self.host.command('defaults')
        self.assertIn('parityTuningPlusFrequency="0"',self.host.cfg.read_text())

    def test_stale_backup_marker_status_does_not_hold_a_verified_pause(self):
        self.active(running=False)
        self.disk(30)
        self.backup_task()
        self.record_pause('backup')
        (self.root/'proc/712/cmdline').write_text('/usr/bin/php\0/fixture/unrelated.php\0')
        state = json.loads(self.host.command('status',arguments=('--json',)))
        self.assertEqual(state['backup_task'],'stale')
        self.assertNotIn('backup',state['blockers'])
        self.host.simulate_kernel()
        self.host.command('monitor')
        self.assertEqual((self.root/'mdcmd-calls').read_text(),'check resume\n')

    def test_legacy_backup_requires_the_installed_php_worker(self):
        self.active(running=False)
        self.disk(30)
        self.host.write(self.root/'boot/config/plugins/ca.backup2.plg','legacy fixture')
        marker = self.root/'tmp/ca.backup2/tempFiles/restoreInProgress'
        self.host.write(marker,'222\n')
        self.host.write(self.root/'proc/222/cmdline','/usr/bin/tar\0-xf\0fixture.tar\0')
        self.assertEqual(json.loads(self.host.command('status',arguments=('--json',)))['backup_task'],'stale')
        worker = self.root/'usr/local/emhttp/plugins/ca.backup2/scripts/backup.php'
        self.host.write(self.root/'proc/221/cmdline',f'/usr/bin/php\0{worker}\0restore\0')
        self.assertEqual(json.loads(self.host.command('status',arguments=('--json',)))['backup_task'],'running')

    def test_flash_log_keeps_one_rotated_file(self):
        old=b' ' * (4 * 1024 * 1024)
        self.marker('log').write_bytes(old)
        self.marker('log.1').write_bytes(b'prior generation')
        self.host.command('help')
        self.assertEqual(self.marker('log.1').stat().st_size,len(old))
        self.assertLess(self.marker('log').stat().st_size,4096)

    def test_web_and_status_requests_leave_operation_state_untouched(self):
        self.active()
        self.native_state(mdResyncAction='<unfamiliar>')
        before = {path.name:path.read_bytes() for path in self.config.iterdir() if path.is_file()}
        assistant = self.render('Parity.check.tuning.plus.problems.page')
        self.assertIn('&lt;unfamiliar&gt;',assistant)
        self.assertNotIn('<unfamiliar>',assistant)
        self.render(f'{PLUGIN}.history.php')
        self.render(f'{PLUGIN}.entries.php')
        self.host.command('status')
        with socket.socket() as probe:
            probe.bind(('127.0.0.1',0))
            port=probe.getsockname()[1]
        with subprocess.Popen(['php','-d','register_argc_argv=1','-S',f'127.0.0.1:{port}',
                               '-t',str(self.host.plugin)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL) as server:
            try:
                deadline=time.monotonic()+5
                for script in (f'{PLUGIN}.php',f'{PLUGIN}.notify.php'):
                    while True:
                        try:
                            with urllib.request.urlopen(f'http://127.0.0.1:{port}/{script}',timeout=1):
                                self.fail('Expected CLI-only entry point to reject web execution')
                        except urllib.error.HTTPError as error:
                            self.assertEqual(error.code,404)
                            break
                        except urllib.error.URLError:
                            if server.poll() is not None or time.monotonic() >= deadline: raise
                            time.sleep(.05)
            finally:
                server.terminate()
        self.assertEqual(before,{path.name:path.read_bytes() for path in self.config.iterdir() if path.is_file()})

    def test_kernel_integer_overflow_cannot_create_active_state(self):
        self.active()
        var=self.root/'var/local/emhttp/var.ini';var.write_text(var.read_text().replace('mdResyncPos="100"','mdResyncPos="9999999999999999999"'))
        self.assertEqual(self.host.helper('(bool)$parityTuningPlusStateValid'),False)

    def test_progress_writer_compares_transition_identity_not_prefix(self):
        self.active(running=False);self.disk(30)
        code='(function(){define("PARITY_TUNING_PLUS_DISKS_FILE",'+json.dumps(str(self.config/f'{PLUGIN}.disks'))+');require '+json.dumps(str(ROOT/'scripts/php_functions.php'))+';require PARITY_TUNING_PLUS_EMHTTP_DIR . "/parity.check.tuning.plus.mail.php";eval(pctFixtureFunctions('+json.dumps(str(self.main))+',["parityTuningPlusProgressWrite","pctProgressWriteLocked","pctLastProgressLine"]));return [parityTuningPlusProgressWrite("PAUSE (HOT)"),parityTuningPlusProgressWrite("PAUSE"),parityTuningPlusProgressWrite("PAUSE (MANUAL)")];})()'
        self.assertEqual(self.host.helper(code),[1,0,0])


    def test_startup_preserves_confirmed_scheduled_check(self):
        self.active()
        self.disk(30)
        self.command_hook('mdcmd','crond','check','nocorrect')
        self.assertTrue(self.marker('scheduled').exists())
        self.host.command('started')
        self.assertTrue(self.marker('scheduled').exists())
        self.assertFalse(self.marker('automatic').exists())

    def test_unclean_start_does_not_reclassify_rebuild_as_automatic_check(self):
        self.active();self.disk(30)
        var=self.root/'var/local/emhttp/var.ini';var.write_text(var.read_text().replace('check P','recon disk1'))
        self.host.command('started')
        self.assertFalse((self.config/f'{PLUGIN}.automatic').exists())
        self.marker('automatic').touch()
        self.host.command('started')
        self.assertFalse(self.marker('automatic').exists())
        self.native_state(mdResyncAction='check P')
        self.host.command('started')
        self.assertTrue(self.marker('automatic').exists())

    def test_temperature_inheritance_and_disabled_limit_boundaries(self):
        module=json.dumps(str(self.host.plugin/f'{PLUGIN}.temperature.php'))
        code='(function(){require '+module+''';function get_nvme_info($device,$field){return [70,80];}
        $base=['hotTemp'=>'-1','maxTemp'=>'-1','rotational'=>'1'];
        return [pctDiskTemperatureLimit($base,[],'hotTemp'),
                pctDiskTemperatureLimit(array_replace($base,['hotTemp'=>'0']),[],'hotTemp'),
                pctDiskTemperatureLimit(array_replace($base,['rotational'=>'0']),['hotssd'=>60],'hotTemp'),
                pctDiskTemperatureLimit(array_replace($base,['transport'=>'nvme']),[],'maxTemp'),
                pctCriticalTemperatureDrives(['disk1'=>array_replace($base,['temp'=>53,'status'=>'DISK_OK'])],[],2),
                pctCriticalTemperatureDrives(['disk1'=>array_replace($base,['temp'=>53,'maxTemp'=>0])],[],2)];})()'''
        self.assertEqual(self.host.helper(code),[45,0,60,80,{'disk1':53},[]])

    def test_legacy_history_preserves_missing_values_and_counts_skips(self):
        import html, re
        log=self.root/'boot/config/parity-checks.log'
        rows=['2016 Jul 12 03:15:00|14400|72.5 MB/s|0','2016 Aug  1 11:30:00|12|Unavailable|-4',
              'Jul 12 03:15:00|14400|72.5 MB/s|0','2016 Feb 31 12:00:00|1|1|0',
              '2016 Jul 12 03:15:00|bad|1|0','2016 Jul 12 03:15:00|1|1|SECRET','bad|row',
              '2026 Dec 01 12:00:00|3600|1000000|0|0|check P|1000']
        self.host.write(log,'\n'.join(rows))
        output=self.render(f'{PLUGIN}.history.php')
        records=[json.loads(html.unescape(s)) for s in re.findall(r'data-record="([^"]+)"',output)]
        self.assertEqual([r['result'] for r in records],['passed','canceled','completed'])
        legacy=records[-1]
        self.assertEqual((legacy['date'],legacy['runtimeSeconds'],legacy['bytesPerSecond']),
                         ('2016-07-12 03:15:00',14400,72500000))
        self.assertTrue(all(legacy[key] is None for key in ['sizeKiB','errors','elapsedSeconds','increments']))
        self.assertEqual((legacy['operation'],legacy['mode']),('unknown','unknown'))
        self.assertTrue(all(row['trigger']=='unknown' for row in records))
        self.assertFalse(any(row['fullCheck'] for row in records[1:]))
        for label in ['Legacy records included · 2','Records skipped · 5','Invalid timestamp · 2',
                      'Malformed record · 2','Unsupported format · 1','Not recorded']:
            self.assertIn(label,output)
        self.assertNotIn('SECRET',output)
        self.assertEqual(log.read_text(),'\n'.join(rows))
        self.assertFalse(self.marker('history.overlay').exists())

    def test_history_formats_five_through_ten_fields_are_renderable(self):
        rows=[]
        prefix='2026 Nov 03 10:00:00|3600|1000000|0|0'
        for suffix in ['', '|check P','|check P|1000','|7200|2|Scheduled Correcting Parity-Check','|check P|7200|2|Scheduled Correcting Parity-Check','|check P|1000|7200|2|Scheduled Correcting Parity-Check']:
            rows.append(prefix+suffix)
        self.host.write(self.root/'boot/config/parity-checks.log','\n'.join(rows)+'\n')
        html=self.render(f'{PLUGIN}.history.php')
        self.assertEqual(html.count("data-pct-outcome='passed'"),6)
        self.assertEqual(html.count('&quot;increments&quot;:2'),3)
        self.assertEqual(html.count('&quot;increments&quot;:null'),3)

    def test_history_result_and_export_fields_are_typed_and_read_only(self):
        import html as markup
        import re
        cases = [
            ('188,5 MB/s|0|2|check P|1000|7200|2|Scheduled Non-Correcting Parity-Check','errors',True),
            ('1000000|0|0|check P|1000','passed',True),
            ('2 MiB/s|-4|5|check P|1000','canceled',False),
            ('0|-5|0|check P|1000','failed',False),
            ('0|-7|0|check P|1000','unknown',False),
            ('0|0||check P|1000','unknown',False),
            ('0|0|0|check P|1000|600|1|Partial Correcting Parity-Check','completed',False),
            ('0|0|0|recon Q|1000','completed',False),
            ('0|0|0|recon 1|1000','completed',False),
            ('0|0|0|clear|1000','completed',False),
            ('0|0|0|check|1000','passed',False),
            ('=PRIVATE()|+PRIVATE|@PRIVATE|PRIVATE|1000|600|1|PRIVATE','unknown',False),
        ]
        log = self.root/'boot/config/parity-checks.log'
        overlay = self.marker('history.overlay')
        self.host.write(log, ''.join(f'2026 Dec {i:02d} 15:00:00|3600|{case[0]}\n'
                                     for i,case in enumerate(cases,1)))
        overlay.write_text('{}')
        before = log.read_bytes(),overlay.read_bytes()
        output = self.render(f'{PLUGIN}.history.php')
        records = [json.loads(markup.unescape(s)) for s in re.findall(r'data-record="([^"]+)"', output)][::-1]
        self.assertEqual([(r['result'],r['fullCheck']) for r in records], [c[1:] for c in cases])
        self.assertEqual([r['bytesPerSecond'] for r in records[:3]], [188500000,1000000,2097152])
        self.assertEqual([r['operation'] for r in records[6:11]], ['partial','paritysync','datarebuild','diskclear','readcheck'])
        self.assertEqual(records[0]['inactiveSeconds'],3600)
        self.assertIsNone(records[6]['inactiveSeconds'])
        self.assertNotIn('PRIVATE', json.dumps(records))
        self.assertEqual(before, (log.read_bytes(),overlay.read_bytes()))

    def native_callback(self, *arguments):
        result=subprocess.run(['php','-d','short_open_tag=1',str(self.main),'mdcmd','crond',*arguments],env=dict(os.environ,PCT_PLUS_FIXTURE=str(self.root),**self.dispatch_env()),text=True,capture_output=True)
        self.assertEqual((result.returncode,result.stderr),(0,''),result.stdout+result.stderr)

    def test_native_bare_check_callback_needs_no_optional_argument(self):
        self.active()
        self.native_callback('check')
        self.assertTrue((self.config/f'{PLUGIN}.scheduled').exists())

    def test_failed_native_cancel_and_pause_preserve_active_owner(self):
        self.active();self.disk(30)
        marker=self.config/f'{PLUGIN}.hot';marker.write_text('parity')
        self.native_callback('nocheck','PAUSE')
        progress=self.config/f'{PLUGIN}.progress'
        self.assertFalse(progress.exists())
        self.native_callback('nocheck')
        self.assertTrue(marker.exists())
        self.assertFalse(progress.exists())
        var=self.root/'var/local/emhttp/var.ini';var.write_text(var.read_text().replace('mdResync="1"','mdResync="0"'))
        self.native_callback('check','resume')
        self.assertFalse(progress.exists())

    def test_conflicting_trigger_diagnostic_uses_the_action_value(self):
        self.active()
        for suffix in ['scheduled','automatic']:
            (self.config/f'{PLUGIN}.{suffix}').write_text('fixture')
        self.assertEqual(self.host.helper('operationTriggerType()'), 'AUTOMATIC')
        self.assertIn('scheduled and automatic check P', (self.config/f'{PLUGIN}.log').read_text())

    def test_unknown_trigger_diagnostic_does_not_read_an_undefined_variable(self):
        code='(function(){require '+json.dumps(str(ROOT/'scripts/php_functions.php'))+';eval(pctFixtureFunctions('+json.dumps(str(self.main))+',["configuredAction","isRunInIncrements"]));return configuredAction();})()'
        self.assertFalse(self.host.helper(code))
