"""DUSK Doctor 1.0.0 offline recovery. See RECOVERY.md. GPL-2.0-or-later."""
import argparse
import fcntl
import hashlib
import itertools
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import tempfile

ROOT = set(("index.php license.txt readme.html wp-activate.php wp-blog-header.php "
            "wp-comments-post.php wp-config-sample.php wp-cron.php wp-links-opml.php "
            "wp-load.php wp-login.php wp-mail.php wp-settings.php wp-signup.php "
            "wp-trackback.php xmlrpc.php").split())


def require(test, code):
    if not test:
        raise SystemExit("DUSK_DOCTOR_" + code)


def regular(path):
    info = path.lstat()
    require(stat.S_ISREG(info.st_mode) and info.st_nlink == 1, "UNSAFE_FILE")
    return info


def digest(path):
    regular(path)
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def inventory(root):
    require(stat.S_ISDIR(root.lstat().st_mode), "UNSAFE_DIRECTORY")
    result = {}
    for entry in root.iterdir():
        if entry.is_dir():
            for key, value in inventory(entry).items():
                result[entry.name + "/" + key] = value
        else:
            result[entry.name] = digest(entry)
    return result


def core(source, target):
    require(source.resolve(strict=True) == source and source.is_dir(), "CORE_PATH")
    require(not source.is_relative_to(target) and not target.is_relative_to(source), "OVERLAP")
    target.mkdir()
    for folder in ("wp-admin", "wp-includes"):
        before = inventory(source / folder)
        require(before, "EMPTY")
        shutil.copytree(source / folder, target / folder, symlinks=True)
        require(inventory(target / folder) == before, "COPY")
    for name in sorted(ROOT):
        path = source / name
        original = digest(path)
        shutil.copyfile(path, target / name)
        require(original == digest(target / name), "COPY")
    require((target / "wp-includes/version.php").is_file(), "VERSION")


def equivalent(source, other):
    """Allow MySQL 8 SHOW CREATE to restate a column charset implicit in COLLATE."""
    with source.open("rb") as original:
        other.seek(0)
        ddl = False
        for a, b in itertools.zip_longest(original, other):
            if a is None or b is None:
                return False
            if a.startswith(b"CREATE TABLE "):
                ddl = True
            if a.startswith(b") ENGINE="):
                ddl = False
            if a == b:
                continue
            if not ddl or not re.match(rb"^  .[a-zA-Z0-9_]+. (?:var)?(?:char|(?:tiny|long|medium)?text)", a):
                return False
            match = re.match(rb"^(  [^ ]+ [a-z]+(?:\([0-9]+\))?) COLLATE (utf8mb4|utf8mb3)_", a)
            if not match or b != match[1] + b" CHARACTER SET " + match[2] + a[len(match[1]):]:
                return False
        return True


def run():
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("operation", choices=["capture", "verify", "restore"])
    cli.add_argument("--private", type=Path, required=True)
    cli.add_argument("--core", type=Path)
    cli.add_argument("--database")
    cli.add_argument("--sha256")
    cli.add_argument("--confirm")
    args = cli.parse_args()
    os.umask(0o077)
    vault = args.private
    require(vault.resolve(strict=True) == vault and vault.is_dir()
            and vault.stat().st_uid == os.geteuid()
            and not vault.stat().st_mode & 0o077, "PRIVATE")
    lock = os.open(vault, os.O_DIRECTORY | os.O_NOFOLLOW)
    fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    snap = vault / "snapshot"
    db = args.database
    config = vault / "client.cnf"
    if args.operation != "verify":
        info = regular(config)
        require(info.st_uid == os.geteuid() and not info.st_mode & 0o077, "CONFIG")
        require(db and re.fullmatch("[a-z][a-z0-9_]{0,47}", db)
                and db not in {"mysql", "performance_schema", "information_schema", "sys"}, "NAME")
    settings = "--defaults-file=" + str(config)
    client = ["mysql", settings, "--batch", "--skip-column-names", "--binary-mode", "--local-infile=0"]

    def sql(statement, schema=True):
        return subprocess.check_output(client + ([db] if schema else []) + ["-e", statement],
                                       stderr=subprocess.DEVNULL, timeout=120).strip()

    def dump(stream):
        cmd = ["mysqldump", settings, "--single-transaction", "--skip-lock-tables",
               "--skip-add-locks", "--skip-comments", "--skip-dump-date", "--hex-blob",
               "--no-tablespaces", "--order-by-primary", "--skip-add-drop-table",
               "--skip-triggers", "--default-character-set=utf8mb4"]
        if b"MariaDB" not in subprocess.check_output(["mysqldump", "--version"]):
            cmd.extend(["--set-gtid-purged=OFF", "--column-statistics=0"])
        subprocess.run(cmd + [db], stdout=stream, stderr=subprocess.DEVNULL, check=True, timeout=1800)
        require(stream.tell() > 0, "EXPORT")

    def schema():
        return sql("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,CHARACTER_SET_NAME,COLLATION_NAME "
                   "FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
                   "ORDER BY BINARY TABLE_NAME,ORDINAL_POSITION").decode("utf-8")

    if args.operation == "capture":
        require(args.core and not vault.is_relative_to(args.core.resolve())
                and not args.core.resolve().is_relative_to(vault), "SOURCE")
        require(not snap.exists() and not snap.is_symlink(), "EXISTS")
        tables = sql("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")
        require(b"options" in tables and b"dusk_doctor" in tables and b"users" in tables, "SITE")
        require(not sql("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() "
                        "AND (TABLE_TYPE <> 'BASE TABLE' OR ENGINE <> 'InnoDB') LIMIT 1"), "ENGINE")
        for table, field in (("TRIGGERS", "TRIGGER"), ("ROUTINES", "ROUTINE"), ("EVENTS", "EVENT")):
            require(not sql(f"SELECT 1 FROM information_schema.{table} WHERE {field}_SCHEMA=DATABASE() LIMIT 1"),
                    "UNSUPPORTED")
        with tempfile.TemporaryDirectory(dir=vault) as temp:
            staging = Path(temp)
            core(args.core, staging / "core")
            with (staging / "site.sql").open("xb") as file:
                dump(file)
            (staging / "manifest.json").write_text(json.dumps(
                {"source": db, "columns": schema(), "files": inventory(staging)}, sort_keys=True), encoding="utf-8")
            staging.rename(snap)
        print(digest(snap / "manifest.json"))
        return

    manifest = snap / "manifest.json"
    require(stat.S_ISDIR(snap.lstat().st_mode) and args.sha256 == digest(manifest), "DIGEST")
    expected = json.loads(manifest.read_text(encoding="utf-8"))
    actual = inventory(snap)
    del actual["manifest.json"]
    require(expected["files"] == actual, "INTEGRITY")
    if args.operation == "restore":
        require(args.confirm == db and db != expected["source"], "TARGET")
        target = vault / ("recovered-" + db)
        target.mkdir()
        core(snap / "core", target / "site")
        require(inventory(target / "site") == inventory(snap / "core"), "CORE")
        # No IF NOT EXISTS. Even an empty existing schema must never receive writes.
        sql(f"CREATE DATABASE `{db}` CHARACTER SET utf8mb4", False)
        with (snap / "site.sql").open("rb") as stream:
            subprocess.run(client + [db], stdin=stream, stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL, check=True, timeout=1800)
        with tempfile.NamedTemporaryFile(dir=target) as check:
            dump(check)
            check.flush()
            require(schema() == expected["columns"] and equivalent(snap / "site.sql", check), "ROUNDTRIP")
        (target / "VERIFIED").write_text(args.sha256 + "\n", encoding="ascii")
    print("DUSK_DOCTOR_OK")


if __name__ == "__main__":
    try:
        run()
    except (OSError, subprocess.SubprocessError, ValueError, RecursionError):
        raise SystemExit("DUSK_DOCTOR_STOP") from None
