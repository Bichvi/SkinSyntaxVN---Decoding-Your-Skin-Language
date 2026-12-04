#!/usr/bin/env python3
"""Plan, or explicitly save, an env-only overlay from current containers.

Input: canonical Compose JSON on stdin (never echoed). Output: variable names
only. --write is a separate, privileged bootstrap action, not part of deploy.
"""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess
import sys


def overlay(config, containers, image_defaults=None):
    image_defaults = image_defaults or {}
    result, changes = {}, {}
    for container in containers:
        labels = container["Config"]["Labels"]
        if labels.get("com.docker.compose.project") != "skinsyntax":
            raise ValueError("Foreign container project")
        name = labels["com.docker.compose.service"]
        if not re.fullmatch(r"[a-z0-9][a-z0-9_-]*", name):
            raise ValueError("Unsafe service name")
        if name in result or name in changes or name not in config["services"]:
            raise ValueError("Missing or duplicate live service")
        live = {}
        for item in container["Config"]["Env"]:
            key, value = item.split("=", 1)
            if key in live:
                raise ValueError("Duplicate live environment key")
            live[key] = value
        # Docker Compose's JSON renderer escapes dollars once. Literal runtime
        # values must also be escaped exactly once in the new JSON override.
        wanted = config["services"][name].get("environment", {})
        defaults = image_defaults.get(container.get("Image"), {})
        declared = {key: value for key, value in live.items()
                    if key in wanted or key not in defaults or value != defaults[key]}
        normalized = {key: value.replace("$$", "$") if value is not None else None
                      for key, value in wanted.items()}
        changed = [key for key in normalized.keys() | declared.keys()
                   if normalized.get(key) != declared.get(key)]
        changes[name] = sorted(changed)
        if changed:
            result[name] = {"environment": {key: value.replace("$", "$$")
                                             for key, value in declared.items()}}
    return {"services": result}, changes


def serialize(value):
    # A null value does not reproduce the historical absence in ServiceHash.
    # !override (Compose >= 2.24.4) replaces the environment mapping completely;
    # newly added env_file keys must remain absent from the old live services.
    if not value["services"]:
        return "services: {}\n"
    return "services:\n" + "".join(
        "  " + json.dumps(name) + ":\n    env_file: !reset []\n    environment: !override "
        + json.dumps(service["environment"], ensure_ascii=True) + "\n"
        for name, service in value["services"].items())


def save(path, value):
    if os.geteuid() != 0:
        raise ValueError("Snapshot write requires root")
    if not path.is_absolute() or path.parent.is_symlink() or path.parent.resolve() != path.parent:
        raise ValueError("Snapshot directory must be absolute and without symlinks")
    stat = path.parent.stat()
    if stat.st_uid != 0 or stat.st_mode & 0o077:
        raise ValueError("Snapshot parent must be root-owned mode 0700")
    fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd, "w") as stream:
        stream.write(serialize(value))
        stream.flush()
        os.fsync(stream.fileno())


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--write", type=Path, help="Explicitly approved new root-only snapshot; never overwrite")
    args = parser.parse_args()
    config = json.load(sys.stdin)
    ids = subprocess.check_output(["docker", "ps", "-q", "--filter",
                                   "label=com.docker.compose.project=skinsyntax"], text=True).split()
    if not ids:
        raise ValueError("No live baseline")
    containers = json.loads(subprocess.check_output(["docker", "inspect", *ids]))
    images = json.loads(subprocess.check_output(["docker", "image", "inspect",
                                                *sorted({item["Image"] for item in containers})]))
    defaults = {item["Id"]: dict(entry.split("=", 1) for entry in item["Config"].get("Env", []))
                for item in images}
    value, changes = overlay(config, containers, defaults)
    if args.write:
        save(args.write, value)
    print(json.dumps({"changed_variable_names": changes, "snapshot_written": bool(args.write)}))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, KeyError, OSError, subprocess.SubprocessError):
        # Parse/command errors may contain values. Never print their details.
        print("Runtime environment preservation failed; no values disclosed", file=sys.stderr)
        raise SystemExit(1)
