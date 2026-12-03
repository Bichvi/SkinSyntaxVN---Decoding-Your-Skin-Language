"""Exercise the admin preflight and saved-policy verification without GitHub writes."""
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]


@unittest.skipIf(os.name == "nt", "Requires Linux shell")
class MainProtectionTest(unittest.TestCase):
    def invoke(self, admin, retained):
        with tempfile.TemporaryDirectory() as folder:
            directory = Path(folder)
            calls = directory / "calls"
            stub = directory / "gh"
            stub.write_text("""#!/usr/bin/env python3
import os, pathlib, sys
args = sys.argv[1:]
with pathlib.Path(os.environ['GH_CALLS']).open('a') as log:
    log.write(' '.join(args[:4]) + '\\n')
if args[0] == 'auth':
    pass
elif '--method' in args:
    sys.stdin.read()
elif args[1].endswith('/protection'):
    print(os.environ['RETAINED'])
else:
    print(os.environ['IS_ADMIN'])
""")
            stub.chmod(0o700)
            result = subprocess.run(
                ["bash", "scripts/configure-main-protection.sh", "example/repo"],
                cwd=ROOT, capture_output=True, text=True,
                env=dict(os.environ, PATH=f"{directory}:{os.environ['PATH']}",
                         GH_CALLS=str(calls), IS_ADMIN=admin, RETAINED=retained),
            )
            return result, calls.read_text()

    def test_non_admin_never_attempts_write(self):
        result, calls = self.invoke("false", "true")
        self.assertNotEqual(result.returncode, 0)
        self.assertNotIn("PUT", calls)

    def test_missing_required_check_cannot_report_success(self):
        result, calls = self.invoke("true", "false")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("PUT", calls)
        self.assertIn("did not retain", result.stderr)

    def test_policy_is_read_back_after_write(self):
        result, calls = self.invoke("true", "true")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("Verified", result.stdout)
        self.assertIn("api repos/example/repo/branches/main/protection", calls)
