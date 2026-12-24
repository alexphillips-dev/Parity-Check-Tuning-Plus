"""Send the actual plugin MIME payload only to a loopback TLS listener."""
import base64
import concurrent.futures
import hashlib
import xml.etree.ElementTree as ET
from email import policy
from email.parser import BytesParser
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import socketserver
import ssl
import subprocess
import threading
import time
import unittest
from unittest.mock import patch
import urllib.error
import urllib.parse
import urllib.request

import test_audit
from build_package import PLUGIN, ROOT


class Receiver(socketserver.BaseRequestHandler):
    def handle(self):
        connection = self.request
        connection.settimeout(4)
        server = self.server

        def reply(line):
            connection.sendall(line.encode() + b'\r\n')

        def receive():
            line = b''
            while not line.endswith(b'\n'):
                data = connection.recv(1)
                if not data:
                    raise EOFError
                line += data
            return line

        try:
            secure = server.implicit
            if secure:
                connection = server.context.wrap_socket(connection, server_side=True)
            reply('220 fixture')
            while True:
                command = receive().strip().split()
                if command[0] == b'EHLO':
                    reply('250-fixture')
                    reply('250 AUTH PLAIN' if secure else '250 STARTTLS')
                elif command[0] == b'STARTTLS':
                    reply('220 Ready')
                    connection = server.context.wrap_socket(connection, server_side=True)
                    secure = True
                elif not secure:
                    server.downgraded = True
                    break
                elif command[0] == b'AUTH':
                    if len(command) < 3:
                        reply('334 ')
                    auth = base64.b64decode(command[2] if len(command) == 3 else receive())
                    reply('235 OK' if auth == server.auth else '535 Denied')
                elif command[0] in (b'MAIL', b'RCPT'):
                    server.envelope.append(command[1])
                    reply('250 OK')
                elif command[0] == b'DATA':
                    reply('354 Send')
                    data = bytearray()
                    while not data.endswith(b'\r\n.\r\n'):
                        chunk = connection.recv(16384)
                        if not chunk:
                            raise EOFError
                        data.extend(chunk)
                    server.messages.append(BytesParser(policy=policy.default).parsebytes(bytes(data[:-3])))
                    reply('250 Accepted')
                elif command[0] == b'QUIT':
                    reply('221 Bye')
                    break
                else:
                    reply('502 Unknown')
        except (EOFError, OSError):
            pass
        finally:
            connection.close()


@unittest.skipUnless(os.name == 'posix' and shutil.which('php') and shutil.which('openssl')
                     and Path('/usr/bin/curl').exists(), 'Requires Linux PHP, openssl and curl')
class Mail(unittest.TestCase):
    def setUp(self):
        a = self.a = test_audit.Audit('test_cli_check_honors_native_correction_setting')
        a.setUp()
        self.addCleanup(a.doCleanups)
        a.disk(30)
        a.host.simulate_kernel()
        self.token = secrets.token_hex(16)
        self.revision = 'none'
        a.native_state(mdState='STARTED', csrf_token=self.token)
        a.render('Parity.check.tuning.plus.page')
        cert, key = a.root/'ca.pem', a.root/'key.pem'
        subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1',
                        '-subj', '/CN=localhost', '-addext', 'subjectAltName=IP:127.0.0.1',
                        '-keyout', key, '-out', cert], check=True, capture_output=True)
        trust = patch.dict(os.environ, CURL_CA_BUNDLE=str(cert))
        trust.start()
        self.addCleanup(trust.stop)
        server = self.server = socketserver.ThreadingTCPServer(('127.0.0.1', 0), Receiver)
        server.context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        server.context.load_cert_chain(cert, key)
        server.messages, server.envelope = [], []
        server.downgraded = server.implicit = False
        password = secrets.token_hex(12) + '"\\$ !'
        server.auth = b'\0fixture\0' + password.encode()
        threading.Thread(target=server.serve_forever, args=(0.02,), daemon=True).start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        self.settings = dict(host='127.0.0.1', port=str(server.server_address[1]), security='starttls',
                             events='both', username='fixture', password=password,
                             **{'from': 'array@example.com', 'to': 'recipient@example.com'})
        self.start_endpoint()

    def start_endpoint(self, prepend=None, without_transport=False):
        a = self.a
        with socket.socket() as probe:
            probe.bind(('127.0.0.1', 0))
            address = '127.0.0.1:' + str(probe.getsockname()[1])
        self.url = f'http://{address}/plugins/{PLUGIN}/{PLUGIN}.smtp.php'
        options = ['-d', 'auto_prepend_file='+str(prepend)] if prepend else []
        if without_transport:
            options.extend(['-d','disable_functions=proc_open'])
        php = subprocess.Popen(['php', '-d', 'short_open_tag=1', *options, '-S', address, '-t',
                                a.root/'usr/local/emhttp'], env=dict(os.environ, PCT_PLUS_FIXTURE=str(a.root)),
                               stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        self.addCleanup(php.wait, 5)
        self.addCleanup(php.terminate)
        self.client = urllib.request.build_opener(urllib.request.ProxyHandler({}))
        for _ in range(100):
            try:
                self.client.open(self.url, timeout=2).close()
            except urllib.error.HTTPError as error:
                error.close()
                self.assertEqual(error.code, 405)
                break
            except urllib.error.URLError:
                time.sleep(.02)
        else:
            self.fail('SMTP endpoint did not start')

    def post(self, action, expected, **fields):
        data = dict(self.settings) if action == 'save' else {}
        data.update(action=action, csrf_token=self.token, revision=self.revision)
        data.update(fields)
        request = urllib.request.Request(self.url, urllib.parse.urlencode(data).encode(),
                                         headers={'X-PCT-Token': self.token})
        with self.client.open(request, timeout=20) as response:
            reply = json.load(response)
            if expected in ('saved','removed'):
                revision = reply.pop('revision', '')
                if expected == 'saved':
                    self.assertRegex(revision, r'^[0-9a-f]{64}$')
                    self.assertNotEqual(revision,self.revision)
                else:
                    self.assertEqual(revision,'none')
                self.revision = revision
            if expected == 'preview':
                self.assertEqual(reply['result'],expected)
                return reply
            self.assertEqual(reply, {'result': expected})

    def stored(self, file):
        data = json.loads(file.read_text())
        self.assertRegex(data.pop('revision'), r'^[0-9a-f]{32}$')
        return data

    def message(self, count, event, status):
        self.assertEqual(len(self.server.messages), count)
        message = self.server.messages[-1]
        self.assertFalse(any(part.defects for part in message.walk()))
        self.assertEqual(str(message['To']), self.settings['to'])
        self.assertIn('Parity Check Tuning Plus', str(message['Subject']))
        self.assertEqual(self.server.envelope[-2:], [b'FROM:<array@example.com>', b'TO:<recipient@example.com>'])
        text = message.get_body(('plain',)).get_content()
        html = message.get_body(('html',)).get_content()
        self.assertIn('<table', html)
        for heading in ['Time breakdown','Operation details']:
            self.assertIn(heading,text)
            self.assertIn(heading,html)
        self.assertNotIn('<script',html)
        self.assertNotIn('src=',html)
        self.assertNotIn(self.settings['password'], text + html)
        attachment, = message.iter_attachments()
        self.assertTrue(attachment.get_filename().startswith('parity-' + event + '-'))
        self.assertEqual(attachment.get_content_type(), 'application/pdf')
        pdf = attachment.get_payload(decode=True)
        self.assertTrue(pdf.startswith(b'%PDF-1.4') and pdf.endswith(b'%%EOF\n'))
        self.assertIn(status.encode(), pdf)
        for heading in [b'Time breakdown',b'Operation details',b'PROGRESS',b'Native exit code']:
            self.assertIn(heading,pdf)
        offset = int(pdf.split(b'startxref\n')[1].splitlines()[0])
        xref = pdf[offset:].splitlines()
        count = int(xref[1].split()[1])
        self.assertEqual(count,6+2*pdf.count(b'/Type /Page '))
        for i, line in enumerate(xref[3:count+2], 1):
            self.assertTrue(pdf[int(line[:10]):].startswith(f'{i} 0 obj'.encode()))
        return text, html, pdf

    def test_review_partial_resumes_keep_bounds_without_completion_delivery(self):
        self.post('save','saved')
        a=self.a
        a.configure({'parityTuningPlusShutdown':'1','parityProblemPlusStartSector':'8','parityProblemPlusEndSector':'400'})
        for source in ('sh','crond'):
            a.host.command('partial')
            start=json.loads(a.marker('partial').read_text())['kernelStart']
            a.native_state(mdResync=0,mdResyncPos=50,sbSynced2=start+600,sbSyncExit=-4)
            a.command_hook('mdcmd',source,'nocheck','PAUSE')
            a.host.command('monitor')
            a.native_state(mdResync=1,sbSynced=start+900,sbSynced2=0,sbSyncExit=0)
            a.command_hook('mdcmd',source,'check','resume')
            self.assertEqual(json.loads(a.marker('partial').read_text())['kernelStart'],start+900)
            a.native_state(mdResyncPos=230)
            a.host.command('monitor')
            self.assertTrue(json.loads(a.marker('partial-result').read_text())['stopConfirmed'])
            self.assertFalse(a.marker('partial').exists())
            self.assertFalse(a.marker('shutdown').exists())
            a.host.command('monitor')
        self.assertEqual((a.root/'mdcmd-calls').read_text().splitlines().count('nocheck'),2)
        self.assertFalse(a.host.history_rows())
        self.assertFalse((a.root/'shutdown-calls').exists())
        self.assertFalse(self.server.messages)

    def test_review_external_pause_resume_delivers_each_segment_once(self):
        self.post('save','saved')
        a=self.a
        a.configure({'parityTuningPlusScheduled':'0'})
        a.native_state(mdResyncAction='check P',mdResync=1,mdResyncPos=100)
        a.command_hook('mdcmd','crond','check','nocorrect')
        a.native_state(mdResync=0,sbSynced2=1793700400,sbSyncExit=-4,sbSyncErrs=7)
        for source in ('emhttpd','other'):
            a.command_hook('mdcmd',source,'nocheck','PAUSE')
        a.host.command('monitor')
        self.message(1,'increment','INCREMENT PAUSED')
        a.native_state(mdResync=1,sbSynced=1793700900,sbSynced2=0,sbSyncExit=0,sbSyncErrs=0)
        for source in ('other','emhttpd'):
            a.command_hook('mdcmd',source,'check','resume')
        a.host.command('monitor')
        a.native_state(mdResync=0,mdResyncPos=0,sbSynced2=1793703600)
        a.host.command('monitor')
        self.message(2,'completion','COMPLETED')
        row=a.host.history_rows()[0].split('|')
        self.assertEqual((row[1],row[4],row[-2]),('3100','7','2'))

    def native_endpoint(self):
        # Execute the pinned host's POST checks, excluding its machine-wide setup and logger.
        source = (ROOT/'tests/fixtures/unraid/local_prepend.php').read_text()
        checks = source[source.index("if (\n  $_SERVER['SCRIPT_NAME']"):source.index('$proxy_cfg =')]
        prepend = self.a.root/'prepend.php'
        prepend.write_text("""<?php
function csrf_terminate($reason) { http_response_code(403); exit; }
$var = parse_ini_file(getenv('PCT_PLUS_FIXTURE').'/var/local/emhttp/var.ini');
""" + checks)
        self.start_endpoint(prepend)

    def test_unraid_prepend_save_reload_test_and_remove(self):
        self.native_endpoint()
        file = self.a.marker('smtp.json')
        self.post('save', 'saved')
        self.assertTrue(self.stored(file) == self.settings)
        self.assertIn('Leave blank to keep', self.a.render('Parity.check.tuning.plus.page'))
        self.assertEqual(len(self.server.messages), 0)
        self.post('test', 'sent')
        self.message(1, 'test', 'TEST REPORT')
        for body, header in [('wrong', self.token), (None, self.token), (self.token, 'wrong'), (self.token, None)]:
            data = {'action': 'remove'}
            if body is not None:
                data['csrf_token'] = body
            req = urllib.request.Request(self.url, urllib.parse.urlencode(data).encode(),
                                         headers={'X-PCT-Token':header} if header else {})
            with self.assertRaises(urllib.error.HTTPError) as caught:
                self.client.open(req, timeout=5).close()
            caught.exception.close()
            self.assertEqual(caught.exception.code, 403)
            self.assertTrue(file.exists())
        self.post('remove', 'removed')
        self.assertFalse(file.exists())

    def test_late_native_pause_corrects_increment_and_history(self):
        a = self.a
        self.post('save', 'saved')
        a.configure({'parityTuningPlusScheduled':'0'})
        start = int(time.time()) - 720
        a.native_state(mdResyncAction='check P', mdResync=1, mdResyncPos=100, sbSynced=start, sbSynced2=0)
        a.command_hook('mdcmd','crond','check','nocorrect')
        a.native_state(mdResync=0, sbSynced2=0, sbSyncExit=-4, sbSyncErrs=7)
        a.command_hook('mdcmd','emhttpd','nocheck','PAUSE')
        self.assertFalse(self.server.messages, 'Do not mail a provisional duration')
        a.native_state(sbSynced2=start+600, sbSyncErrs=0)
        a.command_hook('mdcmd','other','nocheck','PAUSE')
        a.host.command('monitor')
        text, _, _ = self.message(1,'increment','INCREMENT PAUSED')
        self.assertIn('Runtime  00:10:00', text)
        self.assertIn('Errors  7', text)
        a.native_state(mdResync=1, sbSynced=start+900, sbSynced2=0, sbSyncExit=0)
        a.command_hook('mdcmd','emhttpd','check','resume')
        a.native_state(mdResync=0, mdResyncPos=0, sbSynced2=start+1500)
        a.host.command('monitor')
        text, html, pdf = self.message(2,'completion','COMPLETED WITH ERRORS')
        for value in ['00:20:00','00:25:00','00:05:00']:
            self.assertIn(value, text)
            self.assertIn(value, html)
            self.assertIn(value.encode(), pdf)
        row = a.host.history_rows()[0].split('|')
        self.assertEqual((row[1],row[4],row[-2]), ('1200','7','2'))

    def test_saved_revision_blocks_stale_actions_and_upgrades_legacy(self):
        self.native_endpoint()
        file = self.a.marker('smtp.json')
        file.write_text(json.dumps(self.settings))
        import re
        def rendered_revision():
            markup = self.a.render('Parity.check.tuning.plus.page')
            return re.search(r'data-revision="([a-f0-9]{64})"', markup)[1]
        self.revision = previous = rendered_revision()
        self.post('save','saved',password='',to='changed@example.com')
        self.assertEqual(rendered_revision(), self.revision)
        saved = file.read_bytes()
        for stale in [previous, 'none', '']:
            for action in ['save','test','remove']:
                self.post(action,'stale',revision=stale)
                self.assertTrue(saved == file.read_bytes())
        self.assertFalse(self.server.messages)
        previous = self.revision
        self.post('save','saved',password='',to='changed@example.com')
        self.post('test','stale',revision=previous)
        self.post('test','sent')
        self.assertEqual(str(self.server.messages[0]['To']), 'changed@example.com')
        self.post('remove','removed')
        self.post('save','saved')

    def test_queued_reports_cannot_follow_a_new_recipient(self):
        a = self.a
        self.post('save','saved')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=500)
        # Register before the real CLI callbacks. Replace the recipient once
        # processing is complete but before the queued mail is dispatched.
        change = a.root/'change-recipient.php'
        change.write_text("""<?php
register_shutdown_function(static function () {
    $file = PARITY_TUNING_PLUS_FILE_PREFIX.'smtp.json';
    $settings = json_decode(file_get_contents($file),true);
    $settings['to'] = $settings['to'] === 'changed@example.com' ? 'next@example.com' : 'changed@example.com';
    if (!pctAtomicStateWrite($file,json_encode($settings))) throw new Exception('Fixture write failed');
});
""")
        env = dict(os.environ, PCT_PLUS_FIXTURE=str(a.root), PATH=str(a.root/'bin')+os.pathsep+os.environ['PATH'])
        for command,event in [('pause','increment'),('analyze','completion')]:
            if command == 'analyze':
                a.host.command('resume')
                a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600,sbSyncExit=0)
            result = subprocess.run(['php','-d','short_open_tag=1','-d','auto_prepend_file='+str(change),
                                     str(a.host.cli),command],env=env,capture_output=True,text=True,timeout=15)
            self.assertEqual((result.returncode,result.stderr), (0,''))
            self.assertFalse(self.server.messages)
            self.assertIn('SMTP '+event+' report skipped after settings changed',a.marker('log').read_text())
        self.assertEqual(len(a.host.history_rows()),1)

    def test_storage_busy_transport_and_utf8_limits(self):
        import fcntl
        self.post('save','saved',username='\u00fc'*256,password='\u00fc'*256)
        file = self.a.marker('smtp.json')
        original = file.read_bytes()
        for key in ['username','password']:
            self.post('save','invalid',**{key:'\u00fc'*257})
        lock = Path(str(file)+'.lock')
        with lock.open('a') as handle:
            fcntl.flock(handle,fcntl.LOCK_EX)
            self.post('remove','busy')
        lock.unlink()
        lock.mkdir()
        self.post('save','storage')
        self.assertTrue(file.read_bytes() == original)
        lock.rmdir()
        self.start_endpoint(without_transport=True)
        self.post('test','transport')
        self.assertFalse(self.server.messages)

    def test_report_identity_privacy_and_advice(self):
        self.post('save','invalid',identity='alias',alias='bad\nheader')
        self.post('save','saved')
        self.post('test','sent')
        self.assertNotIn('FIXTURE',str(self.server.messages[-1]['Subject']))
        self.post('save','saved',identity='alias',alias='Array East')
        self.post('test','sent')
        message = self.server.messages[-1]
        self.assertIn('[Array East]',str(message['Subject']))
        self.assertIn('Array East',message.get_body(('html',)).get_content())
        attachment, = message.iter_attachments()
        self.assertTrue(attachment.get_filename().startswith('Array-East-'))
        self.assertIn(b'Array East',attachment.get_payload(decode=True))
        self.post('save','saved',identity='server')
        self.post('test','sent')
        self.assertIn('[FIXTURE]',str(self.server.messages[-1]['Subject']))
        self.post('save','saved',identity='alias',alias='0')
        self.post('test','sent')
        message = self.server.messages[-1]
        self.assertIn('[0]',str(message['Subject']))
        self.assertIn('>0</div>',message.get_body(('html',)).get_content())
        self.assertTrue(next(message.iter_attachments()).get_filename().startswith('0-'))

    def test_report_pause_estimate_and_observed_waits(self):
        a = self.a
        self.post('save','saved')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=500)
        a.host.command('pause')
        text,html,_ = self.message(1,'increment','INCREMENT PAUSED')
        self.assertIn('Estimated active time left  00:10:00',text)
        self.assertIn('Pause owner',html)
        self.assertIn('50.00%',str(self.server.messages[0]['Subject']))
        self.assertNotIn('Next eligible window',text)
        self.assertIn('500 KiB', text)
        a.host.command('resume')
        import hashlib
        first = a.marker('progress').read_text().splitlines()[1]
        state = dict(run=hashlib.sha256(first.encode()).hexdigest(),at=1793701100,blockers=[],
                     totals={'heat':120,'backup':90,'invalid':600})
        a.marker('waits').write_text(json.dumps(state))
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600,sbSyncExit=0)
        a.host.command('analyze')
        final = self.message(2,'completion','COMPLETED')[0]
        self.assertNotIn('Estimated active time left',final)
        self.assertIn('Observed waits may overlap',final)
        self.assertIn('Temperature  00:02:00',final)
        self.assertIn('backup  00:01:30',final)
        self.assertNotIn('invalid',final)

    def test_only_comparable_history_in_report(self):
        a = self.a
        self.post('save','saved')
        for i in range(4):
            a.host.command('nocorrect')
            start = int(a.marker('progress').read_text().splitlines()[1].split('|')[3])
            a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=start+(1800 if i==3 else 900),sbSyncExit=0)
            a.host.command('analyze')
        text = self.message(4,'completion','COMPLETED')[0]
        self.assertIn('Median speed (3)',text)
        self.assertIn('-50.0%',text)
        self.assertIn('below the recent median',text)
        a.host.command('correct')
        start = int(a.marker('progress').read_text().splitlines()[1].split('|')[3])
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=start+900,sbSyncExit=0)
        a.host.command('analyze')
        self.assertIn('Fewer than three',self.message(5,'completion','COMPLETED')[0])

    def test_speed_review_boundary_agrees_in_email_pdf_and_preview(self):
        a = self.a
        # 170 GB in 1,700 seconds is 100 MB/s. In 2,000 seconds it is exactly 85 MB/s.
        size = 166015625
        inventory = a.root/'var/local/emhttp/disks.ini'
        inventory.write_text(inventory.read_text().replace('size="1000"',f'size="{size}"'))
        a.native_state(mdResyncSize=size)
        def complete(seconds, errors=0):
            a.host.command('nocorrect')
            start = int(a.marker('progress').read_text().splitlines()[1].split('|')[3])
            a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=start+seconds,sbSyncExit=0,sbSyncErrs=errors)
            a.host.command('analyze')
        for seconds in [1650,1700,1750]:
            complete(seconds)
        overlay = a.marker('history.overlay')
        baseline = overlay.read_bytes()
        self.post('save','saved',events='completion')
        for count,(seconds,change,review,errors) in enumerate([
                (1996,'-14.8%',False,0), (1999,'-14.96%',False,0),
                (2000,'-15.0%',True,0), (2004,'-15.2%',True,0),
                (2000,'-15.0%',False,7)],1):
            with self.subTest(seconds=seconds,errors=errors):
                overlay.write_bytes(baseline)
                complete(seconds,errors)
                text, markup, pdf = self.message(count,'completion','COMPLETED WITH ERRORS' if errors else 'COMPLETED')
                latest = max(json.loads(overlay.read_text()).values(),key=lambda item:item['finish'])
                key = hashlib.sha256(latest['row'].encode()).hexdigest()
                preview = self.post('preview','preview',record=key)
                for body in (text,markup,preview['html']):
                    self.assertIn(change,body)
                    self.assertEqual('below the recent median' in body,review)
                    if errors:
                        self.assertIn('Review disk health',body)
                for document in (pdf,base64.b64decode(preview['pdf'])):
                    self.assertIn(change.encode(),document)
                    self.assertEqual(b'Review activity and cooling.' in document,review)
                    if errors:
                        self.assertIn(b'Review disk health',document)
                    else:
                        self.assertIn(f'Speed {change} vs median of 3 similar checks'.encode(),document)
                        self.assertEqual(b'No reported errors.' in document,not review)

    def test_pre_611_report_comparisons_use_verified_annotation_size(self):
        a = self.a
        (a.root/'etc/unraid-version').write_text('version="6.10.3"\n')
        self.post('save','saved')
        for i in range(4):
            a.host.command('nocorrect')
            start = int(a.marker('progress').read_text().splitlines()[1].split('|')[3])
            a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=start+(1800 if i==3 else 900),sbSyncExit=0)
            a.host.command('analyze')
        text, _, pdf = self.message(4,'completion','COMPLETED')
        self.assertIn('Median speed (3)',text)
        self.assertIn(b'Speed -50.0% vs median of 3 similar checks',pdf)
        overlay = a.marker('history.overlay')
        entries = json.loads(overlay.read_text())
        first, second, third, last = sorted(entries.values(),key=lambda e:e['finish'])
        self.assertTrue(all(len(e['row'].split('|')) == 9 for e in entries.values()))
        self.assertEqual(first['sizeKiB'],1000)
        del first['report']  # Outside the detailed report retention limit.
        del second['sizeKiB']  # Earlier Plus snapshot.
        key = hashlib.sha256(last['row'].encode()).hexdigest()
        def preview():
            overlay.write_text(json.dumps(entries))
            return self.post('preview','preview',record=key)['html']
        self.assertIn('Median speed (3)',preview())
        # Same timestamp and action, but a different size cannot overwrite the legacy result.
        native = a.root/'boot/config/parity-checks.log'
        stamp = second['row'].split('|')[0]
        other = f'{stamp}|900|1|-5|9|check P|2000'
        native.write_text(other+'\n')
        self.assertIn(other, a.host.history_rows())
        self.assertIn('Median speed (3)',preview())
        native.write_text('')
        for invalid in [None, 0, '1000', 1000.1, 999]:
            second['report']['size'] = invalid
            self.assertIn('Fewer than three',preview())
        second['report']['size'] = 1000
        third['report']['size'] = 999
        self.assertIn('Fewer than three',preview())
        third['report']['size'] = 1000
        third['layout'] = 'different'
        self.assertIn('Fewer than three',preview())

    def test_schedule_forecast_and_observation_boundaries(self):
        result = self.a.host.helper("""(function(){
            require PARITY_TUNING_PLUS_EMHTTP_DIR.'/parity.check.tuning.plus.trace.php';
            $now=new DateTimeImmutable('2026-01-01 00:00:00 UTC');
            $cfg=['parityTuningPlusFrequency'=>'1','parityTuningPlusResumeCustom'=>'0 1 * * *',
                  'parityTuningPlusPauseCustom'=>'0 3 * * *'];
            $result=pctReportForecast(10800,$now,$cfg);
            $cfg['parityTuningPlusPauseCustom']='0 1 * * *';
            return [$result['windows'],$result['finish']-$now->getTimestamp(),pctReportForecast(100,$now,$cfg)];
        })()""")
        self.assertEqual(result,[2,93600,None])

    def test_temperature_series_rejects_missing_readings_and_omits_identifiers(self):
        a = self.a
        a.disk(30)
        a.host.command('nocorrect')
        a.disk(40)
        a.host.command('monitor')
        a.disk('*')
        a.host.command('monitor')
        state = (a.root/'var/run/parity.check.tuning.plus.trace').read_text()
        self.assertNotIn('fixture-disk',state)
        data = json.loads(state)['drives']['parity']
        self.assertEqual([data[k] for k in ['first','peak','last']],[30,40,None])

    def test_preview_without_smtp_and_saved_format_controls(self):
        self.native_endpoint()
        sample = self.post('preview','preview',record='sample',drives='1',identity='alias',alias='My Array')
        self.assertIn('My Array',sample['html'])
        self.assertEqual(len(sample['pages']),base64.b64decode(sample['pdf']).count(b'/Type /Page '))
        self.assertGreater(len(sample['pages']),1)
        pages = []
        for number, sheet in enumerate(sample['pages'],1):
            root = ET.fromstring(sheet)
            self.assertEqual(root.get('viewBox'),'0 0 595 842')
            self.assertTrue(all(node.tag.split('}')[-1] in {'svg','rect','polygon','text'} for node in root.iter()))
            pages.append(''.join(root.itertext()).replace(chr(160),' '))
            self.assertIn(f'{number} OF {len(sample["pages"])}',pages[-1])
        self.assertIn('My Array',pages[0])
        self.assertIn('Increment performance',pages[1])
        self.assertIn('Started               Ended',pages[1])
        self.assertIn('Drive temperatures',''.join(pages))
        self.assertEqual(set(self.post('preview','preview',record='sample',pdf='off')),{'result','html'})
        self.assertIn(b'Drive temperatures',base64.b64decode(sample['pdf']))
        self.assertNotIn(self.settings['password'],sample['html'])
        self.assertFalse(self.server.messages)
        self.assertFalse(self.a.marker('smtp.json').exists())
        for bad in ['http://array.example.com','https://127.0.0.1','https://example.com?token=a',
                    'https://example.com:70000','https://name@example.com','https://example.com/path']:
            self.post('preview','options',record='sample',link=bad)
        self.post('preview','options',record='sample',depth='200')
        self.post('preview','missing',record='unknown')
        changed = self.post('preview','preview',record='sample',drives='1',thermal='0',appendix='0',waits='0',segments='0')
        pdf = base64.b64decode(changed['pdf'])
        for title in [b'Drive temperatures',b'Observed waits',b'Technical notes',b'Activity timeline',b'Highest observed']:
            self.assertNotIn(title,pdf)
        brief = self.post('preview','preview',record='sample',pdf='summary')
        self.assertEqual(base64.b64decode(brief['pdf']).count(b'/Type /Page '),1)
        self.assertEqual(len(brief['pages']),1)
        self.post('save','saved',format='summary',pdf='off',link='https://array.example.com:8443/',depth='10')
        self.post('test','sent')
        message, = self.server.messages
        self.assertEqual(list(message.iter_attachments()),[])
        for kind in ('plain','html'):
            body = message.get_body((kind,)).get_content()
            self.assertNotIn('attached PDF',body)
            self.assertNotIn('Native status',body)
            self.assertIn('https://array.example.com:8443/Settings/Scheduler',body)

    def test_regenerate_persisted_report_and_recheck_before_sending(self):
        a = self.a
        a.disk(36)
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793700600,sbSyncExit=0,sbSyncErrs=2)
        a.host.command('analyze')
        overlay = a.marker('history.overlay')
        entries = json.loads(overlay.read_text())
        entry, = entries.values()
        key = hashlib.sha256(entry['row'].encode()).hexdigest()
        entry['report']['drives']['hidden-name'] = {'peak':77}
        entry['report']['drives']['parity']['first'] = 'hidden-name'
        entry['report']['segments'][0]['private'] = 'hidden-name'
        overlay.write_text(json.dumps(entries))
        preview = self.post('preview','preview',record=key,drives='1')
        pdf = base64.b64decode(preview['pdf'])
        self.assertIn(b'Drive temperatures',pdf)
        self.assertIn(b'Activity timeline',pdf)
        self.assertNotIn(b'hidden-name',pdf)
        self.assertNotIn('hidden-name',''.join(preview['pages']))
        self.assertIn('Completed with errors',preview['html'])
        self.post('last','invalid',record=key)
        self.post('save','saved',events='off')
        self.post('last','missing',record='sample')
        self.post('last','sent',record=key,to='another@example.com')
        pdf = self.message(1,'completion','COMPLETED WITH ERRORS')[2]
        self.assertNotIn(b'Drive temperatures',pdf)
        a.host.command('nocorrect')
        start = int(a.marker('progress').read_text().splitlines()[1].split('|')[3])
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=start+1200,sbSyncExit=0)
        a.host.command('analyze')
        self.post('last','missing',record=key)
        self.assertEqual(len(self.server.messages),1)
        self.post('preview','preview',record=key)

    def test_history_detail_retention_keeps_older_rows(self):
        a = self.a
        result = a.host.helper("""(function(){
            require_once PARITY_TUNING_PLUS_EMHTTP_DIR.'/parity.check.tuning.plus.history.store.php';
            foreach (array_reverse(range(1,12)) as $i) {
                if (!pctStoreHistoryAnnotation('key'.$i,['finish'=>$i,'row'=>'older','report'=>['size'=>100]])) return false;
            }
            $entries=pctHistoryAnnotations();
            return [count($entries),count(array_column($entries,'report')),isset($entries['key2']['report']),
                $entries['key1']['row'],isset($entries['key12']['report'])];
        })()""")
        self.assertEqual(result,[12,10,False,'older',True])

    def test_no_segment_rate_across_an_unmeasured_pause(self):
        segments = self.a.host.helper("""(function(){
            require_once PARITY_TUNING_PLUS_EMHTTP_DIR.'/parity.check.tuning.plus.report.php';
            $rows=[
                ['PAUSE','',300,100,0,0,-4,'STARTED',0,500,1000],
                ['COMPLETED','',700,400,700,0,0,'STARTED',0,0,1000]
            ];
            return pctTraceSegments($rows,[],0,1000);
        })()""")
        self.assertEqual(len(segments),1)
        self.assertEqual(segments[0]['number'],2)
        self.assertAlmostEqual(segments[0]['speed'],500*1024/300/1e6)

    def test_assistant_delivery_is_opt_in_preserves_history_and_limits_log_evidence(self):
        a = self.a
        a.configure({'parityTuningPlusShutdown':'1','parityProblemPlusStartSector':'83','parityProblemPlusEndSector':'400'})
        a.host.write(a.root/'var/log/syslog',''.join(
            f'private-value kernel: md: recovery thread: P incorrect, sector={sector}\n'
            for sector in [70, 81, 90, 90, 101, 400]))
        self.post('save','saved',events='off',partialErrors='1',partialFinished='1',partialPdf='1')
        a.host.command('partial')
        a.native_state(mdResyncPos=220,sbSyncErrs=5)
        a.host.command('monitor')
        result = json.loads(a.marker('partial-result').read_text())
        self.assertEqual((result['errors'],result['sectors']), (5,[90,101]))
        self.assertNotIn('private-value',a.marker('partial-result').read_text())
        self.assertTrue(result['stopConfirmed'])
        self.assertFalse(a.marker('partial').exists())
        self.assertFalse((a.root/'shutdown-calls').exists())
        self.assertFalse(a.host.history_rows())
        a.host.command('monitor')
        self.assertEqual(len(self.server.messages),1)
        message = self.server.messages[0]
        self.assertIn('Completed with errors',str(message['Subject']))
        pdf, = message.iter_attachments()
        self.assertTrue(pdf.get_filename().startswith('parity-assistant-'))
        self.assertIn('Array sector map',message.get_body(('html',)).get_content())
        raw = pdf.get_payload(decode=True)
        self.assertIn(b'Array sector map',raw)
        self.assertIn(b'Overrun: +40 sectors',raw)
        self.assertTrue(raw.startswith(b'%PDF-1.4'))
        for part in [message.get_body(('plain',)),message.get_body(('html',)),pdf]:
            body = part.get_payload(decode=True)
            self.assertNotIn(b'private-value',body)
            self.assertNotIn(self.settings['password'].encode(),body)
            self.assertNotIn(b'FIXTURE',body)
        self.assertIn('<table',message.get_body(('html',)).get_content())

    def test_assistant_alerts_are_separate_and_stop_retry_is_deduplicated(self):
        a = self.a
        self.post('save','saved',events='off',partialStop='1',partialFailed='1',partialInterrupted='1')
        a.configure({'parityProblemPlusStartSector':'80','parityProblemPlusEndSector':'400'})
        a.host.command('partial')
        a.host.command('partial',expected_status=1)
        self.assertEqual(len(self.server.messages),1)
        self.assertIn('not started',str(self.server.messages[0]['Subject']))
        native=a.root/'usr/local/sbin/mdcmd'
        original=native.read_text()
        native.write_text('#!/bin/sh\nexit 1\n')
        a.native_state(mdResyncPos=201)
        for _ in range(2):
            a.host.command('monitor')
        self.assertEqual(len(self.server.messages),2)
        self.assertIn('stop unconfirmed',str(self.server.messages[-1]['Subject']))
        native.write_text(original)
        a.host.command('cancel')
        self.assertEqual(len(self.server.messages),3)
        self.assertIn('Canceled',str(self.server.messages[-1]['Subject']))
        for message in self.server.messages:
            self.assertFalse(list(message.iter_attachments()))


    def test_accepted_stop_without_confirmation_alerts_only_once(self):
        a = self.a
        self.post('save','saved',events='off',partialStop='1')
        a.configure({'parityProblemPlusStartSector':'80','parityProblemPlusEndSector':'400'})
        a.host.command('partial')
        native=a.root/'usr/local/sbin/mdcmd'
        original=native.read_text()
        a.native_state(mdResyncPos=201)
        for status in (0,0,1,1):
            native.write_text(f'#!/bin/sh\nexit {status}\n')
            a.host.command('monitor')
            marker=json.loads(a.marker('partial').read_text())
            self.assertTrue(marker['stopAlerted'])
            self.assertEqual(marker.get('stopFailed',False),bool(status))
            self.assertEqual(len(self.server.messages),1)
        self.assertIn('stop unconfirmed',str(self.server.messages[0]['Subject']))
        native.write_text(original)
        a.host.command('monitor')
        self.assertFalse(a.marker('partial').exists())
        self.assertEqual(len(self.server.messages),1)

    def test_settings_storage_csrf_and_secret_isolation(self):
        a = self.a
        file = a.marker('smtp.json')
        with self.assertRaises(urllib.error.HTTPError) as caught:
            self.post('save', 'saved', csrf_token='wrong')
        caught.exception.close()
        self.assertEqual(caught.exception.code, 403)
        for fields in [dict(port='0'), dict(port=65536), dict(to='bad\nBcc: example'),
                       dict(security='plain'), dict(host='invalid/path'), dict(username='')]:
            self.post('save', 'invalid', **fields)
        self.assertFalse(file.exists())
        self.post('save', 'saved')
        self.assertEqual(file.stat().st_mode & 0o777, 0o600)
        self.post('save', 'saved', password='', events='off')
        for fields in [dict(port='1'), dict(username='other'), dict(host='localhost'), dict(security='tls')]:
            self.post('save', 'invalid', password='', **fields)
        self.assertTrue(self.stored(file) == dict(self.settings, events='off'))
        a.host.command('help')
        visible = a.render('Parity.check.tuning.plus.page') + a.host.command('status', arguments=('--json',))
        self.assertIn('Leave blank to keep', visible)
        self.assertFalse(self.settings['password'][:16] in visible + a.marker('log').read_text() + a.host.cfg.read_text())
        self.post('remove', 'removed')
        self.assertFalse(file.exists())
        self.post('test', 'invalid')

    def test_starttls_implicit_tls_and_authentication(self):
        self.post('save', 'saved', events='off')
        self.post('test', 'sent', to='other@example.com')
        text, html, pdf = self.message(1, 'test', 'TEST REPORT')
        for value in ['Sample data only', '100.00%', '200.00 MB/s', '11:06:40', '7,812,500,000 KiB']:
            self.assertIn(value, text)
            self.assertIn(value, html)
            self.assertIn(value.encode(), pdf)
        self.assertIn('74.1%',html)
        self.assertIn(b'74.1%',pdf)
        self.server.implicit = True
        self.post('save', 'saved', security='tls', username='', password='')
        self.post('test', 'sent')
        self.message(2, 'test', 'TEST REPORT')
        self.post('save', 'saved', security='tls', password=secrets.token_hex(12))
        self.post('test', 'auth')
        self.post('save', 'saved', security='tls', host='localhost')
        self.post('test', 'tls')
        self.assertEqual(len(self.server.messages), 2)
        self.assertFalse(self.server.downgraded)
        self.assertFalse((self.a.root/'mdcmd-calls').exists())

    def test_saved_history_required_and_mail_failure_is_independent(self):
        a = self.a
        cfg = a.root/'boot/config/plugins/dynamix/dynamix.cfg'
        with cfg.open('a') as file:
            file.write('\n[notify]\nsystem="1"\n')
        notify = a.root/'usr/local/emhttp/webGui/scripts/notify'
        a.host.write(notify, '#!/bin/sh\necho "$*" >> "$PCT_PLUS_FIXTURE/notices"\n')
        notify.chmod(0o755)
        self.post('save', 'saved', events='completion')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=500)
        a.host.command('pause')
        self.assertFalse(self.server.messages)
        a.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793700601, sbSyncExit=-4)
        overlay = a.marker('history.overlay')
        overlay.mkdir()
        a.host.command('analyze')
        self.assertFalse(self.server.messages)
        overlay.rmdir()
        a.host.command('analyze')
        text, html, pdf = self.message(1, 'completion', 'CANCELED')
        self.assertNotIn('100.00%', html)
        self.assertIn('Average Speed  -', text)
        self.assertNotIn('width:100.00%',html)
        self.post('save', 'saved', password=secrets.token_hex(12))
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793702100, sbSyncExit=0)
        a.host.command('analyze')
        self.assertIn('Parity Check Tuning Plus', (a.root/'notices').read_text().splitlines()[-1])
        self.assertIn('SMTP completion report: auth', a.marker('log').read_text())
        self.assertIn('|0|0|check P', overlay.read_text())
        self.assertFalse(a.marker('progress').exists())
        self.assertEqual(len(self.server.messages), 1)

    def test_modes_partial_and_duplicate_observations(self):
        a = self.a
        self.post('save', 'saved', events='off')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=300)
        a.host.command('pause')
        self.assertFalse(self.server.messages)
        self.post('save', 'saved', events='increment')
        # Replay the actual journal, including a later observation of the same paused increment.
        expression = ('(function(){foreach (["completion","mail","report"] as $module) require_once '
                      'PARITY_TUNING_PLUS_EMHTTP_DIR."/parity.check.tuning.plus.".$module.".php";'
                      '$rows=pctProgressRecords(file(PARITY_TUNING_PLUS_PROGRESS_FILE));'
                      '$last=end($rows);$last[4]++;pctMailSettings($revision);pctMailIncrement(array_merge($rows,[$last]),$revision);'
                      '$rows[0][0]="PARTIAL";pctMailIncrement($rows,$revision);return true;})()')
        self.assertTrue(a.host.helper(expression))
        a.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793700900, sbSyncExit=-4)
        a.host.command('analyze')
        self.assertFalse(self.server.messages)
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=400)
        a.host.command('pause')
        self.message(1, 'increment', 'INCREMENT PAUSED')

    def test_slow_completion_preserves_next_scheduled_pause(self):
        a = self.a
        self.post('save','saved',events='completion')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600,sbSyncExit=0)
        entered, release = threading.Event(), threading.Event()

        class Hold(Receiver):
            def handle(self):
                entered.set()
                release.wait(5)
                super().handle()

        self.server.RequestHandlerClass = Hold
        with concurrent.futures.ThreadPoolExecutor(1) as pool:
            prior = pool.submit(a.host.command,'monitor')
            try:
                self.assertTrue(entered.wait(4))
                a.native_state(mdResyncPos=1,mdResync=1,sbSynced=1793704000,sbSynced2=0)
                a.command_hook('mdcmd','crond','check','nocorrect',previous=1793700000)
                self.assertTrue(a.marker('scheduled').exists())
            finally:
                release.set()
            prior.result()
        self.message(1,'completion','COMPLETED')
        self.assertTrue(a.marker('scheduled').exists())
        self.assertEqual(json.loads(a.host.command('status',arguments=('--json',)))['trigger'],'SCHEDULED')
        (a.root/'etc/localtime').symlink_to('/usr/share/zoneinfo/UTC')
        minute = int(time.time()) // 60 % 60
        a.configure({'parityTuningPlusFrequency':'1','parityTuningPlusPauseCustom':f'{minute} * * * *',
                     'parityTuningPlusResumeCustom':f'{(minute+30)%60} * * * *'})
        a.host.command('config')
        a.command_hook('pause')
        self.assertTrue(a.marker('window-pause').exists())
        self.assertTrue((a.root/'mdcmd-calls').read_text().endswith('nocheck PAUSE\n'))

    def test_backup_at_first_observation_sends_one_increment(self):
        a = self.a
        self.post('save','saved')
        a.native_state(mdResyncPos=100,mdResync=1,mdResyncAction='recon D1')
        a.backup_task()
        a.host.command('monitor')
        a.host.command('monitor')
        self.assertEqual((a.root/'mdcmd-calls').read_text(),'nocheck PAUSE\n')
        text = self.message(1,'increment','INCREMENT PAUSED')[0]
        self.assertIn('Pause owner  backup',text)
        self.assertIn('AUTOMATIC|',a.marker('progress').read_text())

    def test_native_abort_is_a_reportable_failure(self):
        a = self.a
        self.post('save','saved')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600,sbSyncExit=-5,sbSyncErrs=1)
        a.host.command('analyze')
        a.host.command('analyze')
        self.message(1,'completion','FAILED')
        self.assertIn('|-5|1|check P|',a.host.history_rows()[0])
        self.assertFalse(a.marker('progress').exists())

    def test_elapsed_and_error_peak_survive_late_observation_and_counter_reset(self):
        a = self.a
        self.post('save','saved')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=500,sbSyncErrs=7)
        a.host.command('pause')
        native = a.root/'usr/local/sbin/mdcmd'
        native.write_text(native.read_text().replace("int(state['sbSynced'])+300","int(state['sbSynced'])+900"))
        a.host.command('resume')
        a.native_state(mdResyncPos=750,sbSyncErrs=2)
        a.host.command('pause')
        increment, _, _ = self.message(2,'increment','INCREMENT PAUSED')
        a.host.command('resume')
        progress = a.marker('progress')
        rows = progress.read_text().splitlines()
        for i, row in enumerate(rows):
            if row.startswith('RESUME|'):
                fields = row.split('|')
                at = int(fields[3])+30
                fields[1:3] = [time.strftime('%Y %b %d %H:%M:%S',time.gmtime(at)),str(at)]
                rows[i] = '|'.join(fields)
        progress.write_text('\n'.join(rows)+'\n')
        a.native_state(mdResyncPos=0,mdResync=0,sbSynced2=1793703600,sbSyncExit=0,sbSyncErrs=2)
        a.host.command('analyze')
        text, _, pdf = self.message(3,'completion','COMPLETED WITH ERRORS')
        record = a.host.history_rows()[0].split('|')
        self.assertEqual((record[1],record[-3],record[-2]),('3000','3600','3'))
        self.assertEqual(record[4],'7')
        self.assertIn('Errors  7',increment)
        self.assertIn('Errors  7',text)
        self.assertIn('Elapsed Time  01:00:00',text)
        self.assertIn(b'01:00:00',pdf)
        self.assertIn('finished (7 errors): Elapsed Time 1 hr, Runtime 50 min',a.marker('log').read_text())

    def test_observed_pause_then_completion_exactly_once(self):
        a = self.a
        self.post('save', 'saved')
        a.host.command('nocorrect')
        a.native_state(mdResyncPos=500)
        a.host.command('pause')
        text, html, pdf = self.message(1, 'increment', 'INCREMENT PAUSED')
        for value in ['50.00%', '00:10:00', '500 KiB']:
            self.assertIn(value, text)
            self.assertIn(value.encode(), pdf)
        a.host.command('monitor')
        # The basic kernel fixture resumes after 300s, before its 600s pause. Give it a 5-minute gap.
        command = a.root/'usr/local/sbin/mdcmd'
        command.write_text(command.read_text().replace("int(state['sbSynced'])+300", "int(state['sbSynced'])+900"))
        a.host.command('resume')
        a.native_state(mdResyncPos=0, mdResync=0, sbSynced2=1793703600, sbSyncExit=0, sbSyncErrs=2)
        a.host.command('analyze')
        a.host.command('analyze')
        text, html, pdf = self.message(2, 'completion', 'COMPLETED WITH ERRORS')
        self.assertIn('100.00%', html)
        self.assertIn('Errors  2', text)
        self.assertIn('Elapsed Time  01:00:00', text)
        self.assertIn('Inactive time  00:05:00', text)
        self.assertIn('Runtime  00:55:00', text)
        self.assertIn(b'Activity timeline',pdf)
        self.assertIn(b'Increment performance',pdf)
        self.assertIn(b'00:45:00',pdf)
        self.assertNotIn(b'fixture-disk',pdf)
        self.assertIn('|0|2|check P', a.marker('history.overlay').read_text())
        self.assertNotIn(self.settings['to'], a.marker('log').read_text())


if __name__ == '__main__':
    unittest.main()
