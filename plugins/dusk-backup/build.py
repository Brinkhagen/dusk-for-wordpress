"""Build the installable tree from an explicit list, with fixed ZIP metadata."""
from pathlib import Path
from zipfile import ZipFile, ZipInfo
import hashlib
import re
import sys

root = Path(__file__).resolve().parent
out = Path(sys.argv[1] if len(sys.argv) > 1 else root / 'dist')
out.mkdir(exist_ok=True, parents=True)
version = re.search(r'Version: ([0-9.]+(?:-dev)?)', (root/'dusk-backup.php').read_text())[1]
assert f'Stable tag: {version}' in (root/'readme.txt').read_text()
archive = out / f'dusk-backup-{version}.zip'
files = ['LICENSE','NOTICE.txt','readme.txt','dusk-backup.php','uninstall.php','assets/logo.svg',
         'assets/admin.js','assets/admin.css','src/class-plugin.php','src/class-schema.php','src/class-vault.php','src/class-database.php','src/class-migration.php','src/class-changes.php','src/class-schedules.php']
with ZipFile(archive, 'w') as package:
    for name in sorted(files):
        path = root / name
        assert path.resolve().is_relative_to(root) and not path.is_symlink()
        info = ZipInfo('dusk-backup/' + name)
        info.create_system = 3
        info.external_attr = 0o100644 << 16
        package.writestr(info, path.read_bytes().replace(b'\r\n', b'\n'))
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
archive.with_suffix('.zip.sha256').write_bytes(f'{digest}  {archive.name}\n'.encode())
print(digest)
kit = out / 'recovery'
kit.mkdir(exist_ok=True)
package_path = kit / f'dusk-recovery-{version}.zip'
with ZipFile(package_path, 'w') as package:
    for name in ['LICENSE','NOTICE.txt', 'install.py', 'database.py', 'import.php', 'storage.py', 'worker.py', 'configure.py', 'accounts.py', 'cloud.py', 'objectstore.py', 'offline-files.php', 'offline-database.php', 'recovery.php', 'rotate.php', 'sites.php', 'stage.py', 'src/class-schema.php','src/class-vault.php']:
        info = ZipInfo('dusk-recovery/' + name)
        info.create_system = 3
        info.external_attr = 0o100644 << 16
        package.writestr(info, (root / name).read_bytes().replace(b'\r\n', b'\n'))
    info = ZipInfo('dusk-recovery/dusk-backup.zip')
    info.create_system = 3
    info.external_attr = 0o100644 << 16
    package.writestr(info, archive.read_bytes())
kit_hash = hashlib.sha256(package_path.read_bytes()).hexdigest()
package_path.with_suffix('.zip.sha256').write_bytes(f'{kit_hash}  {package_path.name}\n'.encode())
