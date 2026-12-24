"""Bounded Assistant storage and authenticated actions against isolated PHP fixtures."""
import json
import os
import secrets
import shutil
import subprocess
import unittest

import test_audit


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class AssistantHistory(unittest.TestCase):
    def setUp(self):
        self.a = test_audit.Audit()
        self.a.setUp()
        self.addCleanup(self.a.doCleanups)
        self.path = self.a.marker('partial-result')
        self.token = secrets.token_hex(16)
        self.a.native_state(mdState='STARTED', csrf_token=self.token)

    def record(self, number=0, **changes):
        start = 1700000000 + number * 100
        row = dict(startSector=80, requestedStart=83, endSector=400, lastSector=440, correct=False,
                   errors=number, stopConfirmed=True, outcome='finished', startedAt=start,
                   completedAt=start+90, duration=90, size=1000, monitor=1, sectors=[80, 90], version='7.2.0')
        return dict(row, **changes)

    def append(self, *rows):
        data = json.dumps(json.dumps(rows))
        return self.a.host.helper('''pctWithStateLock(PARITY_TUNING_PLUS_FILE_PREFIX.'partial.lock',
            function(){ $out=[]; foreach(json_decode('''+data+''',true) as $row) {
                $saved=pctAppendAssistantResult($row,$inserted); $out[]=[$saved,$inserted];
            } return $out; })''')

    def history(self):
        return self.a.host.helper('pctAssistantHistory()')

    def request(self, action, record_id, expected, method='POST', header=True, body=True):
        fields = dict(action=action, id=record_id)
        if body is not None:
            fields['csrf_token'] = self.token if body else 'wrong'
        code = '''http_response_code(200);
            $_POST=json_decode(stream_get_contents(STDIN),true);
            $_SERVER['REQUEST_METHOD']=$argv[1];
            $_SERVER['HTTP_X_PCT_TOKEN']=$argv[2];
            register_shutdown_function(function(){fwrite(STDERR,(string)http_response_code());});
            require $argv[3];'''
        endpoint = self.a.host.plugin/'parity.check.tuning.plus.assistant.export.php'
        response = subprocess.run(['php', '-d', 'short_open_tag=1', '-r', code, method,
                                   self.token if header else '', str(endpoint)],
                                  input=json.dumps(fields).encode(), capture_output=True, timeout=8,
                                  env=dict(os.environ, PCT_PLUS_FIXTURE=str(self.a.root)))
        self.assertEqual((response.returncode, response.stderr), (0, str(expected).encode()))
        if action == 'pdf' and expected == 200:
            self.assertTrue(response.stdout.startswith(b'%PDF-'))
            self.assertIn(b'%%EOF', response.stdout)
            self.assertIn(b'Array sector map', response.stdout)
        else:
            self.assertEqual(json.loads(response.stdout), {'ok': expected == 200})

    def test_legacy_migration_retention_and_idempotent_replay(self):
        legacy = dict(startSector=8, endSector=100, lastSector=104, correct=False,
                      stopConfirmed=True, outcome='finished', errors=0)
        self.path.write_text(json.dumps(legacy))
        first = self.history()[0]
        self.assertRegex(first['id'], r'^[0-9a-f]{32}$')
        self.assertEqual(self.history()[0], first)
        self.assertEqual(json.loads(self.path.read_text()), legacy)
        self.append(self.record())
        self.assertEqual(self.history()[1], first)
        self.append(*(self.record(i) for i in range(1, 27)))
        rows = self.history()
        self.assertEqual([r['errors'] for r in rows], list(range(26, 1, -1)))
        self.assertEqual(len({r['id'] for r in rows}), 25)
        self.assertEqual(rows[0]['previous'], {'errors': 25, 'duration': 90})
        self.assertIsNone(rows[-1]['previous'])
        self.assertEqual(self.a.host.helper('pctReadPartialResult()'), rows[0])
        before = self.path.read_bytes()
        self.assertEqual(self.append(self.record(26)), [[rows[0], False]])
        self.assertEqual(self.path.read_bytes(), before)

    def test_deletions_compare_only_retained_matching_runs(self):
        self.append(self.record(), self.record(1, correct=True), self.record(2, size=2000),
                    self.record(3, endSector=390), self.record(4, outcome='error'), self.record(5))
        rows = self.history()
        self.assertEqual(rows[0]['previous']['errors'], 0)
        native = self.a.root/'boot/config/parity-checks.log'
        native.write_text('native fixture')
        self.request('clear', rows[1]['id'], 409)
        self.request('delete', rows[-1]['id'], 200)
        self.assertIsNone(self.history()[0]['previous'])
        self.request('delete', rows[-1]['id'], 404)
        self.request('delete', rows[0]['id'], 200)
        self.assertEqual(json.loads(self.path.read_text())['id'], rows[1]['id'])
        self.request('clear', rows[1]['id'], 200)
        self.assertEqual(self.history(), [])
        self.assertFalse(self.path.exists())
        self.assertEqual(native.read_text(), 'native fixture')

    def test_endpoint_validates_tokens_and_returns_pdf_without_mutation(self):
        record_id = self.append(self.record())[0][0]['id']
        before = self.path.read_bytes()
        self.request('delete', record_id, 405, method='GET')
        self.request('delete', record_id, 403, header=False)
        self.request('clear', record_id, 403, body=False)
        self.request('pdf', record_id, 403, header=False)
        self.request('unknown', record_id, 400)
        self.request('delete', [record_id], 400)
        self.request('pdf', '0'*32, 404)
        self.request('pdf', record_id, 200, body=None)
        self.assertEqual(self.path.read_bytes(), before)
        self.request('delete', record_id, 200)
        self.assertFalse(self.path.exists())

    def test_corrupt_storage_is_unavailable_and_preserved(self):
        self.append(self.record())
        good = json.loads(self.path.read_text())
        for raw in ['{', ' '*65537, json.dumps(dict(good, sectors=[400])),
                    json.dumps(dict(good, archive=[self.record(id=good['id'])])),
                    json.dumps(dict(good, archive={})), json.dumps(dict(good, version='unexpected'))]:
            self.path.write_text(raw)
            self.assertEqual(self.a.host.helper('(function(){ $r=pctAssistantHistory($ok); return [$r,$ok]; })()'),
                             [[], False])
            self.assertEqual(self.append(self.record(1)), [[False, False]])
            self.request('clear', good['id'], 500)
            self.assertEqual(self.path.read_text(), raw)

    def test_saved_history_survives_clock_rollback(self):
        start = self.a.host.helper('time()+3600')
        row = self.record(startedAt=start, completedAt=start+90)
        self.assertTrue(self.append(row)[0][1])
        self.assertTrue(self.append(self.record())[0][1])
        self.assertEqual(self.history()[1]['startedAt'], start)
        self.assertEqual(self.history()[1]['duration'], 90)

    def test_invalid_inputs_are_not_archived(self):
        changes = [dict(sectors=list(range(80, 113))), dict(sectors=['85']), dict(size=100),
                   dict(monitor=0), dict(duration=42), dict(correct=1), dict(raw='unexpected')]
        self.assertEqual(self.append(*(self.record(**change) for change in changes)), [[False, False]]*len(changes))
        self.assertFalse(self.path.exists())

    def test_busy_lock_rejects_mutation_without_losing_rows(self):
        import fcntl
        record_id = self.append(self.record())[0][0]['id']
        with self.a.marker('partial.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            self.request('clear', record_id, 503)
        self.assertEqual(self.history()[0]['id'], record_id)
