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

    def test_native_check_estimate_without_report_metadata(self):
        a = self.a
        a.native_state(mdState='STARTED')
        log = a.root/'boot/config/parity-checks.log'
        a.host.write(log,'2024 Nov 03 10:00:00|100|10240|0|0|check P|1000\n')
        before = log.read_bytes()
        html = a.render('Parity.check.tuning.plus.problems.page')
        self.assertIn('const speed = {"noncorrecting":10240,"correcting":10240}', html)
        self.assertEqual(log.read_bytes(), before)

    def test_estimates_prefer_layout_then_mode_then_native_and_skip_rejected_rows(self):
        a = self.a
        a.native_state(mdState='STARTED')
        log = a.root/'boot/config/parity-checks.log'
        def estimate(rows):
            a.host.write(log, '\n'.join(rows)+'\n')
            html = a.render('Parity.check.tuning.plus.problems.page')
            def read(key):
                return json.loads(html.split('const '+key+' = ',1)[1].split(';',1)[0])
            return read('speed'), read('sources')
        rejected = ['2024 Nov 01 10:00:00|100|10240|0|0|check P|1000',
                    '2024 Nov 02 10:00:00|10|10240|0|0|check P|1000|10|1|Partial Non-Correcting Parity-Check',
                    '2024 Nov 03 10:00:00|100|10240|0|0|check P|1000|90|1|Manual Non-Correcting Parity-Check',
                    '2024 Nov 04 10:00:00|100|10240|0|0|check P|1500',
                    '2024 Nov 05 10:00:00|100|10240|0|0|check P',
                    '2024 Nov 06 10:00:00|100|10240|-4|0|check P|1000',
                    '2024 Nov 07 10:00:00|100|10240|-5|0|check P|1000',
                    '2024 Nov 08 10:00:00|100|10240|0|0|check|1000',
                    '2024 Nov 09 10:00:00|100|10240|0|0|recon P|1000',
                    '2024 Nov 10 10:00:00|0|10240|0|0|check P|1000',
                    '2099 Nov 11 10:00:00|100|10240|0|0|check P|1000']
        stamp = a.host.helper("strtotime('01 Nov 2024 10:00:00')")
        entries = {'partial:'+str(stamp)+'|check P':dict(partial=True,size=1000)}
        overlay = a.marker('history.overlay')
        overlay.write_text(json.dumps(entries))
        self.assertEqual(estimate(rejected)[0],dict(noncorrecting=None,correcting=None))
        rows = rejected+['2024 Nov 12 10:00:00|200|5120|0|0|check P|1000',
                         '2024 Nov 13 10:00:00|100|10240|0|0|check P|1000|200|2|Manual Non-Correcting Parity-Check']
        rates,sources = estimate(rows)
        self.assertEqual(rates,dict(noncorrecting=10240,correcting=5120))
        self.assertEqual(sources['noncorrecting']['group'],'mode')
        self.assertEqual(sources['correcting']['group'],'native')
        # An older exact match wins even behind 25 more recent choices.
        import hashlib
        key = hashlib.sha256(b'{"parity":1000}').hexdigest()
        stamp = a.host.helper("strtotime('01 Oct 2024 10:00:00')")
        row = '2024 Oct 01 10:00:00|50|20480|0|0|check P|50|1|Manual Non-Correcting Parity-Check'
        entries[str(stamp)+'|check P'] = dict(row=row,finish=stamp,action='check P',layout=key,sizeKiB=1000)
        overlay.write_text(json.dumps(entries))
        rows.extend(f'2024 Dec {n:02d} 10:00:00|200|5120|0|0|check P|1000' for n in range(1,30))
        rates,sources = estimate(rows)
        self.assertEqual(rates,dict(noncorrecting=20480,correcting=5120))
        self.assertEqual(sources['noncorrecting'],dict(group='matched',count=1,checks=[
            dict(date='2024-10-01 10:00:00',runtime=50,speed=20480,errors=0)]))
        self.assertEqual(sources['correcting']['count'],25)
        overlay.write_text('{')
        self.assertEqual(estimate(rows)[0],dict(noncorrecting=None,correcting=None))

    def test_legacy_theme_setting_is_whitelisted(self):
        a = self.a
        a.native_state(mdState='STARTED')
        config = a.root/'boot/config/plugins/dynamix/dynamix.cfg'
        for theme in ('gray','azure','white','black','unknown'):
            a.host.write(config, '[display]\ntheme="'+theme+'"\n')
            html = a.render('Parity.check.tuning.plus.problems.page')
            expected = theme if theme != 'unknown' else 'white'
            self.assertEqual(html.count(' data-pa-theme="'+expected+'"'),5)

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
        a.configure({'parityProblemPlusStartSector':'83','parityProblemPlusEndSector':'400'})
        a.host.write(a.root/'var/log/syslog', 'Nov 3 kernel: md: recovery thread: P incorrect, sector=101 private-data\n')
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
        self.assertEqual(read('running')['requested'],83)
        self.assertEqual(read('running')['sectors'],[101])
        self.assertNotIn('private-data',json.dumps(read('running')))
        a.marker('partial').write_text(json.dumps(dict(json.loads(before),requestedStart=88,sectors=['bad'])))
        self.assertIsNone(read('running')['requested'])
        self.assertEqual(read('running')['sectors'],[])
        a.marker('partial').write_bytes(before)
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
