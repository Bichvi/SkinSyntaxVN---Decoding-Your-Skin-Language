import base64
import json
import os
import shlex
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


@unittest.skipIf(os.name == "nt", "Linux SSM dispatcher contract")
class SsmReleasePayloadTest(unittest.TestCase):
    def test_posix_wrapper_and_host_recovery(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            payload_path = root / "ssm.json"
            mocks = {
                "jq": 'import json, sys\nprint(json.dumps({"commands": [sys.argv[4]]}))',
                "aws": """
import os, pathlib, sys
if sys.argv[2] == "send-command":
    path = sys.argv[sys.argv.index("--parameters") + 1].removeprefix("file://")
    pathlib.Path(os.environ["TEST_PAYLOAD"]).write_bytes(pathlib.Path(path).read_bytes())
    print("mock-command-id")
elif sys.argv[2] == "get-command-invocation":
    print("Success")
else:
    raise SystemExit(2)
""",
            }
            for name, content in mocks.items():
                stub = root / name
                stub.write_text(f"#!/usr/bin/env python3\n{content}\n")
                stub.chmod(0o700)
            sha = "a" * 40
            ref = f"ghcr.io/test/skinsyntax-php:sha-{sha}@sha256:{'b' * 64}"
            env = dict(os.environ, PATH=f"{root}:{os.environ['PATH']}",
                       TEST_PAYLOAD=str(payload_path), GITHUB_SHA=sha,
                       GITHUB_REPOSITORY="example/repo", GITHUB_RUN_ID="42", GITHUB_RUN_ATTEMPT="1",
                       EC2_INSTANCE_ID="i-0123456789", PRODUCTION_URL="https://example.invalid",
                       PRODUCTION_APP_DIR="/opt/test-app", GHCR_VISIBILITY="public",
                       HAS_IMAGES="true", IMAGE_REFS=f"php={ref}", DISK_MANIFEST="aGVsbG8=",
                       EXPECTED_BASE="", RECONCILE_CONFIG="false")
            result = subprocess.run(["bash", "scripts/send-production-release.sh"], cwd=ROOT,
                                    env=env, text=True, capture_output=True, check=False)
            self.assertEqual(result.returncode, 0, result.stderr)
            command, = json.loads(payload_path.read_text())["commands"]
            subprocess.run(["sh", "-n"], input=command, text=True, check=True)
            tokens = shlex.split(command)
            self.assertEqual(tokens[:2], ["printf", "%s"])
            remote = base64.b64decode(tokens[2]).decode()
            subprocess.run(["bash", "-n"], input=remote, text=True, check=True)
            self.assertIn("systemd-run --quiet --wait", remote)
            self.assertIn("--recover-only", remote)
            self.assertIn("sha256sum --status -c release.sha256", remote)
            self.assertIn(ref, remote)
