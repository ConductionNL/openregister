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


HIDDEN = """<?php
class Broker {
    public function send(#[\\SensitiveParameter] string $secret): array {
        return [$secret];
    }

    public function meta(string $title): string {
        return '<?xml version="1.0" encoding="UTF-8"?><meta>' . $title . '</meta>';
    }

    public function last(): int {
        return 1;
    }
}
"""


class PhpForLizardTest(unittest.TestCase):
    """lizard reads `#[` as a comment and `?>` in a string as the end of PHP; neither may hide a method."""

    @classmethod
    def setUpClass(cls):
        lizard, why = tool.load_lizard()
        if not lizard:
            raise unittest.SkipTest(f"lizard unavailable: {why}")
        cls.units = tool.UnitReader(lizard).units("lib/Broker.php", "php", HIDDEN)

    def test_methods_after_an_attribute_and_an_xml_declaration_are_units(self):
        self.assertEqual([u["name"].split("::")[-1] for u in self.units], ["send", "meta", "last"])

    def test_line_numbers_are_those_of_the_file(self):
        lines = HIDDEN.split("\n")
        for u in self.units:
            self.assertIn("function " + u["name"].split("::")[-1], lines[u["start"] - 1])

    def test_the_attribute_does_not_count_as_a_parameter(self):
        self.assertEqual(self.units[0]["params"], 1)

    def test_blanking_keeps_every_character_position(self):
        out = tool.php_for_lizard(HIDDEN)
        self.assertEqual([len(line) for line in out.split("\n")], [len(line) for line in HIDDEN.split("\n")])
        self.assertNotIn("#[", out)
        self.assertNotIn('"?>', out)

    def test_a_closing_tag_outside_a_string_stays(self):
        self.assertEqual(tool.php_for_lizard("<?php p('a') ?> <b class='x'>"), "<?php p('a') ?> <b class='x'>")

    def test_a_regex_delimited_by_hashes_is_left_alone(self):
        self.assertEqual(tool.php_for_lizard("preg_match('#[a-z]#', $x);"), "preg_match('#[a-z]#', $x);")


if __name__ == "__main__":
    unittest.main()
