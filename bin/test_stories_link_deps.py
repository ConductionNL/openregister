#!/usr/bin/env python3
"""Tests for bin/stories-link-deps.py: which blockers a story names (.github#1291).

Run: python3 -m unittest bin/test_stories_link_deps.py
"""
import importlib.util
import os
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("stories_link_deps", os.path.join(HERE, "stories-link-deps.py"))
link = importlib.util.module_from_spec(spec)
spec.loader.exec_module(link)

OWN = "ConductionNL/dossiq"


class NamedBlockers(unittest.TestCase):
    def test_a_same_repo_ref_in_a_depends_on_section(self):
        body = "As a user...\n\n## Depends on\n\n- #10441\n\n## Context\n\nSee #99 for history."
        self.assertEqual(link.named_blockers(body, [], OWN), [(OWN, 10441)])

    def test_cross_repo_refs_in_a_comment(self):
        got = link.named_blockers("", ["Waits on openregister#17165, ConductionNL/decidiq#3283."], OWN)
        self.assertEqual(got, [("ConductionNL/openregister", 17165), ("ConductionNL/decidiq", 3283)])

    def test_a_repo_name_with_a_dot(self):
        got = link.named_blockers("", ["Blocked on .github#1291 until it merges."], OWN)
        self.assertEqual(got, [("ConductionNL/.github", 1291)])

    def test_a_pr_url_is_named(self):
        got = link.named_blockers("", ["Depends on https://github.com/ConductionNL/hydra/pull/12"], OWN)
        self.assertEqual(got, [("ConductionNL/hydra", 12)])

    def test_a_ref_inside_a_code_block_is_ignored(self):
        body = "## Depends on\n\n```\nWaits on #5\n```\n\nNothing else, and `blocked on #6` is an example."
        self.assertEqual(link.named_blockers(body, [], OWN), [])

    def test_a_removed_dependency_is_not_re_added(self):
        comments = ["Waits on #7 and #8.", "Dependency #7 removed: the fix landed another way."]
        self.assertEqual(link.named_blockers("", comments, OWN), [(OWN, 8)])

    def test_a_removal_line_drops_only_what_it_removes(self):
        comments = ["Waits on #7 and #8.", "Dependency #7 removed; still waits on #8"]
        self.assertEqual(link.named_blockers("", comments, OWN), [(OWN, 8)])

    def test_a_ref_in_brackets_after_a_person_is_not_a_blocker(self):
        self.assertEqual(link.named_blockers("", ["waits for Ruben (see #44)"], OWN), [])

    def test_a_ref_in_brackets_after_an_issue_blocker_stays_with_it(self):
        self.assertEqual(link.named_blockers("", ["Waits on #5 (and #6)"], OWN), [(OWN, 5), (OWN, 6)])

    def test_refs_outside_a_blocker_sentence_are_not_blockers(self):
        self.assertEqual(link.named_blockers("Found while working #12. Refs #13.", [], OWN), [])

    def test_a_ref_named_twice_is_listed_once(self):
        body = "## Depends on\n\n- #4\n"
        self.assertEqual(link.named_blockers(body, ["Still waits on #4."], OWN), [(OWN, 4)])


class ClosedByPr(unittest.TestCase):
    def test_the_issues_a_pr_closes(self):
        body = "Fixes things.\n\nCloses #3\nCloses ConductionNL/.github#1291\nRefs #9\nDelivers hydra#5"
        self.assertEqual(
            link.closed_by_pr(body, OWN),
            [(OWN, 3), ("ConductionNL/.github", 1291), ("ConductionNL/hydra", 5)],
        )

    def test_a_pr_that_closes_nothing(self):
        self.assertEqual(link.closed_by_pr("Refs #9 only.", OWN), [])


class Runs(unittest.TestCase):
    """The run-level behaviour, with the API replaced."""

    def setUp(self):
        self.calls = []
        self.saved = (link.gh, link.pages, link.issue, link.search)
        link.issue = lambda repo, num: {"id": num * 10, "number": num}

    def tearDown(self):
        link.gh, link.pages, link.issue, link.search = self.saved

    def test_one_unreadable_story_does_not_end_the_run(self):
        stories = [
            {"repository_url": "https://api.github.com/repos/ConductionNL/a", "number": 1, "title": "bad", "body": ""},
            {"repository_url": "https://api.github.com/repos/ConductionNL/a", "number": 2, "title": "good", "body": "## Depends on\n\n- #9\n"},
        ]
        link.search = lambda q: stories

        def pages(path):
            if "/issues/1/comments" in path:
                raise RuntimeError("boom")
            return []

        link.pages = pages
        link.gh = lambda *a, **k: self.calls.append(a) or {}
        import contextlib
        import io
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            link.backfill(dry=True)
        self.assertIn("ConductionNL/a#1: could not be read or linked (boom)", out.getvalue())
        self.assertIn("ConductionNL/a#2: would link ConductionNL/a#9", out.getvalue())

    def test_move_split_twice_deletes_nothing_and_posts_nothing(self):
        # Every story blocked by X is already linked to the successors and no longer to X.
        link.pages = lambda path: []
        link.gh = lambda *a, **k: self.calls.append(a) or {}
        link.move_split("ConductionNL/a#1", ["ConductionNL/a#2"], dry=False)
        self.assertEqual(self.calls, [])

    def test_move_split_skips_a_story_already_moved(self):
        dep = {"repository_url": "https://api.github.com/repos/ConductionNL/a", "number": 5}

        def pages(path):
            if path.endswith("/dependencies/blocking"):
                return [dep]
            return [{"repository_url": "https://api.github.com/repos/ConductionNL/a", "number": 2}]

        link.pages = pages
        link.gh = lambda *a, **k: self.calls.append(a) or {}
        link.move_split("ConductionNL/a#1", ["ConductionNL/a#2"], dry=False)
        self.assertEqual(self.calls, [])

    def test_move_split_moves_a_story_still_blocked_by_the_old_one(self):
        dep = {"repository_url": "https://api.github.com/repos/ConductionNL/a", "number": 5}

        def pages(path):
            if path.endswith("/dependencies/blocking"):
                return [dep]
            return [{"repository_url": "https://api.github.com/repos/ConductionNL/a", "number": 1}]

        link.pages = pages
        link.gh = lambda *a, **k: self.calls.append(a) or {}
        import contextlib
        import io
        with contextlib.redirect_stdout(io.StringIO()):
            link.move_split("ConductionNL/a#1", ["ConductionNL/a#2"], dry=False)
        kinds = [a[0] for a in self.calls]
        self.assertTrue(any(k.endswith("/dependencies/blocked_by") for k in kinds))
        self.assertTrue(any("/dependencies/blocked_by/10" in k for k in kinds))
        self.assertTrue(any(k.endswith("/comments") for k in kinds))


if __name__ == "__main__":
    unittest.main()
