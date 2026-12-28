#!/usr/bin/env python3
"""Tests for taken() in bin/review-queue.py: an assignment of the PR's own author is no review claim (.github#1310).

Run: python3 -m unittest bin/test_review_queue_taken.py
"""
import importlib.util
import os
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("review_queue", os.path.join(HERE, "review-queue.py"))
rq = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rq)

LOGINS = {"codyx-conduction": "cx", "dannydeployconduction": "dd", "reinecluade-conduction": "rc"}


def pr(author, *assignees):
    return {"number": 17529, "user": {"login": author}, "assignees": [{"login": a} for a in assignees],
            "base": {"repo": {"name": "openregister", "owner": {"login": "ConductionNL"}}}}


class Taken(unittest.TestCase):
    def setUp(self):
        self.saved = (rq.login_short, rq.claimlock.holder, rq.author_login)
        rq.login_short = lambda: LOGINS
        rq.claimlock.holder = lambda ref, hours: None

    def tearDown(self):
        rq.login_short, rq.claimlock.holder, rq.author_login = self.saved

    def test_a_pr_assigned_only_to_its_author_is_free(self):
        self.assertFalse(rq.taken(pr("codyx-conduction", "codyx-conduction"), "DannyDeployConduction", "dd-3"))

    def test_a_pr_assigned_to_another_reviewer_account_is_taken(self):
        self.assertTrue(rq.taken(pr("codyx-conduction", "codyx-conduction", "reinecluade-conduction"),
                                 "DannyDeployConduction", "dd-3"))

    def test_a_pr_assigned_to_me_is_free(self):
        self.assertFalse(rq.taken(pr("codyx-conduction", "DannyDeployConduction"), "DannyDeployConduction", "dd-3"))

    def test_a_shared_login_pr_resolves_its_author_account(self):
        rq.author_login = lambda o, r, p: "codyx-conduction"
        self.assertFalse(rq.taken(pr(rq.SHARED, "codyx-conduction"), "DannyDeployConduction", "dd-3"))
        self.assertTrue(rq.taken(pr(rq.SHARED, "reinecluade-conduction"), "DannyDeployConduction", "dd-3"))

    def test_a_lock_of_another_worker_of_my_account_still_counts(self):
        rq.claimlock.holder = lambda ref, hours: ("dd-5", None)
        self.assertTrue(rq.taken(pr("codyx-conduction", "codyx-conduction"), "DannyDeployConduction", "dd-3"))


if __name__ == "__main__":
    unittest.main()
