from __future__ import annotations

import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


SCRIPT = Path(__file__).parents[1] / "render_ssm_env.py"


class RenderSsmEnvTest(unittest.TestCase):
    def run_renderer(self, parameters: list[dict[str, str]]) -> tuple[subprocess.CompletedProcess[str], Path]:
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        root = Path(temp.name)
        payload = root / "payload.json"
        target = root / ".env"
        payload.write_text(json.dumps({"Parameters": parameters}), encoding="utf-8")
        result = subprocess.run(
            [sys.executable, str(SCRIPT), str(payload), str(target), "/skinsyntax/production/env"],
            capture_output=True,
            text=True,
            check=False,
        )
        return result, target

    def test_renders_sorted_quoted_values_without_printing_secrets(self) -> None:
        parameters = [
            {"Name": "/skinsyntax/production/env/NEO4J_PASSWORD", "Value": "s3cret value"},
            {"Name": "/skinsyntax/production/env/MONGO_URI", "Value": "mongodb+srv://hidden"},
            {"Name": "/skinsyntax/production/env/APP_URL", "Value": "https://skinsyntaxvn.app"},
        ]
        result, target = self.run_renderer(parameters)
        self.assertEqual(result.returncode, 0, result.stderr)
        content = target.read_text(encoding="utf-8")
        self.assertEqual(content.splitlines()[0], 'APP_URL="https://skinsyntaxvn.app"')
        self.assertIn('NEO4J_PASSWORD="s3cret value"', content)
        self.assertNotIn("s3cret value", result.stdout)

    def test_rejects_nested_or_missing_parameters(self) -> None:
        parameters = [
            {"Name": "/skinsyntax/production/env/NESTED/KEY", "Value": "bad"},
            {"Name": "/skinsyntax/production/env/APP_URL", "Value": "https://example.invalid"},
        ]
        result, target = self.run_renderer(parameters)
        self.assertNotEqual(result.returncode, 0)
        self.assertFalse(target.exists())


if __name__ == "__main__":
    unittest.main()
