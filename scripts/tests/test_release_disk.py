import copy
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from release_disk import requirements
from validate_production_compose import compare


def layer(diff, blob, size):
    return [f"sha256:{diff * 64}", f"sha256:{blob * 64}", size, 2 * size]


class ReleaseDiskTest(unittest.TestCase):
    def test_deduplicates_and_excludes_stopped_and_already_present_layers(self):
        shared, first, second, stopped = (layer(char, char, size)
                                          for char, size in zip("abcd", (10, 20, 30, 40)))
        images = {"first": [shared, first], "second": [shared, second], "stopped": [stopped]}
        self.assertEqual(requirements(images, ["first", "second", "first"], []), (60, 120))
        self.assertEqual(requirements(images, ["first", "second"], [[shared[0], first[0]]]),
                         (30, 60))

    def test_does_not_reuse_a_diff_id_with_a_different_parent(self):
        base, other, child = (layer(char, char, size)
                              for char, size in zip("abc", (10, 12, 20)))
        self.assertEqual(requirements({"app": [base, child]}, ["app"],
                                      [[other[0], child[0]], [base[0]]]), (20, 40))
        with self.assertRaises(ValueError):
            requirements({}, ["app"], [])


class ComposeCompatibilityTest(unittest.TestCase):
    def test_security_process_and_fpm_identity_drift_are_blocked(self):
        for field, value in {"user": "82:82", "group_add": ["82"], "entrypoint": ["php-fpm"],
                             "healthcheck": {"disable": True}, "privileged": True,
                             "security_opt": ["no-new-privileges:true"],
                             "read_only": True, "stop_grace_period": "60s"}.items():
            old = {"name": "skinsyntax", "services": {"php-backend": {}}, "volumes": {}}
            candidate = copy.deepcopy(old)
            candidate["services"]["php-backend"].update(image="ghcr.io/example/php", **{field: value})
            with self.subTest(field=field):
                self.assertEqual(compare(old, candidate, ["php-backend"]),
                                 [f"php-backend: {field} changed"])

    def test_only_known_code_mounts_can_disappear(self):
        old = {"name": "skinsyntax", "services": {"php-backend": {
            "volumes": [{"type": "bind", "target": "/var/www/html"},
                        {"type": "volume", "target": "/var/lib/php/sessions", "source": "sessions"}],
            "environment": {"OAUTH_SETTING": "fixture"},
        }}, "volumes": {"sessions": {"name": "skinsyntax-php-sessions"}}}
        candidate = copy.deepcopy(old)
        php = candidate["services"]["php-backend"]
        php["image"] = "ghcr.io/example/skinsyntax-php@sha256:" + "a" * 64
        del php["volumes"][0]
        self.assertEqual(compare(old, candidate, ["php-backend"]), [])
        php["environment"]["OAUTH_SETTING"] = "changed-fixture"
        candidate["volumes"]["sessions"]["name"] = "new-sessions"
        self.assertEqual(compare(old, candidate, ["php-backend"]),
                         ["php-backend: environment changed",
                          "php-backend: named volume changed at /var/lib/php/sessions"])
