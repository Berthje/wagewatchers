#!/usr/bin/python3 -B
"""Local PostgreSQL physical recovery. Secrets only enter the isolated replay via stdin."""
import argparse
import contextlib
import datetime as dt
import fcntl
import gzip
import hashlib
import io
import json
import os
from pathlib import Path
import re
import secrets
import signal
import stat
import subprocess as sp
import sys
import tarfile
import tempfile
import time

SPOOL = Path("/var/lib/ww-recovery")
DATA = Path(os.environ["PGDATA"])
TMP = Path("/tmp")
BUNDLE = Path("/input/recovery.tar")
IDENTITY = TMP / "offline-key"
SEGMENT = re.compile(r"[0-9A-F]{24}")
WAL = re.compile(r"[0-9A-F]{24}(?:\.[0-9A-F]{8}\.backup|\.partial)?|[0-9A-F]{8}\.history")
LABEL = re.compile(r"[a-z0-9][a-z0-9_-]{0,62}")
POINT = re.compile(r"ww_[0-9]{14}_[0-9a-f]{12}")
LSN = re.compile(r"[0-9A-F]{1,8}/[0-9A-F]{1,8}")
HEX = re.compile(r"[0-9a-f]{64}")
MIB = 1024 * 1024
TIMEOUT = 1800
PSQL = ["psql", "-X", "-qAtw", "-v", "ON_ERROR_STOP=1",
        "-h", "/var/run/postgresql", "-U", "postgres", "-d", "postgres"]


class Problem(Exception):
    pass


def check(ok, reason):
    if not ok:
        raise Problem(reason)


def number(name, default, low, high):
    value = int(os.getenv(name, str(default)))
    check(low <= value <= high, "Recovery limit out of range")
    return value


def free_mib(directory):
    fs = os.statvfs(directory)
    return fs.f_bavail * fs.f_frsize // MIB


def reserve():
    return number("WW_RECOVERY_RESERVE_MIB", 2048, 64, 10485760)


def capacity(directory, extra=0):
    check(free_mib(directory) >= reserve() + extra, "Recovery disk reserve reached")


def query(sql):
    return sp.check_output(PSQL + ["-c", sql], stderr=sp.DEVNULL, text=True, timeout=10).strip()


def timestamp():
    return dt.datetime.now(dt.timezone.utc).strftime("%Y%m%d%H%M%S")


def valid_file(path):
    return not path.is_symlink() and path.is_file()


def valid_dir(path):
    info = path.lstat()
    check(stat.S_ISDIR(info.st_mode) and info.st_uid == os.getuid()
          and not info.st_mode & 0o077, "Unsafe recovery directory")
    return path


def recipient():
    key = os.environ["WW_AGE_RECIPIENT"]
    check(re.fullmatch(r"age1[a-z0-9]{50,4096}", key), "A public age recipient is required")
    return key


def cluster():
    output = sp.check_output(["pg_controldata", str(DATA)], env={**os.environ, "LC_ALL": "C"},
                             stderr=sp.DEVNULL, text=True, timeout=5)
    result = re.search(r"^Database system identifier:\s*([0-9]+)$", output, re.MULTILINE)
    check(result, "Missing database system identifier")
    return result[1]


def folder(root, name):
    path = root / name
    if not path.exists():
        path.mkdir(mode=0o700, exist_ok=True)
        fsync_dir(root)
    return valid_dir(path)


def fsync_dir(directory):
    fd = os.open(directory, os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def encoded(value):
    return json.dumps(value, separators=(",", ":"), sort_keys=True).encode("ascii")


def metadata(path):
    check(valid_file(path) and path.stat().st_size <= 8192, "Invalid archive metadata")
    return json.loads(path.read_bytes())


def publish_json(path, value):
    # A link fails atomically on any existing name, including a symlink.
    with tempfile.NamedTemporaryFile(dir=path.parent, prefix=".partial-") as work:
        work.write(encoded(value))
        work.flush()
        os.fsync(work.fileno())
        try:
            os.link(work.name, path)
        except FileExistsError:
            check(metadata(path) == value, "Archive name collision or different recipient")
        fsync_dir(path.parent)


def collection():
    name = os.environ["WW_RECOVERY_SET"]
    check(LABEL.fullmatch(name), "Invalid recovery set")
    root = folder(valid_dir(SPOOL), name)
    expected = {"cluster": cluster(), "recipient_sha256": hashlib.sha256(recipient().encode()).hexdigest()}
    marker = root / "collection.json"
    if not marker.exists():
        publish_json(marker, expected)
    check(metadata(marker) == expected, "Use a fresh set for a different cluster or recipient")
    for group in ("wal", "base", "points"):
        folder(root, group)
    return root


def archive_path(directory, name):
    path = directory / name
    valid_dir(path)
    check(valid_file(path / "payload.age"), "Missing encrypted object")
    return path


def verify_object(directory, name):
    path = archive_path(directory, name)
    meta = metadata(path / "meta.json")
    with (path / "payload.age").open("rb") as stream:
        check(stream.readline(32) == b"age-encryption.org/v1\n", "Unexpected ciphertext format")
        stream.seek(0)
        check(hashlib.file_digest(stream, "sha256").hexdigest() == meta["sha256"],
              "Encrypted object failed its integrity check")
        check(os.fstat(stream.fileno()).st_size == meta["bytes"], "Incomplete encrypted object")
    return meta


@contextlib.contextmanager
def process(args, **options):
    child = sp.Popen(args, stderr=sp.DEVNULL, **options)
    try:
        yield child
        check(child.wait(timeout=60) == 0, "A backup or encryption subprocess failed")
    finally:
        if child.poll() is None:
            child.kill()
            child.wait()


def encrypt(source, directory):
    # Compress before encryption. The clear input only passes through memory.
    digest = hashlib.sha256()
    size = 0
    prefix = b""
    with (directory / "payload.age").open("xb") as file:
        with process(["age", "-r", recipient()], stdin=sp.PIPE, stdout=file) as age:
            with age.stdin, gzip.GzipFile(fileobj=age.stdin, mode="wb", compresslevel=1, mtime=0) as zipped:
                while data := source.read(MIB):
                    if size == 0:
                        prefix = data[:16384]
                    if size % (16 * MIB) == 0:
                        capacity(directory, 32)
                    size += len(data)
                    digest.update(data)
                    zipped.write(data)
        file.flush()
        os.fsync(file.fileno())
    check(size > 0, "Empty input")
    with (directory / "payload.age").open("rb") as file:
        cipher_digest = hashlib.file_digest(file, "sha256").hexdigest()
    return {"bytes": (directory / "payload.age").stat().st_size,
            "clear_bytes": size, "clear_sha256": digest.hexdigest(), "sha256": cipher_digest}, prefix


def commit(work, path, details):
    details["created"] = int(time.time())
    publish_json(work / "meta.json", details)
    fsync_dir(work)
    # Completed directories are non-empty. A concurrent rename cannot replace them.
    check(not os.path.lexists(path), "Refusing to overwrite an archive")
    work.rename(path)
    fsync_dir(path.parent)


@contextlib.contextmanager
def staging(destination):
    work = Path(tempfile.mkdtemp(prefix=".partial-", dir=destination))
    try:
        yield work
    finally:
        if work.exists():
            for child in ("payload.age", "meta.json"):
                (work / child).unlink(missing_ok=True)
            work.rmdir()


def start(command):
    check(command and command[0] == "postgres", "Expected the production PostgreSQL command")
    valid_dir(SPOOL)
    check(LABEL.fullmatch(os.environ["WW_RECOVERY_SET"]), "Invalid recovery set")
    reserve()
    sp.run(["age", "-r", recipient()], input=b"", stdout=sp.DEVNULL, stderr=sp.DEVNULL,
           timeout=10, check=True)
    if (DATA / "PG_VERSION").exists():
        collection()
    else:
        check(not (SPOOL / os.environ["WW_RECOVERY_SET"] / "collection.json").exists(),
              "New cluster requires a fresh recovery set")
    # Keep every production logging option and the official initdb sequence.
    entry = "/usr/local/bin/docker-entrypoint.sh"
    os.execv(entry, [entry, *command, "-c", "wal_level=replica", "-c", "archive_mode=on",
                     "-c", "archive_timeout=120s", "-c", "archive_command=ww-recovery archive '%p' '%f'"])


def archive(source, filename):
    check(WAL.fullmatch(filename), "Invalid WAL name")
    path = Path(source)
    check(valid_file(path) and path.absolute() == valid_dir(DATA / "pg_wal") / filename, "Invalid WAL source")
    root = collection() / "wal"
    target = root / filename
    if os.path.lexists(target):
        meta = verify_object(root, filename)
        with path.open("rb") as stream:
            check(hashlib.file_digest(stream, "sha256").hexdigest() == meta["clear_sha256"],
                  "WAL collision, original archive preserved")
        fsync_dir(root)
        return
    with staging(root) as work, path.open("rb") as stream:
        details, _ = encrypt(stream, work)
        check(details["clear_bytes"] == path.stat().st_size, "WAL size changed")
        commit(work, target, details)


def marker(root):
    name = "ww_" + timestamp() + "_" + secrets.token_hex(6)
    record = query(f"SELECT pg_create_restore_point('{name}')")
    check(LSN.fullmatch(record), "Invalid restore point")
    wal = query(f"SELECT pg_walfile_name('{record}'::pg_lsn)")
    check(SEGMENT.fullmatch(wal), "Invalid WAL segment")
    query("SELECT pg_switch_wal()")
    until = time.monotonic() + 90
    while not (root / "wal" / wal).exists():
        check(time.monotonic() < until, "Restore point did not reach the encrypted archive")
        time.sleep(0.5)
    verify_object(root / "wal", wal)
    info = {"name": name, "lsn": record, "wal": wal}
    publish_json(root / "points" / (name + ".json"), info)
    return info


def base(name):
    check(LABEL.fullmatch(name), "Invalid backup label")
    root = collection()
    target = root / "base" / name
    check(not os.path.lexists(target), "Use a new label for every base backup")
    fd = os.open(root / ".base.lock", os.O_NOFOLLOW | os.O_CREAT | os.O_WRONLY, 0o600)
    with os.fdopen(fd, "wb") as lock, staging(root / "base") as work:
        fcntl.flock(lock.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
        check(query("SELECT NOT pg_is_in_recovery() AND current_setting('archive_mode')='on' "
                    "AND pg_size_bytes(current_setting('wal_segment_size'))=16777216") == "t",
              "An archiving primary with 16 MiB WAL segments is required")
        capacity(work, 64)
        with process(["pg_basebackup", "-h", "/var/run/postgresql", "-U", "postgres", "-w",
                      "--format=tar", "--wal-method=none", "--pgdata=-", "--checkpoint=fast",
                      "--manifest-checksums=SHA256", "--label=ww-" + name], stdout=sp.PIPE) as pg:
            with pg.stdout:
                details, prefix = encrypt(pg.stdout, work)
        match = re.search(rb"START WAL LOCATION: [0-9A-F]+/[0-9A-F]+ \(file ([0-9A-F]{24})\)", prefix)
        check(match, "Missing start segment in PostgreSQL backup label")
        details["start"] = match[1].decode()
        info = marker(root)
        details["end"] = info["wal"]
        details["point"] = info["name"]
        verify_object(root / "wal", details["start"])
        commit(work, target, details)
        print(json.dumps({"base": name, "encrypted_bytes": details["bytes"],
                          "first_segment": details["start"], "verified_through": info}))


def observe_segment(pg, now, guard):
    # Keep one volatile timestamp for a segment that has received WAL beyond
    # its 40-byte long page header. Do not penalise an idle, empty primary.
    if pg["active_offset"] <= 40:
        return 0
    stamp = TMP / "ww-open.json"
    if stamp.exists():
        state = metadata(stamp)
        if state["wal"] == pg["active_wal"]:
            return max(0, now - state["seen"])
    if guard:
        with tempfile.NamedTemporaryFile(dir=TMP, delete=False) as work:
            work.write(encoded({"wal": pg["active_wal"], "seen": now}))
        Path(work.name).replace(stamp)
    return 0


def prime(boot):
    # One switch per postmaster. The first low-volume WAL segment after a
    # restart can otherwise stay open until the first timed checkpoint.
    stamp = TMP / ("ww-start-" + str(boot) + ".json")
    if not stamp.exists():
        query("SELECT pg_create_restore_point('ww_startup')")
        query("SELECT pg_switch_wal()")
        publish_json(stamp, {"boot": boot})


def status(guard=False):
    root = collection()
    pending = list((DATA / "pg_wal/archive_status").glob("*.ready"))
    now = int(time.time())
    first_pending = now
    for path in pending:
        with contextlib.suppress(FileNotFoundError):
            first_pending = min(first_pending, int(path.stat().st_mtime))
    pg = json.loads(query("""SELECT json_build_object(
        'archive_mode', current_setting('archive_mode'), 'archived', archived_count,
        'boot', extract(epoch from pg_postmaster_start_time())::bigint,
        'active_wal', pg_walfile_name(pg_current_wal_insert_lsn()),
        'active_offset', (pg_walfile_name_offset(pg_current_wal_insert_lsn())).file_offset,
        'last_archived', last_archived_time, 'failures', failed_count,
        'last_archived_wal', last_archived_wal,
        'currently_failing', last_failed_time IS NOT NULL AND
            (last_archived_time IS NULL OR last_failed_time > last_archived_time))
        FROM pg_stat_archiver"""))
    free = min(free_mib(root), free_mib(DATA))
    active_age = observe_segment(pg, now, guard)
    can_archive = (pg["archive_mode"] == "on" and not pg["currently_failing"]
                   and now - first_pending < 180 and free >= reserve() + 64)
    healthy = can_archive and active_age < 180
    if guard:
        # PostgreSQL may defer its first timeout check on a quiet restart.
        # Nudge only the same active segment after a full observed interval.
        if can_archive and active_age >= 120:
            wal = pg["active_wal"]
            check(SEGMENT.fullmatch(wal), "Invalid active WAL name")
            query(f"SELECT pg_switch_wal() WHERE pg_walfile_name(pg_current_wal_insert_lsn())='{wal}'")
        # A first boot must be ready before an operator can request the first base.
        check(healthy, "Check archive failures, WAL backlog and free disk space")
        prime(pg["boot"])
        return
    bases = {}
    for path in (root / "base").iterdir():
        if LABEL.fullmatch(path.name):
            entry = archive_path(root / "base", path.name)
            details = metadata(entry / "meta.json")
            check(details["bytes"] == (entry / "payload.age").stat().st_size, "Incomplete base")
            bases[path.name] = details
    newest = max(bases, key=lambda key: bases[key]["created"], default=None)
    age = now - bases[newest]["created"] if newest else None
    max_age = number("WW_RECOVERY_MAX_BASE_HOURS", 26, 1, 720) * 3600
    count = sum(1 for path in (root / "wal").iterdir() if SEGMENT.fullmatch(path.name)
                and newest and path.name >= bases[newest]["start"])
    partials = 0
    for directory in (root / "wal", root / "base"):
        for path in directory.glob(".partial-*"):
            with contextlib.suppress(FileNotFoundError):
                partials += int(now - path.stat().st_mtime > TIMEOUT + 60)
    good = bool(healthy and newest and 0 <= age < max_age and 0 < count < 7000 and not partials)
    print(json.dumps({**pg, "ok": good, "bases": len(bases), "latest_base": newest, "latest_base_age_s": age,
                      "segments_since_base": count, "stale_partial_objects": partials,
                      "pending": len(pending), "oldest_pending_s": now-first_pending, "open_segment_s": active_age,
                      "minimum_free_mib": free, "reserve_mib": reserve()}))
    if not good:
        sys.exit(1)


def segments(first, last):
    check(SEGMENT.fullmatch(first) and SEGMENT.fullmatch(last) and first[:8] == last[:8],
          "A fresh base is required after a timeline change")
    # Standard 16 MiB WAL segments have 256 positions per logical log file.
    def ordinal(name):
        check(int(name[16:], 16) < 256, "Invalid 16 MiB WAL position")
        return int(name[8:16], 16) * 256 + int(name[16:], 16)
    begin, end = ordinal(first), ordinal(last)
    check(0 <= end - begin < 8192, "Invalid archive span or more than 8192 segments. Take a new base")
    return [f"{first[:8]}{n // 256:08X}{n % 256:08X}" for n in range(begin, end + 1)]


def send_member(bundle, name, size, content):
    header = tarfile.TarInfo(name)
    header.size = size
    header.mode = 0o600
    bundle.addfile(header, content)


def export(label, through):
    check(LABEL.fullmatch(label) and not sys.stdout.isatty(), "Redirect the binary output to a new file")
    root = collection()
    base_meta = verify_object(root / "base", label)
    if through:
        check(POINT.fullmatch(through), "Invalid restore point")
        info = metadata(root / "points" / (through + ".json"))
    else:
        info = marker(root)
    check(info["wal"] >= base_meta["end"], "The point predates the end of the base backup")
    names = segments(base_meta["start"], info["wal"])
    locations = {"base.age": archive_path(root / "base", label)}
    for wal in names:
        locations[wal + ".age"] = archive_path(root / "wal", wal)
    manifest = {"format": 1, "cluster": metadata(root / "collection.json")["cluster"],
                "base": label, "point": info, "start": base_meta["start"],
                "unpacked_bytes": base_meta["clear_bytes"], "objects": {}}
    for name, path in locations.items():
        meta = metadata(path / "meta.json")
        manifest["objects"][name] = {"size": meta["bytes"], "sha256": meta["sha256"]}
    with tarfile.open(fileobj=sys.stdout.buffer, mode="w|") as bundle:
        payload = encoded(manifest)
        send_member(bundle, "recovery.json", len(payload), io.BytesIO(payload))
        for name, path in locations.items():
            obj = manifest["objects"][name]
            with (path / "payload.age").open("rb") as stream:
                check(stream.readline(32) == b"age-encryption.org/v1\n", "Unexpected export object")
                stream.seek(0)
                check(os.fstat(stream.fileno()).st_size == obj["size"], "Incomplete export object")
                check(hashlib.file_digest(stream, "sha256").hexdigest() == obj["sha256"],
                      "Corrupted archive object")
                stream.seek(0)
                send_member(bundle, name, obj["size"], stream)


def inputs():
    return DATA.parent / "ww-encrypted"


def unpack_bundle():
    # The outer tar contains only encrypted blobs and operational metadata. Reject
    # links, unexpected members and traversal before writing any member content.
    check(valid_file(BUNDLE), "Mount the authenticated bundle read-only at /input/recovery.tar")
    with tarfile.open(BUNDLE, mode="r:") as bundle:
        members = iter(bundle)
        first = next(members)
        check(first.isfile() and first.name == "recovery.json" and 0 < first.size <= 4 * MIB,
              "Invalid export manifest")
        manifest = json.load(bundle.extractfile(first))
        point = manifest["point"]
        check(manifest["format"] == 1 and POINT.fullmatch(point["name"]) and LSN.fullmatch(point["lsn"])
              and LABEL.fullmatch(manifest["base"]) and re.fullmatch(r"[0-9]{1,20}", manifest["cluster"]),
              "Invalid export identity")
        objects = manifest["objects"]
        names = segments(manifest["start"], point["wal"])
        needed = {"base.age", *(name + ".age" for name in names)}
        check(needed == objects.keys(), "Missing or unexpected archive object")
        size = sum(obj["size"] for obj in objects.values()) + manifest["unpacked_bytes"]
        check(size > 0, "Invalid export size")
        capacity(DATA.parent, size // MIB + 256)
        inputs().mkdir(mode=0o700)
        for member in members:
            check(member.isfile() and member.name in needed, "Duplicate or unexpected tar member")
            needed.remove(member.name)
            meta = objects[member.name]
            check(0 < member.size == meta["size"] and HEX.fullmatch(meta["sha256"]), "Invalid object size")
            digest = hashlib.sha256()
            with (inputs() / member.name).open("xb") as file, bundle.extractfile(member) as source:
                while data := source.read(MIB):
                    digest.update(data)
                    file.write(data)
            check(digest.hexdigest() == meta["sha256"], "Export checksum mismatch")
        check(not needed, "Incomplete recovery bundle")
    return manifest


@contextlib.contextmanager
def plaintext(path):
    with process(["age", "-d", "-i", str(IDENTITY), str(path)], stdout=sp.PIPE) as age:
        with age.stdout, gzip.GzipFile(fileobj=age.stdout, mode="rb") as stream:
            yield stream
            # Verify the age final chunk and gzip trailer even after tar's end marker.
            while stream.read(MIB):
                pass


def restore_base(manifest):
    DATA.mkdir(mode=0o700, exist_ok=True)
    total = 0
    with plaintext(inputs() / "base.age") as source, tarfile.open(fileobj=source, mode="r|") as bundle:
        for member in bundle:
            path = Path(member.name)
            check(not path.is_absolute() and ".." not in path.parts and (member.isfile() or member.isdir()),
                  "Unsafe member in the PostgreSQL base")
            total += member.size
            check(0 <= total <= manifest["unpacked_bytes"], "Base exceeded its declared size")
            bundle.extract(member, path=DATA, filter="data")
    check(cluster() == manifest["cluster"], "Cluster identifier mismatch")
    sp.run(["pg_verifybackup", "--no-parse-wal", str(DATA)], check=True,
           stdout=sp.DEVNULL, stderr=sp.DEVNULL)
    (DATA / "recovery.signal").touch(mode=0o600, exist_ok=False)


def fetch(name, destination):
    # PostgreSQL may legitimately look for an absent timeline history file.
    if not SEGMENT.fullmatch(name) or not valid_file(inputs() / (name + ".age")):
        sys.exit(1)
    target = Path(destination)
    check(target.absolute() == DATA / "pg_wal" / "RECOVERYXLOG" and not target.is_symlink(),
          "Invalid WAL restore target")
    capacity(DATA, 32)
    with tempfile.NamedTemporaryFile(dir=target.parent, prefix=".restore-", delete=False) as file:
        pending = Path(file.name)
        try:
            with plaintext(inputs() / (name + ".age")) as source:
                while data := source.read(MIB):
                    file.write(data)
                    check(file.tell() <= 16 * MIB, "Oversize segment")
            check(file.tell() == 16 * MIB, "Short segment")
            file.flush()
            os.fsync(file.fileno())
            pending.replace(target)
        finally:
            pending.unlink(missing_ok=True)


def stop(server):
    if server.poll() is None:
        server.send_signal(signal.SIGINT)
        try:
            server.wait(timeout=45)
        except sp.TimeoutExpired:
            server.kill()
            server.wait()
    check(server.returncode == 0, "Isolated replay stopped unexpectedly")


def replay(manifest, when, inspect):
    point = manifest["point"]
    target = "recovery_target_name=" + point["name"]
    if when:
        date = dt.datetime.fromisoformat(when)
        check(date.tzinfo is not None, "A UTC offset is required on a recovery time")
        target = "recovery_target_time=" + date.astimezone(dt.timezone.utc).isoformat()
    settings = ["listen_addresses=", "unix_socket_directories=/var/run/postgresql", "archive_mode=off",
                "primary_conninfo=", "primary_slot_name=", "hot_standby=on", "shared_preload_libraries=",
                "logging_collector=off", "log_min_error_statement=panic", "log_error_verbosity=terse",
                "restore_command=ww-recovery fetch '%f' '%p'", "recovery_target_timeline=current",
                "recovery_target_action=pause", "recovery_target_inclusive=on", target]
    args = ["postgres", "-D", str(DATA)]
    for setting in settings:
        args.extend(["-c", setting])
    with (TMP / "replay.log").open("wb") as log:
        server = sp.Popen(args, stdout=log, stderr=log)
        try:
            end = time.monotonic() + TIMEOUT
            while True:
                check(server.poll() is None and time.monotonic() < end, "Recovery target unreachable")
                try:
                    state = query("SELECT pg_is_in_recovery(), pg_get_wal_replay_pause_state(), "
                                  "pg_last_wal_replay_lsn()::text")
                except sp.CalledProcessError:
                    state = ""
                if state.startswith("t|paused|"):
                    break
                time.sleep(0.25)
            check(when or state.split("|")[2] == point["lsn"], "Paused at an unexpected WAL position")
            print(json.dumps({"base_verified": True, "replay_paused": True, "promoted": False,
                              "replayed_lsn": state.split("|")[2], "target": target,
                              "inspection_seconds": inspect}), flush=True)
            signal.alarm(0)
            if inspect:
                time.sleep(inspect)
        finally:
            stop(server)


def restore(when, inspect):
    check(os.environ.get("WW_RECOVERY_PROJECT", "").endswith("-restore"),
          "Use a separate project ending in -restore")
    check(0 <= inspect <= 1800, "Inspection window must be 0 to 1800 seconds")
    check(not DATA.is_symlink() and (not DATA.exists() or not any(DATA.iterdir())),
          "A fresh, empty replay volume is required")
    check(not inputs().exists(), "Recovery inputs already exist. Use an empty volume")
    check(not sys.stdin.isatty(), "Supply the offline age identity on standard input")
    identity = sys.stdin.buffer.read(65537)
    check(0 < len(identity) <= 65536, "Missing or oversize age identity")
    DATA.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    with IDENTITY.open("xb") as key:
        key.write(identity)
    try:
        manifest = unpack_bundle()
        restore_base(manifest)
        replay(manifest, when, inspect)
    finally:
        IDENTITY.unlink(missing_ok=True)


def interrupted(*_):
    raise Problem("Recovery operation interrupted or timed out")


def main():
    os.umask(0o077)
    signal.signal(signal.SIGTERM, interrupted)
    signal.signal(signal.SIGALRM, interrupted)
    command = sys.argv[1]
    args = sys.argv[2:]
    if command == "start":
        start(args)
    signal.alarm(90 if command in ("archive", "fetch") else TIMEOUT)
    if command == "archive":
        archive(*args)
    elif command == "fetch":
        fetch(*args)
    elif command == "base":
        base(*args)
    elif command == "point":
        print(json.dumps(marker(collection())))
    elif command in ("status", "guard"):
        status(command == "guard")
    elif command == "export":
        check(1 <= len(args) <= 2, "Supply the base label and an optional restore point")
        export(args[0], args[1] if len(args) == 2 else None)
    elif command == "restore":
        parser = argparse.ArgumentParser()
        parser.add_argument("--time")
        parser.add_argument("--inspect", type=int, default=0)
        options = parser.parse_args(args)
        restore(options.time, options.inspect)
    else:
        raise Problem("Use base, point, status, export or restore")


if __name__ == "__main__":
    try:
        main()
    except Problem as error:
        print(str(error), file=sys.stderr)
        sys.exit(1)
    except (Exception, KeyboardInterrupt) as error:
        # Never serialize SQL, archive contents, keys or subprocess arguments.
        print("Recovery operation failed (" + type(error).__name__ + ")", file=sys.stderr)
        sys.exit(1)
