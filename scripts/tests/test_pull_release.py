import copy
import datetime as dt
import io
import json
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "scripts"))
import pull_release as agent


class HttpFixture:
    def __init__(self, blob, request):
        self.request = request
        tag = f"deploy-{request['run_id']}-{request['attempt']}"
        prefix = f"https://github.com/{agent.REPOSITORY}/releases/download/{tag}/"
        self.releases = [{"tag_name": tag, "draft": False, "assets": [
            {"name": n, "browser_download_url": prefix + n}
            for n in ("deployment.tar.gz", "deployment.sigstore.json")]}]
        self.blob = blob
        self.run = {"id": request["run_id"], "run_attempt": request["attempt"],
                    "head_branch": "main", "head_sha": request["sha"],
                    "event": "push", "path": agent.WORKFLOW, "conclusion": "success",
                    "repository": {"full_name": agent.REPOSITORY}}
        names = ["Validate release commit / Validate source and deployment config",
                 "Plan immutable release", "Check production deployment opt-in",
                 "Publish signed deployment request", "Build php", "Measure release disk budget"]
        self.jobs = [{"name": name, "conclusion": "success"} for name in names]

    def get(self, url):
        return self.blob if url.endswith(".tar.gz") else b"fixture-proof"

    def api(self, path):
        if path.startswith("releases"):
            return self.releases
        if "/jobs?" in path:
            return {"jobs": self.jobs}
        if path == "commits/main":
            return {"sha": self.request["sha"]}
        return self.run


@unittest.skipIf(sys.platform == "win32", "Linux flock host")
class PullReleaseTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        now = dt.datetime.now(dt.timezone.utc)
        import hashlib
        content = b"fixture-data"
        self.request = {
            "schema": 1, "repository": agent.REPOSITORY, "sha": "a" * 40,
            "run_id": 123, "attempt": 1, "created_at": now.isoformat(),
            "expires_at": (now + dt.timedelta(hours=1)).isoformat(),
            "images": {"php": "ghcr.io/bichvi/skinsyntax-php:sha-" + "a"*40 + "@sha256:"+"b"*64},
            "reconcile": False, "visibility": "public", "base": "",
            "files": {name: hashlib.sha256(content).hexdigest() for name in agent.FILES},
        }
        self.calls = []

    def blob(self, request=None, extra=None):
        stream = io.BytesIO()
        with tarfile.open(fileobj=stream, mode="w:gz") as archive:
            files = {name: b"fixture-data" for name in agent.FILES}
            files.update({"request.json": json.dumps(request or self.request).encode(),
                          "layers.json.gz": b"fixture"})
            for name, content in files.items():
                info = tarfile.TarInfo(name)
                info.size = len(content)
                archive.addfile(info, io.BytesIO(content))
            if extra:
                archive.addfile(extra, io.BytesIO(b""))
        return stream.getvalue()

    def command(self, args, **kwargs):
        self.calls.append(args)
        return subprocess.CompletedProcess(args, 0)

    def consume(self, http=None, execute=False, command=None):
        return agent.consume(self.root, execute=execute, http=http or HttpFixture(self.blob(), self.request),
                             run_command=command or self.command)

    def test_default_checks_signed_source_without_deploying(self):
        self.assertEqual(self.consume(), "verified, execution disabled")
        self.assertEqual(len(self.calls), 1)
        command = self.calls[0]
        for flag in ["--bundle", "--source-ref", "--source-digest", "--deny-self-hosted-runners",
                     "--signer-workflow"]:
            self.assertIn(flag, command)
        self.assertFalse((self.root / "pull-request-state.json").exists())

    def test_success_consumes_once_with_fixed_driver_and_digest(self):
        self.assertEqual(self.consume(execute=True), "deployed")
        self.assertEqual(self.calls[1][:2], ["/bin/bash", "/opt/skinsyntax-release-tools/deploy.sh"])
        self.assertIn("PHP_IMAGE=" + self.request["images"]["php"], self.calls[1])
        self.assertEqual(self.consume(execute=True), "already attempted")
        self.assertEqual(len(self.calls), 2)

    def test_failed_signature_never_reaches_deployment(self):
        with self.assertRaisesRegex(ValueError, "Attestation"):
            self.consume(execute=True, command=lambda a, **k: subprocess.CompletedProcess(a, 1))
        self.assertFalse((self.root / "pull-request-state.json").exists())

    def test_signature_timeout_never_runs_driver_or_consumes_request(self):
        def stalled_verifier(args, **kwargs):
            self.calls.append(args)
            raise subprocess.TimeoutExpired(args, kwargs["timeout"])

        with self.assertRaises(subprocess.TimeoutExpired):
            self.consume(execute=True, command=stalled_verifier)
        self.assertEqual(len(self.calls), 1)
        self.assertEqual(self.calls[0][0], "gh")
        self.assertFalse((self.root / "pull-request-state.json").exists())

    def test_failed_deploy_records_failure_and_refuses_replay(self):
        def fail_deploy(args, **kwargs):
            return subprocess.CompletedProcess(args, 0 if args[0] == "gh" else 1)
        with self.assertRaises(RuntimeError):
            self.consume(execute=True, command=fail_deploy)
        self.assertEqual(json.loads((self.root / "pull-request-state.json").read_text())["status"], "failed")
        self.assertEqual(self.consume(execute=True), "already attempted")

    def test_missing_ci_and_wrong_branch_event_or_repository_block(self):
        for field, value in [("head_branch", "dev"), ("event", "pull_request"),
                             ("path", "untrusted.yml"), ("conclusion", "failure"),
                             ("repository", {"full_name": "attacker/repo"})]:
            http = HttpFixture(self.blob(), self.request)
            http.run[field] = value
            with self.subTest(field=field), self.assertRaises(ValueError):
                self.consume(http=http, execute=True)
        http = HttpFixture(self.blob(), self.request)
        http.jobs[0]["conclusion"] = "failure"
        with self.assertRaises(ValueError):
            self.consume(http=http)

    def test_expired_foreign_unpinned_and_malformed_requests(self):
        for field, value in [("repository", "attacker/repo"), ("visibility", "private"),
                             ("images", {"php": "ghcr.io/bichvi/skinsyntax-php:latest"}),
                             ("run_id", True), ("base", "bad")]:
            bad = dict(self.request, **{field: value})
            with self.subTest(field=field), self.assertRaises(ValueError):
                agent.validate(bad)
        bad = dict(self.request, expires_at=self.request["created_at"])
        with self.assertRaises(ValueError):
            agent.validate(bad)

    def test_path_traversal_links_duplicates_and_checksum_are_denied(self):
        for name, kind in [("../outside", tarfile.REGTYPE), ("scripts/deploy.sh", tarfile.REGTYPE),
                           ("evil", tarfile.SYMTYPE)]:
            extra = tarfile.TarInfo(name)
            extra.type = kind
            with self.subTest(name=name), self.assertRaises(ValueError):
                agent.unpack(self.blob(extra=extra), self.root / "unpack")
        bad = copy.deepcopy(self.request)
        bad["files"]["scripts/deploy.sh"] = "0" * 64
        with self.assertRaisesRegex(ValueError, "checksum"):
            agent.unpack(self.blob(bad), self.root / "unpack")

    def test_redirect_and_asset_urls_are_allowlisted(self):
        for url in ["http://github.com/x", "https://evil.example/x",
                    "https://github.com@evil.example/x", "https://github.com:444/x"]:
            with self.subTest(url=url), self.assertRaises(ValueError):
                agent.Https().check(url)
        http = HttpFixture(self.blob(), self.request)
        http.releases[0]["assets"][0]["browser_download_url"] = "https://evil.example/payload"
        with self.assertRaises(ValueError):
            self.consume(http=http)

    def test_superseded_commit_wrong_attempt_and_pending_publish_block(self):
        http = HttpFixture(self.blob(), self.request)
        with self.assertRaisesRegex(ValueError, "Superseded"):
            agent.verify_run(self.request, http.run, http.jobs, {"sha": "c" * 40})
        for field, value in [("run_attempt", 2), ("conclusion", None), ("head_sha", "c" * 40)]:
            with self.subTest(field=field), self.assertRaises(ValueError):
                self.consume(http=type("Pending", (HttpFixture,), {
                    "api": lambda obj, path: dict(http.run, **{field: value})
                    if path == "actions/runs/123" else HttpFixture.api(obj, path)
                })(self.blob(), self.request))

    def test_expansion_budget_and_missing_members_fail_closed(self):
        stream = io.BytesIO()
        with tarfile.open(fileobj=stream, mode="w:gz") as archive:
            member = tarfile.TarInfo("request.json")
            member.size = agent.MAX_BUNDLE + 1
            archive.addfile(member, io.BytesIO(b"x" * member.size))
        with self.assertRaisesRegex(ValueError, "budget"):
            agent.unpack(stream.getvalue(), self.root / "large")
        with self.assertRaisesRegex(ValueError, "Missing"):
            empty = io.BytesIO()
            with tarfile.open(fileobj=empty, mode="w:gz"):
                pass
            agent.unpack(empty.getvalue(), self.root / "empty")

    def test_bundle_creator_roundtrip_preserves_measured_layers(self):
        import base64
        import gzip
        for name in agent.FILES:
            dest = self.root / name
            dest.parent.mkdir(exist_ok=True, parents=True)
            dest.write_text("fixture-content")
        layers = gzip.compress(b"{}")
        environment = {"GITHUB_SHA": self.request["sha"], "GITHUB_REPOSITORY": agent.REPOSITORY,
                       "GITHUB_RUN_ID": "123", "GITHUB_RUN_ATTEMPT": "1",
                       "IMAGE_REFS": "php=" + self.request["images"]["php"],
                       "DISK_MANIFEST": base64.b64encode(layers).decode(), "RECONCILE_CONFIG": "false"}
        with patch.dict(agent.os.environ, environment, clear=True):
            agent.create(self.root)
        unpacked = self.root / "roundtrip"
        request = agent.unpack((self.root / "deployment.tar.gz").read_bytes(), unpacked)
        self.assertEqual(request["images"], self.request["images"])
        self.assertEqual((unpacked / "layers.json.gz").read_bytes(), layers)
