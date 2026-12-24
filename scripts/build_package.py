#!/usr/bin/env python3
"""Build the Plus package reproducibly and refresh local manifest checksums."""
from pathlib import Path
from contextlib import contextmanager
import argparse
import hashlib
import io
import json
import os
import re
import shutil
import tarfile
import tempfile
import xml.etree.ElementTree as ET
from validate_package import VERSION_PATTERN, validate_members

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = "parity.check.tuning.plus"
REPOSITORY = 'alexphillips-dev/Parity-Check-Tuning-Plus'
CHANNELS = ('dev', 'main')
PLUGIN_PATH = f'usr/local/emhttp/plugins/{PLUGIN}'
RUNTIME_FILES = {
    'Legacy.php', 'Parity.check.tuning.plus.page', 'Parity.check.tuning.plus.problems.page',
    'ParityCheckTuningPlusUtilities.page', 'README.md', 'default.cfg',
    *(f'event/{event}' for event in ('array_started', 'started', 'starting', 'stopped', 'stopping', 'stopping_array')),
    *(f'{PLUGIN}.{suffix}' for suffix in (
        'assistant.php', 'assistant.export.php', 'assistant.history.php', 'assistant.history.view.php',
        'assistant.report.php', 'assistant.syslog.php', 'assistant.log.php', 'assistant.map.php', 'assistant.status.php', 'assistant.view.php', 'range.php', 'background.php', 'completion.php', 'entries.php', 'helpers.php', 'history.php',
        'history.store.php', 'history.view.php', 'i18n.php', 'mdcmd', 'notify.php', 'php', 'preview.php', 'schedule.php',
        'insights.php', 'report.history.php', 'trace.php', 'pdf.php', 'mail.php', 'mail.view.php', 'report.php', 'smtp.php',
        'status.php', 'svg', 'temperature.php', 'wait.php',
    )),
}


def checked_package_input(root, relative):
    path = root / relative
    for part in (path, *path.parents):
        if part == root:
            break
        if part.is_symlink() or part.resolve() != part:
            raise ValueError(f'Package input is a link: {relative}')
    if not path.is_file():
        raise ValueError(f'Missing regular package input: {relative}')
    return path


def package_files(root=None):
    root = Path(ROOT if root is None else root).resolve()
    registry = f'{PLUGIN_PATH}/locales/locales.json'
    metadata = json.loads(checked_package_input(root, f'source/{registry}').read_text(encoding='utf-8'))
    catalogs, aliases = metadata['locales'], metadata['aliases']
    if ('en_US' not in catalogs or set(aliases) & catalogs.keys()
            or any(not re.fullmatch(r'[a-z]{2}_[A-Z]{2}', code) for code in (*catalogs, *aliases))
            or any(code not in catalogs for code in aliases.values())):
        raise ValueError('Invalid package locale inventory')
    source_names = {f'{PLUGIN_PATH}/{name}' for name in RUNTIME_FILES} | {registry}
    source_names.update(f'{PLUGIN_PATH}/locales/{code}.json' for code in catalogs)
    source_names.update(f'usr/local/emhttp/languages/{code}/paritychecktuningplus.txt' for code in (*catalogs, *aliases))
    files = {name: checked_package_input(root, f'source/{name}') for name in sorted(source_names)}
    present = {p.relative_to(root / 'source').as_posix() for p in (root / 'source').rglob('*')
               if p.is_file() or p.is_symlink() or p.resolve() != p}
    if present != source_names:
        raise ValueError('Installed source contains paths outside the package inventory')
    english = 'usr/local/emhttp/languages/en_US/paritychecktuningplus.txt'
    root_catalog = checked_package_input(root, 'paritychecktuningplus.txt')
    if root_catalog.read_bytes() != files[english].read_bytes():
        raise ValueError('Root and installed English catalogs differ')
    files[english] = root_catalog
    for installed, source in (("COPYING", "LICENSE"), ("NOTICE", "NOTICE")):
        files[f'{PLUGIN_PATH}/{installed}'] = checked_package_input(root, source)
    return files


def manifest_channel(text, expected=None):
    """Reject unknown/mixed channels before any package files are written."""
    xml = ET.fromstring(text)
    declared = re.findall(r'<!ENTITY branch "([^"]+)">', text)
    if len(declared) != 1 or declared[0] not in CHANNELS:
        raise ValueError('Manifest must declare exactly one dev or main branch entity')
    channel = declared[0]
    if expected is not None and channel != expected:
        raise ValueError(f'Manifest channel mismatch: expected {expected}, found {channel}')
    version = xml.attrib.get('version', '')
    if not re.fullmatch(VERSION_PATTERN, version):
        raise ValueError('Invalid plugin version')
    base = f'https://raw.githubusercontent.com/{REPOSITORY}/{channel}/'
    if xml.attrib.get('name') != PLUGIN or xml.attrib.get('pluginURL') != base+f'{PLUGIN}.plg':
        raise ValueError('Incorrect plugin identity or self-update channel URL')
    downloads = xml.findall('FILE/URL')
    package = xml.findall('FILE[@Name]')
    if (len(downloads) != 1 or len(package) != 1
            or package[0].get('Run') != 'upgradepkg --install-new'
            or package[0].find('URL') is not downloads[0]
            or downloads[0].text != base+f'archives/{PLUGIN}-{version}.txz'
            or package[0].attrib['Name'] != f'/boot/config/plugins/{PLUGIN}/{PLUGIN}-{version}.txz'):
        raise ValueError('Incorrect archive identity or download channel URL')
    return channel


def channel_manifest(text, channel):
    if channel not in CHANNELS:
        raise ValueError('Build channel must be dev or main')
    manifest_channel(text)
    text = re.sub(r'<!ENTITY branch "[^"]+">', f'<!ENTITY branch "{channel}">', text, count=1)
    text = re.sub(r'<!ENTITY pluginURL "[^"]+">',
                  '<!ENTITY pluginURL "https://raw.githubusercontent.com/&github;/&branch;/&plugin;.plg">', text, count=1)
    text = re.sub(r'<URL>[^<]+</URL>',
                  '<URL>https://raw.githubusercontent.com/&github;/&branch;/archives/&plugin;-&version;.txz</URL>', text, count=1)
    manifest_channel(text, channel)
    return text


@contextmanager
def package_build_lock(root):
    directory = root / 'build'
    directory.mkdir(exist_ok=True)
    with (directory / 'package.lock').open('a+b') as lock:
        if os.name == 'nt':
            import msvcrt
            lock.seek(0)
            msvcrt.locking(lock.fileno(), msvcrt.LK_LOCK, 1)
        else:
            import fcntl
            fcntl.flock(lock, fcntl.LOCK_EX)
        yield


def build(branch=None, dry_run=False, root=None):
    root = Path(ROOT if root is None else root)
    if dry_run:
        return build_candidate(root, branch, True)
    if branch is not None and branch not in CHANNELS:
        raise ValueError('Build channel must be dev or main')
    manifest_channel((root / f'{PLUGIN}.plg').read_text(encoding='utf-8'))
    with package_build_lock(root):
        return build_candidate(root, branch, False)


def build_candidate(root, branch, dry_run):
    manifest = root / f"{PLUGIN}.plg"
    text = manifest.read_text(encoding="utf-8")
    current = manifest_channel(text)
    branch = current if branch is None else branch
    text = channel_manifest(text, branch)
    version = ET.fromstring(text).attrib['version']
    output = root / "archives" / f"{PLUGIN}-{version}.txz"
    files = package_files(root)
    directories = {parent.as_posix() for name in files
                   for parent in Path(name).parents if parent.as_posix() != "."}
    if dry_run:
        print(f'Would build {output.name}: channel {branch}; {len(files)} files; no files changed')
        return
    output.parent.mkdir(exist_ok=True)
    destinations = [output, output.with_suffix('.md5'), output.with_suffix('.sha256'),
                    output.with_suffix('.plg'), manifest]
    for path in destinations:
        if path.is_symlink() or (path.exists() and not path.is_file()):
            raise ValueError(f'Invalid package output path: {path}')
    with tempfile.TemporaryDirectory(prefix='.'+PLUGIN+'-', dir=output.parent) as temporary:
        staged = [Path(temporary)/f'next-{index}' for index in range(len(destinations))]
        write_archive(staged[0], files, directories)
        with tarfile.open(staged[0]) as archive:
            validate_members(archive.getmembers())
        data = staged[0].read_bytes()
        if output.exists() and output.read_bytes() != data:
            raise ValueError('This version already has different archive bytes. Select a new version.')
        for algorithm, path in zip(('md5', 'sha256'), staged[1:3]):
            digest = hashlib.new(algorithm, data).hexdigest()
            text = re.sub(rf'<!ENTITY {algorithm} "[^"]*">', f'<!ENTITY {algorithm} "{digest}">', text)
            path.write_text(f"{digest}  {output.name}\n", encoding='utf-8', newline='\n')
        ET.fromstring(text)
        for path in staged[3:]:
            path.write_text(text, encoding='utf-8', newline='\n')

        # Stage metadata and recovery copies before replacing any destinations.
        backups = {}
        for index, path in enumerate(destinations):
            if path.exists():
                backup = Path(temporary)/f'previous-{index}'
                shutil.copy2(path, backup)
                backups[path] = backup
        replaced = []
        try:
            for source, destination in zip(staged, destinations):
                if destination in backups and source.read_bytes() == backups[destination].read_bytes():
                    continue
                source.replace(destination)
                replaced.append(destination)
        except OSError:
            for destination in reversed(replaced):
                if destination in backups:
                    backups[destination].replace(destination)
                else:
                    destination.unlink()
            raise
    print(f"Built {output.name}: channel {branch}; {len(files)} files; SHA256 {hashlib.sha256(data).hexdigest()}")


def write_archive(path, files, directories):
    with tarfile.open(path, "w:xz", format=tarfile.USTAR_FORMAT) as archive:
        for name in sorted(directories):
            info = tarfile.TarInfo(name + "/")
            info.type, info.mode = tarfile.DIRTYPE, 0o755
            info.uid = info.gid = info.mtime = 0
            info.uname = info.gname = "root"
            archive.addfile(info)
        for name, path in sorted(files.items()):
            data = path.read_bytes()
            info = tarfile.TarInfo(name)
            executable = "/event/" in name or name.endswith((f"/{PLUGIN}.php", f"/{PLUGIN}.history.php", f"/{PLUGIN}.notify.php", ".mdcmd"))
            info.mode, info.size = (0o755 if executable else 0o644), len(data)
            info.uid = info.gid = info.mtime = 0
            info.uname = info.gname = "root"
            archive.addfile(info, io.BytesIO(data))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--branch', choices=CHANNELS, help='Set both update/download URLs to this channel; default preserves declared channel')
    parser.add_argument('--dry-run', action='store_true', help='Validate and preview without changing any files')
    parser.add_argument('--root', type=Path, default=ROOT, help='Build an isolated candidate checkout instead of this checkout')
    args = parser.parse_args()
    build(args.branch, args.dry_run, args.root)
