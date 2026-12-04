#!/usr/bin/env python3
"""Explicit local-only Docker integration, never uses the skinsyntax project.

Exercises the production apply_services function with real containers and a
short lab wait hook. The full transaction driver is tested separately by the
deploy contract. No production Docker context or credentials are accepted.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path, PureWindowsPath
import re
import subprocess
import sys
import tempfile
import uuid

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "scripts"))
from preserve_runtime_environment import overlay, serialize


def command(*args, **kwargs):
    return subprocess.check_output(list(args), text=True, stderr=subprocess.PIPE, **kwargs).strip()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--local-desktop-only", action="store_true", required=True)
    parser.parse_args()
    context = command("docker", "context", "show")
    endpoint = command("docker", "context", "inspect", context, "--format", "{{.Endpoints.docker.Host}}")
    if not endpoint.startswith("npipe://"):
        raise SystemExit("Lab requires the local Windows Docker Desktop pipe; remote contexts denied")
    project = "ss-cicd-lab-" + uuid.uuid4().hex[:10]
    evidence = {"project": project, "context": context, "checks": {}}
    with tempfile.TemporaryDirectory(prefix=project) as folder:
        root = Path(folder)
        # Both images must already exist locally. Never pull or build images.
        old = command("docker", "image", "inspect", "alpine:3.20", "--format", "{{.Id}}")
        new = command("docker", "image", "inspect", "nginx:1.27-alpine", "--format", "{{.Id}}")
        assert old != new
        fixture = root / "fixture.env"
        fixture.write_text("LIVEKIT_URL=fixture-only\nLIVE_RECORDING_R2_BUCKET=fixture-only\nSMTP_PASS=fixture-only\n")
        fixture_digest = hashlib.sha256(fixture.read_bytes()).hexdigest()
        config = {
            "name": project,
            "services": {
                "app": {"image": old, "env_file": [str(fixture)],
                        "environment": {"RELEASE_MARKER": "good"},
                        "entrypoint": ["/bin/sh", "-c"],
                        "command": ['printf "%s" "$$RELEASE_MARKER" >/tmp/release; exec sleep 3600'],
                        "volumes": ["state:/data", str(fixture) + ":/run/fixture.env:ro"]},
                "sentinel": {"image": old, "entrypoint": ["/bin/sh", "-c"], "command": ["exec sleep 3600"]},
            }, "volumes": {"state": {}}
        }
        config_path = root / "compose.json"
        config_path.write_text(json.dumps(config))
        dc = ["docker", "compose", "--project-name", project, "--project-directory", folder,
              "-f", str(config_path)]
        try:
            command(*dc, "up", "-d", "--no-build", "--pull", "never")
            app = command(*dc, "ps", "-q", "app")
            sentinel = command(*dc, "ps", "-q", "sentinel")
            command("docker", "exec", app, "sh", "-c", "echo keep-fixture >/data/proof")
            before = json.loads(command("docker", "inspect", app))[0]
            direct = command(*dc, "config", "--hash", "app").split()[-1]
            rendered = command(*dc, "config", "--format", "json")
            resolved = command("docker", "compose", "--project-name", project,
                               "--project-directory", folder, "-f", "-", "config", "--hash", "app",
                               input=rendered).split()[-1]
            label = before["Config"]["Labels"]["com.docker.compose.config-hash"]
            evidence["compose_version"] = command("docker", "compose", "version", "--short")
            evidence["direct_hash_matches"] = direct == label
            assert resolved == label, "Resolved hash differs from actual container"
            evidence["checks"]["resolved_env_file_hash_matches_container"] = "PASS"
            replacement = root / "replacement.env"
            replacement.write_text("LIVEKIT_URL=new-fixture\nSMTP_PASS=changed-fixture\nNEW_RECORDING_KEY=must-stay-absent\n")
            config["services"]["app"]["env_file"] = [str(replacement)]
            config_path.write_text(json.dumps(config))
            changed = json.loads(command(*dc, "config", "--format", "json"))
            # The helper intentionally accepts only the real production project
            # boundary. Map these isolated fixture names only in memory.
            fixture_live = json.loads(json.dumps(before))
            fixture_live["Config"]["Labels"]["com.docker.compose.project"] = "skinsyntax"
            fixture_live["Config"]["Labels"]["com.docker.compose.service"] = "app"
            image_config = json.loads(command("docker", "image", "inspect", old))[0]
            defaults = dict(item.split("=", 1) for item in image_config["Config"]["Env"])
            frozen, _ = overlay(changed, [fixture_live], {old: defaults})
            preserved = root / "preserved.yml"
            preserved.write_text(serialize(frozen))
            frozen_config = json.loads(command(*dc, "-f", str(preserved), "config", "--format", "json"))
            env = frozen_config["services"]["app"]["environment"]
            assert "NEW_RECORDING_KEY" not in env
            assert env["LIVEKIT_URL"] == "fixture-only" and env["SMTP_PASS"] == "fixture-only"
            frozen_hash = command("docker", "compose", "--project-name", project,
                                  "--project-directory", folder, "-f", "-", "config", "--hash", "app",
                                  input=json.dumps(frozen_config)).split()[-1]
            assert frozen_hash == label
            evidence["checks"]["env_snapshot_prevents_new_env_file_keys_and_matches_live_hash"] = "PASS"
            config["services"]["app"]["env_file"] = [str(fixture)]
            config_path.write_text(json.dumps(config))
            # Use actual production function. Only the lab health wait is short.
            source = (ROOT / "scripts/deploy.sh").read_text()
            apply = re.search(r"^apply_services\(\) \{\n.*?^\}", source, re.M | re.S)[0]
            harness = root / "apply.sh"
            harness.write_text("set -euo pipefail\nlog() { echo \"$*\"; }\n"
                'dc=(docker compose --project-name "$1" --project-directory /lab -f /lab/compose.json)\n'
                'wait_service() { local id attempt; id=$("${dc[@]}" ps -q "$1"); '
                'for attempt in 1 2 3 4 5; do '
                'docker exec "$id" sh -c \'test "$(cat /tmp/release)" = good\' && return 0; '
                'sleep 0.2; done; return 1; }\n'
                + apply + "\napply_services app\n")
            # Invoke Bash from a disposable local tool container. Its Compose
            # CLI talks to the same local daemon, restricted here to lab IDs.
            # Run host Git Bash instead when available, preserving Windows paths.
            bash = Path("C:/Program Files/Git/bin/bash.exe")
            if not bash.is_file():
                raise RuntimeError("Local Git Bash required for production shell function")
            harness.write_text(harness.read_text().replace(
                'dc=(docker compose --project-name "$1" --project-directory /lab -f /lab/compose.json)',
                'dc=(docker compose --project-name "$1" --project-directory "$2" -f "$2/compose.json")'))
            config["services"]["app"].update(image=new, environment={"RELEASE_MARKER": "bad"})
            config_path.write_text(json.dumps(config))
            shell_env = dict(os.environ, MSYS_NO_PATHCONV="1")
            failed = subprocess.run([str(bash), str(harness), project, folder], capture_output=True, text=True, env=shell_env)
            assert failed.returncode != 0, "Injected health failure was not detected"
            candidate = command(*dc, "ps", "-q", "app")
            assert command("docker", "inspect", candidate, "--format", "{{.Image}}") == new
            evidence["checks"]["candidate_recreated_and_health_failure_detected"] = "PASS"
            config["services"]["app"].update(image=old, environment={"RELEASE_MARKER": "good"})
            config_path.write_text(json.dumps(config))
            restored_result = subprocess.run([str(bash), str(harness), project, folder],
                                             capture_output=True, text=True, env=shell_env)
            assert restored_result.returncode == 0, restored_result.stderr
            restored = command(*dc, "ps", "-q", "app")
            after = json.loads(command("docker", "inspect", restored))[0]
            assert after["Image"] == old
            assert dict(item.split("=", 1) for item in after["Config"]["Env"]) == dict(
                item.split("=", 1) for item in before["Config"]["Env"])
            # Docker Desktop alternates between its Linux host bridge path and
            # the original Windows path. Only these exact fixture aliases are
            # equivalent; retain every other mount field in the comparison.
            windows_source = PureWindowsPath(fixture).as_posix()
            bridge_source = "/run/desktop/mnt/host/" + windows_source[0].lower() + windows_source[2:]

            def mounts(container):
                result = {}
                for item in container["Mounts"]:
                    value = dict(item)
                    if value["Type"] == "bind":
                        actual = PureWindowsPath(value["Source"]).as_posix()
                        assert actual in (windows_source, bridge_source), "Unexpected fixture bind source"
                        value["Source"] = windows_source
                    result[value["Destination"]] = value
                return result

            before_mounts = mounts(before)
            after_mounts = mounts(after)
            assert after_mounts == before_mounts, json.dumps({
                "before_mounts": before_mounts, "after_mounts": after_mounts}, indent=2)
            assert command("docker", "exec", restored, "sha256sum", "/run/fixture.env").split()[0] == fixture_digest
            assert command("docker", "exec", restored, "cat", "/data/proof") == "keep-fixture"
            assert command(*dc, "ps", "-q", "sentinel") == sentinel
            assert hashlib.sha256(fixture.read_bytes()).hexdigest() == fixture_digest
            evidence["checks"]["rollback_restores_image_environment_readonly_mount_volume"] = "PASS"
            evidence["checks"]["unrelated_container_and_input_unchanged"] = "PASS"
        finally:
            # Explicitly remove only this invocation's disposable resources.
            ids = command("docker", "ps", "-aq", "--filter", "label=com.docker.compose.project=" + project).split()
            if ids:
                command("docker", "rm", "-f", *ids)
            volumes = command("docker", "volume", "ls", "-q", "--filter", "label=com.docker.compose.project=" + project).split()
            if volumes:
                command("docker", "volume", "rm", *volumes)
            networks = command("docker", "network", "ls", "-q", "--filter", "label=com.docker.compose.project=" + project).split()
            if networks:
                command("docker", "network", "rm", *networks)
    evidence["scope"] = "Local Docker integration, apply_services function; full transaction contract is mocked separately"
    output = ROOT / "docs/ops/evidence/free-plan-autodeploy-20261204/docker-rollout-lab.json"
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(evidence, indent=2) + "\n")
    print("Local Docker hash + controlled rollout/rollback: PASS")


if __name__ == "__main__":
    main()
