"""Apply and preview checks against an isolated copy of the plugin."""
import json
import os
import shutil
import unittest

from build_package import PLUGIN
import test_runtime


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class FormValidation(unittest.TestCase):
    def setUp(self):
        self.host = test_runtime.Runtime('test_cli_name_catalog_and_log_brand')
        self.host.setUp()
        self.addCleanup(self.host.doCleanups)

    def apply(self, values, status=0):
        self.host.command('apply-settings', expected_status=status, arguments=(json.dumps(values),))

    def test_fresh_apply_survives_global_smart_settings_and_reload(self):
        self.host.cfg.write_bytes((self.host.plugin/'default.cfg').read_bytes())
        self.host.write(self.host.root/'etc/unraid-version', 'version="7.4.1"\n')
        smart = self.host.root/'boot/config/smart-all.cfg'
        for content in ['smSelect="1"\n', '[broken\n']:
            smart.write_text(content)
            for pause, shutdown in [('1','0'), ('0','1'), ('1','1')]:
                self.apply(dict(parityTuningPlusResumeMinute='22', parityTuningPlusHeat=pause,
                                parityTuningPlusHeatShutdown=shutdown))
                cfg = self.host.helper('pctLoadConfig()')
                self.assertEqual([cfg['parityTuningPlus'+key] for key in ('ResumeMinute','Heat','HeatShutdown')],
                                 ['22', pause, shutdown])
                self.assertIn('22 0 * * * ', (self.host.config/f'{PLUGIN}.cron').read_text())
                self.assertEqual(smart.read_text(), content)

    def test_per_disk_overrides_match_native_merge_and_refresh_in_process(self):
        (self.host.root/'var/local/emhttp/disks.ini').write_text(
            '[parity]\nid="A"\ntemp="34"\nhotTemp="-1"\n[cache]\nid="B"\ntemp="46"\n')
        smart = self.host.root/'boot/config/smart-one.cfg'
        smart.write_text('[A]\nhotTemp="37"\nmaxTemp="0"\n[B]\nhotTemp="5"\nmaxTemp="48"\n')
        (self.host.root/'boot/config/smart-all.cfg').write_text('smSelect=1\n')
        values = self.host.helper(r'''(function(){
            global $docroot, $var, $disks;
            require_once PARITY_TUNING_PLUS_EMHTTP_DIR . "/parity.check.tuning.plus.temperature.php";
            require_once "$docroot/webGui/include/CustomMerge.php";
            $cfg = pctLoadConfig();
            $before = [$disks["parity"]["hotTemp"], $disks["cache"]["maxTemp"]];
            $initial = [pctMinimumHeatLimit(), pctReadArrayTemperatures($cfg)["hot"], pctReadCriticalDrives($cfg)];
            file_put_contents(CONFIG_DIR . "/smart-one.cfg", "[A]\nhotTemp=0\n[B]\nmaxTemp=0\n");
            return [$before, $initial, pctMinimumHeatLimit(), pctReadCriticalDrives($cfg), $disks["parity"]["hotTemp"]];
        })()''')
        self.assertEqual(values, [['37','48'], [37, {'parity':34}, {'cache':46}], None, [], '37'])
        smart.write_text('[A]\nhotTemp="37"\n[B]\nmaxTemp="48"\n')
        self.apply(dict(parityTuningPlusHeat='1', parityTuningPlusHeatLow='37'), status=1)
        self.apply(dict(parityTuningPlusHeatShutdown='1', parityTuningPlusHeatCritical='48'), status=1)
        self.apply(dict(parityTuningPlusHeat='1', parityTuningPlusHeatLow='36'))

    def test_invalid_temperature_data_blocks_automatic_resume_and_shutdown(self):
        self.host.write(self.host.root/'var/local/emhttp/disks.ini', '[parity]\nid="A"\ntemp="61"\n')
        self.apply(dict(parityTuningPlusHeat='1', parityTuningPlusHeatShutdown='1'))
        saved = self.host.cfg.read_bytes()
        # A malformed individual limit does not suppress the independent protection.
        for data, expected in [('[broken\n', [True, []]), ('[A]\nhotTemp[]=2\n', [True, {'parity':61}]),
                               ('[A]\nmaxTemp="oops"\n', [False, []])]:
            self.host.write(self.host.root/'boot/config/smart-one.cfg', data)
            self.apply(dict(parityTuningPlusResumeMinute='22'), status=1)
            self.assertEqual(self.host.cfg.read_bytes(), saved)
            self.assertEqual(self.host.helper('''(function(){
                require_once PARITY_TUNING_PLUS_EMHTTP_DIR . "/parity.check.tuning.plus.temperature.php";
                return [pctReadArrayTemperatures(pctLoadConfig())["unknown"],pctReadCriticalDrives(pctLoadConfig())];
            })()'''), expected)
        self.apply(dict(parityTuningPlusHeat='0', parityTuningPlusHeatShutdown='0'))

    def test_log_targets_survive_apply_and_defaults_use_syslog_only(self):
        self.host.cfg.unlink()
        flash = self.host.config/f'{PLUGIN}.log'
        syslog = self.host.root/'syslog'
        (self.host.root/'bin/logger').write_text('#!/bin/sh\necho "$*" >> "$PCT_PLUS_FIXTURE/syslog"\n')
        self.host.command('config')
        self.assertIn('Configuration', syslog.read_text())
        self.assertFalse(flash.exists())
        for mode, target in [('0','1'), ('1','2'), ('0','2'), ('0','0'), ('0','1')]:
            self.apply(dict(parityTuningPlusLogging=mode, parityTuningPlusLogTarget=target))
            self.assertEqual(self.host.helper('pctLoadConfig()')['parityTuningPlusLogTarget'], target)
            syslog.write_bytes(b'')
            flash.write_bytes(b'')
            self.host.command('config')
            self.assertEqual('Configuration' in syslog.read_text(), target != '2')
            self.assertEqual('Configuration' in flash.read_text(), target != '0')
        previous = flash.read_bytes()
        self.host.command('defaults')
        self.assertEqual(self.host.helper('pctLoadConfig()')['parityTuningPlusLogTarget'], '0')
        self.assertIn('Settings reset to default values', syslog.read_text())
        self.assertEqual(flash.read_bytes(), previous)

    def test_ineligible_schedule_choices_are_retained_but_inactive(self):
        cron = self.host.config/f'{PLUGIN}.cron'
        disks = self.host.root/'var/local/emhttp/disks.ini'
        native = self.host.root/'boot/config/plugins/dynamix/dynamix.cfg'
        self.apply(dict(parityTuningPlusScheduled='0', parityTuningPlusRecon='1', parityTuningPlusClear='1'))

        def check(state, types):
            preview = self.preview(dict(parityTuningPlusFrequency='0'))
            self.assertEqual((preview['state'], preview['types']), (state, types))
            self.assertEqual(bool(preview['events']), bool(types))
            for job in ('"pause"', '"resume"'):
                self.assertEqual(job in cron.read_text(), bool(types))
            self.assertIn('"monitor"', cron.read_text())
            for action, kind in [('recon D1','Recon'), ('clear D1','Clear'), ('check','Scheduled')]:
                self.assertEqual(self.host.helper(
                    f"pctOperationUsesSchedule(pctLoadConfig(), '{action}', 'SCHEDULED', $parityTuningPlusCumulative)"),
                    kind in types)

        check('enabled', ['Recon','Clear'])
        disks.write_text('[parity]\nstatus="DISK_NP_DSBL"\n')
        # A stale form must not clear switches that are no longer applicable.
        self.apply(dict(parityTuningPlusFrequency='0', parityTuningPlusRecon='0', parityTuningPlusClear='0'))
        check('disabled', [])
        self.apply(dict(parityTuningPlusScheduled='1'))
        check('enabled', ['Scheduled'])
        disks.write_text('[parity2]\nstatus="DISK_OK"\n')
        native.write_text('[parity]\ncumulative="1"\n')
        self.apply(dict(parityTuningPlusFrequency='0', parityTuningPlusScheduled='0'))
        check('native', [])
        native.write_text('[parity]\ncumulative="0"\n')
        self.host.command('updatecron')
        check('enabled', ['Scheduled','Recon','Clear'])

    def test_stopping_marker_survives_config_until_array_lifecycle_recovers(self):
        state = self.host.root/'var/local/emhttp/var.ini'
        marker = self.host.config/f'{PLUGIN}.stopping'
        marker.write_text('stopping')
        self.host.command('started')
        self.assertTrue(marker.exists(), 'Native array is still stopped')
        self.host.command('starting')
        state.write_text(state.read_text().replace('mdState="STOPPED"', 'mdState="STARTED"'))
        self.host.command('config')
        self.host.command('stopped')
        self.assertTrue(marker.exists(), 'A stale stopped callback must not clear the guard')
        self.assertFalse(self.host.helper('pctCanStartPartial()'))
        self.host.command('started')
        self.assertFalse(marker.exists())
        self.assertTrue(self.host.helper('pctCanStartPartial()'))

    def test_saved_partial_correction_requires_literal_opt_in(self):
        for setting in ['yes', 'true', 'on', '"yes"', '01', '2', '0', '1', '"1"']:
            with self.subTest(setting=setting):
                host = test_runtime.Runtime('test_cli_name_catalog_and_log_brand')
                host.setUp()
                self.addCleanup(host.doCleanups)
                state = host.root/'var/local/emhttp/var.ini'
                state.write_text(state.read_text().replace('mdState="STOPPED"', 'mdState="STARTED"'))
                host.simulate_kernel()
                with host.cfg.open('a') as cfg:
                    cfg.write(f'parityProblemPlusEndSector="100"\nparityProblemPlusCorrect={setting}\n')
                original = host.cfg.read_bytes()
                calls = host.root/'mdcmd-calls'
                if setting in ['0', '1', '"1"']:
                    host.command('partial')
                    mode = 'nocorrect' if setting == '0' else 'correct'
                    self.assertEqual(calls.read_text(), f'check {mode} 0\n')
                else:
                    host.command('partial', expected_status=1)
                    self.assertFalse(calls.exists())
                self.assertEqual(host.cfg.read_bytes(), original)

    def preview(self, draft):
        endpoint = json.dumps(str(self.host.plugin / f'{PLUGIN}.preview.php'))
        return self.host.helper(
            '(function(){global $parityTuningPlusCfg,$parityTuningPlusCumulative;'
            '$_GET["settings"]=' + json.dumps(json.dumps(draft)) + ';ob_start();require ' + endpoint +
            ';return json_decode(ob_get_clean(),true);})()')

    def test_decimal_offset_gap_survives_save_and_reload(self):
        for pause, resume in [('3.1', '4.1'), ('3.100', '4.10'), ('.9', '1.901')]:
            self.apply(dict(parityTuningPlusHeat='1', parityTuningPlusHeatHigh=pause,
                            parityTuningPlusHeatLow=resume))
            loaded = self.host.helper('pctLoadConfig()')
            self.assertEqual((loaded['parityTuningPlusHeatHigh'], loaded['parityTuningPlusHeatLow']),
                             (pause, resume))
        saved = self.host.cfg.read_bytes()
        for resume in ['4.09999999999999999', '3.99']:
            self.apply(dict(parityTuningPlusHeatHigh='3.1', parityTuningPlusHeatLow=resume), status=1)
            self.assertEqual(self.host.cfg.read_bytes(), saved)

    def test_pause_offsets_respect_enabled_array_limits_and_runtime_changes(self):
        disks = self.host.root/'var/local/emhttp/disks.ini'
        native = self.host.root/'boot/config/plugins/dynamix/dynamix.cfg'
        native.write_text('[display]\nhot="45"\nhotssd="40"\n')
        entries = ('[parity]\nstatus="DISK_OK"\ntemp="34"\nhotTemp="-1"\n'
                   '[disk1]\nrotational="0"\nhotTemp="-1"\ntemp="34"\n'
                   '[disk2]\nstatus="DISK_OK"\nhotTemp="0"\ntemp="80"\n'
                   '[cache]\nhotTemp="2"\ntemp="70"\n')
        disks.write_text(entries)
        self.apply(dict(parityTuningPlusHeat='1', parityTuningPlusHeatHigh='3', parityTuningPlusHeatLow='8'))
        saved = self.host.cfg.read_bytes()
        for pause,resume in [('45','46'), ('3','40'), ('39','40')]:
            self.apply(dict(parityTuningPlusHeatHigh=pause, parityTuningPlusHeatLow=resume), status=1)
            self.assertEqual(self.host.cfg.read_bytes(),saved)
        self.apply(dict(parityTuningPlusHeatHigh='35',parityTuningPlusHeatLow='39'))
        saved = self.host.cfg.read_bytes()
        disks.write_text(entries.replace('hotTemp="-1"', 'hotTemp="35"'))
        self.apply(dict(parityTuningPlusHeatLow='37'),status=1)
        check = ('(function(){require_once PARITY_TUNING_PLUS_EMHTTP_DIR . "/parity.check.tuning.plus.temperature.php";'
                 'return pctReadArrayTemperatures(pctLoadConfig());})()')
        self.assertEqual(self.host.helper(check)['hot'], {'parity':34, 'disk1':34})
        disks.write_text(disks.read_text().replace('temp="34"', 'temp="25"'))
        self.assertEqual(self.host.helper(check), {'hot':[], 'warm':[], 'unknown':False})
        self.assertEqual(self.host.cfg.read_bytes(),saved)
        self.apply(dict(parityTuningPlusHeat='0'))

    def test_custom_names_and_notification_only_mode_survive_reload(self):
        self.apply(dict(parityTuningPlusMover='0', parityTuningPlusBackup='0', parityTuningPlusBackground='1',
                        parityTuningPlusFrequency='1',parityTuningPlusResumeCustom='5 0 * jan-mar sun,mon'))
        loaded = self.host.helper('pctLoadConfig()')
        self.assertEqual(loaded['parityTuningPlusResumeCustom'],'5 0 * 1-3 0,1')
        self.assertEqual(loaded['parityTuningPlusBackground'],'1')
        original = self.host.cfg.read_bytes()
        draft = dict(parityTuningPlusResumeCustom='5 0 * janfeb sunmon')
        self.assertEqual(self.preview(draft)['state'], 'invalid')
        self.apply(draft, status=1)
        self.assertEqual(self.host.cfg.read_bytes(),original)
        self.apply(dict(parityTuningPlusBackground='0'))
        self.assertEqual(self.host.helper('pctLoadConfig()')['parityTuningPlusBackground'],'0')

    def test_inactive_custom_fields_and_unrelated_preview_edits(self):
        self.apply(dict(parityTuningPlusFrequency='1', parityTuningPlusResumeCustom='5 4 * * *',
                        parityTuningPlusPauseCustom='5 6 * * *'))
        draft = dict(parityTuningPlusResumeCustom='0 1 * * *'.ljust(257))
        for frequency in ['0', '2']:
            draft['parityTuningPlusFrequency'] = frequency
            self.apply(draft)
            loaded = self.host.helper('pctLoadConfig()')
            self.assertEqual(loaded['parityTuningPlusResumeCustom'], '5 4 * * *')
            self.assertEqual(loaded['parityTuningPlusFrequency'], frequency)
        saved = self.host.cfg.read_bytes()
        heat = dict(parityTuningPlusHeat='1', parityTuningPlusHeatHigh='5', parityTuningPlusHeatLow='4')
        self.assertEqual(self.preview({**draft, **heat})['state'], 'enabled')
        self.apply({**draft, **heat}, status=1)
        draft['parityTuningPlusFrequency'] = '1'
        self.assertEqual(self.preview(draft)['state'], 'invalid')
        self.apply(draft, status=1)
        self.assertEqual(self.host.cfg.read_bytes(), saved)
