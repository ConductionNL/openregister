"""Tests for the call-level fan-in of estimator_fanin.py."""
import os
import tempfile
import unittest

import estimator_fanin as ef

FILES = {
    "lib/Ref.php": "<?php\nnamespace A;\nclass Ref {\n const KIND = 1;\n public function __construct(public int $id) {}\n}\n",
    "lib/Base.php": "<?php\nnamespace A;\nabstract class Base {\n protected function log(string $m): void {}\n public function name(): string { return ''; }\n}\n",
    "lib/Child.php": ("<?php\nnamespace A;\nclass Child extends Base {\n"
                      " public function __construct(private Helper $helper) {}\n"
                      " public function run(Ref $unused): void {\n"
                      "  $this->log('x'); $this->log('y'); parent::name();\n"
                      "  $a = new Ref(1); $b = new Ref(2); $k = Ref::KIND;\n"
                      "  $this->helper->help(); $this->helper->magic();\n"
                      "  // new Ref(3) in a comment does not count\n"
                      " }\n}\n"),
    "lib/Helper.php": "<?php\nnamespace A;\nclass Helper {\n public function help(): void {}\n public function __call($n, $a) {}\n}\n",
}


class FanInTest(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        for rel, text in FILES.items():
            path = os.path.join(self.dir.name, rel)
            os.makedirs(os.path.dirname(path), exist_ok=True)
            with open(path, "w") as fh:
                fh.write(text)

    def tearDown(self):
        self.dir.cleanup()

    def test_new_sites_count_each_not_per_file(self):
        _, inc = ef.fan_in(self.dir.name, "props")
        self.assertEqual(inc["lib/Ref.php"], 2)

    def test_constants_count_only_when_asked(self):
        _, inc = ef.fan_in(self.dir.name, "props", consts=True)
        self.assertEqual(inc["lib/Ref.php"], 3)

    def test_inherited_and_parent_calls_count_for_the_base(self):
        _, inc = ef.fan_in(self.dir.name, "props")
        self.assertEqual(inc["lib/Base.php"], 3)

    def test_typed_property_calls_count_only_declared_methods(self):
        _, inc = ef.fan_in(self.dir.name, "props")
        self.assertEqual(inc["lib/Helper.php"], 1)
        _, inc = ef.fan_in(self.dir.name, "magic")
        self.assertEqual(inc["lib/Helper.php"], 2)


if __name__ == "__main__":
    unittest.main()
