#!/usr/bin/env python3
"""Run CI-equivalent checks on a Windows/Linux host using local Docker tools.

Only throwaway fixture files/containers are used. Never reads a project .env.
"""
import json
import os
from pathlib import Path
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
EVIDENCE = ROOT / "docs/ops/evidence/cicd-20261202"
RESULTS = []


def run(name, args, environment=None):
    result = subprocess.run(args, cwd=ROOT, text=True, capture_output=True, env=environment)
    RESULTS.append({"name": name, "command": args, "exit_code": result.returncode,
                    "stdout": result.stdout, "stderr": result.stderr})
    print(name + ": " + ("PASS" if not result.returncode else "FAIL"), flush=True)
    return result


def main():
    EVIDENCE.mkdir(parents=True, exist_ok=True)
    mount = f"type=bind,src={ROOT},dst=/repo,readonly"
    prefix = ["docker", "run", "--rm", "--mount", mount, "-w", "/repo"]
    run("PHP 8.2.36 syntax", prefix + ["--entrypoint", "sh", "skinsyntax-account-test:8.2.36", "-c",
        "php -v; php -l index.php >/dev/null && find backend frontend scripts -name '*.php' "
        "-not -path '*/vendor/*' -exec sh -c 'for file do php -l \"$file\" >/dev/null || exit 1; done' sh {} +"])
    run("Python 3.11 syntax", prefix + ["python:3.11-slim", "python", "-c",
        "import ast,pathlib; roots='ai-service-flask ai-idol-service ai-idol-agent-service voice-service livekit-voice-agent scripts'.split(); "
        "files=[p for r in roots for p in pathlib.Path(r).rglob('*.py')]; "
        "[ast.parse(p.read_bytes(),filename=str(p)) for p in files]; print(len(files),'Python files parsed')"])
    run("Linux CI unittest suite", prefix + ["python:3.11-slim", "python", "-m", "unittest",
                                            "discover", "-s", "scripts/tests", "-v"])
    run("Deployment and rollback contracts", prefix + ["python:3.11-slim", "bash",
                                                       "scripts/tests/test_deploy_contract.sh"])
    scripts = ["scripts/" + n for n in (
        "deploy.sh", "bootstrap-production-cicd.sh", "configure-main-protection.sh",
        "sync-production-env-from-ssm.sh", "send-production-release.sh", "tests/test_deploy_contract.sh")]
    run("Shell syntax", prefix + ["python:3.11-slim", "bash", "-c",
                                   'for f in "$@"; do bash -n "$f" || exit; done', "checks", *scripts])
    run("Destructive command guard", prefix + ["python:3.11-slim", "bash", "-c",
        "! grep -En '^[[:space:]]*(docker[[:space:]]+((system|image|builder|buildx|volume)[[:space:]]+)?prune|docker[[:space:]]+compose.*down|docker[[:space:]]+(image|volume)[[:space:]]+rm|rm[[:space:]]+-rf)' scripts/deploy.sh scripts/bootstrap-production-cicd.sh"])
    run("ShellCheck 0.10", prefix + ["koalaman/shellcheck:v0.10.0", *scripts])
    run("actionlint 1.7.7", prefix + ["rhysd/actionlint:1.7.7@sha256:887a259a5a534f3c4f36cb02dca341673c6089431057242cdc931e9f133147e9"])
    # A private temp fixture supplies interpolation and env_file, never the
    # repository's .env. Paths rendered here are not used to start any service.
    with tempfile.TemporaryDirectory(prefix="skinsyntax-compose-check-") as fixture:
        values = {"DOMAIN": "example.invalid", "MONGO_URI": "mongodb://127.0.0.1:27017/ci",
                  "NEO4J_PASSWORD": "ci-only", "CHAT_AGENT_INTERNAL_SECRET": "ci-only",
                  "CHAT_AGENT_TOKEN_SECRET": "ci-only", "SMTP_USER": "ci@example.invalid",
                  "SMTP_PASS": "ci-only"}
        values.update({key: "ghcr.io/example/image:sha-" + "0"*40 for key in (
            "EDGE_IMAGE", "PHP_IMAGE", "WEB_IMAGE", "AI_IMAGE", "AI_IDOL_IMAGE",
            "AI_IDOL_AGENT_IMAGE", "VOICE_IMAGE", "LIVEKIT_IMAGE")})
        env_file = Path(fixture) / ".env"
        env_file.write_text("".join(f"{key}={value}\n" for key, value in values.items()))
        environment = {key: value for key, value in os.environ.items() if key not in values}
        base = ["docker", "compose", "--project-directory", fixture, "--env-file", str(env_file)]
        combinations = {
            "production": ["prod"],
            "full immutable production": ["prod", "web.prod", "cache.prod", "auth.prod", "agent.prod",
                                           "voice.prod", "logging.prod", "images.prod"],
            "local": ["local"], "atlas": ["atlas"],
        }
        for name, extras in combinations.items():
            command = base + (["--profile", "voice"] if name == "full immutable production" else [])
            for file in ["docker-compose.yml"] + [f"docker-compose.{extra}.yml" for extra in extras]:
                command += ["-f", str(ROOT / file)]
            run("Compose matrix: " + name, command + ["config", "--no-env-resolution", "--quiet"], environment)
        command = base + ["--profile", "voice"]
        for name in ("docker-compose.yml", "docker-compose.prod.yml", "docker-compose.web.prod.yml",
                     "docker-compose.cache.prod.yml", "docker-compose.logging.prod.yml", "docker-compose.images.prod.yml"):
            command += ["-f", str(ROOT / name)]
        rendered = run("Render immutable contract", command + ["config", "--no-env-resolution", "--format", "json"], environment)
        if not rendered.returncode:
            target = EVIDENCE / "compose-ci-fixture.json"
            target.write_text(rendered.stdout, encoding="utf-8")
            run("Immutable production contract", prefix + ["python:3.11-slim", "python",
                "scripts/validate_production_compose.py", "/repo/docs/ops/evidence/cicd-20261202/compose-ci-fixture.json"])
            # Raw rendered fixtures contain dummy values only, but need not be
            # kept in evidence alongside real production inventory.
            target.unlink()
            RESULTS[-2]["stdout"] = "Fixture rendered successfully; content omitted"
    EVIDENCE.mkdir(parents=True, exist_ok=True)
    (EVIDENCE / "local-ci-results.json").write_text(json.dumps(RESULTS, indent=2) + "\n", encoding="utf-8")
    raise SystemExit(any(row["exit_code"] for row in RESULTS))


if __name__ == "__main__":
    main()
