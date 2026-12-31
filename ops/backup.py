"""Versioned, encrypted recovery copies of the application public schema.

The standby worker and the web process never need the recovery key.
"""
import argparse
import hashlib
import json
import os
import shutil
import subprocess
import sys
import tempfile
import uuid
from datetime import datetime, timezone
from pathlib import Path

import psycopg
from psycopg.conninfo import conninfo_to_dict, make_conninfo

from pg_support import BackupError, PROJECT, begin_source, deployment, fingerprint, normalize, required


def outside(path):
    path = path.expanduser().resolve()
    if path.is_relative_to(PROJECT):
        raise BackupError("Keep keys, temporary data and recovery copies outside the application tree")
    return path


def run(args, **options):
    # Do not leak database errors, dump contents or connection strings to cron.
    result = subprocess.run(args, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                            timeout=1800, **options)
    if result.returncode:
        raise BackupError(f"{Path(args[0]).name} failed (exit {result.returncode})")


def crypt(source, target, *, decrypt=False):
    key = outside(Path(required("BACKUP_KEY_FILE")))
    if not key.is_file() or key.stat().st_mode & 0o077:
        raise BackupError("BACKUP_KEY_FILE must be a private file (mode 0600 or 0400)")
    secret = key.read_bytes().rstrip(b"\r\n")
    if len(secret) < 32 or b"\n" in secret or b"\r" in secret:
        raise BackupError("Use a single random key line of at least 32 characters")
    action = ["--decrypt"] if decrypt else ["--cipher-algo", "AES256", "--compress-algo", "none", "--symmetric"]
    run(["gpg", "--no-options", "--batch", "--no-tty", "--no-symkey-cache",
         "--pinentry-mode", "loopback", "--passphrase-fd", "0", "--output", target,
         *action, source], input=secret + b"\n")


def checksum(path):
    h = hashlib.sha256()
    with path.open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            h.update(block)
    return h.hexdigest()


def inventory(cur):
    # Root tables cover their partitions. Ignore tables owned by extensions.
    tables = cur.execute("""
        SELECT c.relname FROM pg_class c
        WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r','p')
          AND NOT c.relispartition AND NOT EXISTS (
              SELECT 1 FROM pg_depend d WHERE d.classid = 'pg_class'::regclass
              AND d.objid = c.oid AND d.deptype = 'e'
          ) ORDER BY c.relname
    """).fetchall()
    if ("users",) not in tables or ("activite",) not in tables:
        raise BackupError("Missing application tables in public")
    return {name: fingerprint(cur, "public", name) for name, in tables}


def dump(source, path):
    # libpq uses the same connection settings as psycopg. Keep passwords off argv.
    params = conninfo_to_dict(source)
    env = os.environ.copy()
    if "sslpassword" in params:
        raise BackupError("Use a protected libpq service definition for client key passwords")
    if "password" in params:
        env["PGPASSWORD"] = params.pop("password")
    with psycopg.connect(source, connect_timeout=10) as db:
        cur = db.cursor()
        captured = begin_source(cur)
        snapshot = cur.execute("SELECT pg_export_snapshot()").fetchone()[0]
        run(["pg_dump", "--no-password", "--format=custom", "--schema=public",
             "--strict-names", "--lock-wait-timeout=10s", "--snapshot", snapshot,
             "--file", path, "--dbname", make_conninfo(**params)], env=env)
        data = inventory(cur)
    return {"version": 1, "deployment": deployment(), "captured_at": captured.isoformat(),
            "sha256": checksum(path), "tables": data}


def unpack(folder, work):
    manifest, archive = work / "manifest.json", work / "public.dump"
    crypt(folder / "manifest.json.gpg", manifest, decrypt=True)
    meta = json.loads(manifest.read_text())
    if meta["version"] != 1 or meta["deployment"] != deployment():
        raise BackupError("Archive version or deployment ID mismatch")
    crypt(folder / "public.dump.gpg", archive, decrypt=True)
    if checksum(archive) != meta["sha256"]:
        raise BackupError("Archive does not match its encrypted manifest")
    # A fresh database already contains public. Skip only CREATE SCHEMA public.
    toc = subprocess.check_output(["pg_restore", "--list", archive], stderr=subprocess.DEVNULL)
    entries = [line for line in toc.splitlines(keepends=True)
               if line.split()[3:6] != [b"SCHEMA", b"-", b"public"]]
    (work / "restore.list").write_bytes(b"".join(entries))
    return meta


def create(work):
    root = outside(Path(required("BACKUP_DIR")))
    key = outside(Path(required("BACKUP_KEY_FILE")))
    if key.is_relative_to(root):
        raise BackupError("Store the key outside BACKUP_DIR")
    root.mkdir(mode=0o700, parents=True, exist_ok=True)
    if root.stat().st_mode & 0o077:
        raise BackupError("Use a private BACKUP_DIR (mode 0700)")
    archive = work / "public.dump"
    meta = dump(required("SNAPSHOT_SOURCE_URL"), archive)
    manifest = work / "manifest.json"
    manifest.write_text(json.dumps(meta, sort_keys=True))
    stamp = datetime.fromisoformat(meta["captured_at"]).strftime("%Y%m%dT%H%M%SZ")
    final = root / f"{deployment()}-{stamp}-{uuid.uuid4().hex[:10]}"
    with tempfile.TemporaryDirectory(dir=root, prefix=".writing-") as stage:
        stage = Path(stage)
        for path in (archive, manifest):
            dest = stage / (path.name + ".gpg")
            crypt(path, dest)
            with dest.open("rb") as stream:
                os.fsync(stream.fileno())
            path.unlink()
        if unpack(stage, work) != meta:
            raise BackupError("Encrypted round trip failed")
        stage.rename(final)
    print(final)


def drill(work, meta):
    # This process never accepts a restore target URL or a database name.
    # The private disposable instance only listens on its own Unix socket.
    bindir = Path(subprocess.check_output(["pg_config", "--bindir"], text=True).strip())
    cluster = work / "postgres"
    env = {k: os.environ[k] for k in ("PATH", "HOME", "LANG", "TZ") if k in os.environ}
    env.update(PGHOST=str(work), PGPORT="5432", PGUSER="restore_test", PGDATABASE="postgres")
    if any(char in str(work) for char in (",", "\n", "\r")) or len(str(work).encode()) > 80:
        raise BackupError("Use a short, plain BACKUP_WORK_DIR path for the temporary Unix socket")
    run([bindir / "initdb", "--no-locale", "-E", "UTF8", "--no-sync", "-A", "trust",
         "-U", "restore_test", "-D", cluster], env=env)
    # Supply the socket via config, avoiding interpolation into pg_ctl shell options.
    with (cluster / "postgresql.conf").open("a") as conf:
        safe = str(work).replace("\\", "\\\\").replace("'", "''")
        conf.write(f"\nlisten_addresses = ''\nunix_socket_directories = '{safe}'\nport=5432\n")
    ctl = [bindir / "pg_ctl", "-D", cluster, "-w"]
    try:
        run([*ctl, "-l", work / "postgres.log", "start"], env=env)
        run(["pg_restore", "--no-password", "--no-owner", "--no-privileges", "--exit-on-error",
             "--single-transaction", "--use-list", work / "restore.list",
             "--dbname=postgres", work / "public.dump"], env=env)
        # Do not let inherited PGHOSTADDR or service settings redirect verification.
        for name in list(os.environ):
            if name.startswith("PG"):
                del os.environ[name]
        with psycopg.connect(host=str(work), port=5432, dbname="postgres", user="restore_test",
                             connect_timeout=5) as db:
            cur = db.cursor()
            normalize(cur)
            if inventory(cur) != meta["tables"]:
                raise BackupError("Restored table names, counts or contents differ from the source")
    finally:
        if (cluster / "postmaster.pid").exists():
            run([*ctl, "-m", "fast", "stop"], env=env)


def newest():
    root = outside(Path(required("BACKUP_DIR")))
    versions = [p for p in root.glob(deployment() + "-????????T??????Z-??????????")
                if p.is_dir() and not p.is_symlink()]
    if not versions:
        raise BackupError("No complete archive for this deployment")
    return max(versions, key=lambda p: p.name)


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    cmds = parser.add_subparsers(dest="action", required=True)
    cmds.add_parser("create", help="Publish an encrypted, timestamped recovery copy")
    for action in ("verify", "drill", "extract"):
        cmd = cmds.add_parser(action)
        cmd.add_argument("folder", type=Path, help="Archive directory or latest")
        if action == "verify":
            cmd.add_argument("--max-hours", type=int, help="Fail when the verified archive is too old")
        if action == "extract":
            cmd.add_argument("destination", type=Path, help="New private directory for the plaintext dump")
    args = parser.parse_args()
    scratch = outside(Path(os.getenv("BACKUP_WORK_DIR", tempfile.gettempdir())))
    if os.getenv("BACKUP_DIR") and scratch.is_relative_to(outside(Path(os.environ["BACKUP_DIR"]))):
        raise BackupError("Keep plaintext scratch files outside BACKUP_DIR")
    with tempfile.TemporaryDirectory(prefix="enset-", dir=scratch) as temp:
        work = Path(temp)
        if args.action == "create":
            create(work)
            return
        folder = newest() if str(args.folder) == "latest" else outside(args.folder)
        meta = unpack(folder, work)
        if args.action == "verify" and args.max_hours is not None:
            age = datetime.now(timezone.utc) - datetime.fromisoformat(meta["captured_at"])
            if not 0 <= age.total_seconds() <= args.max_hours * 3600:
                raise BackupError("Archive expired or database clocks disagree")
        if args.action == "drill":
            drill(work, meta)
        if args.action == "extract":
            dest = outside(args.destination)
            if os.getenv("BACKUP_DIR") and dest.is_relative_to(outside(Path(os.environ["BACKUP_DIR"]))):
                raise BackupError("Extract outside the encrypted archive store")
            dest.mkdir(mode=0o700, exist_ok=False)
            for name in ("public.dump", "manifest.json", "restore.list"):
                shutil.copyfile(work / name, dest / name)
        print(f"{args.action} OK | {meta['captured_at']} | {len(meta['tables'])} tables")


if __name__ == "__main__":
    try:
        main()
    except BackupError as error:
        sys.exit(str(error))
    except (psycopg.Error, OSError, ValueError, KeyError, subprocess.SubprocessError) as error:
        sys.exit(f"Recovery job failed ({type(error).__name__})")
