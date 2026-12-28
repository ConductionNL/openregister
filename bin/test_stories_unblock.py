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
        self.assertEqual(("held", []), su.decide(blockers, ["status:blocked", "status:needs-ruben"]), "a story that already asks gets no second comment")
        self.assertTrue(su.comment("needs-ruben", ["ConductionNL/openregister#4"]).startswith("QUESTION:"))
        self.assertIsNone(su.comment("held", []))

    def test_a_draft_or_a_question_for_ruben_is_held_even_when_every_blocker_closed(self):
        blockers = [closed("ConductionNL/openregister#1")]
        self.assertEqual(("held", []), su.decide(blockers, ["status:blocked", "status:draft"]))
        self.assertEqual(("held", []), su.decide(blockers, ["status:blocked", "status:needs-ruben"]))
        self.assertEqual(("held", []), su.decide([], ["status:blocked", "status:draft"]), "held wins over no link")

    def test_a_blocker_closed_as_duplicate_counts_as_done(self):
        self.assertEqual("release", su.decide([closed("ConductionNL/openregister#1", "duplicate")], ["status:blocked"])[0])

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
        self.comments = {10: [], 11: [], 12: []}

    def fake_gh(self, *args, data=None):
        self.calls.append((args, data))
        if args[:3] == ("-X", "GET", "search/issues"):
            return {"items": [story(n, l) for n, l in self.labels.items() if "status:blocked" in l]}
        if "/comments?" in args[0]:
            n = int(args[0].split("/issues/")[1].split("/")[0])
            return [{"body": b} for b in self.comments[n]]
        if args[:2] == ("-X", "POST") and args[2].endswith("/comments"):
            n = int(args[2].split("/issues/")[1].split("/")[0])
            self.comments[n].append(data["body"])
        if "dependencies/blocked_by" in args[0]:
            n = int(args[0].split("/issues/")[1].split("/")[0])
            return self.blockers[n]
        if args[:2] == ("-X", "DELETE"):
            n = int(args[2].split("/issues/")[1].split("/")[0])
            self.labels[n] = [l for l in self.labels[n] if l != "status:blocked"]
        if args[:2] == ("-X", "POST") and args[2].endswith("/labels"):
            n = int(args[2].split("/issues/")[1].split("/")[0])
            self.labels[n] += [l for l in data["labels"] if l not in self.labels[n]]  # labels are a set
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

    def test_ready_is_added_before_blocked_is_removed(self):
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print"):
            su.main([])
        writes = [(c[0][1], c[0][2].rsplit("/", 1)[-1]) for c in self.writes()]
        self.assertEqual([("POST", "labels"), ("POST", "comments"), ("DELETE", "status:blocked")], writes, "add ready, comment, then drop blocked")

    def test_a_failed_search_page_still_ends_with_a_counts_line(self):
        def search(*args, data=None):
            if args[:3] == ("-X", "GET", "search/issues"):
                page = int([a for a in args if str(a).startswith("page=")][0].split("=")[1])
                if page == 2:
                    raise RuntimeError("HTTP 502")
                return {"items": [story(1000 + i, ["story", "status:blocked"]) for i in range(100)]}
            return []

        with mock.patch.object(su, "gh", side_effect=search), mock.patch.object(su.time, "sleep"), mock.patch("builtins.print") as out:
            code = su.main(["--dry-run"])
        lines = [c[0][0] for c in out.call_args_list]
        self.assertEqual(1, code, "a failed search page is a failed step")
        self.assertIn("without a link 100", lines[-1], "the stories of the first page are still handled")
        self.assertTrue(lines[-1].endswith(", search failed"))
        self.assertTrue(any(l.startswith("search\tfailed\tpage 2") for l in lines))

    def test_a_round_that_reads_every_page_exits_zero(self):
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print") as out:
            self.assertEqual(0, su.main([]))
        self.assertNotIn("search failed", out.call_args_list[-1][0][0])

    def test_a_comment_that_failed_after_the_label_write_is_retried_once(self):
        failing = {"n": 0}

        def comment_fails_once(*args, data=None):
            if args[:2] == ("-X", "POST") and args[2].endswith("/comments") and failing["n"] == 0:
                failing["n"] += 1
                raise RuntimeError("HTTP 502")
            return self.fake_gh(*args, data=data)

        with mock.patch.object(su, "gh", side_effect=comment_fails_once), mock.patch("builtins.print"):
            su.main([])
            self.assertEqual(["story", "status:blocked", "status:ready"], self.labels[10], "ready written, blocked kept for the next run")
            self.assertEqual([], self.comments[10])
            su.main([])
            su.main([])
        self.assertEqual(["story", "status:ready"], self.labels[10])
        self.assertEqual(1, len(self.comments[10]), "the next run writes the one comment")
        self.assertTrue(self.comments[10][0].startswith("Every story this one waited on is closed"))

    def test_a_story_that_has_its_comment_gets_no_second_one(self):
        # the comment went through but dropping the blocked label did not
        self.labels[10].append("status:ready")
        self.comments[10].append(su.comment("release", ["ConductionNL/hydra#5"]))
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print"):
            su.main([])
        self.assertEqual(1, len(self.comments[10]))
        self.assertNotIn("status:blocked", self.labels[10])

    def test_a_not_planned_blocker_comments_before_the_label(self):
        self.blockers[10][0]["state_reason"] = "not_planned"
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print"):
            su.main([])
            su.main([])
        writes = [c[0][2].rsplit("/", 1)[-1] for c in self.writes()]
        self.assertEqual(["comments", "labels"], writes, "the comment first, and the held story is not touched again")
        self.assertIn("status:needs-ruben", self.labels[10])
        self.assertEqual(1, len(self.comments[10]))

    def test_a_failed_write_is_counted_and_the_run_goes_on(self):
        self.blockers[11] = self.blockers[10]
        failing = {"n": 0}

        def flaky(*args, data=None):
            if args[:2] == ("-X", "POST") and args[2].endswith("/labels") and failing["n"] == 0:
                failing["n"] += 1
                raise RuntimeError("HTTP 502")
            return self.fake_gh(*args, data=data)

        with mock.patch.object(su, "gh", side_effect=flaky), mock.patch("builtins.print") as out:
            su.main([])
        last = out.call_args_list[-1][0][0]
        self.assertIn("released 1", last, "only the story whose writes went through counts as released")
        self.assertIn("failed 1", last)
        self.assertIn("status:ready", self.labels[11], "the story after the failure is still released")
        self.assertIn("status:blocked", self.labels[10], "the failed story keeps its blocked label")

    def test_every_blocked_story_is_read_past_200(self):
        pages = []

        def search(*args, data=None):
            if args[:3] == ("-X", "GET", "search/issues"):
                page = int([a for a in args if str(a).startswith("page=")][0].split("=")[1])
                pages.append(page)
                count = 100 if page < 3 else 15
                return {"items": [story(page * 1000 + i, ["story", "status:blocked"]) for i in range(count)]}
            return []

        with mock.patch.object(su, "gh", side_effect=search), mock.patch.object(su.time, "sleep"), mock.patch("builtins.print") as out:
            su.main(["--dry-run"])
        self.assertEqual([1, 2, 3], pages)
        self.assertIn("without a link 215", out.call_args_list[-1][0][0])

    def test_a_dry_run_writes_nothing(self):
        with mock.patch.object(su, "gh", side_effect=self.fake_gh), mock.patch("builtins.print") as out:
            su.main(["--dry-run"])
        self.assertEqual([], self.writes())
        self.assertIn("released 1, waiting 1, without a link 1", out.call_args_list[-1][0][0])


if __name__ == "__main__":
    unittest.main()
