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


def valid_remote(remote):
    # Only the bucket may contain dots. Preserve existing operator paths.
    return re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9_-]*:(?:[A-Za-z0-9_/-]+|[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)+/[A-Za-z0-9_/-]+)',remote)


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


class Remote:
    """Each remote is an explicitly selected name and prefix, never a URL from a request."""

    def __init__(self, vault, remote, archive, backend=None):
        self.backend=backend
        require(valid_remote(remote), 'invalid remote')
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

    def metadata(self, path, *, inventory=False):
        require(not path.is_symlink() and path.stat().st_size <= 65536, 'invalid catalog size')
        raw = path.read_bytes()
        value = json.loads(raw)
        body, sep, tag = raw.rpartition(b',"mac":')
        expected = hmac.new(self.key, body + b'}', 'sha256').hexdigest()
        require(sep and tag == b'"' + expected.encode() + b'"}' and
                hmac.compare_digest(expected, value['mac']), 'invalid catalog authentication')
        require(value['id'] == self.archive and value['format'] == 1 and (inventory or value['encrypted'] is True),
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
        for path in (self.package,self.catalog):
            if self.backend:
                self.backend.put(path.name,path)
            else:
                self.copy(path,self.prefix+path.suffix,True)
        self.verify()

    def read_catalog(self, meta_path):
        if self.backend:
            self.backend.get(self.catalog.name,meta_path,65536)
        else:
            subprocess.run(['rclone', 'copyto', '--max-transfer', '65537', self.prefix + '.json',
                            str(meta_path)], check=True)
        return self.metadata(meta_path)

    def download(self, folder):
        meta_path, package = folder / 'metadata', folder / 'payload'
        meta = self.read_catalog(meta_path)
        require(meta['size'] < shutil.disk_usage(folder).free, 'insufficient space')
        if self.backend:
            self.backend.get(self.package.name,package,meta['size'])
        else:
            subprocess.run(['rclone', 'copyto', '--max-transfer', str(meta['size'] + 1),
                            self.prefix + '.zip', str(package)], check=True)
        require(package.stat().st_size == meta['size'] and digest(package) == meta['sha256'], 'remote digest mismatch')
        return meta_path, package

    def verify(self):
        with tempfile.TemporaryDirectory(dir=self.root) as temp:
            self.download(Path(temp))

    def fetch(self):
        require(not self.catalog.exists() and not self.catalog.is_symlink() and not self.package.is_symlink(),
                'refusing local overwrite')
        if self.package.exists():
            # A previous process may have died between the two exclusive hard links.
            with tempfile.TemporaryDirectory(dir=self.root) as temp:
                catalog=Path(temp)/'metadata'
                meta=self.read_catalog(catalog)
                require(self.package.is_file() and self.package.stat().st_size==meta['size']
                        and digest(self.package)==meta['sha256'], 'refusing local overwrite')
                os.link(catalog,self.catalog)
            return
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
            if self.backend:
                self.backend.remove(self.archive+suffix)
            else:
                subprocess.run(['rclone', 'deletefile', self.prefix + suffix], check=True)


def replicate(vault, remote, keep=0, confirm=None, profile='', backend=None):
    # Only signed, encrypted scheduled points from this vault participate in rotation.
    require(keep >= 0 and (keep == 0 or confirm == remote), 'confirm remote before rotation')
    def point(ident):
        return Remote(vault,remote,ident,backend)
    candidates = []
    for path in vault.glob('*.json'):
        item = point(path.stem)
        meta = item.metadata(path,inventory=True)
        if meta['encrypted'] is True and meta['kind'] == 'scheduled' and meta.get('profile','') == profile:
            candidates.append((meta['time'], path.stem))
    require(candidates, 'no encrypted scheduled points')
    latest = point(max(candidates)[1])
    latest.push()
    if not keep:
        return
    listing = backend.objects() if backend else subprocess.check_output(['rclone', 'lsf', '--files-only', '--max-depth', '1',
                                       remote], text=True).splitlines()
    points = []
    for name in listing:
        if not re.fullmatch(r'[0-9]{14}-[a-f0-9]{12}\.json',name):
            continue
        item = point(name[:-5])
        with tempfile.TemporaryDirectory(dir=vault) as temp:
            meta = item.read_catalog(Path(temp)/'metadata')
        if meta['kind']=='scheduled' and meta.get('profile','') == profile:
            points.append((meta['time'],item.archive))
    require(len(set(points))==len(points) and points and max(points)[1]==latest.archive,
            'remote listing inconsistent or ahead of local snapshot')
    # Revalidate every retained pair before removing even one older pair.
    ordered = sorted(points,reverse=True)
    for _,ident in ordered[:keep]:
        point(ident).verify()
    for _,ident in ordered[keep:]:
        point(ident).delete()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['push', 'fetch', 'verify', 'delete', 'replicate', 'dispatch'])
    parser.add_argument('vault', type=Path)
    parser.add_argument('remote', help='configured-name:bucket/path')
    parser.add_argument('archive', nargs='?')
    parser.add_argument('--worker',metavar='ALIAS')
    parser.add_argument('--profile',default='')
    parser.add_argument('--keep',type=int,default=0)
    parser.add_argument('--confirm')
    args = parser.parse_args()
    if args.worker:
        require(args.action=='dispatch' and not args.archive,'use dispatch with --worker')
        from worker import run
        run(args.vault,args.worker,args.remote)
        raise SystemExit(0)
    if args.action == 'replicate':
        if args.archive:
            parser.error('replicate selects the latest scheduled archive automatically')
        replicate(args.vault,args.remote,args.keep,args.confirm,args.profile)
        print('Scheduled archive verified on remote.')
        raise SystemExit(0)
    if args.action=='dispatch' or not args.archive or args.keep:
        parser.error('Supply the archive ID. Only replicate accepts --keep.')
    if args.action == 'delete' and args.confirm != args.archive:
        parser.error('Repeat the archive ID with --confirm to remove the remote copy')
    remote = Remote(args.vault, args.remote, args.archive)
    getattr(remote, args.action)()
    print(args.action, args.archive, 'complete')
