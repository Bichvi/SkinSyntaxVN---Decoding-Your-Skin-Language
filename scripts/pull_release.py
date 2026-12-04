#!/usr/bin/env python3
"""Signed deployment requests consumed by a fixed host program, never a job runner."""
from __future__ import annotations

import argparse
import datetime as dt
import fcntl
import hashlib
import io
import json
import os
from pathlib import Path
import re
import subprocess
import tarfile
import tempfile
import urllib.parse
import urllib.request

FILES = (
    "docker-compose.yml", "docker-compose.prod.yml", "docker-compose.web.prod.yml",
    "docker-compose.cache.prod.yml", "docker-compose.logging.prod.yml",
    "docker-compose.auth.prod.yml", "docker-compose.agent.prod.yml",
    "docker-compose.voice.prod.yml", "docker-compose.images.prod.yml",
    "scripts/deploy.sh", "scripts/release_disk.py", "scripts/validate_production_compose.py",
)
KEYS = dict(edge="EDGE_IMAGE", php="PHP_IMAGE", web="WEB_IMAGE", ai="AI_IMAGE",
            **{"ai-idol": "AI_IDOL_IMAGE", "ai-idol-agent": "AI_IDOL_AGENT_IMAGE",
               "voice": "VOICE_IMAGE", "livekit-agent": "LIVEKIT_IMAGE"})
SHA = re.compile(r"[a-f0-9]{40}")
REPOSITORY = "Bichvi/SkinSyntaxVN---Decoding-Your-Skin-Language"
WORKFLOW = ".github/workflows/production-release.yml"
MAX_BUNDLE = 4 * 1024 * 1024


def validate(request, *, now=None):
    now = now or dt.datetime.now(dt.timezone.utc)
    if request.get("schema") != 1 or request.get("repository") != REPOSITORY:
        raise ValueError("Untrusted request repository or schema")
    if not isinstance(request.get("sha"), str) or not SHA.fullmatch(request["sha"]):
        raise ValueError("Invalid release commit")
    if any(type(request.get(k)) is not int or request[k] <= 0 for k in ("run_id", "attempt")):
        raise ValueError("Invalid run identity")
    created = dt.datetime.fromisoformat(request["created_at"])
    expires = dt.datetime.fromisoformat(request["expires_at"])
    if created.tzinfo is None or expires.tzinfo is None or not (
        created - dt.timedelta(minutes=5) <= now < expires
        <= created + dt.timedelta(hours=24)
    ):
        raise ValueError("Expired or future request")
    if not isinstance(request.get("files"), dict) or set(request["files"]) != set(FILES) or any(
        not isinstance(value, str) or not re.fullmatch(r"[a-f0-9]{64}", value)
        for value in request["files"].values()
    ):
        raise ValueError("Invalid release file manifest")
    if request.get("visibility") != "public" or type(request.get("reconcile")) is not bool:
        raise ValueError("Unsupported registry or reconcile flag")
    images = request["images"]
    if not isinstance(images, dict) or not images and not request["reconcile"]:
        raise ValueError("Empty release")
    for name, ref in images.items():
        if name not in KEYS or not isinstance(ref, str) or not re.fullmatch(
            rf"ghcr\.io/bichvi/skinsyntax-{re.escape(name)}:sha-{request['sha']}@sha256:[a-f0-9]{{64}}", ref
        ):
            raise ValueError("Unpinned or foreign release image")
    if request.get("base") and not SHA.fullmatch(request["base"]):
        raise ValueError("Invalid deployed baseline")
    return request


def create(root):
    sha = os.environ["GITHUB_SHA"]
    now = dt.datetime.now(dt.timezone.utc)
    request = {
        "schema": 1, "repository": os.environ["GITHUB_REPOSITORY"], "sha": sha,
        "run_id": int(os.environ["GITHUB_RUN_ID"]), "attempt": int(os.environ["GITHUB_RUN_ATTEMPT"]),
        "created_at": now.isoformat(), "expires_at": (now + dt.timedelta(hours=24)).isoformat(),
        "images": dict(item.split("=", 1) for item in os.environ.get("IMAGE_REFS", "").split()),
        "base": os.environ.get("EXPECTED_BASE", ""), "visibility": "public",
        "reconcile": os.environ.get("RECONCILE_CONFIG") == "true",
        "files": {f: hashlib.sha256((root / f).read_bytes()).hexdigest() for f in FILES},
    }
    validate(request)
    manifest = os.environ.get("DISK_MANIFEST", "")
    import base64
    layers = base64.b64decode(manifest, validate=True)
    if request["images"] and not layers:
        raise ValueError("Measured disk manifest is required")
    with tarfile.open(root / "deployment.tar.gz", "w:gz") as archive:
        for name in FILES:
            archive.add(root / name, arcname=name, recursive=False)
        for name, value in {
            "request.json": json.dumps(request, sort_keys=True).encode(),
            "layers.json.gz": layers,
        }.items():
            entry = tarfile.TarInfo(name)
            entry.size = len(value)
            archive.addfile(entry, io.BytesIO(value))
    if (root / "deployment.tar.gz").stat().st_size > MAX_BUNDLE:
        raise ValueError("Release bundle too large")


def unpack(blob, directory):
    allowed = set(FILES) | {"request.json", "layers.json.gz"}
    total = 0
    with tarfile.open(fileobj=io.BytesIO(blob), mode="r:gz") as archive:
        seen = set()
        for member in archive:
            if member.name not in allowed or member.name in seen:
                raise ValueError("Unexpected or duplicate bundle paths")
            seen.add(member.name)
            total += member.size
            if not member.isfile() or total > MAX_BUNDLE:
                raise ValueError("Bundle contains links or exceeds extraction budget")
            output = directory / member.name
            output.parent.mkdir(parents=True, exist_ok=True)
            output.write_bytes(archive.extractfile(member).read())
            output.chmod(0o600)
        if seen != allowed:
            raise ValueError("Missing release bundle members")
    request = validate(json.loads((directory / "request.json").read_text()))
    for name, digest in request["files"].items():
        if hashlib.sha256((directory / name).read_bytes()).hexdigest() != digest:
            raise ValueError("Release checksum mismatch")
    return request


class Https:
    """Public endpoints only. No credentials or arbitrary download origins."""
    HOSTS = {"api.github.com", "github.com", "release-assets.githubusercontent.com"}

    def get(self, url, limit=MAX_BUNDLE):
        class Redirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(handler, req, fp, code, msg, headers, newurl):
                self.check(newurl)
                return super().redirect_request(req, fp, code, msg, headers, newurl)
        self.check(url)
        req = urllib.request.Request(url, headers={"User-Agent": "skinsyntax-pull-agent/1"})
        with urllib.request.build_opener(Redirect).open(req, timeout=30) as response:
            content = response.read(limit + 1)
        if len(content) > limit:
            raise ValueError("Response size limit exceeded")
        return content

    def check(self, url):
        parsed = urllib.parse.urlsplit(url)
        if parsed.scheme != "https" or parsed.hostname not in self.HOSTS or parsed.port not in (None, 443):
            raise ValueError("Untrusted download origin")
        if parsed.username or parsed.password:
            raise ValueError("Credentials in request URL")

    def api(self, path):
        return json.loads(self.get(f"https://api.github.com/repos/{REPOSITORY}/{path}"))


def verify_run(request, run, jobs, branch):
    if run.get("head_sha") != request["sha"] or run.get("head_branch") != "main" \
            or run.get("event") not in ("push", "workflow_dispatch") \
            or run.get("conclusion") != "success" or run.get("path") != WORKFLOW \
            or run.get("run_attempt") != request["attempt"] or run.get("id") != request["run_id"] \
            or run.get("repository", {}).get("full_name") != REPOSITORY:
        raise ValueError("Workflow run is not an approved successful main release")
    if branch.get("sha") != request["sha"]:
        raise ValueError("Superseded deployment request")
    required = {"Validate release commit / Validate source and deployment config",
                "Plan immutable release", "Check production deployment opt-in",
                "Publish signed deployment request"}
    successful = {job["name"] for job in jobs if job.get("conclusion") == "success"}
    required |= {"Build " + name for name in request["images"]}
    if request["images"]:
        required.add("Measure release disk budget")
    if not required <= successful:
        raise ValueError("Missing successful release gates")


def consume(state_dir, *, execute=False, http=None, run_command=subprocess.run):
    http = http or Https()
    candidates = []
    for release in http.api("releases?per_page=20"):
        match = re.fullmatch(r"deploy-(\d+)-(\d+)", release.get("tag_name", ""))
        if match and not release.get("draft"):
            candidates.append((tuple(map(int, match.groups())), release))
    if not candidates:
        return "no request"
    identity, release = max(candidates, key=lambda row: row[0])
    state_file = state_dir / "pull-request-state.json"
    previous = json.loads(state_file.read_text()) if state_file.exists() else {}
    if identity <= tuple(previous.get("identity", [0, 0])):
        return "already attempted"
    assets = {a["name"]: a["browser_download_url"] for a in release.get("assets", [])}
    tag = release["tag_name"]
    prefix = f"https://github.com/{REPOSITORY}/releases/download/{tag}/"
    for name in ("deployment.tar.gz", "deployment.sigstore.json"):
        if assets.get(name) != prefix + name:
            raise ValueError("Unexpected deployment asset")
    with tempfile.TemporaryDirectory(prefix="pull-", dir=state_dir) as temp:
        stage = Path(temp)
        bundle = stage / "deployment.tar.gz"
        bundle.write_bytes(http.get(assets["deployment.tar.gz"]))
        proof = stage / "deployment.sigstore.json"
        proof.write_bytes(http.get(assets["deployment.sigstore.json"]))
        request = unpack(bundle.read_bytes(), stage / "release")
        if identity != (request["run_id"], request["attempt"]):
            raise ValueError("Release tag differs from signed request")
        checked = run_command([
            "gh", "attestation", "verify", str(bundle), "--bundle", str(proof),
            "--repo", REPOSITORY, "--signer-workflow", f"{REPOSITORY}/{WORKFLOW}",
            "--source-ref", "refs/heads/main", "--source-digest", request["sha"],
            "--deny-self-hosted-runners",
        ], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, check=False, timeout=120)
        if checked.returncode:
            raise ValueError("Attestation verification failed")
        run_id, attempt = identity
        run = http.api(f"actions/runs/{run_id}")
        jobs, page = [], 1
        while True:
            part = http.api(f"actions/runs/{run_id}/attempts/{attempt}/jobs?per_page=100&page={page}")["jobs"]
            jobs.extend(part)
            if len(part) < 100:
                break
            page += 1
            if page > 10:
                raise ValueError("Unexpected job pagination")
        verify_run(request, run, jobs, http.api("commits/main"))
        if not execute:
            return "verified, execution disabled"
        # Consume before execution. A failed/rolled-back release needs a new run attempt.
        def record(status):
            pending = state_dir / "pull-request-state.tmp"
            pending.write_text(json.dumps({"identity": list(identity), "sha": request["sha"], "status": status}))
            pending.chmod(0o600)
            pending.replace(state_file)
        record("attempted")
        release_dir = stage / "release"
        args = ["/bin/bash", "/opt/skinsyntax-release-tools/deploy.sh",
                "--release-sha", request["sha"], "--compose-dir", str(release_dir),
                "--compose-overlay", str(release_dir / "docker-compose.images.prod.yml"),
                "--disk-manifest", str(release_dir / "layers.json.gz"),
                "--expected-registry-visibility", "public"]
        if request["base"]:
            args += ["--expected-base-sha", request["base"]]
        if request["reconcile"]:
            args += ["--reconcile-config"]
        for name, ref in sorted(request["images"].items()):
            args += ["--image", f"{KEYS[name]}={ref}"]
        # The installed, operator-reviewed driver controls timeouts and recovery.
        result = run_command(args, check=False)
        record("success" if result.returncode == 0 else "failed")
        if result.returncode:
            raise RuntimeError("Deployment failed, inspect host recovery journal")
        return "deployed"


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("mode", choices=("create", "poll"))
    parser.add_argument("--execute", action="store_true")
    parser.add_argument("--state-dir", type=Path, default=Path("/var/lib/skinsyntax-deploy"))
    args = parser.parse_args()
    if args.mode == "create":
        create(Path.cwd())
        return
    if not args.state_dir.is_dir() or args.state_dir.is_symlink():
        raise ValueError("Reviewed bootstrap directory required")
    with (args.state_dir / "pull-agent.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        print(consume(args.state_dir, execute=args.execute))


if __name__ == "__main__":
    main()
