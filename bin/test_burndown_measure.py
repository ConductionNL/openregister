#!/usr/bin/env python3
"""Tests for bin/burndown-measure.py: how the gate-19 report becomes the e2e figures (.github#1185).

Run: python3 -m unittest bin/test_burndown_measure.py
"""
import importlib.util
import json
import os
import subprocess
import tempfile
import unittest
from unittest import mock

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("burndown_measure", os.path.join(HERE, "burndown-measure.py"))
bm = importlib.util.module_from_spec(spec)
spec.loader.exec_module(bm)


def report(stdout):
    return subprocess.CompletedProcess(args=[], returncode=0, stdout=stdout, stderr="")


class E2eCounts(unittest.TestCase):
    def setUp(self):
        self.work = tempfile.mkdtemp()

    def test_a_reasoned_exclusion_counts_as_covered(self):
        totals = {"totals": {"scenarios": 10, "covered": 4, "excluded": 3, "uncovered": 3}}
        with mock.patch.object(bm, "sparse_clone", return_value=True), \
                mock.patch.object(bm.subprocess, "run", return_value=report(json.dumps(totals))):
            self.assertEqual(bm.e2e_counts("integriq", self.work, "checker.py"), (7, 10))

    def test_a_failed_clone_keeps_the_last_value(self):
        with mock.patch.object(bm, "sparse_clone", return_value=False):
            self.assertIsNone(bm.e2e_counts("integriq", self.work, "checker.py"))

    def test_a_report_that_is_not_json_keeps_the_last_value(self):
        with mock.patch.object(bm, "sparse_clone", return_value=True), \
                mock.patch.object(bm.subprocess, "run", return_value=report("[gate-19] ERROR")):
            self.assertIsNone(bm.e2e_counts("integriq", self.work, "checker.py"))

    def test_the_clone_is_removed_after_the_scan(self):
        os.makedirs(os.path.join(self.work, "integriq"))
        totals = {"totals": {"scenarios": 1, "covered": 1, "excluded": 0, "uncovered": 0}}
        with mock.patch.object(bm, "sparse_clone", return_value=True), \
                mock.patch.object(bm.subprocess, "run", return_value=report(json.dumps(totals))):
            bm.e2e_counts("integriq", self.work, "checker.py")
        self.assertFalse(os.path.exists(os.path.join(self.work, "integriq")))


class UnitCoverage(unittest.TestCase):
    def content(self, text):
        import base64
        return {"content": base64.b64encode(text.encode()).decode()}

    def test_the_baseline_is_read_as_a_percentage(self):
        with mock.patch.object(bm, "gh", return_value=self.content("99.26\n")):
            self.assertEqual(bm.unit_coverage("integriq"), 99.26)

    def test_no_baseline_reports_nothing(self):
        with mock.patch.object(bm, "gh", return_value=None):
            self.assertIsNone(bm.unit_coverage("versioniq"))

    def test_a_baseline_that_is_not_a_percentage_reports_nothing(self):
        for text in ("n/a", "180"):
            with mock.patch.object(bm, "gh", return_value=self.content(text)):
                self.assertIsNone(bm.unit_coverage("integriq"), text)


if __name__ == "__main__":
    unittest.main()
