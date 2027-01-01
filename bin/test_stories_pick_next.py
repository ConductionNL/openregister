import importlib.util
import os
import unittest

spec = importlib.util.spec_from_file_location("pick", os.path.join(os.path.dirname(__file__), "stories-pick.py"))
pick = importlib.util.module_from_spec(spec)
spec.loader.exec_module(pick)


def story(n, prio, pts, created="2027-01-01T00:00:00Z"):
    labels = [{"name": f"priority:{prio}"}, {"name": f"points:{pts}"}, {"name": "model:any"}]
    return {"number": n, "labels": labels, "created_at": created, "title": f"s{n}",
            "repository_url": "https://api.github.com/repos/ConductionNL/dossiq"}


class Args:
    worker, assignee, login, model, story = "ag-3", "algorithm-conduction", "", "sonnet", None


class Next(unittest.TestCase):
    def setUp(self):
        self.saved = (pick.search, pick.cmd_claim, pick.gh, pick.claimlock.holder)
        pick.claimlock.holder = lambda ref, hours, live=False: None

    def tearDown(self):
        pick.search, pick.cmd_claim, pick.gh, pick.claimlock.holder = self.saved

    def test_one_session_stories_come_first_within_a_priority(self):
        pick.search = lambda q, pages=10: [story(1, 5, 5), story(2, 5, 2), story(3, 5, 3), story(4, 2, 8)]
        self.assertEqual([i["number"] for i in pick.ready("")], [4, 3, 2, 1])

    def test_next_skips_lost_claims_and_prints_the_first_it_wins(self):
        pick.search = lambda q, pages=10: [] if " label:status:claimed" in q else [story(1, 5, 3), story(2, 5, 2)]
        tried = []

        def claim(a):
            tried.append(a.story)
            if a.story.endswith("#1"):
                raise SystemExit(3)
        pick.cmd_claim = claim
        pick.gh = lambda path, *args, data=None: {"title": "two", "body": "As a user ..."}
        pick.cmd_next(Args())
        self.assertEqual(tried[:2], ["ConductionNL/dossiq#1", "ConductionNL/dossiq#2"])

    def test_next_skips_a_story_its_token_cannot_claim(self):
        pick.search = lambda q, pages=10: [] if " label:status:claimed" in q else [story(1, 5, 3), story(2, 5, 2)]
        tried = []

        def claim(a):
            tried.append(a.story)
            if a.story.endswith("#1"):
                raise RuntimeError("HTTP 403: Resource not accessible by personal access token")
        pick.cmd_claim = claim
        pick.gh = lambda path, *args, data=None: {"title": "two", "body": ""}
        pick.cmd_next(Args())
        self.assertEqual(tried[:2], ["ConductionNL/dossiq#1", "ConductionNL/dossiq#2"])

    def test_next_exits_2_when_nothing_is_left(self):
        pick.search = lambda q, pages=10: []
        with self.assertRaises(SystemExit) as e:
            pick.cmd_next(Args())
        self.assertEqual(e.exception.code, 2)


if __name__ == "__main__":
    unittest.main()
