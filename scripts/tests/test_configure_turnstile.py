import os
from pathlib import Path
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from configure_turnstile import configure, presence


class ConfigureTurnstileTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.path = Path(self.temp.name) / ".env"
        self.path.write_bytes(b"EXISTING_FIXTURE=unchanged\n")
        self.path.chmod(0o640)
        self.keys = iter(("0x4" + "s" * 25, "0x4" + "k" * 35))

    def prompt(self, _label):
        return next(self.keys)

    def test_names_only_audit_does_not_prompt_or_write(self):
        before = self.path.read_bytes()
        self.assertFalse(any(configure(self.path, prompt=lambda _: self.fail("Unexpected prompt")).values()))
        self.assertEqual(self.path.read_bytes(), before)
        self.assertTrue(presence(b"export TURNSTILE_SITE_KEY=fixture\n")["TURNSTILE_SITE_KEY"])

    def test_apply_preserves_existing_bytes_owner_and_permissions(self):
        before = self.path.stat()
        self.assertTrue(all(configure(self.path, apply=True, prompt=self.prompt).values()))
        self.assertTrue(self.path.read_bytes().startswith(b"EXISTING_FIXTURE=unchanged\n"))
        self.assertIn(b"TURNSTILE_HOSTNAMES=skinsyntaxvn.app,www.skinsyntaxvn.app\n", self.path.read_bytes())
        after = self.path.stat()
        self.assertEqual((before.st_ino, before.st_uid, before.st_gid, before.st_mode),
                         (after.st_ino, after.st_uid, after.st_gid, after.st_mode))

    def test_existing_setting_even_empty_is_never_overwritten(self):
        self.path.write_bytes(b"TURNSTILE_SECRET_KEY=\n")
        with self.assertRaises(ValueError):
            configure(self.path, apply=True, prompt=lambda _: self.fail("Unexpected prompt"))
        self.assertEqual(self.path.read_bytes(), b"TURNSTILE_SECRET_KEY=\n")

    def test_crlf_and_missing_final_newline(self):
        self.path.write_bytes(b"FIRST=fixture\r\nLAST=fixture")
        configure(self.path, apply=True, prompt=self.prompt)
        self.assertIn(b"LAST=fixture\r\nTURNSTILE_SITE_KEY=", self.path.read_bytes())
        self.assertNotIn(b"\n", self.path.read_bytes().replace(b"\r\n", b""))

    def test_invalid_input_and_symlinks_cannot_modify_target(self):
        before = self.path.read_bytes()
        for value in ("short", "key\nINJECTED=bad", "1x" + "0" * 25):
            with self.subTest(value=value), self.assertRaises(ValueError):
                configure(self.path, apply=True, prompt=lambda _: value)
            self.assertEqual(self.path.read_bytes(), before)
        link = self.path.parent / "link"
        link.symlink_to(self.path)
        with self.assertRaises(OSError):
            configure(link, apply=True, prompt=self.prompt)

    def test_concurrent_change_is_preserved_and_append_refused(self):
        def changed(_label):
            self.path.write_bytes(b"OTHER_WRITER=keep\n")
            return next(self.keys)
        with self.assertRaises(ValueError):
            configure(self.path, apply=True, prompt=changed)
        self.assertEqual(self.path.read_bytes(), b"OTHER_WRITER=keep\n")

    def test_group_writable_target_is_refused_before_prompt(self):
        self.path.chmod(0o660)
        with self.assertRaises(ValueError):
            configure(self.path, apply=True, prompt=lambda _: self.fail("Unexpected prompt"))
