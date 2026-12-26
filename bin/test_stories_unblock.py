#!/usr/bin/env python3
"""Unit tests for the release decision in bin/stories-unblock.py.

  python3 bin/test_stories_unblock.py
"""
import importlib.util
import os
import unittest
from unittest import mock

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("stories_unblock", os.path.join(HERE, "stories-unblock.py"))
su = importlib.util.module_from_spec(spec)
spec.loader.exec_module(su)


def closed(r, reason="completed"):
    return {"ref": r, "state": "closed", "state_reason": reason}


def opened(r):
    return {"ref": r, "state": "open", "state_reason": None}


def story(n, labels, repo="openregister"):
    return {
        "repository_url": f"https://api.github.com/repos/ConductionNL/{repo}",
        "number": n,
        "labels": [{"name": l} for l in labels],
    }


class Decide(unittest.TestCase):
    def test_all_blockers_closed_releases_the_story(self):
        action, refs = su.decide([closed("ConductionNL/openregister#1"), closed("ConductionNL/hydra#2")], ["story", "status:blocked"])
        self.assertEqual("release", action)
        self.assertEqual(["ConductionNL/openregister#1", "ConductionNL/hydra#2"], refs, "cross-repository blockers count the same way")

    def test_one_open_blocker_keeps_it_blocked(self):
        action, refs = su.decide([closed("ConductionNL/openregister#1"), opened("ConductionNL/openregister#3")], ["status:blocked"])
        self.assertEqual(("wait", ["ConductionNL/openregister#3"]), (action, refs))
        self.assertIsNone(su.comment(action, refs), "a waiting story gets no comment")

    def test_no_links_is_blocked_for_another_reason(self):
        self.assertEqual(("nolink", []), su.decide([], ["status:blocked"]))

    def test_a_blocker_closed_as_not_planned_asks_ruben_once(self):
        blockers = [closed("ConductionNL/openregister#1"), closed("ConductionNL/openregister#4", "not_planned")]
        self.assertEqual(("needs-ruben", ["ConductionNL/openregister#4"]), su.decide(blockers, ["status:blocked"]))
        self.assertEqual(("asked", ["ConductionNL/openregister#4"]), su.decide(blockers, ["status:blocked", "status:needs-ruben"]))
        self.assertTrue(su.comment("needs-ruben", ["ConductionNL/openregister#4"]).startswith("QUESTION:"))
        self.assertIsNone(su.comment("asked", ["ConductionNL/openregister#4"]), "a story that already asks gets no second comment")

    def test_the_release_comment_names_the_blockers(self):
        text = su.comment("release", ["ConductionNL/openregister#1", "ConductionNL/hydra#2"])
        self.assertIn("ConductionNL/openregister#1, ConductionNL/hydra#2", text)


class Run(unittest.TestCase):
    """main() against a fake GitHub: what it writes, and that a second run writes nothing."""

    def setUp(self):
        self.calls = []
        self.labels = {
            10: ["story", "status:blocked"],
            11: ["story", "status:blocked"],
            12: ["story", "status:blocked"],
        }
        self.blockers = {
            10: [{"repository_url": "https://api.github.com/repos/ConductionNL/hydra", "number": 5, "state": "closed", "state_reason": "completed"}],
            11: [{"repository_url": "https://api.github.com/repos/ConductionNL/openregister", "number": 6, "state": "open", "state_reason": None}],
            12: [],
        }

    def fake_gh(self, *args, data=None):
        self.calls.append((args, data))
        if args[:3] == ("-X", "GET", "search/issues"):
            return {"items": [story(n, l) for n, l in self.labels.items() if "status:blocked" in l]}
        if "dependencies/blocked_by" in args[0]:
            n = int(args[0].split("/issues/")[1].split("/")[0])
            return self.blockers[n]
        if args[:2] == ("-X", "DELETE"):
            n = int(args[2].split("/issues/")[1].split("/")[0])
            self.labels[n] = [l for l in self.labels[n] if l != "status:blocked"]
        if args[:2] == ("-X", "POST") and args[2].endswith("/labels"):
            n = int(args[2].split("/issues/")[1].split("/")[0])
            self.labels[n] += data["labels"]
        return {}

    def writes(self):
        return [c for c in self.calls if c[0][:2] in (("-X", "POST"), ("-X", "DELETE"))]

    def test_a_run_releases_only_the_closed_story_and_a_second_run_changes_nothing(self):
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print"):
            su.main([])
            first = self.writes()
            self.calls = []
            su.main([])
            second = self.writes()

        self.assertEqual(["story", "status:ready"], self.labels[10])
        self.assertEqual(["story", "status:blocked"], self.labels[11])
        self.assertEqual(["story", "status:blocked"], self.labels[12])
        self.assertEqual(3, len(first), "drop blocked, add ready, one comment")
        self.assertEqual([], second)

    def test_a_dry_run_writes_nothing(self):
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print") as out:
            su.main(["--dry-run"])
        self.assertEqual([], self.writes())
        self.assertIn("released 1, waiting 1, without a link 1", out.call_args_list[-1][0][0])


if __name__ == "__main__":
    unittest.main()
