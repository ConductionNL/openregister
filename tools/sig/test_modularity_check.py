#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Tests for tools/sig/modularity_check.py.

    python3 -m unittest discover -s tools/sig -p 'test_*.py' -v

They pin the rank rule, the exposure count and every way the ratchet compares a measurement with
its baseline.
"""
import contextlib
import io
import json
import os
import sys
import tempfile
import unittest
from unittest import mock

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import check_sig_maintainability as tool  # noqa: E402
import modularity_check as check  # noqa: E402

APP = os.path.dirname(os.path.dirname(HERE))
COMPONENTS = os.path.join(APP, "sigrid.components.yaml")

ORDER = ["Kernel", "Core", "Processes"]
AREA = {"k.php": "Kernel", "c.php": "Core", "p.php": "Processes", "p2.php": "Processes"}.get


def base(**over):
    b = {"exposed_files": ["c.php", "k.php"], "kernel_files": ["k.php"], "violation_degree": 0.1,
         "against_order": ["c.php -> p.php"]}
    b.update(over)
    return b


class RankTest(unittest.TestCase):
    def test_only_references_to_a_higher_area_are_against_the_order(self):
        deps = {"c.php": {"k.php", "p.php"}, "p.php": {"c.php", "k.php", "p2.php"}, "k.php": set(), "p2.php": set()}
        self.assertEqual(check.against_order(deps, AREA, ORDER), ["c.php -> p.php"])

    def test_the_order_file_lists_every_area_once(self):
        order = check.read_order()
        self.assertEqual(len(order), len(set(order)))
        self.assertEqual(order[0], "Kernel")


class KernelContractOwnerTest(unittest.TestCase):
    """A contract in lib/Kernel/Contracts/<Area>/ counts for its owning area, so a cycle through
    the Kernel is a reference against the order like any other."""

    def owner(self):
        with mock.patch.dict(os.environ, {"SIG_COMPONENTS_YAML": COMPONENTS}):
            return tool.pattern_component_of_factory(tool.pattern_components(APP))

    def test_a_contract_counts_for_the_area_that_owns_it(self):
        owner = self.owner()
        self.assertEqual(owner("lib/Kernel/Contracts/Processes/Example.php"), "Processes")
        self.assertEqual(owner("lib/Kernel/Contracts/Integrations/Example.php"), "Integrations")
        self.assertEqual(owner("lib/Kernel/Contracts/Core/Example.php"), "Core")

    def test_a_hidden_cycle_through_the_kernel_fails_on_the_lower_call(self):
        owner = self.owner()
        callers = {"lib/P.php": "Processes", "lib/I.php": "Integrations"}
        contracts = ["lib/Kernel/Contracts/Integrations/Sink.php", "lib/Kernel/Contracts/Processes/Run.php"]
        deps = {"lib/P.php": {contracts[0]}, "lib/I.php": {contracts[1]}, contracts[0]: set(), contracts[1]: set()}
        area = lambda rel: callers.get(rel) or owner(rel)  # noqa: E731
        self.assertEqual(check.against_order(deps, area, check.read_order()),
                         ["lib/I.php -> lib/Kernel/Contracts/Processes/Run.php"])


class ExposureTest(unittest.TestCase):
    def test_a_file_referenced_from_another_area_is_exposed(self):
        deps = {"c.php": {"k.php"}, "k.php": set(), "p.php": {"p2.php"}, "p2.php": set()}
        loc = {"c.php": 5, "k.php": 3, "p.php": 7, "p2.php": 2}
        exposed, size, files = check.exposure(deps, AREA, loc)
        self.assertEqual(exposed, {"Kernel": 3})
        self.assertEqual(size["Processes"], 9)
        self.assertEqual(files, ["k.php"])


class CompareTest(unittest.TestCase):
    def test_equal_measurements_pass(self):
        self.assertEqual(check.compare(base(), base()), ([], []))

    def test_a_newly_exposed_file_fails(self):
        fail, _ = check.compare(base(), base(exposed_files=["c.php", "k.php", "p.php"]))
        self.assertEqual(fail, ["newly exposed to another area: p.php"])

    def test_a_new_kernel_file_fails(self):
        fail, _ = check.compare(base(), base(kernel_files=["k.php", "k2.php"]))
        self.assertEqual(fail, ["new in Kernel: k2.php"])

    def test_a_new_reference_against_the_order_fails(self):
        fail, _ = check.compare(base(), base(against_order=["c.php -> p.php", "k.php -> c.php"]))
        self.assertEqual(fail, ["new reference against the area order: k.php -> c.php"])

    def test_a_gone_entry_is_a_notice_not_a_failure(self):
        fail, note = check.compare(base(), base(against_order=[], exposed_files=["k.php"]))
        self.assertEqual(fail, [])
        self.assertEqual(len(note), 2)

    def test_degree_rise_fails_only_beyond_the_slack(self):
        self.assertEqual(check.compare(base(), base(violation_degree=0.1015))[0], [])
        self.assertTrue(check.compare(base(), base(violation_degree=0.103))[0])


class LowerBaselineTest(unittest.TestCase):
    """A refactor that removes the last outside reference passes, says the entry is gone, and
    --write-baseline records the lower numbers."""

    def run_main(self, args, now):
        out = io.StringIO()
        with mock.patch.object(check, "measure", return_value=now), contextlib.redirect_stdout(out):
            code = check.main(args)
        return code, out.getvalue()

    def measured(self, **over):
        now = base(exposed_loc={"Core": 5}, kernel_loc=3, total_loc=20)
        now.update(over)
        return now

    def test_a_refactor_that_lowers_a_number_passes_and_is_recorded(self):
        with tempfile.TemporaryDirectory() as tmp:
            path = os.path.join(tmp, "baseline.json")
            with open(path, "w", encoding="utf-8") as fh:
                json.dump(self.measured(), fh)
            lower = self.measured(exposed_files=["k.php"], exposed_loc={"Core": 0})

            code, out = self.run_main(["--check", "--baseline", path], lower)
            self.assertEqual(code, 0)
            self.assertIn("1 entry of exposed_files gone: lower the baseline", out)
            self.assertIn("modularity check passed", out)

            code, _ = self.run_main(["--write-baseline", "--baseline", path], lower)
            self.assertEqual(code, 0)
            with open(path, encoding="utf-8") as fh:
                written = json.load(fh)
            self.assertEqual(written["exposed_files"], ["k.php"])
            self.assertEqual(written["exposed_loc"], {"Core": 0})

            code, out = self.run_main(["--check", "--baseline", path], lower)
            self.assertEqual(code, 0)
            self.assertNotIn("gone", out)


if __name__ == "__main__":
    unittest.main()
