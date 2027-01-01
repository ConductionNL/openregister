import importlib.util
import os
import unittest
from datetime import datetime, timezone

os.environ["DRY"] = ""
spec = importlib.util.spec_from_file_location("amw", os.path.join(os.path.dirname(__file__), "auto-merge-worker.py"))
amw = importlib.util.module_from_spec(spec)
spec.loader.exec_module(amw)
APPROVED_AT = datetime(2027, 1, 1, 12, tzinfo=timezone.utc)


def review(rid, login, state, at):
    return {"id": rid, "user": {"login": login}, "state": state, "submitted_at": at}


class Supersede(unittest.TestCase):
    def setUp(self):
        self.calls, self.reviews = [], []
        self.gh, self.lines = amw.rq.gh, amw.rq.lines
        amw.rq.lines = lambda name: ["jc juanclaude-conduction", "cx codyx-conduction"]

        def gh(path, *args, data=None, paginate=False):
            if path.endswith("/reviews?per_page=100"):
                return self.reviews
            self.calls.append((path, data))
            return {}
        amw.rq.gh = gh

    def tearDown(self):
        amw.rq.gh, amw.rq.lines = self.gh, self.lines

    def run_it(self):
        return amw.supersede("pipelinq", 1, [{"worker": "jc-3", "at": APPROVED_AT}], "pipelinq#1")

    def test_an_older_worker_change_request_is_dismissed(self):
        self.reviews = [review(7, "codyx-conduction", "CHANGES_REQUESTED", "2027-01-01T09:00:00Z")]
        self.assertTrue(self.run_it())
        self.assertEqual(self.calls[0][0], "repos/ConductionNL/pipelinq/pulls/1/reviews/7/dismissals")

    def test_a_human_change_request_is_never_dismissed(self):
        self.reviews = [review(7, "codyx-conduction", "CHANGES_REQUESTED", "2027-01-01T09:00:00Z"),
                        review(8, "remko48", "CHANGES_REQUESTED", "2027-01-01T08:00:00Z")]
        self.assertFalse(self.run_it())
        self.assertEqual(self.calls, [])

    def test_the_shared_login_counts_as_human(self):
        self.reviews = [review(9, "rubenvdlinde", "CHANGES_REQUESTED", "2027-01-01T09:00:00Z")]
        self.assertFalse(self.run_it())
        self.assertEqual(self.calls, [])

    def test_a_change_request_newer_than_the_approval_stands(self):
        self.reviews = [review(7, "codyx-conduction", "CHANGES_REQUESTED", "2027-01-01T13:00:00Z")]
        self.assertFalse(self.run_it())
        self.assertEqual(self.calls, [])

    def test_a_reviewer_who_approved_later_is_left_alone(self):
        self.reviews = [review(7, "codyx-conduction", "CHANGES_REQUESTED", "2027-01-01T09:00:00Z"),
                        review(8, "codyx-conduction", "APPROVED", "2027-01-01T10:00:00Z")]
        self.assertTrue(self.run_it())
        self.assertEqual(self.calls, [])


if __name__ == "__main__":
    unittest.main()
