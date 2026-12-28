"""Transfer authenticated, encrypted DUSK snapshots via operator-configured rclone remotes."""
import argparse
import hashlib
import hmac
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile


def require(condition, reason):
    if not condition:
        raise ValueError(reason)


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


class Remote:
    """Each remote is an explicitly selected name and prefix, never a URL from a request."""

    def __init__(self, vault, remote, archive):
        require(re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_-]*:[A-Za-z0-9_/-]+', remote), 'invalid remote')
        require(re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}', archive), 'invalid archive ID')
        self.root = Path(vault).resolve(strict=True)
        require(os.name == 'nt' or self.root.stat().st_mode & 0o077 == 0, 'private directory required')
        self.prefix = remote.rstrip('/') + '/' + archive
        self.archive = archive
        self.catalog = self.root / (archive + '.json')
        self.package = self.root / (archive + '.zip')
        key = self.root / 'auth.key'
        require(not key.is_symlink() and key.stat().st_size == 32, 'missing local vault key')
        self.key = key.read_bytes()

    def metadata(self, path):
        require(not path.is_symlink() and path.stat().st_size <= 65536, 'invalid catalog size')
        raw = path.read_bytes()
        value = json.loads(raw)
        body, sep, tag = raw.rpartition(b',"mac":')
        expected = hmac.new(self.key, body + b'}', 'sha256').hexdigest()
        require(sep and tag == b'"' + expected.encode() + b'"}' and
                hmac.compare_digest(expected, value['mac']), 'invalid catalog authentication')
        require(value['id'] == self.archive and value['format'] == 1 and value['encrypted'] is True,
                'only authenticated encrypted archives are accepted')
        return value

    def copy(self, source, destination, upload=False):
        args = ['rclone', 'copyto', '--retries', '3', '--low-level-retries', '3']
        if upload:
            args.append('--immutable')
        subprocess.run(args + [str(source), str(destination)], check=True)

    def push(self):
        meta = self.metadata(self.catalog)
        require(not self.package.is_symlink() and digest(self.package) == meta['sha256'], 'local digest mismatch')
        self.copy(self.package, self.prefix + '.zip', True)
        self.copy(self.catalog, self.prefix + '.json', True)
        self.verify()

    def download(self, folder):
        meta_path, package = folder / 'metadata', folder / 'payload'
        self.copy(self.prefix + '.json', meta_path)
        meta = self.metadata(meta_path)
        require(meta['size'] < shutil.disk_usage(folder).free, 'insufficient space')
        subprocess.run(['rclone', 'copyto', '--max-transfer', str(meta['size'] + 1),
                        self.prefix + '.zip', str(package)], check=True)
        require(package.stat().st_size == meta['size'] and digest(package) == meta['sha256'], 'remote digest mismatch')
        return meta_path, package

    def verify(self):
        with tempfile.TemporaryDirectory(dir=self.root) as temp:
            self.download(Path(temp))

    def fetch(self):
        require(not self.package.exists() and not self.catalog.exists(), 'refusing local overwrite')
        with tempfile.TemporaryDirectory(dir=self.root) as temp:
            catalog, package = self.download(Path(temp))
            os.link(package, self.package)
            try:
                os.link(catalog, self.catalog)
            except Exception:
                self.package.unlink()
                raise

    def delete(self):
        self.verify()
        for suffix in ['.zip', '.json']:
            subprocess.run(['rclone', 'deletefile', self.prefix + suffix], check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['push', 'fetch', 'verify', 'delete'])
    parser.add_argument('vault', type=Path)
    parser.add_argument('remote', help='configured-name:bucket/path')
    parser.add_argument('archive')
    parser.add_argument('--confirm')
    args = parser.parse_args()
    if args.action == 'delete' and args.confirm != args.archive:
        parser.error('Repeat the archive ID with --confirm to remove the remote copy')
    remote = Remote(args.vault, args.remote, args.archive)
    getattr(remote, args.action)()
    print(args.action, args.archive, 'complete')
