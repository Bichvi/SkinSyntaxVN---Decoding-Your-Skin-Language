import copy
import os
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from preserve_runtime_environment import overlay, save, serialize


class RuntimeEnvironmentTest(unittest.TestCase):
    def setUp(self):
        self.config = {"services": {"ai-service": {"environment": {
            "LIVEKIT_URL": "new", "SMTP_PASS": "fixture$$literal", "REMOVED": "old"}}}}
        self.live = {"Config": {"Labels": {"com.docker.compose.project": "skinsyntax",
                                          "com.docker.compose.service": "ai-service"},
                                "Env": ["LIVEKIT_URL=current", "SMTP_PASS=fixture$literal"]}}

    def test_preserves_current_values_and_literal_dollars_without_replacing_env(self):
        value, changes = overlay(self.config, [self.live])
        self.assertEqual(changes, {"ai-service": ["LIVEKIT_URL", "REMOVED"]})
        self.assertEqual(value, {"services": {"ai-service": {"environment": {
            "LIVEKIT_URL": "current", "SMTP_PASS": "fixture$$literal"}}}})
        self.assertIn('environment: !override {', serialize(value))
        self.assertIn('env_file: !reset []', serialize(value))
        self.assertNotIn('REMOVED', serialize(value))
        self.assertEqual(self.config["services"]["ai-service"]["environment"]["LIVEKIT_URL"], "new")

    def test_duplicate_or_foreign_container_rejected(self):
        with self.assertRaises(ValueError):
            overlay(self.config, [self.live, self.live])
        foreign = copy.deepcopy(self.live)
        foreign["Config"]["Labels"]["com.docker.compose.project"] = "other"
        with self.assertRaises(ValueError):
            overlay(self.config, [foreign])

    def test_removed_runtime_keys_survive_and_image_defaults_stay_inherited(self):
        self.live["Image"] = "fixture-image"
        self.live["Config"]["Env"] += ["OLD_RUNTIME_KEY=keep", "PATH=image-default"]
        value, changes = overlay(self.config, [self.live], {"fixture-image": {"PATH": "image-default"}})
        env = value["services"]["ai-service"]["environment"]
        self.assertEqual(env["OLD_RUNTIME_KEY"], "keep")
        self.assertNotIn("PATH", env)
        self.assertIn("OLD_RUNTIME_KEY", changes["ai-service"])

    def test_unprivileged_snapshot_write_is_rejected_without_creating_file(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / "forbidden.json"
            with patch("preserve_runtime_environment.os.geteuid", return_value=1000, create=True):
                with self.assertRaisesRegex(ValueError, "requires root"):
                    save(path, {"services": {}})
            self.assertFalse(path.exists())

    @unittest.skipUnless(os.name != "nt" and os.geteuid() == 0, "Requires real Linux root; CI also runs this suite in an isolated root container")
    def test_private_no_clobber_snapshot(self):
        with tempfile.TemporaryDirectory() as folder:
            parent = Path(folder)
            parent.chmod(0o700)
            path = parent / "runtime.json"
            save(path, {"services": {}})
            self.assertEqual(path.stat().st_mode & 0o777, 0o600)
            with self.assertRaises(FileExistsError):
                save(path, {"changed": True})
            parent.chmod(0o755)
            with self.assertRaises(ValueError):
                save(parent / "other.json", {})
