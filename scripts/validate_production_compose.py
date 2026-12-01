#!/usr/bin/env python3
"""Validate immutable images, safe mounts, and bounded production logging."""
from __future__ import annotations

import json
import sys
from pathlib import Path


APP_SERVICES = {
    "caddy",
    "ai-service",
    "search-worker",
    "catalog-worker",
    "ai-idol-agent-service",
    "ai-idol-service",
    "ai-idol-worker",
    "ai-idol-control-worker",
    "ai-idol-broadcast-worker",
    "ai-idol-beat",
    "php-backend",
    "nginx",
    "voice-service",
    "livekit-voice-agent",
}
ALLOWED_BINDS = {
    ("ai-service", "/app/database"),
    ("catalog-worker", "/app/database"),
    ("catalog-worker", "/export"),
    ("catalog-worker", "/reports/search-metrics"),
}


def main() -> int:
    config = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
    services = config.get("services", {})
    errors: list[str] = []
    for name, service in sorted(services.items()):
        logging = service.get("logging", {}) if isinstance(service, dict) else {}
        options = logging.get("options", {}) if isinstance(logging, dict) else {}
        if (
            logging.get("driver") != "json-file"
            or str(options.get("max-size")) != "10m"
            or str(options.get("max-file")) != "3"
        ):
            errors.append(f"{name}: production JSON log rotation is not 10m x 3")
    for name in sorted(APP_SERVICES):
        service = services.get(name)
        if not isinstance(service, dict):
            errors.append(f"missing service: {name}")
            continue
        if service.get("build"):
            errors.append(f"{name}: production still has build configuration")
        image = str(service.get("image", ""))
        if not image.startswith("ghcr.io/"):
            errors.append(f"{name}: application image is not from GHCR")
        for volume in service.get("volumes", []) or []:
            if not isinstance(volume, dict) or volume.get("type") != "bind":
                continue
            target = str(volume.get("target", ""))
            if (name, target) not in ALLOWED_BINDS:
                errors.append(f"{name}: forbidden production bind mount at {target}")
    if errors:
        print("\n".join(errors), file=sys.stderr)
        return 1
    print(
        f"validated {len(APP_SERVICES)} immutable application services "
        f"and log rotation for {len(services)} services"
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
