"""Completion safety across the real monitor, journal, History and reporting paths."""
import base64
from contextlib import contextmanager
import hashlib
import json
import os
import shutil
import unittest

import test_audit
import test_completion
import test_mail


@contextmanager
def fixture(kind=test_audit.Audit):
    case = kind()
    try:
        case.setUp()
        yield case
    finally:
        case.doCleanups()


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class CompletionSafety(unittest.TestCase):
    def test_running_errors_veto_shutdown_after_counter_resets(self):
        for resumed in (False, True):
            with self.subTest(resumed=resumed), fixture() as a:
                a.arm_completion_shutdown()
                if resumed:
                    a.native_state(mdResync=0, sbSynced2=1793700600, sbSyncExit=-4)
                    a.host.command('monitor')
                    a.native_state(mdResync=1, sbSynced=1793700900, sbSynced2=0, sbSyncExit=0,
                                   sbSyncErrs=7)
                    a.command_hook('mdcmd', 'emhttpd', 'check', 'resume')
                for position, errors in [(500, 7), (600, 7), (700, 2)]:
                    a.native_state(mdResyncPos=position, sbSyncErrs=errors)
                    a.host.command('monitor')
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600, sbSyncErrs=0)
                a.host.command('monitor')
                self.assertFalse((a.root/'shutdown-calls').exists())
                saved = next(iter(json.loads(a.marker('history.overlay').read_text()).values()))
                self.assertEqual(saved['report']['segments'][-1]['errors'], 7)
                self.assertEqual(a.host.history_rows()[0].split('|')[4], '7')
                self.assertIn('finished (7 errors)', a.marker('log').read_text())

    def test_previous_finish_counter_at_start_is_not_a_current_checkpoint(self):
        with fixture() as a:
            a.native_state(sbSynced2=1793699900, sbSyncErrs=9, sbSyncExit=-4)
            a.arm_completion_shutdown()
            a.native_state(mdResyncPos=500, sbSynced2=0, sbSyncErrs=0, sbSyncExit=0)
            a.host.command('monitor')
            a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600)
            a.host.command('monitor')
            saved = next(iter(json.loads(a.marker('history.overlay').read_text()).values()))
            self.assertEqual(saved['report']['segments'][-1]['errors'], 0)
            self.assertEqual(a.host.history_rows()[0].split('|')[4], '0')
            self.assertTrue((a.root/'shutdown-calls').exists())

    def test_retry_rejects_contradictory_terminals_and_preserves_native_failure(self):
        for field, bad in [(3, '1793700001'), (4, '1793703599'), (8, '1'), (9, '500'),
                           (10, '2000'), (11, '1'), (12, 'recon D1')]:
            with self.subTest(field=field), fixture() as a:
                a.arm_completion_shutdown()
                a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600)
                overlay = a.marker('history.overlay')
                overlay.mkdir()
                a.host.command('analyze')
                overlay.rmdir()
                progress = a.marker('progress')
                original = progress.read_text()
                lines = original.splitlines()
                terminal = lines[-1].split('|')
                self.assertEqual(terminal[0], 'COMPLETED')
                terminal[field] = bad
                damaged = '\n'.join(lines[:-1] + ['|'.join(terminal)]) + '\n'
                progress.write_text(damaged)
                native = '2026 Nov 03 11:00:00|3600|1000000|-5|9|check P|1000'
                (a.root/'boot/config/parity-checks.log').write_text(native + '\n')
                a.host.command('monitor')
                self.assertFalse((a.root/'shutdown-calls').exists())
                self.assertEqual(a.host.history_rows(), [native])
                self.assertFalse(overlay.exists())
                self.assertEqual(progress.read_text(), damaged)
                progress.write_text(original)
                a.host.command('monitor')
                row, = a.host.history_rows()
                self.assertEqual(row.split('|')[3:7], ['-5', '9', 'check P', '1000'])
                self.assertFalse((a.root/'shutdown-calls').exists())

    def test_retry_checks_native_identity_and_allows_cleared_fields(self):
        with fixture() as a:
            a.arm_completion_shutdown()
            a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=1793703600,
                           mdResyncAction='', mdResyncSize=0)
            overlay = a.marker('history.overlay')
            overlay.mkdir()
            a.host.command('analyze')
            overlay.rmdir()
            for key, bad, reset in [('sbSynced', 1793700001, 1793700000),
                                    ('sbSynced2', 1793703601, 1793703600),
                                    ('mdResyncSize', 2000, 0), ('mdResyncCorr', 1, 0),
                                    ('mdResyncAction', 'recon D1', '')]:
                with self.subTest(key=key):
                    a.native_state(**{key: bad})
                    a.host.command('analyze')
                    self.assertFalse(overlay.exists())
                    self.assertTrue(a.marker('progress').exists())
                    a.native_state(**{key: reset})
            a.host.command('analyze')
            row, = a.host.history_rows()
            self.assertEqual(row.split('|')[3:7], ['0', '0', 'check P', '1000'])
            self.assertTrue((a.root/'shutdown-calls').exists())

    def test_duplicate_notice_requires_complete_matching_state(self):
        with fixture(test_completion.Completion) as a:
            a.prepare()
            a.analyze()
            self.assertTrue(a.receipt.is_file())
            state = a.root/'var/local/emhttp/var.ini'
            original = dict(line.split('=', 1) for line in state.read_text().splitlines())
            for key, invalid in [('mdResync', '1'), ('mdState', 'BOGUS'),
                                 ('mdResyncAction', 'check Q'), ('mdResyncSize', '2000'),
                                 ('mdResyncCorr', '2'), ('mdResyncPos', '4'),
                                 ('sbSynced', '0'), ('sbSynced2', '0'),
                                 ('sbSyncExit', '-4'), ('sbSyncErrs', '5')]:
                for value in (None, invalid):
                    with self.subTest(key=key, value=value):
                        fields = dict(original)
                        if value is None:
                            del fields[key]
                        else:
                            fields[key] = json.dumps(value)
                        state.write_text(''.join(f'{k}={v}\n' for k, v in fields.items()))
                        a.calls.unlink(missing_ok=True)
                        a.run_native()
                        self.assertEqual(len(a.messages()), 1)
            for cleared in (False, True):
                fields = dict(original)
                if cleared:
                    fields.update(mdResyncAction='""', mdResyncSize='"0"', mdResyncCorr='"0"')
                state.write_text(''.join(f'{k}={v}\n' for k, v in fields.items()))
                a.calls.unlink(missing_ok=True)
                a.run_native()
                self.assertEqual(a.messages(), [])

    def test_history_reconciliation_is_independent_of_row_order_and_preserves_late_cancel(self):
        for statuses in [(-4, -4, 0), (0, -4, -4), (-4, 0, -4)]:
            with self.subTest(statuses=statuses), fixture(test_completion.Completion) as a:
                a.prepare()
                stamp = a.stamp(a.finish)
                rows = [f'{stamp}|{duration}|1|{code}|0|check P|1000'
                        for duration, code in enumerate(statuses, 3598)]
                other = f'{stamp}|3600|1|-5|8|check Q|1000'
                a.history.write_text('\n'.join(rows + [other, rows[0]]) + '\n')
                a.analyze()
                self.assertIn('finished (0 errors)', a.option(a.messages()[0], '-s'))
                for order in [rows, rows[::-1]]:
                    a.history.write_text('\n'.join(order + [other]) + '\n')
                    unrelated, merged = a.host.history_rows()
                    self.assertEqual(unrelated, other)
                    self.assertEqual(merged.split('|')[3:5], ['0', '0'])
                with a.history.open('a') as history:
                    history.write(f'{stamp}|3601|1|-4|0|check P|1000\n')
                self.assertEqual(a.host.history_rows()[-1].split('|')[3], '-4')

    def test_matching_failure_takes_precedence_over_cancellation(self):
        for late in (False, True):
            with self.subTest(late=late), fixture(test_completion.Completion) as a:
                a.prepare(status=-4)
                failure = f'{a.stamp(a.finish)}|3600|1|-5|7|check P|1000\n'
                if late:
                    a.analyze()
                a.history.write_text(a.history.read_text() + failure)
                if not late:
                    a.analyze()
                    self.assertIn('aborted (7 errors)', a.option(a.messages()[0], '-s'))
                row, = a.host.history_rows()
                self.assertEqual(row.split('|')[3:5], ['-5', '7'])

    @unittest.skipIf(getattr(test_mail.Mail, '__unittest_skip__', False), 'Requires loopback mail fixture')
    def test_terminal_during_pause_keeps_wall_time_and_measured_runtime_in_reports(self):
        for code, label in [(-4, 'CANCELED'), (-5, 'FAILED')]:
            with self.subTest(code=code), fixture(test_mail.Mail) as mail:
                a = mail.a
                mail.post('save', 'saved')
                a.host.command('nocorrect')
                a.native_state(mdResyncPos=500)
                a.host.command('pause')
                a.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793703600, sbSyncExit=code)
                a.host.command('monitor')
                saved, = json.loads(a.marker('history.overlay').read_text()).values()
                row = saved['row'].split('|')
                self.assertEqual((row[1], row[3], row[-3], row[-2]), ('600', str(code), '3600', '1'))
                self.assertEqual(saved['finish'], 1793703600)
                segment, = saved['report']['segments']
                self.assertEqual(segment['end'] - segment['start'], 600)
                self.assertEqual(segment['reason'], label.lower())
                text, html, pdf = mail.message(2, 'completion', label)
                key = hashlib.sha256(saved['row'].encode()).hexdigest()
                preview = mail.post('preview', 'preview', record=key)
                for title, value in [('Runtime', '00:10:00'), ('Inactive time', '00:50:00'),
                                     ('Elapsed Time', '01:00:00')]:
                    self.assertIn(f'{title}  {value}', text)
                    self.assertIn(value, html)
                    self.assertIn(value.encode(), pdf)
                    self.assertIn(value, preview['html'])
                    self.assertIn(value.encode(), base64.b64decode(preview['pdf']))
