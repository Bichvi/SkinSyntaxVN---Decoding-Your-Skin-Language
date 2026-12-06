"""Exercise the actual workflow conditions and opt-in shell without cloud access."""
from __future__ import annotations

import ast
import itertools
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import unittest


ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = (ROOT / ".github/workflows/production-release.yml").read_text(encoding="utf-8")


def job(name: str) -> str:
    match = re.search(rf"^  {name}:\n(.*?)(?=^  [\w-]+:|\Z)", WORKFLOW, re.M | re.S)
    if not match:
        raise AssertionError(f"Missing job {name}")
    return match.group(1)


def condition(name: str, context: dict[str, object]) -> bool:
    match = re.search(r"^    if: >-\n((?:      .+\n)+)", job(name), re.M)
    if not match:
        raise AssertionError(f"Missing explicit condition on {name}")
    expression = " ".join(line.strip() for line in match.group(1).splitlines())
    expression = expression.replace("!cancelled()", repr(not context.get("cancelled", False)))
    expression = re.sub(r"\b(?:needs|github|inputs)\.[\w.]+", lambda m: repr(context.get(m[0], "")), expression)
    expression = expression.replace("always()", "True").replace("&&", " and ").replace("||", " or ")
    expression = re.sub(r"\btrue\b", "True", expression)
    expression = re.sub(r"\bfalse\b", "False", expression)

    def evaluate(node: ast.AST) -> object:
        if isinstance(node, ast.Constant):
            return node.value
        if isinstance(node, ast.BoolOp):
            values = [bool(evaluate(value)) for value in node.values]
            return all(values) if isinstance(node.op, ast.And) else any(values)
        if isinstance(node, ast.Compare) and len(node.ops) == 1 and isinstance(node.ops[0], ast.Eq):
            left, right = evaluate(node.left), evaluate(node.comparators[0])
            # Actions compares strings without case sensitivity. Gate outputs
            # are canonical lower-case; the shell enforces exact opt-in input.
            return left.casefold() == right.casefold() if isinstance(left, str) and isinstance(right, str) else left == right
        raise AssertionError(f"Unsupported policy expression: {ast.dump(node)}")

    return bool(evaluate(ast.parse(expression.strip(), mode="eval").body))


class ReleasePolicyTest(unittest.TestCase):
    def context(self, **overrides: object) -> dict[str, object]:
        result = {
            "github.ref": "refs/heads/main", "github.event_name": "push",
            "inputs.deploy": False, "needs.validate.result": "success",
            "needs.plan.result": "success", "needs.build.result": "success",
            "needs.measure.result": "success",
            "needs.plan.outputs.has_images": "true", "needs.plan.outputs.reconcile_config": "false",
            "needs.authorize.result": "success", "needs.authorize.outputs.enabled": "false",
            "needs.authorize.outputs.transport": "ssm",
        }
        result.update(overrides)
        return result

    def test_deploy_truth_table(self) -> None:
        cases = 0
        for event, ref, request, enabled, validation, build in itertools.product(
            ("push", "workflow_dispatch", "pull_request"),
            ("refs/heads/main", "refs/heads/dev", "refs/tags/main"),
            (False, True), ("", "false", "true"),
            ("success", "failure", "cancelled"), ("success", "failure", "skipped"),
        ):
            context = self.context(**{
                "github.event_name": event, "github.ref": ref, "inputs.deploy": request,
                "needs.authorize.outputs.enabled": enabled,
                "needs.validate.result": validation, "needs.build.result": build,
            })
            expected = (
                ref == "refs/heads/main" and (event == "push" or (event == "workflow_dispatch" and request))
                and enabled == "true" and validation == "success" and build in ("success", "skipped")
            )
            with self.subTest(context=context):
                self.assertEqual(condition("deploy", context), expected)
                self.assertEqual(condition("authorize", context), (
                    ref == "refs/heads/main" and (event == "push" or (event == "workflow_dispatch" and request))
                    and validation == "success" and build in ("success", "skipped")
                ))
            cases += 1
        self.assertEqual(cases, 486)

    def test_failed_or_missing_authorization_and_empty_release_skip(self) -> None:
        cancelled = self.context(**{"cancelled": True, "needs.authorize.outputs.enabled": "true"})
        self.assertFalse(condition("deploy", cancelled))
        self.assertFalse(condition("authorize", cancelled))
        for result in ("skipped", "failure", "cancelled", ""):
            self.assertFalse(condition("deploy", self.context(**{
                "needs.authorize.result": result, "needs.authorize.outputs.enabled": "true",
            })))
        self.assertFalse(condition("deploy", self.context(**{
            "needs.plan.result": "failure", "needs.authorize.outputs.enabled": "true",
        })))
        self.assertFalse(condition("deploy", self.context(**{
            "needs.measure.result": "failure", "needs.authorize.outputs.enabled": "true",
        })))
        self.assertFalse(condition("deploy", self.context(**{
            "needs.plan.outputs.has_images": "false", "needs.authorize.outputs.enabled": "true",
        })))
        self.assertTrue(condition("deploy", self.context(**{
            "needs.plan.outputs.has_images": "false", "needs.plan.outputs.reconcile_config": "true",
            "needs.build.result": "skipped", "needs.authorize.outputs.enabled": "true",
        })))

    def test_pull_and_ssm_are_mutually_exclusive_and_share_all_gates(self):
        for transport in ("pull", "ssm", "", "untrusted"):
            for enabled in ("false", "true"):
                context = self.context(**{"needs.authorize.outputs.enabled": enabled,
                                          "needs.authorize.outputs.transport": transport})
                self.assertEqual(condition("publish_pull", context), enabled == "true" and transport == "pull")
                self.assertEqual(condition("deploy", context), enabled == "true" and transport == "ssm")
        context = self.context(**{"needs.authorize.outputs.enabled": "true",
                                  "needs.authorize.outputs.transport": "pull"})
        for field in ("needs.validate.result", "needs.plan.result", "needs.build.result",
                      "needs.measure.result", "needs.authorize.result"):
            with self.subTest(field=field):
                self.assertFalse(condition("publish_pull", dict(context, **{field: "failure"})))
        self.assertFalse(condition("publish_pull", dict(context, **{"github.ref": "refs/heads/dev"})))
        self.assertIn("vars.PRODUCTION_DEPLOY_TRANSPORT || 'pull'", job("authorize"))
        self.assertIn("environment: production", job("publish_pull"))
        self.assertNotIn("aws-actions/configure-aws-credentials", job("publish_pull"))

    def test_build_only_dispatch_does_not_enter_environment(self) -> None:
        self.assertFalse(condition("authorize", self.context(**{"github.event_name": "workflow_dispatch"})))
        self.assertTrue(condition("authorize", self.context()))
        self.assertIn("    environment: production\n", job("authorize"))
        self.assertNotIn("id-token: write", job("authorize"))
        self.assertIn("    environment: production\n", job("deploy"))

    def test_opt_in_shell_is_exact_and_default_closed(self) -> None:
        shell = shutil.which("bash") if os.name != "nt" else "C:/Program Files/Git/bin/bash.exe"
        script = re.search(r"        run: \|\n((?:          .+\n|\n)+)", job("authorize"))
        self.assertIsNotNone(script)
        source = "\n".join(line[10:] for line in script.group(1).splitlines())
        for value in (None, "", "false", "FALSE", "True", "TRUE", "1", "true ", " true", "true"):
            with self.subTest(value=value), tempfile.TemporaryDirectory() as folder:
                output = Path(folder) / "output"
                environment = dict(os.environ, GITHUB_OUTPUT=str(output), PRODUCTION_DEPLOY_TRANSPORT="pull")
                environment.pop("PRODUCTION_DEPLOY_ENABLED", None)
                if value is not None:
                    environment["PRODUCTION_DEPLOY_ENABLED"] = value
                result = subprocess.run([shell, "-c", source], env=environment, capture_output=True, text=True)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(output.read_text().splitlines(), [
                    f"enabled={'true' if value == 'true' else 'false'}", "transport=pull"])

    def test_flag_is_rechecked_before_aws_credentials(self) -> None:
        deploy = job("deploy")
        self.assertIn("PRODUCTION_DEPLOY_ENABLED: ${{ vars.PRODUCTION_DEPLOY_ENABLED }}", deploy)
        script = re.search(r"        run: \|\n((?:          .+\n|\n)+)", deploy)
        self.assertIsNotNone(script)
        source = "\n".join(line[10:] for line in script.group(1).splitlines())
        shell = shutil.which("bash") if os.name != "nt" else "C:/Program Files/Git/bin/bash.exe"
        for flag in ("", "false", "true"):
            env = dict(os.environ, PRODUCTION_DEPLOY_ENABLED=flag, AWS_REGION="test-region",
                       AWS_ROLE_ARN="test-role", EC2_INSTANCE_ID="test-instance",
                       PRODUCTION_URL="https://example.invalid", PRODUCTION_APP_DIR="/test/app",
                       GHCR_VISIBILITY="public", REPOSITORY_PRIVATE="false")
            result = subprocess.run([shell, "-c", source], env=env, capture_output=True, text=True)
            self.assertEqual(result.returncode == 0, flag == "true")
        self.assertLess(deploy.index("[[ ${PRODUCTION_DEPLOY_ENABLED:-} == true ]]"),
                        deploy.index("uses: aws-actions/configure-aws-credentials@"))


if __name__ == "__main__":
    unittest.main()
