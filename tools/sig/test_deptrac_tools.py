#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Tests for tools/sig/deptrac_areas.py and tools/sig/deptrac_summary.py.

    python3 -m unittest discover -s tools/sig -p 'test_*.py' -v

AreasConfigTest pins how areas.yaml is rendered from sigrid.components.yaml (CI generates both).
SummaryTest pins how a deptrac JSON report is counted: occurrences per layer pair, and distinct
class pairs.
"""
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import deptrac_areas  # noqa: E402
import deptrac_summary  # noqa: E402


class AreasConfigTest(unittest.TestCase):
    def tearDown(self):
        os.environ.pop("SIG_COMPONENTS_YAML", None)

    def test_config_renders_a_layer_per_area(self):
        # areas.yaml is generated and a pull request does not commit it (openregister#20275):
        # CI writes it before this test, so only the rendering itself is checked here.
        text = deptrac_areas.render()
        self.assertIn("  layers:\n    - name: Kernel\n", text)
        layers = text.split("  layers:\n", 1)[1].split("  ruleset:\n", 1)[0]
        ruleset = text.split("  ruleset:\n", 1)[1]
        names = [line.split(": ", 1)[1] for line in layers.splitlines() if line.startswith("    - name: ")]
        self.assertEqual(names, [line.strip().split(":")[0] for line in ruleset.splitlines() if not line.startswith("      ")])

    def test_every_area_may_use_the_areas_below_it(self):
        text = deptrac_areas.render()
        ruleset = text.split("  ruleset:\n", 1)[1]
        self.assertIn("    Kernel: ~\n", ruleset)
        self.assertEqual(ruleset.count("      - Kernel\n"), ruleset.count(":") - 1)
        self.assertIn("    Core:\n      - Kernel\n    ", ruleset)
        order = deptrac_areas.read_order()
        top = order[-1]
        self.assertIn(f"    {top}:\n" + "".join(f"      - {a}\n" for a in order[:-1]), ruleset)

    def test_patterns_drop_the_leading_wildcard_and_anchor_the_end(self):
        self.assertIn("value: 'lib/Kernel/.*$'", deptrac_areas.render())


class BaselineTest(unittest.TestCase):
    REPORT = {"files": {"/tmp/x/lib/Db/A.php": {"messages": [
        {"message": "OCA\\X\\Db\\A must not depend on OCA\\X\\Service\\S (Core on Processes)", "line": 3},
        {"message": "OCA\\X\\Db\\A must not depend on OCA\\X\\Service\\S (Core on Processes)", "line": 9},
    ]}}}

    def test_one_entry_per_class_pair(self):
        self.assertEqual(deptrac_summary.violating_pairs(self.REPORT),
                         ["Core -> Processes: OCA\\X\\Db\\A -> OCA\\X\\Service\\S"])

    def test_a_new_pair_fails_and_a_gone_pair_is_a_notice(self):
        pairs = deptrac_summary.violating_pairs(self.REPORT)
        self.assertEqual(deptrac_summary.compare(pairs, pairs), ([], []))
        self.assertTrue(deptrac_summary.compare([], pairs)[0][0].startswith("new deptrac violation"))
        fail, note = deptrac_summary.compare(pairs, [])
        self.assertEqual(fail, [])
        self.assertIn("lower the baseline", note[0])


class SummaryTest(unittest.TestCase):
    REPORT = {
        "Report": {"Violations": 3, "Allowed": 10},
        "files": {
            "/tmp/x/lib/Db/A.php": {"messages": [
                {"message": "OCA\\X\\Db\\A must not depend on OCA\\X\\Service\\S (Persistence on Service)", "line": 3},
                {"message": "OCA\\X\\Db\\A must not depend on OCA\\X\\Service\\S (Persistence on Service)", "line": 9},
            ]},
            "/tmp/x/lib/Event/E.php": {"messages": [
                {"message": "OCA\\X\\Event\\E must not depend on OCA\\X\\Db\\A (SharedType on Persistence)", "line": 4},
            ]},
        },
    }

    def test_counts_occurrences_and_class_pairs(self):
        summary = deptrac_summary.summarise(self.REPORT)
        rows = {r["layers"]: (r["occurrences"], r["class_pairs"]) for r in summary["by_layers"]}
        self.assertEqual(rows, {"Persistence -> Service": (2, 1), "SharedType -> Persistence": (1, 1)})
        self.assertEqual(summary["class_pairs"], 2)
        self.assertNotIn("/tmp/", str(summary))


if __name__ == "__main__":
    unittest.main()
