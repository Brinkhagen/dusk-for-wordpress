"""Build separate Doctor host and WordPress.org artwork archives from source."""
from hashlib import sha256
from pathlib import Path
from zipfile import ZipFile, ZipInfo

root = Path(__file__).resolve().parents[1]
art = root.parents[1] / "directory-assets/dusk-doctor"
assets = {name: art / name for name in (
    "banner-1544x500.png", "banner-772x250.png", "icon-128x128.png", "icon-256x256.png")}
for i, name in enumerate(("doc-en", "health-en", "recovery-en", "doc-mobile"), 1):
    assets[f"screenshot-{i}.png"] = root / "screenshots" / (name + ".png")
host = {name: root / name for name in ("RECOVERY.md", "LICENSE", "NOTICE")}
host["recover.py"] = root / "tools/recover.py"
for suffix, entries in (("assets", assets), ("host", host)):
    out = Path(f"dusk-doctor-1.0.0-{suffix}.zip")
    with ZipFile(out, "w") as archive:
        for name, path in sorted(entries.items()):
            data = path.read_bytes()
            if suffix == "host":
                data = data.replace(b"\r\n", b"\n")
            elif not data.startswith(b"\x89PNG\r\n\x1a\n"):
                raise ValueError(name)
            item = ZipInfo(f"{suffix}/{name}")
            item.create_system = 3
            item.external_attr = 0o100644 << 16
            archive.writestr(item, data)
    print(sha256(out.read_bytes()).hexdigest(), out)
