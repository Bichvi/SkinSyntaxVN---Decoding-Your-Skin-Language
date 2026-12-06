#!/usr/bin/env python3
"""Validate immutable images, safe mounts, and bounded production logging."""
from __future__ import annotations

import json
import subprocess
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
PRESERVE_BINDS = {
    "php-backend": {
        "/var/www/.env", "/var/www/database",
        "/usr/local/etc/php-fpm.d/zz-skinsyntax-fpm.conf",
        "/usr/local/etc/php/conf.d/zz-skinsyntax-session.ini",
        "/usr/local/etc/php/conf.d/zz-skinsyntax-opcache.ini",
    },
    "ai-idol-service": {"/app/assets/music"},
    "ai-idol-worker": {"/app/assets/music"},
    "ai-idol-beat": {"/app/assets/music"},
    "ai-idol-control-worker": {"/app/assets/music"},
    "ai-idol-broadcast-worker": {"/app/assets/music"},
}
REPLACED_BINDS = {
    "php-backend": {"/var/www/html", "/var/www/frontend"},
    "nginx": {"/etc/nginx/nginx.conf", "/etc/nginx/proxy.d", "/var/www/html/public"},
    "caddy": {"/etc/caddy/Caddyfile"},
    "ai-service": {"/app"},
    "search-worker": {"/app"},
    "catalog-worker": {"/app"},
    "ai-idol-service": {"/app"},
    "ai-idol-worker": {"/app"},
    "ai-idol-beat": {"/app"},
    "ai-idol-control-worker": {"/app"},
    "ai-idol-broadcast-worker": {"/app"},
}


def mount_table(service):
    return {entry["target"]: entry for entry in service.get("volumes", [])}


def staging_override(config, services):
    output = {}
    for name in services:
        mounts = mount_table(config["services"][name])
        keep = [entry for target, entry in mounts.items()
                if entry["type"] == "bind" and target in PRESERVE_BINDS.get(name, set())]
        if keep:
            for entry in keep:
                if not Path(entry["source"]).exists():
                    raise ValueError(f"{name}: preserved runtime mount source is missing for {entry['target']}")
            output[name] = {"volumes": keep}
    return {"services": output}


def compare(previous, candidate, services):
    errors = []
    if previous.get("name") != "skinsyntax" or candidate.get("name") != "skinsyntax":
        errors.append("Compose project name changed")
    for name in services:
        old, new = previous["services"][name], candidate["services"][name]
        if name in APP_SERVICES and (new.get("build") or not new.get("image", "").startswith("ghcr.io/")):
            errors.append(f"{name}: expected an image-only GHCR service")
        for field in ("environment", "ports", "networks", "container_name", "command",
                      "entrypoint", "user", "group_add", "working_dir", "restart",
                      "extra_hosts", "mem_limit", "mem_reservation", "cpus", "deploy",
                      "healthcheck", "security_opt", "cap_add", "cap_drop", "privileged",
                      "read_only", "init", "tmpfs", "devices", "ulimits", "pids_limit",
                      "sysctls", "dns", "dns_search", "network_mode", "pid", "ipc",
                      "stop_grace_period", "stop_signal", "secrets", "configs"):
            if old.get(field) != new.get(field):
                errors.append(f"{name}: {field} changed")
        before, after = mount_table(old), mount_table(new)
        for target in before.keys() | after.keys():
            if target not in after and target in REPLACED_BINDS.get(name, set()) \
                    and before[target]["type"] == "bind":
                continue
            left, right = before.get(target), after.get(target)
            if left != right:
                errors.append(f"{name}: mount mapping changed at {target}")
            if right and right["type"] == "bind" and name in APP_SERVICES \
                    and (name, target) not in ALLOWED_BINDS and target not in PRESERVE_BINDS.get(name, set()):
                errors.append(f"{name}: unexpected immutable release bind at {target}")
            if right and right["type"] == "bind":
                if not Path(right["source"]).exists():
                    errors.append(f"{name}: existing host bind source is missing at {target}")
                if name == "catalog-worker" and target == "/export":
                    errors.append(f"{name}: dictionary output still writes into host source at {target}")
            if right and right["type"] == "volume":
                key = right["source"]
                if previous["volumes"][key].get("name") != candidate["volumes"][key].get("name"):
                    errors.append(f"{name}: named volume changed at {target}")
    return errors


def verify_live(config, services):
    def docker(*args):
        return subprocess.check_output(["docker", *args], text=True, stderr=subprocess.DEVNULL).strip()

    errors = []
    for name in services:
        service = config["services"][name]
        (container,) = docker("ps", "-q", "--filter", "label=com.docker.compose.project=skinsyntax",
                              "--filter", f"label=com.docker.compose.service={name}").splitlines()
        live_id, live_mounts = docker("inspect", "-f", "{{.Image}} {{json .Mounts}}", container).split(" ", 1)
        if name in APP_SERVICES:
            expected_id = docker("image", "inspect", "-f", "{{.Id}}", service["image"])
            if live_id != expected_id:
                errors.append(f"{name}: live image differs from the rollback configuration")
        actual = {mount["Destination"]: mount["Name"] for mount in json.loads(live_mounts)
                  if mount["Type"] == "volume"}
        expected = {entry["target"]: config["volumes"][entry["source"]]["name"]
                    for entry in service.get("volumes", []) if entry["type"] == "volume"}
        if any(actual.get(target) != volume for target, volume in expected.items()) or (
            name in APP_SERVICES and actual.keys() != expected.keys()
        ):
            errors.append(f"{name}: live named volume mapping differs from the rollback configuration")
    return errors


def main() -> int:
    if sys.argv[1] in {"preserve", "compare"}:
        mode, original, *args = sys.argv[1:]
        try:
            with open(original, encoding="utf-8") as source:
                previous = json.load(source)
            if mode == "preserve":
                print(json.dumps(staging_override(previous, args)))
                return 0
            config_path, *services = args
            with open(config_path, encoding="utf-8") as source:
                candidate = json.load(source)
            errors = compare(previous, candidate, services)
            errors.extend(verify_live(previous, services))
        except (KeyError, ValueError, OSError, subprocess.CalledProcessError):
            print("Could not validate resolved production Compose configuration", file=sys.stderr)
            return 1
        if errors:
            print("\n".join(errors), file=sys.stderr)
            return 1
        return 0
    config = json.load(sys.stdin) if sys.argv[1] == "-" else json.loads(
        Path(sys.argv[1]).read_text(encoding="utf-8"))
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
