"""Read-only Assistant status and eligibility using the synthetic Unraid host."""
import json
import os
import shutil
import unittest

import test_audit


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class AssistantPage(unittest.TestCase):
    def setUp(self):
        self.a = test_audit.Audit()
        self.a.setUp()
        self.addCleanup(self.a.doCleanups)
        self.a.disk(30)

    def test_unavailable_explains_each_blocker(self):
        a = self.a
        def check(text):
            html = a.render('Parity.check.tuning.plus.problems.page')
            self.assertIn('var pctProblemReady = false;', html)
            self.assertIn(text, html.split('class="pa-facts"')[1].split('id="pa-live"')[0])
        check('Array must be started')
        a.active(False)
        check('Paused')
        a.native_state(mdResyncPos=0, mdResyncSize=0)
        check('Array size is not available')
        a.native_state(mdResyncSize=1000, mdResync=1)
        check('Awaiting operation confirmation')
        a.native_state(mdResync=0)
        a.marker('stopping').touch()
        check('Array stopping')
        a.marker('stopping').unlink()
        a.marker('restart').touch()
        check('Restart pending')
        a.marker('restart').unlink()
        a.marker('partial').touch()
        check('Awaiting operation confirmation')
        a.native_state(mdResync='invalid')
        check('Array state unavailable')

    def test_status_receipt_requires_matching_id(self):
        a = self.a
        path = a.host.plugin/'parity.check.tuning.plus.assistant.status.php'
        receipt = a.root/'var/run/parity.check.tuning.plus.assistant-request'
        receipt.write_text(json.dumps({'id':'a'*32,'status':3}))
        original = path.read_text().replace('__DIR__', json.dumps(str(path.parent)))
        for key, expected in [('b'*32,None),('a'*32,3),(['a'],None)]:
            path.write_text(original.replace('<?php','<?php $_GET["requestId"]='+json.dumps(key)+';',1))
            self.assertEqual(json.loads(a.render(path.name))['status'],expected)
        self.assertFalse((a.root/'mdcmd-calls').exists())

    def test_estimate_from_matching_history_only(self):
        a = self.a
        a.native_state(mdState='STARTED')
        row = '2024 Nov 03 10:00:00|100|10240|0|0|check P|1000|100|1|Manual Non-Correcting Parity-Check'
        stamp = a.host.helper("strtotime('03 Nov 2024 10:00:00')")
        import hashlib
        key = hashlib.sha256(b'{"parity":1000}').hexdigest()
        for layout, expected in [(key, '10240'), ('other','null')]:
            entry = dict(row=row,finish=stamp,action='check P',layout=layout)
            a.marker('history.overlay').write_text(json.dumps({str(stamp)+'|check P':entry}))
            html = a.render('Parity.check.tuning.plus.problems.page')
            self.assertIn('const speed = {"noncorrecting":'+expected+',"correcting":null}', html)

    def test_log_endpoint_bounds_and_empty_state(self):
        a = self.a
        path = a.host.plugin/'parity.check.tuning.plus.entries.php'
        path.write_text(path.read_text().replace('<?PHP','<?PHP $_GET["format"]="json";',1))
        log = a.root/'var/log/syslog'
        def snapshot():
            return json.loads(a.render(path.name))
        self.assertFalse(snapshot()['available'])
        a.host.write(log,'irrelevant\n')
        self.assertEqual(snapshot(),dict(available=True,limited=False,entries=[]))
        line = 'kernel: md: recovery thread: P incorrect, sector='
        log.write_text('\n'.join(line+str(i) for i in range(505))+'\nTESTING '+line+'999\n')
        data = snapshot()
        self.assertEqual(len(data['entries']),500)
        self.assertTrue(data['limited'])
        self.assertEqual(data['entries'][0],line+'5')

    def test_live_samples_are_read_only_and_bound_to_identity(self):
        a = self.a
        a.native_state(mdState='STARTED')
        a.host.simulate_kernel()
        a.configure({'parityProblemPlusStartSector':'80','parityProblemPlusEndSector':'400'})
        path = a.host.plugin/'parity.check.tuning.plus.assistant.status.php'
        path.write_text(path.read_text().replace('__DIR__', json.dumps(str(path.parent))))
        def read(expected):
            data = json.loads(a.render(path.name))
            self.assertEqual(data['state'],expected)
            return data['details']
        a.marker('stopping').touch()
        self.assertIsNone(read('arrayStopping'))
        a.marker('stopping').unlink()
        self.assertIsNone(read('idle'))
        a.host.command('partial')
        before = a.marker('partial').read_bytes()
        a.native_state(mdResyncPos=90,sbSyncErrs=6)
        self.assertEqual(read('running')['position'],180)
        self.assertEqual(read('running')['errors'],6)
        a.native_state(mdResync=0)
        self.assertEqual(read('paused')['end'],400)
        a.native_state(mdResync=1,mdResyncPos=200)
        self.assertEqual(read('reached')['position'],400)
        self.assertEqual(a.marker('partial').read_bytes(),before)
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'check nocorrect 80\n')
        native = a.root/'usr/local/sbin/mdcmd'
        original = native.read_text()
        native.write_text('#!/bin/sh\nexit 1\n')
        a.host.command('monitor')
        self.assertEqual(read('retry')['position'],400)
        a.native_state(sbSynced=1793700020)
        self.assertIsNone(read('uncertain'))
        native.write_text(original)
        a.native_state(sbSynced=1793700000)
        a.host.command('monitor')
        self.assertIsNone(read('idle'))
        self.assertTrue(json.loads(a.marker('partial-result').read_text())['stopConfirmed'])
