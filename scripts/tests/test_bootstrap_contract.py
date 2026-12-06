"""Bootstrap must prove the legacy stack before committing local audit state."""
import hashlib
import os
import subprocess
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).resolve().parents[1] / "bootstrap-production-cicd.sh"
SERVICES = "caddy nginx php-backend ai-service search-worker voice-service redis mongodb chromadb neo4j".split()
HEAD, HASH, IMAGE = "a" * 40, "b" * 64, "sha256:" + "c" * 64


@unittest.skipIf(os.name == "nt", "Linux bootstrap contract")
class BootstrapContractTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        root = Path(temp.name)
        app = root / "app"
        app.mkdir()
        (app / ".env").write_text("FIXTURE=bootstrap-test\n")
        base = app / "docker-compose.yml"
        overlay = root / "operator.override.yml"
        base.write_text("services: {}\n")
        overlay.write_text("services: {}\n")
        self.overlay = overlay
        config = root / "deploy.conf"
        self.config = config
        self.interpolation = root / "smtp.env"
        self.interpolation.write_text("SMTP_PASS='fixture only'\n")
        self.interpolation.chmod(0o600)
        config.write_text(
            "SKINSYNTAX_COMPOSE_PROJECT=skinsyntax\nSKINSYNTAX_GHCR_VISIBILITY=public\n"
            f"SKINSYNTAX_EXPECTED_HEAD={HEAD}\nSKINSYNTAX_EXPECTED_TRACKED_CHANGES=0\n"
            f"SKINSYNTAX_EXPECTED_UNTRACKED_CHANGES=0\nSKINSYNTAX_EXPECTED_COMPOSE_CONTAINERS={len(SERVICES)}\n"
            f'SKINSYNTAX_PRODUCTION_COMPOSE_FILES=("{base}" "{overlay}")\n'
            f'SKINSYNTAX_EXTERNAL_OVERLAYS=("{overlay}")\n'
            f'SKINSYNTAX_EXTERNAL_OVERLAY_SHA256=({hashlib.sha256(overlay.read_bytes()).hexdigest()})\n'
        )
        self.state = root / "state"
        self.log = root / "docker.log"
        self.env = dict(os.environ, PATH=f"{root}:{os.environ['PATH']}",
                        SKINSYNTAX_APP_DIR=str(app), SKINSYNTAX_DEPLOY_CONFIG=str(config),
                        SKINSYNTAX_DEPLOY_STATE_DIR=str(self.state), TEST_HEAD=HEAD,
                        TEST_LABEL=f"{base},{overlay}", TEST_HASH=HASH, TEST_IMAGE=IMAGE,
                        TEST_LOG=str(self.log), TEST_SERVICES="\n".join(SERVICES))
        mocks = {
            "stat": 'if [[ $2 == "%a" ]]; then echo 600; else echo 0:644; fi',
            "git": '''case " $* " in
  *" rev-parse "*) echo "$TEST_HEAD";;
  *" symbolic-ref "*) echo main;;
  *" status "*) ;;
  *) exit 20;;
esac''',
            "docker": '''echo "$*" >> "$TEST_LOG"
case "$1" in
  compose)
    if [[ "$*" == *'config --format json'* ]]; then
      printf '{"services":{},"x-resolved-fixture":true}\\n'
      exit 0
    fi
    [[ "${!#}" == '*' ]] || { echo 'Compose --hash requires a service argument' >&2; exit 22; }
    [[ "$*" == *'-f - config --hash'* ]] || exit 23
    read -r model
    [[ "$model" == *'"x-resolved-fixture":true'* ]] || exit 24
    for s in $TEST_SERVICES; do echo "$s $TEST_HASH"; done;;
  ps)
    case "$*" in
      *"name="*) echo renderer;;
      *"compose.service="*) echo "${!#}" | sed 's/.*=//';;
      *) printf '%s\\n' "$TEST_SERVICES";;
    esac;;
  inspect)
    case "$3" in
      *"project.config_files"*) echo "$TEST_LABEL";;
      *"project.working_dir"*) echo "$SKINSYNTAX_APP_DIR";;
      *"config-hash"*) echo "$4 $TEST_HASH $TEST_IMAGE";;
      *"project"*) ;;
      *".Image"*) echo "$TEST_IMAGE";;
    esac;;
  image|system|volume) ;;
  *) exit 21;;
esac''',
        }
        for name, source in mocks.items():
            command = root / name
            command.write_text(f"#!/usr/bin/env bash\n{source}\n")
            command.chmod(0o700)

    def run_bootstrap(self, *args):
        return subprocess.run(["bash", str(SCRIPT), *args], env=self.env, text=True,
                              capture_output=True, check=False)

    def test_audit_only_then_save_exact_image_ids(self):
        audit = self.run_bootstrap("--audit-only")
        self.assertEqual(audit.returncode, 0, audit.stderr)
        self.assertIn("config --format json", self.log.read_text())
        self.assertIn("-f - config --hash *", self.log.read_text())
        self.assertFalse(self.state.exists())
        initialized = self.run_bootstrap()
        self.assertEqual(initialized.returncode, 0, initialized.stderr)
        self.assertIn(IMAGE, (self.state / "legacy-pins.yml").read_text())
        self.assertIn("legacy-bootstrap", (self.state / "current.env").read_text())
        self.assertNotIn("bootstrap-test", (self.state / "bootstrap-audit.txt").read_text())
        self.assertNotRegex(self.log.read_text(), r"(?m)(?: pull | up | build | prune )")
        self.assertNotEqual(self.run_bootstrap().returncode, 0)

    def test_checksum_drift_blocks_initialization(self):
        self.overlay.write_text("# changed\nservices: {}\n")
        result = self.run_bootstrap()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("checksum mismatch", result.stderr)
        self.assertFalse(self.state.exists())

    def configure_interpolation(self):
        digest = hashlib.sha256(self.interpolation.read_bytes()).hexdigest()
        with self.config.open("a") as config:
            config.write(f'SKINSYNTAX_INTERPOLATION_ENV_FILES=("{self.interpolation}")\n')
            config.write(f'SKINSYNTAX_INTERPOLATION_ENV_SHA256=({digest})\n')

    def test_original_interpolation_is_passed_and_checksum_locked(self):
        self.configure_interpolation()
        result = self.run_bootstrap()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn(f"--env-file {self.interpolation}", self.log.read_text())
        self.assertIn(str(self.interpolation), (self.state / "host-inputs.sha256").read_text())
        self.assertNotIn("fixture only", result.stdout + result.stderr)

    def test_interpolation_drift_stops_before_compose(self):
        self.configure_interpolation()
        self.interpolation.write_text("SMTP_PASS='changed fixture'\n")
        result = self.run_bootstrap()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("interpolation input checksum mismatch", result.stderr)
        self.assertFalse(self.log.exists())
        self.assertFalse(self.state.exists())

    def test_reviewed_new_environment_overlay_still_requires_exact_live_hash(self):
        new_overlay = self.config.parent / "runtime-environment.json"
        new_overlay.write_text('{"services":{}}\n')
        digest = hashlib.sha256(new_overlay.read_bytes()).hexdigest()
        with self.config.open("a") as config:
            config.write(f'SKINSYNTAX_PRODUCTION_COMPOSE_FILES+=("{new_overlay}")\n')
            config.write(f'SKINSYNTAX_EXTERNAL_OVERLAYS+=("{new_overlay}")\n')
            config.write(f'SKINSYNTAX_EXTERNAL_OVERLAY_SHA256+=({digest})\n')
        self.assertIn("does not appear", self.run_bootstrap().stderr)
        with self.config.open("a") as config:
            config.write(f'SKINSYNTAX_BOOTSTRAP_NEW_OVERLAYS=("{new_overlay}")\n')
        self.assertEqual(self.run_bootstrap("--audit-only").returncode, 0)
        # The expected hash in the rendered-model mock remains different from
        # the container label: approving an overlay cannot bypass this gate.
        docker_mock = self.config.parent / "docker"
        docker_mock.write_text(docker_mock.read_text().replace('echo "$s $TEST_HASH"', 'echo "$s ' + 'd' * 64 + '"'))
        result = self.run_bootstrap()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("legacy configuration differs", result.stderr)
        self.assertFalse(self.state.exists())
