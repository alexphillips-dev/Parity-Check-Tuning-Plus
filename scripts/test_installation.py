#!/usr/bin/env python3
"""Exercise real manifest shell scripts against temporary Linux filesystem fixtures."""
from pathlib import Path
import os
import shlex
import shutil
import subprocess
import tarfile
import tempfile
import unittest
import xml.etree.ElementTree as ET

from build_package import ROOT, PLUGIN, channel_manifest


@unittest.skipUnless(os.name == "posix" and shutil.which("bash"), "Requires Linux/WSL bash and symlinks")
class Installation(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="pct-plus-")
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.xml = ET.fromstring((ROOT / f"{PLUGIN}.plg").read_text())
        self.scripts = [node.text for node in self.xml.findall("FILE/INLINE")]
        archive = ROOT / "archives" / f"{PLUGIN}-{self.xml.attrib['version']}.txz"
        with tarfile.open(archive) as package:
            package.extractall(self.root, filter="data")
        self.plugin = self.root / "usr/local/emhttp/plugins" / PLUGIN
        self.config = self.root / "boot/config/plugins" / PLUGIN
        self.mdcmd = self.root / "usr/local/sbin/mdcmd"
        self.history = self.root / "usr/local/emhttp/plugins/dynamix/scripts/parity_history"
        self.notify = self.root / "usr/local/emhttp/webGui/scripts/notify"
        self.cli = self.root / "usr/local/bin/parity.check.plus"
        self.write(self.mdcmd, "#!/bin/sh\necho native-mdcmd\n", executable=True)
        self.write(self.history, "#!/bin/sh\necho native-history\n", executable=True)
        self.write(self.notify, "#!/bin/sh\necho native-notify\n", executable=True)
        self.cli.parent.mkdir(parents=True, exist_ok=True)
        (self.root / 'var/run').mkdir(parents=True, exist_ok=True)
        # Stub only the application command; manifest hook and removal logic run unchanged.
        self.packaged_cli = (self.plugin / f"{PLUGIN}.php").read_text()
        self.write(self.plugin / f"{PLUGIN}.php", "#!/bin/sh\nprintf '%s\\n' \"$*\" >> " + shlex.quote(str(self.root / "config-calls")) + "\n", executable=True)
        self.write(self.root / "usr/local/sbin/update_cron", "#!/bin/sh\nexit 0\n", executable=True)
        self.write(self.root / "bin/removepkg", "#!/bin/sh\nexit 0\n", executable=True)

    def write(self, path, text, executable=False):
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(text)
        if executable:
            path.chmod(0o755)

    def backup(self, path):
        return path.with_name(path.name + f".{PLUGIN}.orig")

    def run_script(self, index, success=True):
        script = self.scripts[index]
        for prefix in ("/usr/local/", "/boot/", "/var/run/"):
            script = script.replace(prefix, str(self.root) + prefix)
        environment = dict(os.environ, PATH=str(self.root / "bin") + os.pathsep + os.environ["PATH"])
        result = subprocess.run(["bash", "-eu"], input=script, text=True, capture_output=True, env=environment)
        if success:
            self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        else:
            self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
        return result

    def install(self):
        self.run_script(0)
        self.run_script(1)

    def previous_history_install(self):
        prior = ET.parse(ROOT / 'archives' / f'{PLUGIN}-2026.12.15.01.plg')
        current = self.scripts
        self.scripts = [node.text for node in prior.findall('FILE/INLINE')]
        try:
            self.install()
        finally:
            self.scripts = current
        self.assertTrue(self.history.is_symlink())

    def history_fixture(self):
        # Redirect packaged PHP only in this temporary installation.
        for path in self.plugin.glob('*.php'):
            text = path.read_text()
            for prefix in ('/usr/local/', '/boot/', '/var/local/', '/etc/unraid-version', '/var/log/', '/var/run/', '/etc/localtime'):
                text = text.replace(prefix, str(self.root) + prefix)
            path.write_text(text)
        self.write(self.root/'etc/unraid-version', 'version="7.4.1"\n')
        self.write(self.root/'php.ini', 'short_open_tag=On\n')
        includes = self.root/'usr/local/emhttp/webGui/include'
        self.write(includes/'Secure.php', '<?php function unscript($v){return $v;}')
        self.write(includes/'Translations.php', '<?php function parse_plugin($name){}')
        self.write(self.history.parent.parent/'include/Wrappers.php', '<?php')
        self.write(includes/'Helpers.php', """<?php
function parse_plugin_cfg($name){return ['display'=>['locale'=>'en_US']];}
function _var($a,$k){return $a[$k]??'';}
function my_explode($s,$v,$n){return array_pad(explode($s,trim($v)),$n,'');}
function my_scale($v,&$u,$p){$u='B';return (string)$v;}
""")

    def history_request(self):
        command = ROOT/'tests/fixtures/unraid/StartCommand.php'
        result = subprocess.run(['php', '-r', '''
            $docroot=$argv[1];
            $_POST=['cmd'=>'parity_history','start'=>2];
            require $argv[2];
        ''', str(self.root/'usr/local/emhttp'), str(command)],
            env=dict(os.environ, PHPRC=str(self.root/'php.ini')), timeout=10,
            capture_output=True, text=True)
        self.assertEqual((result.returncode, result.stderr), (0, ''), result.stdout + result.stderr)
        return result.stdout

    def test_history_dispatch_on_upgrade(self):
        self.previous_history_install()
        self.history_fixture()
        saved = self.backup(self.history).read_bytes()
        cfg = self.config/f'{PLUGIN}.cfg'
        cfg.write_text('parityTuningPlusScheduled="1"\n')
        log = self.root/'boot/config/parity-checks.log'
        rows = ('2026 Dec 01 10:00:00|3600|1000|0|0|check P|1000\n'
                '2026 Dec 02 10:00:00|300|1000|-4|0|check P|1000\n'
                '2026 Dec 03 10:00:00|600|1000|0|2|check P|1000|900|3|MANUAL\n')
        log.write_text(rows)
        self.assertEqual(self.history_request(), '0')
        for _ in range(2):
            self.install()
            html = self.history_request()
            for outcome in ('passed', 'canceled', 'errors'):
                self.assertIn(f"data-pct-outcome='{outcome}'", html)
            self.assertIn('Increments', html)
            self.assertIn('&quot;increments&quot;:3', html)
            self.assertEqual(log.read_text(), rows)
            self.assertEqual(cfg.read_text(), 'parityTuningPlusScheduled="1"\n')
            self.assertEqual(self.backup(self.history).read_bytes(), saved)
        self.run_script(2)
        self.assertEqual(self.history.read_bytes(), saved)
        self.assertEqual(self.history_request(), 'native-history\n')

    def test_history_dispatch_without_records(self):
        self.install()
        self.history_fixture()
        self.assertIn('No parity check history present', self.history_request())

    def history_health(self):
        return subprocess.check_output(['php', '-r', '''
            define('PARITY_TUNING_PLUS_EMHTTP_DIR',$argv[1]);
            define('PARITY_TUNING_PLUS_PLUGIN',basename($argv[1]));
            require $argv[1].'/'.PARITY_TUNING_PLUS_PLUGIN.'.status.php';
            echo pctHookHealth($argv[2],'.history.php',false);
        ''', str(self.plugin), str(self.history)], text=True)

    def test_history_migration_failure_restores_link_and_backup(self):
        self.previous_history_install()
        target = self.history.readlink()
        backup = self.backup(self.history).read_bytes()
        self.write(self.plugin/f'{PLUGIN}.php', '#!/bin/sh\nexit 1\n', executable=True)
        self.run_script(0)
        self.run_script(1, success=False)
        self.assertEqual(self.history.readlink(), target)
        self.assertEqual(self.backup(self.history).read_bytes(), backup)

    def test_history_foreign_replacement_is_preserved(self):
        self.assertEqual(self.history_health(), 'native')
        self.install()
        self.assertEqual(self.history_health(), 'owned')
        backup = self.backup(self.history).read_bytes()
        foreign = self.history.read_bytes() + b'# another owner\n'
        self.history.write_bytes(foreign)
        self.assertEqual(self.history_health(), 'conflict')
        self.run_script(0, success=False)
        self.run_script(1, success=False)
        self.run_script(2)
        self.assertEqual(self.history.read_bytes(), foreign)
        self.assertEqual(self.backup(self.history).read_bytes(), backup)

    def test_history_backup_required_for_update_and_removal(self):
        self.install()
        backup = self.backup(self.history)
        backup.unlink()
        self.assertEqual(self.history_health(), 'missing_backup')
        self.run_script(0, success=False)
        self.run_script(2, success=False)
        self.assertTrue(self.mdcmd.is_symlink())
        self.assertTrue(self.notify.is_symlink())
        self.assertTrue(self.history.exists())

    def assert_installed_hook(self, hook):
        if hook == self.history:
            self.assertFalse(hook.is_symlink())
            self.assertTrue(os.access(hook, os.X_OK))
            self.assertEqual(self.history_health(), 'owned')
        else:
            self.assertTrue(hook.is_symlink())

    def test_install_update_remove_preserves_native_hooks_and_settings(self):
        native = {p: p.read_bytes() for p in (self.mdcmd, self.history, self.notify)}
        self.install()
        self.assertTrue(self.cli.is_symlink())
        self.assertEqual(self.cli.resolve(), self.plugin / f"{PLUGIN}.php")
        self.assertEqual((self.root / "config-calls").read_text(), "config\n")
        cfg = self.config / f"{PLUGIN}.cfg"
        self.assertIn('parityTuningPlusBackground="0"',cfg.read_text())
        self.assertIn('parityTuningPlusMover="1"',cfg.read_text())
        cfg.write_text('parityTuningPlusScheduled="0"\nparityTuningPlusBackground="1"\n')
        failed = self.root/'var/run'/f'{PLUGIN}.settings-failed'
        failed.touch()
        self.install()
        self.assertTrue(failed.exists())
        self.assertEqual(cfg.read_text(), 'parityTuningPlusScheduled="0"\nparityTuningPlusBackground="1"\n')
        for hook, data in native.items():
            self.assert_installed_hook(hook)
            self.assertEqual(self.backup(hook).read_bytes(), data)
        self.run_script(2)
        self.assertFalse(failed.exists())
        for hook, data in native.items():
            self.assertFalse(hook.is_symlink())
            self.assertEqual(hook.read_bytes(), data)
        self.assertFalse(self.cli.is_symlink())
        self.assertFalse(self.config.exists())
        self.assertFalse(self.plugin.exists())

    def test_update_preserves_live_array_stopping_marker(self):
        self.install()
        marker = self.config / f'{PLUGIN}.stopping'
        self.assertFalse(marker.exists())
        marker.write_bytes(b'prior stop')
        self.install()
        self.assertEqual(marker.read_bytes(), b'prior stop')
        # A stop can begin after preflight while config is activating cron.
        marker.unlink()
        self.write(self.plugin/f'{PLUGIN}.php',
                   '#!/bin/sh\nprintf "stop during config" > ' + shlex.quote(str(marker)) + '\n',
                   executable=True)
        self.install()
        self.assertEqual(marker.read_bytes(), b'stop during config')

    def test_legacy_history_is_restored(self):
        self.history.unlink()
        self.history = self.root / "usr/local/emhttp/plugins/dynamix/include/ParityHistory.php"
        self.write(self.history, "native legacy history\n")
        self.install()
        self.assertTrue(self.history.is_symlink())
        self.run_script(2)
        self.assertEqual(self.history.read_text(), "native legacy history\n")

    def test_configuration_failure_does_not_take_native_hooks(self):
        hooks=(self.mdcmd,self.history,self.notify)
        original={hook:hook.read_bytes() for hook in hooks}
        self.write(self.plugin/f'{PLUGIN}.php', '#!/bin/sh\nexit 1\n', executable=True)
        self.run_script(0)
        result=self.run_script(1,success=False)
        self.assertNotIn('installed.',result.stdout)
        self.assertFalse(self.cli.exists())
        for hook in hooks:
            self.assertFalse(hook.is_symlink())
            self.assertFalse(self.backup(hook).exists())
            self.assertEqual(hook.read_bytes(),original[hook])

    @unittest.skipUnless(shutil.which('php'), 'Requires PHP CLI')
    def test_incoming_version_logged_before_activation_and_published_only_on_success(self):
        cli = self.plugin/f'{PLUGIN}.php'
        self.write(cli, self.packaged_cli.replace('$sleepTime = rand(5,10);', '$sleepTime = 0;'), executable=True)
        self.history_fixture()
        version = self.plugin/f'{PLUGIN}.version'
        incoming = self.xml.attrib['version']
        log = self.root/'syslog'
        observed = self.root/'version-at-activation'
        self.write(self.root/'bin/logger',
                   '#!/bin/sh\nprintf "%s\\n" "$*" >> ' + shlex.quote(str(log)) + '\n', executable=True)
        for old in (None, '2025.06.01.01'):
            for success in (False, True):
                with self.subTest(old=old, success=success):
                    if old:
                        version.write_text(old+'\n')
                    log.write_text('')
                    observed.unlink(missing_ok=True)
                    self.write(self.root/'usr/local/sbin/update_cron',
                               '#!/bin/sh\n(cat ' + shlex.quote(str(version)) + ' 2>/dev/null || echo absent) > '
                               + shlex.quote(str(observed)) + f'\nexit {int(not success)}\n', executable=True)
                    self.run_script(0)
                    result = self.run_script(1, success=success)
                    self.assertEqual(result.stderr, '')
                    self.assertEqual(observed.read_text().strip(), old or 'absent')
                    self.assertIn(f'Versions: Unraid 7.4.1, Plugin {incoming}\n', log.read_text())
                    self.assertEqual('installed.' in result.stdout, success)
                    self.assertEqual(version.read_text().strip() if version.exists() else None,
                                     incoming if success else old)
        # Standalone CLI config and invalid installer input must use the installed version.
        for entry, override in ((self.cli, '2025.01.01.01'), (cli, '2025.01.01.01\ninvalid')):
            log.write_text('')
            env = dict(os.environ, PATH=str(self.root/'bin')+os.pathsep+os.environ['PATH'],
                       PCT_PLUS_INSTALL_VERSION=override)
            result = subprocess.run([str(entry),'config'], capture_output=True, text=True, env=env, timeout=15)
            self.assertEqual((result.returncode, result.stderr), (0, ''))
            self.assertIn(f'Versions: Unraid 7.4.1, Plugin {incoming}\n', log.read_text())
            self.assertNotIn(override, log.read_text())

    def test_orphaned_backups_and_foreign_cli_stop_before_install(self):
        native = {p:(p.read_bytes(),p.stat().st_mode) for p in (self.mdcmd,self.history,self.notify)}
        for executable in (False, True):
            with self.subTest(orphan_executable=executable):
                orphan = self.backup(self.notify)
                self.write(orphan,'unknown previous installation\n',executable=executable)
                result = self.run_script(0,success=False)
                self.assertIn('Unowned native backup exists',result.stdout)
                self.assertEqual(orphan.read_text(),'unknown previous installation\n')
                self.assertFalse(self.config.exists())
                orphan.unlink()
        self.write(self.cli,'foreign CLI\n',executable=True)
        result = self.run_script(0,success=False)
        self.assertIn('Another integration owns',result.stdout)
        self.assertEqual(self.cli.read_text(),'foreign CLI\n')
        self.assertEqual({p:(p.read_bytes(),p.stat().st_mode) for p in native},native)

    def test_mid_install_link_failure_restores_newly_owned_hooks(self):
        paths = (self.mdcmd,self.history,self.notify)
        native = {p:(p.read_bytes(),p.stat().st_mode) for p in paths}
        self.write(self.root/'bin/ln', '#!/bin/sh\ncase "$*" in *scripts/notify) exit 1 ;; esac\nexec /bin/ln "$@"\n',executable=True)
        self.run_script(0)
        self.run_script(1,success=False)
        self.assertFalse(self.cli.is_symlink())
        for path in paths:
            self.assertFalse(path.is_symlink())
            self.assertFalse(self.backup(path).exists())
            self.assertEqual((path.read_bytes(),path.stat().st_mode),native[path])

    def test_explicit_channel_switch_preserves_settings_and_native_backups(self):
        native = {p:p.read_bytes() for p in (self.mdcmd,self.history,self.notify)}
        self.install()
        cfg = self.config/f'{PLUGIN}.cfg'
        cfg.write_text('parityTuningPlusScheduled="0"\nparityTuningPlusBackground="1"\n')
        saved = cfg.read_bytes()
        for channel in ['main','dev']:
            manifest = channel_manifest((ROOT/f'{PLUGIN}.plg').read_text(),channel)
            self.xml = ET.fromstring(manifest)
            self.scripts = [node.text for node in self.xml.findall('FILE/INLINE')]
            self.install()
            self.assertEqual(cfg.read_bytes(),saved)
            self.assertEqual((self.plugin/f'{PLUGIN}.version').read_text().strip(),self.xml.attrib['version'])
            for hook,data in native.items():
                self.assert_installed_hook(hook)
                self.assertEqual(self.backup(hook).read_bytes(),data)
        self.run_script(2)
        for hook,data in native.items():
            self.assertFalse(hook.is_symlink())
            self.assertEqual(hook.read_bytes(),data)

    def test_update_removes_only_retired_integrations_and_preserves_settings(self):
        self.install()
        retired = [self.plugin/'Parity.check.tuning.plus.refresh.page']
        retired += [self.plugin/'event'/name for name in ['driver_loaded','disks_mounted','svcs_restarted','docker_started','libvirt_started','stopping_svcs','stopping_libvirt','stopping_docker','unmounting_disks']]
        for path in retired:
            self.write(path, 'obsolete fixture')
        cfg = self.config/f'{PLUGIN}.cfg'
        cfg.write_text(cfg.read_text()+'parityTuningPlusDocker="1"\nparityTuningPlusContainers="fixture-container"\n')
        saved = cfg.read_bytes()
        self.install()
        self.assertTrue(all(not path.exists() for path in retired))
        for name in ['starting','array_started','started','stopping_array','stopping','stopped']:
            self.assertTrue((self.plugin/'event'/name).is_file(), name)
        self.assertTrue((self.plugin/'Legacy.php').is_file())
        self.assertEqual(cfg.read_bytes(), saved)

    def test_previous_plugin_manifest_blocks_before_changes(self):
        self.write(self.root / "boot/config/plugins" / (PLUGIN.removesuffix(".plus") + ".plg"), "previous")
        result = self.run_script(0, success=False)
        self.assertIn("Uninstall", result.stdout)
        self.assertFalse(self.config.exists())
        self.assertFalse(self.backup(self.mdcmd).exists())

    def test_previous_plugin_directory_blocks_before_changes(self):
        (self.plugin.parent / PLUGIN.removesuffix(".plus")).mkdir()
        self.run_script(0, success=False)
        self.assertFalse(self.config.exists())

    def test_foreign_hook_is_rejected(self):
        other = self.root / "foreign-hook"
        self.write(other, "other plugin")
        self.mdcmd.unlink()
        self.mdcmd.symlink_to(other)
        self.run_script(0, success=False)
        self.assertEqual(self.mdcmd.resolve(), other)
        self.assertFalse(self.config.exists())

    def test_foreign_notification_hook_blocks_before_any_changes(self):
        other = self.root/'foreign-notify'
        self.write(other, '#!/bin/sh\nexit 0\n', executable=True)
        self.notify.unlink()
        self.notify.symlink_to(other)
        self.run_script(0, success=False)
        self.assertEqual(self.notify.resolve(), other)
        self.assertFalse(self.backup(self.mdcmd).exists())

    def test_missing_notification_command_blocks_before_any_changes(self):
        self.notify.unlink()
        self.run_script(0, success=False)
        self.assertFalse(self.backup(self.mdcmd).exists())

    def test_missing_or_nonexecutable_native_mdcmd_blocks_before_any_changes(self):
        for mode in ('missing','nonexecutable'):
            with self.subTest(mode=mode):
                if mode == 'missing':
                    self.mdcmd.unlink()
                else:
                    self.write(self.mdcmd,'native without executable mode\n')
                result = self.run_script(0, success=False)
                self.assertIn('Required native command unavailable', result.stdout)
                self.assertFalse(self.config.exists())
                self.assertFalse(self.backup(self.mdcmd).exists())
                self.assertFalse(self.cli.exists())
                self.assertFalse(self.notify.is_symlink())

    def test_upgrade_adds_notification_hook_to_previous_plus_install(self):
        self.install()
        self.notify.unlink()
        self.backup(self.notify).rename(self.notify)
        saved = self.backup(self.mdcmd).read_bytes()
        self.install()
        self.assertEqual(self.notify.resolve(), self.plugin/f'{PLUGIN}.notify.php')
        self.assertEqual(self.backup(self.notify).read_text(), '#!/bin/sh\necho native-notify\n')
        self.assertEqual(self.backup(self.mdcmd).read_bytes(), saved)

    def test_missing_notification_backup_blocks_update(self):
        self.install()
        self.backup(self.notify).unlink()
        self.run_script(0, success=False)
        self.assertTrue(self.mdcmd.is_symlink())
        self.assertTrue(self.notify.is_symlink())

    def test_missing_notification_backup_blocks_removal_before_restoring_hooks(self):
        self.install()
        self.backup(self.notify).unlink()
        self.run_script(2, success=False)
        self.assertTrue(self.mdcmd.is_symlink())
        self.assert_installed_hook(self.history)
        self.assertTrue(self.notify.is_symlink())
        self.assertTrue(self.plugin.exists())

    def test_removal_preserves_another_owners_notification_hook(self):
        self.install()
        other=self.root/'foreign-notify'
        self.write(other,'#!/bin/sh\necho foreign-notify\n',executable=True)
        self.notify.unlink()
        self.notify.symlink_to(other)
        self.run_script(2)
        self.assertEqual(self.notify.resolve(),other)
        self.assertEqual(other.read_text(),'#!/bin/sh\necho foreign-notify\n')

    def test_nonexecutable_native_backups_block_removal_before_any_restore(self):
        self.install()
        for hook in (self.mdcmd,self.history,self.notify):
            with self.subTest(hook=hook.name):
                backup=self.backup(hook)
                backup.chmod(0o644)
                self.run_script(2,success=False)
                self.assertTrue(all(path.is_symlink() for path in (self.mdcmd,self.notify)))
                self.assertEqual(self.history_health(), 'missing_backup' if hook == self.history else 'owned')
                self.assertTrue(self.plugin.exists())
                backup.chmod(0o755)
        self.run_script(2)
        self.assertTrue(all(os.access(path,os.X_OK) for path in (self.mdcmd,self.notify)))

    def test_removal_preserves_another_owners_hook(self):
        self.install()
        other = self.root / "foreign-hook"
        self.write(other, "other plugin")
        self.mdcmd.unlink()
        self.mdcmd.symlink_to(other)
        self.run_script(2)
        self.assertEqual(self.mdcmd.resolve(), other)
        self.assertEqual(other.read_text(), "other plugin")

    def test_missing_backup_stops_removal(self):
        self.install()
        self.backup(self.mdcmd).unlink()
        self.run_script(2, success=False)
        self.assertTrue(self.plugin.exists())
        self.assertTrue(self.cli.is_symlink())
        self.assertTrue(self.mdcmd.is_symlink())

    def test_shell_syntax(self):
        for script in self.scripts:
            result = subprocess.run(["bash", "-n"], input=script, text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stderr)
        for script in list((self.plugin / "event").iterdir()) + [self.plugin / f"{PLUGIN}.mdcmd"]:
            result = subprocess.run(["bash", "-n", str(script)], text=True, capture_output=True)
            self.assertEqual(result.returncode, 0, result.stderr)

    def test_only_plus_translation_caches_are_invalidated(self):
        language=self.root/'usr/local/emhttp/languages/de_DE'
        self.write(language/'paritychecktuningplus.dot','stale cache')
        self.write(language/'another-plugin.dot','other cache')
        self.install()
        self.assertFalse((language/'paritychecktuningplus.dot').exists())
        self.assertEqual((language/'another-plugin.dot').read_text(),'other cache')


if __name__ == "__main__":
    unittest.main(verbosity=2)
