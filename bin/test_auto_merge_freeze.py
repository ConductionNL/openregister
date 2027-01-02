import importlib.util
import os
import tempfile
import unittest

spec = importlib.util.spec_from_file_location("amw", os.path.join(os.path.dirname(__file__), "auto-merge-worker.py"))
amw = importlib.util.module_from_spec(spec)
spec.loader.exec_module(amw)


class Freeze(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        os.makedirs(os.path.join(self.dir.name, "accounts"))
        with open(os.path.join(self.dir.name, "accounts", "merge-freeze.txt"), "w") as f:
            f.write("# repo until reason\n")
            f.write("tables 2999-01-01T00:00:00Z rename of proto/integration\n")
            f.write("integriq 2000-01-01T00:00:00Z an old freeze\n")
            f.write("broken not-a-date\n")
            f.write("dossiq 2999-01-01T00:00:00Z from=2998-01-01T00:00:00Z a future window\n")
            f.write("pipelinq 2999-01-01T00:00:00Z from=2000-01-01T00:00:00Z a window that started\n")
        self.st, amw.rq.ST = amw.rq.ST, self.dir.name

    def tearDown(self):
        amw.rq.ST = self.st
        self.dir.cleanup()

    def test_only_future_freezes_count(self):
        self.assertEqual(sorted(amw.frozen()), ["pipelinq", "tables"])

    def test_no_file_means_no_freeze(self):
        amw.rq.ST = os.path.join(self.dir.name, "missing")
        self.assertEqual(amw.frozen(), {})


if __name__ == "__main__":
    unittest.main()
