"""Tests for ScanUnitReader, the fitted PHP unit counting of check_sig_maintainability.py."""
import os
import sys
import unittest

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import check_sig_maintainability as tool  # noqa: E402

PHP = """<?php
namespace A;

use B\\C;

class Thing {
    public const X = 1;

    public function pick(?array $a, ?string $b): string {
        // a comment line inside the body

        $v = $a['k'] ?? null;
        $b ??= 'x';
        return $v ?? $b;
    }
}
"""


class ScanUnitReaderTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        lizard, why = tool.load_lizard()
        if not lizard:
            raise unittest.SkipTest(f"lizard unavailable: {why}")
        cls.plain = tool.UnitReader(lizard).units("lib/Thing.php", "php", PHP)
        cls.scan = tool.ScanUnitReader(lizard).units("lib/Thing.php", "php", PHP)

    def unit(self, rows, name):
        return next(u for u in rows if u["name"].endswith(name))

    def test_size_is_signature_to_closing_brace(self):
        u = self.unit(self.scan, "pick")
        self.assertEqual(u["nloc"], u["end"] - u["start"] + 1)
        self.assertGreater(u["nloc"], self.unit(self.plain, "pick")["nloc"])

    def test_each_null_coalesce_is_a_branch(self):
        self.assertEqual(self.unit(self.scan, "pick")["ccn"], self.unit(self.plain, "pick")["ccn"] + 3)

    def test_code_outside_units_is_one_file_unit(self):
        f = self.unit(self.scan, "<file>")
        expected = len(tool.code_lines(PHP, "php")) - sum(u["nloc"] for u in self.plain)
        self.assertEqual((f["nloc"], f["ccn"], f["params"]), (expected, 1, 0))

    def test_other_languages_are_unchanged(self):
        lizard, _ = tool.load_lizard()
        js = "function f(a, b) {\n  // c\n\n  return a ?? b;\n}\n"
        self.assertEqual(tool.ScanUnitReader(lizard).units("src/f.js", "javascript", js),
                         tool.UnitReader(lizard).units("src/f.js", "javascript", js))


if __name__ == "__main__":
    unittest.main()
