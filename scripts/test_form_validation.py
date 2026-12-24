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
