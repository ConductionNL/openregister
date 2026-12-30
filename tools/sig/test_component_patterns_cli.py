#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Tests for the --rows and --out-dir modes of scripts/component-patterns.py (openregister#20275).

    python3 -m unittest discover -s tools/sig -p 'test_*.py' -v

A pull request no longer commits the generated component files, so CI and the PHPUnit
architecture tests generate them: --out-dir writes them elsewhere and leaves the tree alone,
--rows only checks that every measured file has a component.
"""
import os
import subprocess
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(HERE))
SCRIPT = os.path.join(REPO, "scripts", "component-patterns.py")
TRACKED = ("sigrid.yaml", "sigrid.components.yaml")


def run(*args):
    return subprocess.run([sys.executable, SCRIPT, *args], capture_output=True, text=True, cwd=REPO)


def read(path):
    with open(path, encoding="utf-8") as fh:
        return fh.read()


class ComponentPatternsCliTest(unittest.TestCase):
    def test_out_dir_writes_both_files_and_leaves_the_tree_alone(self):
        before = {name: read(os.path.join(REPO, name)) for name in TRACKED}
        with tempfile.TemporaryDirectory() as out:
            result = run("--out-dir", os.path.join(out, "nested"))
            self.assertEqual(result.returncode, 0, result.stderr)
            sigrid = read(os.path.join(out, "nested", "sigrid.yaml"))
            copy = read(os.path.join(out, "nested", "sigrid.components.yaml"))
        self.assertEqual({name: read(os.path.join(REPO, name)) for name in TRACKED}, before)
        self.assertIn("components:", copy)
        # The copy's block (after its header) is the block written between sigrid.yaml's markers.
        block = copy.split("components:", 1)[1]
        self.assertIn(block.strip().splitlines()[0], sigrid)

    def test_out_dir_with_equals_sign(self):
        with tempfile.TemporaryDirectory() as out:
            result = run(f"--out-dir={out}")
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertTrue(os.path.isfile(os.path.join(out, "sigrid.components.yaml")))

    def test_out_dir_without_a_value_is_refused(self):
        result = run("--out-dir")
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("--out-dir needs a value", result.stderr)

    def test_rows_reports_every_file_has_a_component_and_writes_nothing(self):
        before = {name: read(os.path.join(REPO, name)) for name in TRACKED}
        result = run("--rows")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("every measured file has a component", result.stdout)
        self.assertEqual({name: read(os.path.join(REPO, name)) for name in TRACKED}, before)


if __name__ == "__main__":
    unittest.main()
