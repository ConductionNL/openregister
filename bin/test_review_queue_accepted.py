import importlib.util
import os
import unittest

spec = importlib.util.spec_from_file_location("rq", os.path.join(os.path.dirname(__file__), "review-queue.py"))
rq = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rq)


class Accepted(unittest.TestCase):
    def test_tables_prototype_lands_on_proto_integration(self):
        self.assertTrue(rq.accepted("tables", "proto/integration", "fix/review-P14"))
        self.assertTrue(rq.accepted("tables", "proto/integration", "proto/3481-row-actions"))

    def test_tables_other_bases_are_not_pool_work(self):
        self.assertFalse(rq.accepted("tables", "main", "feature/x"))
        self.assertFalse(rq.accepted("tables", "proto/base", "proto/3469-index-page"))

    def test_fleet_rules_are_unchanged(self):
        self.assertTrue(rq.accepted("dossiq", "main", "feature/1/x"))
        self.assertFalse(rq.accepted("dossiq", "main", "fix/1"))
        self.assertTrue(rq.accepted("dossiq", "feature/refactoring", "feature/2/y"))
        self.assertTrue(rq.accepted("nextcloud-vue", "development", "feature/z"))


if __name__ == "__main__":
    unittest.main()
