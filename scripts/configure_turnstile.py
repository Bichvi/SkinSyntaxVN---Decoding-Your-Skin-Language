#!/usr/bin/env python3
"""Inspect names, or explicitly append missing Turnstile settings without echoing keys."""
from __future__ import annotations

import argparse
import fcntl
import getpass
import json
import os
from pathlib import Path
import re
import stat
import sys

KEYS = ("TURNSTILE_SITE_KEY", "TURNSTILE_SECRET_KEY", "TURNSTILE_HOSTNAMES")
HOSTNAMES = "skinsyntaxvn.app,www.skinsyntaxvn.app"
LIMIT = 1024 * 1024


def presence(content: bytes) -> dict[str, bool]:
    names = set(re.findall(rb"(?m)^\s*(?:export\s+)?([A-Z_][A-Z0-9_]*)\s*=", content))
    return {key: key.encode() in names for key in KEYS}


def configure(path: Path, *, apply: bool = False, prompt=getpass.getpass) -> dict[str, bool]:
    if not path.is_absolute() or path.parent.resolve() != path.parent:
        raise ValueError("An absolute path without symlink parents is required")
    flags = (os.O_RDWR | os.O_APPEND) if apply else os.O_RDONLY
    fd = os.open(path, flags | os.O_NOFOLLOW)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX if apply else fcntl.LOCK_SH)
        before = os.fstat(fd)
        if not stat.S_ISREG(before.st_mode) or before.st_nlink != 1 or before.st_size > LIMIT:
            raise ValueError("Unsafe environment file")
        content = os.read(fd, LIMIT + 1)
        found = presence(content)
        if not apply:
            return found
        if before.st_uid != os.geteuid() or before.st_mode & 0o022:
            raise ValueError("Run as the file owner; group/world-writable files are refused")
        if any(found.values()):
            raise ValueError("A Turnstile setting already exists; no values were overwritten")
        site = prompt("Turnstile Site Key (hidden): ")
        secret = prompt("Turnstile Secret Key (hidden): ")
        if any(not isinstance(value, str) or re.fullmatch(r"[A-Za-z0-9_-]{20,256}", value) is None
               for value in (site, secret)):
            raise ValueError("Invalid key format; environment file was not changed")
        if site == secret or any(re.match(r"^[123]x0+", value) for value in (site, secret)):
            raise ValueError("Distinct production keys are required")
        current = os.stat(path, follow_symlinks=False)
        opened = os.fstat(fd)
        if (current.st_dev, current.st_ino) != (before.st_dev, before.st_ino) or (
            opened.st_size, opened.st_mtime_ns
        ) != (before.st_size, before.st_mtime_ns):
            raise ValueError("Environment changed during input; no values were appended")
        newline = b"\r\n" if b"\r\n" in content else b"\n"
        fields = dict(zip(KEYS, (site, secret, HOSTNAMES), strict=True))
        suffix = (b"" if not content or content.endswith(b"\n") else newline) + newline.join(
            (key + "=" + value).encode("ascii") for key, value in fields.items()
        ) + newline
        count = os.write(fd, suffix)
        if count != len(suffix):
            # Only undo this write when no other writer has appended anything.
            if os.fstat(fd).st_size == before.st_size + count:
                os.ftruncate(fd, before.st_size)
            raise OSError("Incomplete append; operator review required")
        os.fsync(fd)
        return dict.fromkeys(KEYS, True)
    finally:
        os.close(fd)


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--env-file", required=True, type=Path)
    parser.add_argument("--apply", action="store_true", help="Prompt privately and append only when all names are absent")
    args = parser.parse_args()
    if args.apply and not sys.stdin.isatty():
        parser.error("Interactive terminal required; never pass keys in arguments or a pipe")
    try:
        result = configure(args.env_file, apply=args.apply)
    except (OSError, ValueError, EOFError, KeyboardInterrupt):
        # Exceptions and command lines must never echo secret input or file content.
        print("Turnstile setup stopped; no existing setting was overwritten.", file=sys.stderr)
        raise SystemExit(1)
    print(json.dumps({"applied": args.apply, "names_present": result}, sort_keys=True))


if __name__ == "__main__":
    main()
