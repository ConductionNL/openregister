import importlib.util
import os
import unittest
from datetime import timedelta

spec = importlib.util.spec_from_file_location("rq", os.path.join(os.path.dirname(__file__), "review-queue.py"))
rq = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rq)


class StaleQueueNotice(unittest.TestCase):
    def test_old_queue_is_named_with_its_age(self):
        note = rq.stale_queue_notice(timedelta(hours=21))
        self.assertIn("21 hours old", note)
        self.assertIn("--live", note)

    def test_fresh_queue_says_nothing(self):
        self.assertEqual(rq.stale_queue_notice(timedelta(minutes=90)), "")

    def test_unreadable_queue_says_nothing(self):
        self.assertEqual(rq.stale_queue_notice(None), "")


if __name__ == "__main__":
    unittest.main()
