"""Private History metadata must not displace native evidence or borrow a new layout."""
import hashlib
import html
import json
import os
import re
import shutil
import unittest

from test_completion_safety import fixture


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class HistoryIntegrity(unittest.TestCase):
    finish = 1793703600
    stamp = '2026 Nov  3 11:00:00'
    desc = 'Manual Non-Correcting Parity-Check'

    def test_invalid_annotation_cannot_replace_a_native_failure(self):
        with fixture() as a:
            native = a.root/'boot/config/parity-checks.log'
            failure = self.stamp+'|3600|1000000|-5|7|check P|1000'
            native.write_text(failure+'\n')
            overlay = a.marker('history.overlay')
            fields = [self.stamp, '3600', '1', '0', '0', 'check P', '1000', '3600', '1', self.desc]
            original = dict(finish=self.finish, action='check P', sizeKiB=1000, utcOffset=0, row='|'.join(fields))
            broken = [dict(original, **change) for change in (
                {'utcOffset':3600}, {'utcOffset':'0'}, {'row':'|'.join(fields[:7])},
                {'sizeKiB':999}, {'report':{'size':999}}, {'action':'check Q'})]
            for index, value in [(0,'bad date'),(0,'2026 Nov 31 11:00:00'),(0,'2026 Nov  3 10:59:59'),
                                 (1,'bad'),(3,'bad'),(4,'bad'),(5,'check Q'),(6,'999'),(6,'bad'),
                                 (7,'bad'),(8,'0'),(9,'Partial Non-Correcting Parity-Check')]:
                changed = fields.copy()
                changed[index] = value
                broken.append(dict(original,row='|'.join(changed)))
            for entry in broken:
                with self.subTest(entry=entry):
                    data = json.dumps({str(self.finish)+'|check P':entry,
                                       'hide:'+hashlib.sha256(failure.encode()).hexdigest():{'hide':True}})
                    overlay.write_text(data)
                    self.assertEqual(a.host.history_rows(), [failure])
                    markup = a.render('parity.check.tuning.plus.history.php')
                    row, = re.findall('data-record="([^"]+)"', markup)
                    record = json.loads(html.unescape(row))
                    self.assertEqual((record['result'], record['errors']), ('failed', 7))
                    self.assertEqual(overlay.read_text(), data)
                    self.assertEqual(native.read_text(), failure+'\n')

    def test_valid_legacy_rows_still_merge_a_late_failure(self):
        with fixture() as a:
            native = a.root/'boot/config/parity-checks.log'
            native.write_text(self.stamp+'|600|1|-5|9|check P|1000\n')
            for suffix in ['', '|check P', '|check P|1000']:
                with self.subTest(suffix=suffix):
                    row = self.stamp+'|3600|1|0|0'+suffix+'|7200|2|'+self.desc
                    entry = dict(finish=self.finish, action='check P', row=row, source=None)
                    a.marker('history.overlay').write_text(json.dumps({str(self.finish)+'|check P':entry}))
                    self.assertEqual(a.host.history_rows(), [row.replace('|0|0|','|-5|9|')])

    def test_delayed_completion_uses_only_its_own_slot_layout(self):
        for mode in ['unchanged','added','reboot','next-run']:
            with self.subTest(mode=mode), fixture() as a:
                a.active()
                a.disk(30)
                a.enable_history_scaling()
                a.host.simulate_kernel()
                inventory = a.root/'var/local/emhttp/disks.ini'
                with inventory.open('a') as stream:
                    stream.write('[disk1]\nname="disk1"\nstatus="DISK_OK"\nsize="950"\ntemp="27"\n')
                a.host.command('monitor')
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=self.finish)
                overlay = a.marker('history.overlay')
                overlay.mkdir()
                a.host.command('analyze')
                self.assertIn('COMPLETED|', a.marker('progress').read_text())
                if mode != 'unchanged':
                    with inventory.open('a') as stream:
                        stream.write('[disk2]\nname="disk2"\nstatus="DISK_OK"\nsize="900"\ntemp="28"\n')
                if mode == 'reboot':
                    (a.root/'var/run/parity.check.tuning.plus.trace').unlink()
                elif mode == 'next-run':
                    a.host.command('nocorrect')
                    self.assertEqual(len(list(a.config.glob('*.progress.pending.*'))), 1)
                overlay.rmdir()
                a.host.command('monitor')
                entry, = json.loads(overlay.read_text()).values()
                expected = hashlib.sha256(b'{"disk1":950,"parity":1000}').hexdigest()
                known = mode in ['unchanged','added']
                self.assertEqual(entry['layout'], expected if known else '')
                self.assertEqual(entry['report']['layout'], {'key':expected,'parity':1,'data':1} if known else [])
                group, comparisons = a.host.helper("""(function(){
                    require PARITY_TUNING_PLUS_EMHTTP_DIR.'/parity.check.tuning.plus.report.php';
                    $layout = pctReportLayout();
                    [, $sources] = pctAssistantRateSamples(1000,$layout['key']);
                    $next = pctReportData('completion','check P',0,'MANUAL',0,0,1000,1000,
                        1793703700,1793707300,3600,1,[],['layout'=>$layout]);
                    return [$sources['noncorrecting']['group'] ?? null, count(pctReportComparisons($next, 5))];
                })()""")
                self.assertEqual(group, 'matched' if mode=='unchanged' else (None if known else 'mode'))
                self.assertEqual(comparisons, int(mode=='unchanged'))

    def test_recorded_heat_limits_match_runtime_fallback(self):
        with fixture() as a:
            a.active()
            a.disk(30)
            a.configure({'parityTuningPlusHeat':'1','parityTuningPlusHeatHigh':'45','parityTuningPlusHeatLow':'46'})
            a.host.command('monitor')
            trace = a.root/'var/run/parity.check.tuning.plus.trace'
            reading = json.loads(trace.read_text())['drives']['parity']
            self.assertEqual((reading['pause'],reading['resume']), (42,37))
            inventory = a.root/'var/local/emhttp/disks.ini'
            inventory.write_text(inventory.read_text().replace('hotTemp="45"','hotTemp="0"'))
            a.host.command('monitor')
            reading = json.loads(trace.read_text())['drives']['parity']
            self.assertEqual((reading['pause'],reading['resume']), (None,None))
            overrides = a.root/'boot/config/smart-one.cfg'
            overrides.write_text('[fixture-disk]\nhotTemp=37\n')
            a.host.command('monitor')
            reading = json.loads(trace.read_text())['drives']['parity']
            self.assertEqual((reading['pause'],reading['resume']), (34,29))
            overrides.write_text('[different-disk]\nhotTemp=37\n')
            a.host.command('monitor')
            reading = json.loads(trace.read_text())['drives']['parity']
            self.assertEqual((reading['pause'],reading['resume']), (None,None))
