#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Tests for tools/sig/calibrate_rating.py.

    python3 -m unittest discover -s tools/sig -p 'test_*.py' -v
"""
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import calibrate_rating as cal  # noqa: E402


def report(entanglement=4.0, size=5.0):
    return {"rating": {"overall": {"p1": 4.6, "p-1": 4.5},
                       "properties": {"unit_size": {"rating": size},
                                      "component_entanglement": {"rating": entanglement}}}}


class CalibrationFileTest(unittest.TestCase):
    def test_every_row_has_a_reference_and_a_raw_value(self):
        data = cal.load_calibration()
        self.assertEqual(data["reference"]["snapshot"], "c14c238")
        keys = {k for k, _label in cal.ROWS}
        for key, p in data["properties"].items():
            self.assertIn(key, keys)
            self.assertTrue(0.5 <= p["reference"] <= 5.5 and 0.5 <= p["raw"] <= 5.5, key)

    def test_the_raw_reference_point_calibrates_to_the_scan(self):
        data = cal.load_calibration()
        for p in data["properties"].values():
            self.assertAlmostEqual(cal.calibrated(p["raw"], round(p["reference"] - p["raw"], 2)), p["reference"])


class RatingTest(unittest.TestCase):
    def test_raw_ratings_read_both_views(self):
        raw = cal.raw_ratings(report(), report(entanglement=2.0))
        self.assertEqual((raw["unit_size"], raw["component_entanglement"], raw["component_entanglement_functional"],
                          raw["maintainability_p-1"]), (5.0, 4.0, 2.0, 4.5))

    def test_without_the_functional_report_its_row_is_empty(self):
        self.assertIsNone(cal.raw_ratings(report())["component_entanglement_functional"])

    def test_calibrated_values_stay_on_the_scale(self):
        self.assertEqual(cal.calibrated(1.0, -2.77), 0.5)
        self.assertEqual(cal.calibrated(5.4, 0.42), 5.5)
        self.assertIsNone(cal.calibrated(None, 0.1))

    def test_the_table_says_it_is_a_one_point_calibration(self):
        data = {"reference": {"snapshot": "abc", "source": "the scan", "measured": "2026-11-12"},
                "properties": {"unit_size": {"reference": 4.4, "raw": 5.05}}}
        lines = cal.table({"unit_size": 4.84}, data)
        self.assertIn("One-point calibration on abc", lines[0])
        self.assertEqual(lines[-1], "| unit size | 4.84 | -0.65 | 4.19 | 4.40 | 5.05 |")


if __name__ == "__main__":
    unittest.main()
