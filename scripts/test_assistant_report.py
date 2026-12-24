"""Render Assistant reports against synthetic data. No network or SMTP."""
import base64
import json
import os
import shutil
import unittest

import test_runtime
from build_package import PLUGIN


@unittest.skipUnless(os.name == 'posix' and shutil.which('php'), 'Requires Linux/WSL PHP')
class AssistantReport(unittest.TestCase):
    def setUp(self):
        self.host = test_runtime.Runtime()
        self.host.setUp()
        self.addCleanup(self.host.doCleanups)
        self.row = dict(id='ab'*16, correct=False, startSector=800, requestedStart=805, endSector=1600,
                        lastSector=1620, size=4000, errors=4, stopConfirmed=True, outcome='finished',
                        startedAt=1700000000, completedAt=1700000300, duration=300, monitor=2,
                        sectors=[806, 1550], previous=dict(errors=7, duration=360), version='7.2.0')

    def render(self, row, locale='en_US', **mail):
        data = base64.b64encode(json.dumps([row, mail, locale]).encode()).decode()
        text, html, pdf = self.host.helper(
            '(function(){require_once PARITY_TUNING_PLUS_EMHTTP_DIR . "/' + PLUGIN + '.assistant.report.php";'
            '[$r,$mail,$_SESSION["locale"]]=json_decode(base64_decode("' + data + '"),true);'
            'return [pctAssistantText($r,$mail),pctAssistantHtml($r,$mail),base64_encode(pctAssistantPdf($r,$mail))];})()')
        pdf = base64.b64decode(pdf, validate=True)
        start = int(pdf.split(b'startxref\n')[1].splitlines()[0])
        self.assertTrue(pdf.startswith(b'%PDF-1.4') and pdf.endswith(b'%%EOF\n'))
        self.assertTrue(pdf[start:].startswith(b'xref\n'))
        self.assertEqual(pdf.count(b'/Type /Page '), 1)
        return text, html, pdf.decode('ascii')

    def test_measurements_comparison_and_privacy(self):
        row = dict(self.row, log='private-log', serial='private-serial')
        for part in self.render(row, password='private-password', alias='Private Alias'):
            for value in ['805', '800', '1600', '1620', '100.0%', '00:05:00', '00:06:00',
                          '2 min', '4000 KiB', '7.2.0', 'Plus stop confirmed', '806', '1550',
                          'historical syslog sectors', row['id']]:
                self.assertIn(value, part)
            self.assertNotIn('private', part.lower())
            self.assertNotIn('FIXTURE', part)
        for part in self.render(row, identity='alias', alias='Lab Array'):
            self.assertIn('Lab Array', part)
            self.assertNotIn('FIXTURE', part)
        for part in self.render(row, identity='server'):
            self.assertIn('FIXTURE', part)

    def test_alerts_do_not_invent_measurements_or_trust_free_text(self):
        for status in ['notStarted', 'stopUnconfirmed', 'interrupted', 'error', 'canceled']:
            with self.subTest(status=status):
                row = dict(outcome=status, id='unsafe', version='unsafe', lastSector=None,
                           previous={'duration':'unsafe'}, sectors=['unsafe', 101])
                text, html, pdf = self.render(row, identity='alias', alias='<unsafe>')
                self.assertIn('Errors  -', text)
                self.assertIn('Observed coverage  -', text)
                self.assertIn('Start date  -', text)
                for part in (text, html, pdf):
                    self.assertNotIn('unsafe', part)
                    self.assertNotIn('00:00:00', part)
                    self.assertNotIn('historical syslog sectors', part)
                    self.assertNotIn('100.0%', part)
                    self.assertNotIn('without reported errors', part)
                if status == 'stopUnconfirmed':
                    self.assertIn('Check the operation on Main', text)
                    self.assertIn('STOP UNCONFIRMED', pdf)

    def test_static_map_observations_and_alert_exclusion(self):
        text,html,pdf=self.render(self.row)
        self.assertIn('Observed overrun  20 Sectors',text)
        self.assertIn('Array sector map',html)
        self.assertIn('Overrun: +20 sectors',pdf)
        self.assertEqual(html.count('bgcolor="#00796b"'),24)
        self.assertEqual(html.count('border-bottom:4px solid #792891'),2)
        self.assertNotIn('<script',html)
        _,html,pdf=self.render(dict(self.row,lastSector=835))
        self.assertEqual(html.count('bgcolor="#00796b"'),1)
        self.assertEqual(html.count('bgcolor="#4682bb"'),1)
        self.assertEqual(html.count('bgcolor="#d3dfed"'),22)
        self.assertIn('Overrun: +0 sectors',pdf)
        _,html,pdf=self.render(dict(self.row,endSector=801,requestedStart=800,lastSector=801,sectors=[800,801]))
        self.assertEqual(html.count('bgcolor='),1)
        self.assertEqual(html.count('border-bottom:4px solid #792891'),1)
        for change in [dict(lastSector=None),dict(lastSector=799),dict(lastSector=8001),
                       dict(startSector=799),dict(endSector=799),dict(outcome='stopUnconfirmed'),
                       dict(outcome='notStarted'),dict(outcome='interrupted'),dict(outcome='canceled')]:
            _,html,pdf=self.render(dict(self.row,**change))
            self.assertNotIn('Array sector map',html)
            self.assertNotIn('Array sector map',pdf)

    def test_sector_boundaries_extremes_and_translation(self):
        row = dict(self.row, startSector=100000, requestedStart=100001, endSector=101000,
                   size=100000, lastSector=100500, sectors=[99999, 100000, 101000, 'unsafe'] +
                   list(range(100001, 100050)), correct=True)
        text, html, pdf = self.render(row)
        self.assertIn('50.0%', text)
        for part in (text, html, pdf):
            self.assertIn('100032', part)
            self.assertNotIn('100033', part)
            self.assertNotIn('unsafe', part)
            self.assertNotIn('99999', part)
        stamp = 9007199254740000
        row.update(startSector=stamp, requestedStart=stamp+3, lastSector=stamp+199, endSector=stamp+200,
                   size=4503599627370495, sectors=list(range(stamp+3, stamp+35)))
        text, html, pdf = self.render(row, locale='ar_AR')
        self.assertIn('dir="rtl"', html)
        catalog = json.loads((self.host.plugin/'locales/ar_AR.json').read_text())
        self.assertIn(catalog['Aligned start sector'], text)
        self.assertIn('Aligned start sector', pdf)
        for part in (text, html, pdf):
            self.assertIn(str(stamp+34), part)
            self.assertIn('99.5%', part)
