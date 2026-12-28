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


class BranchStory(unittest.TestCase):
    def test_a_feature_branch_names_its_story(self):
        self.assertEqual(link.branch_story("feature/17163/report-conditions"), 17163)

    def test_other_branches_name_no_story(self):
        for ref in ("hotfix/x", "feature/test-coverage", "main", "", None):
            self.assertIsNone(link.branch_story(ref))

    def test_a_full_ref_with_the_branch_number_names_the_story_repo(self):
        body = "Refs ConductionNL/.github#1304\nSpec: none"
        self.assertEqual(link.branch_story_repos(body, "ConductionNL/openregister", 1304), ["ConductionNL/.github", "ConductionNL/openregister"])

    def test_without_a_matching_ref_the_story_is_in_the_pr_repo(self):
        body = "Refs ConductionNL/.github#99"
        self.assertEqual(link.branch_story_repos(body, "ConductionNL/openregister", 1304), ["ConductionNL/openregister"])

    def test_only_a_story_labelled_issue_counts(self):
        self.assertTrue(link.is_story({"labels": [{"name": "story"}]}))
        self.assertFalse(link.is_story({"labels": [{"name": "bug"}]}))
        self.assertFalse(link.is_story({"labels": [{"name": "story"}], "pull_request": {}}))
        self.assertFalse(link.is_story(None))


if __name__ == "__main__":
    unittest.main()
