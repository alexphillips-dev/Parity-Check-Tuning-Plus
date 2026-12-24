"""Exercise server-local History with a distinct PHP default and synthetic native state."""
from datetime import datetime
import hashlib
import html
import json
import os
import re
import shutil
import unittest
from zoneinfo import ZoneInfo

from test_completion_safety import fixture


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class HistoryTime(unittest.TestCase):
    def configure(self, a):
        (a.root/'etc/localtime').symlink_to('/usr/share/zoneinfo/America/New_York')
        helpers = a.root/'usr/local/emhttp/webGui/include/Helpers.php'
        with helpers.open('a') as stream:
            stream.write("\ndate_default_timezone_set('UTC');\n")
        self.assertEqual(a.host.helper('date_default_timezone_get()'), 'UTC')

    def test_server_time_reconciles_native_failure_despite_legacy_journal_clock(self):
        for suffix in ('', '|check P', '|check P|1000'):
            with self.subTest(suffix=suffix), fixture() as a:
                self.configure(a)
                a.arm_completion_shutdown()
                # An older journal can contain a different PHP clock string.
                journal = a.marker('progress')
                lines = journal.read_text().splitlines()
                for i in range(1, len(lines)):
                    row = lines[i].split('|')
                    row[1] = '2026 Nov  3 04:00:00'
                    row[2] = '1793700000'
                    lines[i] = '|'.join(row)
                journal.write_text('\n'.join(lines)+'\n')
                a.marker('shutdown').write_text(hashlib.sha256(lines[1].encode()).hexdigest())
                native = a.root/'boot/config/parity-checks.log'
                original = '2026 Nov  3 06:00:00|3600|1000000|-5|9'+suffix+'\n'
                native.write_text(original)
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600)
                a.host.command('monitor')
                self.assertFalse((a.root/'shutdown-calls').exists())
                self.assertEqual(native.read_text(), original)
                row, = a.host.history_rows()
                self.assertEqual(row.split('|')[0], '2026 Nov  3 06:00:00')
                self.assertEqual(row.split('|')[3:5], ['-5', '9'])
                self.assertIn('aborted (9 errors)', a.marker('log').read_text())

    def test_only_compatible_unambiguous_rows_can_confirm_a_clean_finish(self):
        for stamp, fields, shutdown in [
                ('06:00:00', '0|0|check P|1000', True),
                ('06:00:00', '-5|9|check Q|1000', True),
                ('06:00:00', '-5|9|check P|2000', True),
                ('06:00:01', '-5|9|check P|1000', True),
                ('06:00:00', '-5', False),
                ('11:00:00', '-5|9|check P|1000', False)]:
            with self.subTest(stamp=stamp, fields=fields), fixture() as a:
                self.configure(a)
                a.arm_completion_shutdown()
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600)
                native = a.root/'boot/config/parity-checks.log'
                native.write_text(f'2026 Nov 03 {stamp}|3600|1000000|{fields}\n')
                a.host.command('monitor')
                self.assertEqual((a.root/'shutdown-calls').exists(), shutdown)
                if fields.startswith('-5'):
                    self.assertIn(native.read_text().strip(), a.host.history_rows())

    def test_repeated_wall_time_preserves_distinct_reports_and_vetoes_shutdown(self):
        zone = ZoneInfo('America/New_York')
        times = [int(datetime(2025, 11, 2, 1, 30, fold=i, tzinfo=zone).timestamp()) for i in (0, 1)]
        with fixture() as a:
            self.configure(a)
            a.disk(30)
            a.configure({'parityTuningPlusShutdown':'1'})
            a.host.simulate_kernel()
            a.render('parity.check.tuning.plus.history.php')
            for finish in times:
                a.native_state(sbSynced=finish-600, sbSynced2=0)
                a.active()
                a.host.command('monitor')
                self.assertTrue(a.marker('shutdown').exists())
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=finish)
                native = a.root/'boot/config/parity-checks.log'
                native.write_text('2025 Nov  2 01:30:00|600|1000000|-5|9|check P|1000\n')
                a.host.command('monitor')
                self.assertFalse((a.root/'shutdown-calls').exists())
            self.assertIn(native.read_text().strip(), a.host.history_rows())
            saved = json.loads(a.marker('history.overlay').read_text())
            self.assertEqual(sorted(entry['finish'] for entry in saved.values()), times)
            self.assertEqual(sorted(entry['utcOffset'] for entry in saved.values()), [-18000, -14400])
            for entry in saved.values():
                self.assertEqual(entry['report']['segments'][-1]['end'], entry['finish'])
                entry['waits'] = {'manual': 1 + times.index(entry['finish'])}
            a.marker('history.overlay').write_text(json.dumps(saved))
            markup = a.render('parity.check.tuning.plus.history.php')
            records = [json.loads(html.unescape(data)) for data in re.findall('data-record="([^"]+)"', markup)]
            self.assertEqual([r['waitSeconds'] for r in records if r['increments']], [{'manual':2}, {'manual':1}])
            settings = a.render('Parity.check.tuning.plus.page')
            for offset in ('-04:00', '-05:00'):
                self.assertIn('2025-11-02 01:30 '+offset, settings)
            results = a.host.helper("""(function(){
                require PARITY_TUNING_PLUS_EMHTTP_DIR.'/parity.check.tuning.plus.report.php';
                return [array_column(pctReportChoices(),'end'),
                    pctHistoryTimestamp('2025 Nov  2 01:30:00'),
                    pctHistoryTimes('2025 Mar  9 02:30:00')];
            })()""")
            self.assertEqual(results, [times[::-1], False, []])

    def test_original_epoch_survives_zone_change_to_a_skipped_wall_time(self):
        with fixture() as a:
            finish = int(datetime(2025, 3, 9, 2, 30, tzinfo=ZoneInfo('UTC')).timestamp())
            with (a.root/'usr/local/emhttp/webGui/include/Helpers.php').open('a') as stream:
                stream.write("\ndate_default_timezone_set('UTC');\n")
            a.active()
            a.disk(30)
            a.enable_history_scaling()
            a.native_state(sbSynced=finish-600)
            a.host.command('monitor')
            a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=finish)
            a.host.command('monitor')
            overlay = a.marker('history.overlay')
            original = overlay.read_bytes()
            entry, = json.loads(original).values()
            self.assertEqual(entry['utcOffset'], 0)
            self.configure(a)
            result = a.host.helper("""(function(){
                require PARITY_TUNING_PLUS_EMHTTP_DIR.'/parity.check.tuning.plus.report.php';
                $choices = array_values(pctReportChoices());
                return [$choices[0]['end'], $choices[0]['data']['date']];
            })()""")
            self.assertEqual(result, [finish, '2025-03-08 21:30:00'])
            self.assertEqual(overlay.read_bytes(), original)
