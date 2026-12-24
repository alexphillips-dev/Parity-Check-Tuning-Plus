"""Channel isolation, immutable package identity, and failure-before-write checks."""
import hashlib
import os
from pathlib import Path
import shutil
import tempfile
import unittest
import xml.etree.ElementTree as ET

import build_package as packaging


class Channels(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='pct-channels-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.manifest = self.root/f'{packaging.PLUGIN}.plg'
        self.manifest.write_bytes((packaging.ROOT/self.manifest.name).read_bytes())
        for name in ['LICENSE','NOTICE','paritychecktuningplus.txt']:
            shutil.copyfile(packaging.ROOT/name,self.root/name)
        shutil.copytree(packaging.ROOT/'source',self.root/'source')

    def snapshot(self):
        return {p.relative_to(self.root).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() if p.is_file() else None
                for p in self.root.rglob('*')}

    def test_channel_build_matrix_preserves_package_scripts_version_and_history(self):
        archive_dir = self.root/'archives'
        archive_dir.mkdir()
        historical = archive_dir/f'{packaging.PLUGIN}-2020.01.01.01.plg'
        historical.write_bytes(b'historical snapshot must not change')
        original = ET.fromstring(self.manifest.read_text())
        results = []
        for channel in ['dev','main','dev']:
            packaging.build(channel,root=self.root)
            value = self.manifest.read_text()
            self.assertEqual(packaging.manifest_channel(value,channel),channel)
            xml = ET.fromstring(value)
            version = xml.attrib['version']
            archive = archive_dir/f'{packaging.PLUGIN}-{version}.txz'
            self.assertEqual(xml.attrib['version'],original.attrib['version'])
            self.assertEqual([node.text for node in xml.findall('FILE/INLINE')],
                             [node.text for node in original.findall('FILE/INLINE')])
            self.assertEqual(xml.find('FILE[@Name]').attrib,original.find('FILE[@Name]').attrib)
            base = f'https://raw.githubusercontent.com/{packaging.REPOSITORY}/{channel}/'
            self.assertEqual(xml.attrib['pluginURL'],base+f'{packaging.PLUGIN}.plg')
            self.assertEqual(xml.find('FILE/URL').text,base+f'archives/{archive.name}')
            digest = hashlib.sha256(archive.read_bytes()).hexdigest()
            self.assertEqual(xml.find('FILE/SHA256').text,digest)
            self.assertEqual(archive.with_suffix('.sha256').read_text().split()[0],digest)
            self.assertEqual(archive.with_suffix('.plg').read_bytes(),self.manifest.read_bytes())
            results.append(archive.read_bytes())
        self.assertEqual(results[0],results[1])
        self.assertEqual(results[0],results[2])
        self.assertEqual(historical.read_bytes(),b'historical snapshot must not change')

    def test_preview_of_either_channel_changes_no_files_or_directories(self):
        before = self.snapshot()
        for channel in ['dev','main']:
            packaging.build(channel,dry_run=True,root=self.root)
            self.assertEqual(self.snapshot(),before)

    def test_builder_and_publication_agree_on_version_and_require_install_action(self):
        import re
        from check_publish_files import allowed_path
        valid = self.manifest.read_text()
        for version in ('2099.10.01', '2099.10.01.', '2099.10.01.01.extra', '2099.1.01.01', '2099.10.01.01'):
            with self.subTest(version=version):
                candidate = re.sub(r'<!ENTITY version "[^"]+">', f'<!ENTITY version "{version}">', valid)
                allowed = allowed_path(f'archives/{packaging.PLUGIN}-{version}.txz')
                self.assertEqual(allowed, version == '2099.10.01.01')
                if allowed:
                    for channel in ('dev', 'main'):
                        manifest = packaging.channel_manifest(candidate, channel)
                        self.assertEqual(packaging.manifest_channel(manifest, channel), channel)
                else:
                    with self.assertRaises(ValueError):
                        packaging.manifest_channel(candidate)
        action = ' Run="upgradepkg --install-new"'
        self.assertIn(action, valid)
        for replacement in ('', ' Run="upgradepkg"'):
            self.manifest.write_text(valid.replace(action, replacement))
            before = self.snapshot()
            with self.assertRaises(ValueError):
                packaging.build('dev', root=self.root)
            self.assertEqual(before, self.snapshot())

    def test_checksum_sidecars_bind_digest_to_exact_archive(self):
        from check_branding import validate_sidecar
        archive = self.root/'candidate.txz'
        for algorithm in ('md5','sha256'):
            digest = hashlib.new(algorithm, b'test').hexdigest()
            path = archive.with_suffix('.'+algorithm)
            line = f'{digest}  {archive.name}\n'.encode()
            path.write_bytes(line)
            validate_sidecar(archive, algorithm, digest)
            for damaged in (line.replace(b'candidate', b'wrong'), line+line, line.strip(), line.replace(b'  ', b' ')):
                path.write_bytes(damaged)
                with self.assertRaises(AssertionError):
                    validate_sidecar(archive, algorithm, digest)

    def test_mixed_or_foreign_channel_urls_fail_before_artifact_changes(self):
        packaging.build('dev',root=self.root)
        valid = self.manifest.read_text()
        mutations = [
            valid.replace('/&branch;/archives/','/main/archives/'),
            valid.replace('/&branch;/&plugin;.plg','/main/&plugin;.plg'),
            valid.replace('alexphillips-dev/Parity-Check-Tuning-Plus','untrusted/other-project'),
            valid.replace('<!ENTITY branch "dev">','<!ENTITY branch "preview">'),
            valid.replace('</PLUGIN>',''),
        ]
        for candidate in mutations:
            with self.subTest(candidate=mutations.index(candidate)):
                self.manifest.write_text(candidate)
                before = self.snapshot()
                with self.assertRaises((ValueError,ET.ParseError)):
                    packaging.build('main',root=self.root)
                self.assertEqual(self.snapshot(),before)

    def test_wrong_expected_channel_and_invalid_build_channel_are_rejected(self):
        value = self.manifest.read_text()
        main = packaging.channel_manifest(value,'main')
        with self.assertRaisesRegex(ValueError,'channel mismatch'):
            packaging.manifest_channel(main,'dev')
        before = self.snapshot()
        with self.assertRaises(ValueError):
            packaging.build('preview',root=self.root)
        self.assertEqual(self.snapshot(),before)

    def test_unapproved_source_file_cannot_become_a_package_member(self):
        extra = self.root/'source'/packaging.PLUGIN_PATH/'local-notes.txt'
        extra.write_text('synthetic unpublished input\n')
        (self.root/'build').mkdir()
        (self.root/'build/package.lock').touch()
        before = self.snapshot()
        with self.assertRaisesRegex(ValueError,'outside the package inventory'):
            packaging.build('dev',root=self.root)
        self.assertEqual(self.snapshot(),before)

    @unittest.skipUnless(os.name=='posix','Requires symlinks')
    def test_allowed_source_path_cannot_link_to_bytes_outside_candidate(self):
        target = self.root/'source'/packaging.PLUGIN_PATH/'default.cfg'
        external = self.root/'host-file'
        external.write_bytes(target.read_bytes())
        target.unlink()
        target.symlink_to(external)
        (self.root/'build').mkdir()
        (self.root/'build/package.lock').touch()
        before = self.snapshot()
        with self.assertRaisesRegex(ValueError,'Package input is a link'):
            packaging.build('dev',root=self.root)
        self.assertTrue(target.is_symlink())
        self.assertEqual(self.snapshot(),before)
