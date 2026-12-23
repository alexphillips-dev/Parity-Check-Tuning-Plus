"""Send the actual plugin MIME payload only to a loopback TLS listener."""
import base64
import concurrent.futures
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
        for i, line in enumerate(pdf[offset:].splitlines()[3:10], 1):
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
        expression = ('(function(){foreach (["completion","mail","report"] as $module) require '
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
        self.message(1,'increment','INCREMENT PAUSED')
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
        self.assertIn('|0|2|check P', a.marker('history.overlay').read_text())
        self.assertNotIn(self.settings['to'], a.marker('log').read_text())


if __name__ == '__main__':
    unittest.main()
