import importlib.util
import os
import tempfile
import unittest
from datetime import datetime, timedelta, timezone

spec = importlib.util.spec_from_file_location("rq", os.path.join(os.path.dirname(__file__), "review-queue.py"))
rq = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rq)


class OrphanedChangeRequests(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        acc = os.path.join(self.dir.name, "accounts")
        os.makedirs(os.path.join(acc, "heartbeat"))
        with open(os.path.join(acc, "worker-logins.tsv"), "w") as f:
            f.write("ag algorithm-conduction\ncx codyx-conduction\ncb clydebarcode-conduction\n")
        now = datetime.now(timezone.utc)
        recent = (now - timedelta(minutes=20)).strftime("%Y-%m-%dT%H:%M:%SZ")
        old = (now - timedelta(hours=9)).strftime("%Y-%m-%dT%H:%M:%SZ")
        with open(os.path.join(acc, "heartbeat", "ag-1.log"), "w") as f:
            f.write(f"- {recent} ag-1 run-end 30m reason:other: queue empty stories:none\n")
        with open(os.path.join(acc, "heartbeat", "cx-1.log"), "w") as f:
            f.write(f"- {old} cx-1 run-end 30m reason:other: done stories:none\n")
        with open(os.path.join(acc, "heartbeat", "cb-1.log"), "w") as f:
            f.write(f"- {recent} cb-1 run-end 1m reason:budget-stop week 99% stories:none\n")
        self.st, rq.ST, rq._ACTIVE = rq.ST, self.dir.name, None

    def tearDown(self):
        rq.ST, rq._ACTIVE = self.st, None
        self.dir.cleanup()

    def pr(self, login):
        return {"user": {"login": login}}

    def test_active_accounts_skip_budget_stops_and_old_lines(self):
        self.assertEqual(rq.active_accounts(), {"ag"})

    def test_running_author_answers_its_own_change_request(self):
        self.assertFalse(rq.orphaned(self.pr("algorithm-conduction"), "ag-3"))

    def test_author_out_of_tokens_is_orphaned(self):
        self.assertTrue(rq.orphaned(self.pr("codyx-conduction"), "cx-7"))
        self.assertTrue(rq.orphaned(self.pr("clydebarcode-conduction"), "cb-2"))

    def test_author_without_a_worker_account_is_orphaned(self):
        self.assertTrue(rq.orphaned(self.pr("dependabot[bot]"), "dependabot[bot]"))

    def test_shared_login_follows_its_worker_line(self):
        self.assertFalse(rq.orphaned(self.pr("rubenvdlinde"), "ag-2"))
        self.assertTrue(rq.orphaned(self.pr("rubenvdlinde"), "rubenvdlinde"))


if __name__ == "__main__":
    unittest.main()
