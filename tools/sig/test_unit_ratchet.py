#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Tests for tools/sig/unit_ratchet.py.

    python3 -m unittest discover -s tools/sig -p 'test_*.py' -v

They pin how a file row is counted, how the totals are summed, every way the ratchet compares a
measurement with its baseline, and that only changed files are re-read.
"""
import os
import subprocess
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import unit_ratchet as ratchet  # noqa: E402


def unit(nloc, ccn=1, params=0):
    return {"nloc": nloc, "ccn": ccn, "params": params}


def row(lang="php", loc=100, s=(0, 0, 0), c=(0, 0, 0), i=(0, 0, 0), sha="x"):
    return {"sha": sha, "lang": lang, "loc": loc, "s": list(s), "c": list(c), "i": list(i)}


class FileRowTest(unittest.TestCase):
    def test_lines_above_each_bound_are_counted_per_property(self):
        r = ratchet.file_row("php", [unit(10), unit(20, ccn=6, params=3), unit(70, ccn=26, params=7)], "abc")
        self.assertEqual(r, {"sha": "abc", "lang": "php", "loc": 100,
                             "s": [90, 70, 70], "c": [90, 70, 70], "i": [90, 70, 70]})

    def test_a_bound_is_exclusive(self):
        r = ratchet.file_row("php", [unit(15, ccn=5, params=2)], "abc")
        self.assertEqual((r["s"], r["c"], r["i"]), ([0, 0, 0], [0, 0, 0], [0, 0, 0]))


class TotalsTest(unittest.TestCase):
    def test_rows_are_summed_per_language(self):
        t = ratchet.totals({"a.php": row(loc=100, s=(50, 20, 10)), "b.php": row(loc=300, s=(50, 0, 0)),
                            "c.vue": row(lang="vue", loc=10)})
        self.assertEqual(list(t), ["php", "vue"])
        self.assertEqual(t["php"]["loc"], 400)
        self.assertEqual(t["php"]["unit_size"], {"above": [100, 20, 10], "share": [0.25, 0.05, 0.025]})

    def test_a_language_without_unit_lines_has_zero_shares(self):
        t = ratchet.totals({"a.js": row(lang="javascript", loc=0)})
        self.assertEqual(t["javascript"]["unit_size"]["share"], [0.0, 0.0, 0.0])


class CompareTest(unittest.TestCase):
    def base(self):
        return ratchet.ceiling_of(ratchet.totals({"a.php": row(loc=10000, s=(1000, 500, 100), i=(300, 30, 0))}))

    def now(self, **kw):
        return ratchet.totals({"a.php": row(**{"loc": 10000, "s": (1000, 500, 100), "i": (300, 30, 0), **kw})})

    def test_equal_measurements_pass(self):
        self.assertEqual(ratchet.compare(self.base(), self.now()), ([], []))

    def test_growth_within_the_slack_passes(self):
        self.assertEqual(ratchet.compare(self.base(), self.now(s=(1040, 540, 140)), tolerance_lines=50), ([], []))

    def test_a_new_long_wide_unit_fails_size_and_interfacing(self):
        fail, _ = ratchet.compare(self.base(), self.now(loc=10070, s=(1070, 570, 170), i=(370, 100, 70)))
        self.assertIn("php unit size above 60: 1.000% -> 1.688% (+69 lines' worth, slack 50)", fail)
        self.assertIn("php unit interfacing above 6: 0.000% -> 0.695% (+70 lines' worth, slack 50)", fail)
        self.assertFalse([f for f in fail if "complexity" in f])

    def test_the_slack_is_in_lines_of_the_language(self):
        fail, _ = ratchet.compare(self.base(), self.now(s=(1000, 500, 160)), tolerance_lines=50)
        self.assertEqual(fail, ["php unit size above 60: 1.000% -> 1.600% (+60 lines' worth, slack 50)"])

    def test_removing_code_below_the_bounds_raises_the_share_and_fails(self):
        fail, _ = ratchet.compare(self.base(), self.now(loc=5000))
        self.assertIn("php unit size above 15: 10.000% -> 20.000% (+500 lines' worth, slack 50)", fail)

    def test_an_improvement_is_a_notice(self):
        fail, note = ratchet.compare(self.base(), self.now(s=(1000, 500, 0)))
        self.assertEqual(fail, [])
        self.assertEqual(note, ["php unit size above 60 went down 1.000% -> 0.000%: --write-baseline records it"])

    def test_a_new_language_is_not_compared(self):
        now = dict(self.now(), **ratchet.totals({"a.ts": row(lang="typescript", loc=10, s=(10, 10, 10))}))
        self.assertEqual(ratchet.compare(self.base(), now), ([], []))


class CeilingTest(unittest.TestCase):
    def ceiling(self, s):
        return ratchet.ceiling_of(ratchet.totals({"a.php": row(loc=1000, s=s)}))

    def test_a_ceiling_only_goes_down(self):
        old = self.ceiling((100, 50, 10))
        now = ratchet.totals({"a.php": row(loc=1000, s=(90, 60, 10))})
        self.assertEqual(ratchet.lowered(old, now)["php"]["unit_size"], [0.09, 0.05, 0.01])

    def test_reset_takes_todays_shares(self):
        now = ratchet.totals({"a.php": row(loc=1000, s=(90, 60, 10))})
        self.assertEqual(ratchet.lowered(self.ceiling((100, 50, 10)), now, reset=True)["php"]["unit_size"],
                         [0.09, 0.06, 0.01])

    def test_a_new_language_gets_todays_shares(self):
        now = ratchet.totals({"a.php": row(loc=1000, s=(100, 50, 10)), "b.vue": row(lang="vue", loc=10, s=(5, 0, 0))})
        self.assertEqual(ratchet.lowered(self.ceiling((100, 50, 10)), now)["vue"]["unit_size"], [0.5, 0.0, 0.0])

    def test_tolerance_does_not_add_up_over_changes(self):
        ceiling = self.ceiling((100, 50, 10))
        for step in (30, 60):
            now = ratchet.totals({"a.php": row(loc=1000, s=(100 + step, 50, 10))})
            fail, _ = ratchet.compare(ceiling, now, tolerance_lines=50)
            ceiling = ratchet.lowered(ceiling, now)
        self.assertEqual(len(fail), 1)


class WorseFilesTest(unittest.TestCase):
    def test_only_files_that_grew_above_a_bound_are_named(self):
        base = {"a.php": row(s=(10, 0, 0))}
        rows = {"a.php": row(s=(80, 70, 70), i=(70, 70, 70)), "b.php": row()}
        out = ratchet.worse_files(base, rows, ["a.php", "b.php"])
        self.assertEqual(out, ["  a.php: size +70/70/70, interfacing +70/70/70 lines above the bounds"])


class BaselineFileTest(unittest.TestCase):
    def test_the_baseline_round_trips_with_one_file_per_line(self):
        rows = {"a.php": row(), "b.vue": row(lang="vue")}
        with tempfile.TemporaryDirectory() as d:
            path = os.path.join(d, "b.json")
            ratchet.write_baseline(path, rows, {"php": {"unit_size": [0.1, 0.0, 0.0]}})
            data = ratchet.read_baseline(path)
            with open(path, encoding="utf-8") as fh:
                text = fh.read()
        self.assertEqual(data["files"], rows)
        self.assertEqual(data["tolerance_lines"], ratchet.TOLERANCE_LINES)
        self.assertEqual(data["ceiling"], {"php": {"unit_size": [0.1, 0.0, 0.0]}})
        self.assertEqual(sum(1 for line in text.splitlines() if '"sha"' in line), 2)

    def test_a_missing_baseline_reads_as_none(self):
        self.assertIsNone(ratchet.read_baseline("/nonexistent/unit-baseline.json"))

    def test_the_committed_baseline_matches_the_reader(self):
        data = ratchet.read_baseline(ratchet.BASELINE)
        self.assertIsNotNone(data)
        self.assertEqual((data["lizard"], data["unit_reader"]),
                         (ratchet.tool.LIZARD_VERSION, ratchet.tool.UNIT_READER_VERSION))


class MeasureTest(unittest.TestCase):
    """measure() against a scratch git repository, with lizard replaced by a counting fake."""

    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.app = self.dir.name
        os.makedirs(os.path.join(self.app, "lib"))
        for name in ("A", "B"):
            with open(os.path.join(self.app, "lib", f"{name}.php"), "w", encoding="utf-8") as fh:
                fh.write(f"<?php\nclass {name} {{}}\n")
        subprocess.run(["git", "init", "-q", self.app], check=True)
        subprocess.run(["git", "-C", self.app, "add", "."], check=True)
        self.read = []
        test = self

        class FakeReader:
            skipped = []

            def __init__(self, _lizard):
                pass

            def units(self, rel, _lang, code):
                test.read.append(rel)
                return [unit(len(code))]
        self.saved = (ratchet.tool.UnitReader, ratchet.tool.load_lizard)
        ratchet.tool.UnitReader = FakeReader
        ratchet.tool.load_lizard = lambda: (object(), None)

    def tearDown(self):
        ratchet.tool.UnitReader, ratchet.tool.load_lizard = self.saved
        self.dir.cleanup()

    def base(self, rows):
        return {"lizard": ratchet.tool.LIZARD_VERSION, "unit_reader": ratchet.tool.UNIT_READER_VERSION, "files": rows}

    def test_only_changed_and_new_files_are_re_read(self):
        rows, _, _ = ratchet.measure(self.app)
        self.assertEqual(sorted(rows), ["lib/A.php", "lib/B.php"])
        self.read.clear()
        with open(os.path.join(self.app, "lib", "B.php"), "a", encoding="utf-8") as fh:
            fh.write("// more\n")
        rows2, changed, _ = ratchet.measure(self.app, self.base(rows))
        self.assertEqual((changed, self.read), (["lib/B.php"], ["lib/B.php"]))
        self.assertEqual(rows2["lib/A.php"], rows["lib/A.php"])
        self.assertGreater(rows2["lib/B.php"]["loc"], rows["lib/B.php"]["loc"])

    def test_a_different_reader_version_re_reads_everything(self):
        rows, _, _ = ratchet.measure(self.app)
        _, changed, _ = ratchet.measure(self.app, {"lizard": "0", "unit_reader": 0, "files": rows})
        self.assertEqual(changed, ["lib/A.php", "lib/B.php"])

    def test_a_deleted_file_leaves_the_rows(self):
        rows, _, _ = ratchet.measure(self.app)
        os.remove(os.path.join(self.app, "lib", "A.php"))
        subprocess.run(["git", "-C", self.app, "add", "-A"], check=True)
        rows2, changed, _ = ratchet.measure(self.app, self.base(rows))
        self.assertEqual((sorted(rows2), changed), (["lib/B.php"], []))


if __name__ == "__main__":
    unittest.main()


def _php_method(name, lines=3, params=1):
    ps = ", ".join(f"$p{i}" for i in range(params))
    body = "".join(f"        $v{i} = {i} + strlen('{name}');\n" for i in range(lines))
    return f"    public function {name}({ps}): int\n    {{\n{body}        return 0;\n    }}\n"


def _php_class(name, methods):
    return f"<?php\nnamespace OCA\\Fixture;\n\nclass {name}\n{{\n" + "".join(methods) + "}\n"


class NewUnitsTest(unittest.TestCase):
    """--new-units on a scratch git repository with the pinned lizard: the five-star bounds for new units."""

    def setUp(self):
        if ratchet.tool.load_lizard()[0] is None:
            self.skipTest("lizard is not available")
        for key in ratchet.tool.RATCHET_ENV.values():
            os.environ.pop(key, None)
        self.dir = tempfile.TemporaryDirectory()
        self.app = self.dir.name
        os.makedirs(os.path.join(self.app, "lib"))
        self.write("lib/Legacy.php", _php_class("Legacy", [_php_method("big", lines=20)]))
        self.git("init", "-q", ".")
        self.git("config", "user.email", "fixture@example.invalid")
        self.git("config", "user.name", "Fixture")
        self.commit("base")
        self.git("branch", "-M", "base")
        self.git("checkout", "-q", "-b", "change")

    def tearDown(self):
        self.dir.cleanup()

    def git(self, *args):
        subprocess.run(["git", "-C", self.app, *args], check=True, capture_output=True)

    def write(self, rel, text):
        with open(os.path.join(self.app, rel), "w", encoding="utf-8") as fh:
            fh.write(text)

    def commit(self, message):
        self.git("add", "-A")
        self.git("commit", "-q", "-m", message)

    def test_a_new_unit_over_a_bound_is_a_finding_and_an_old_one_not_made_worse_is_inherited(self):
        self.write("lib/Fresh.php", _php_class("Fresh", [_php_method("wide", params=3), _php_method("fine", params=2)]))
        with open(os.path.join(self.app, "lib/Legacy.php"), encoding="utf-8") as fh:
            text = fh.read()
        self.write("lib/Legacy.php", text.replace("$v3 = 3 +", "$v3 = 4 +", 1))
        self.commit("change")
        found, inherited, error = ratchet.new_unit_findings(self.app, "base")
        self.assertIsNone(error)
        self.assertEqual([(f["unit"], f["rule"]) for f in found], [("Fresh::wide", "3 or more parameters")])
        self.assertEqual([f["unit"] for f in inherited], ["Legacy::big"])
        self.assertEqual(ratchet.main(["--app", self.app, "--new-units", "--base-ref", "base"]), 1)

    def test_small_new_units_pass(self):
        self.write("lib/Fresh.php", _php_class("Fresh", [_php_method("fine", lines=5, params=2)]))
        self.commit("change")
        self.assertEqual(ratchet.main(["--app", self.app, "--new-units", "--base-ref", "base"]), 0)

    def test_an_unknown_base_is_an_error_not_a_pass(self):
        self.assertEqual(ratchet.main(["--app", self.app, "--new-units", "--base-ref", "nope"]), 2)
