#!/usr/bin/env python3
"""Render SSM get-parameters-by-path JSON as a Compose dotenv file."""
from __future__ import annotations

import json
import os
import re
import sys
import tempfile
from pathlib import Path


KEY_RE = re.compile(r"^[A-Z][A-Z0-9_]*$")
REQUIRED = {"APP_URL", "MONGO_URI", "NEO4J_PASSWORD"}


def main() -> int:
    source = Path(sys.argv[1])
    target = Path(sys.argv[2])
    prefix = sys.argv[3].rstrip("/") + "/"
    payload = json.loads(source.read_text(encoding="utf-8"))
    values: dict[str, str] = {}
    for item in payload.get("Parameters", []):
        name = str(item.get("Name", ""))
        if not name.startswith(prefix):
            raise ValueError("parameter outside the approved path")
        key = name[len(prefix) :]
        if "/" in key or not KEY_RE.fullmatch(key):
            raise ValueError(f"invalid environment parameter name: {key!r}")
        if key in values:
            raise ValueError(f"duplicate environment parameter: {key}")
        values[key] = str(item.get("Value", ""))
    missing = sorted(REQUIRED - values.keys())
    if missing:
        raise ValueError(f"missing required parameters: {', '.join(missing)}")

    target.parent.mkdir(parents=True, exist_ok=True)
    handle, temp_name = tempfile.mkstemp(prefix=".env.ssm.", dir=target.parent, text=True)
    try:
        os.chmod(temp_name, 0o600)
        with os.fdopen(handle, "w", encoding="utf-8", newline="\n") as output:
            for key in sorted(values):
                output.write(f"{key}={json.dumps(values[key], ensure_ascii=False)}\n")
        os.replace(temp_name, target)
        os.chmod(target, 0o600)
    except BaseException:
        try:
            os.unlink(temp_name)
        except FileNotFoundError:
            pass
        raise
    print(f"Rendered {len(values)} parameter names to {target}; values were not printed.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
