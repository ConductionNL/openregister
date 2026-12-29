#!/usr/bin/env python3
"""Tests for bin/slice.py: which classes of a cleanup story another worker is already changing (.github#1297).

Run: python3 -m unittest bin/test_slice.py
"""
import importlib.util
import os
import random
import unittest
from datetime import datetime, timedelta, timezone

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("slice_tool", os.path.join(HERE, "slice.py"))
slice_tool = importlib.util.module_from_spec(spec)
spec.loader.exec_module(slice_tool)

NOW = datetime(2026, 12, 28, 15, 0, tzinfo=timezone.utc)


def comment(body, minutes_ago, login="codyx-conduction"):
    at = (NOW - timedelta(minutes=minutes_ago)).strftime("%Y-%m-%dT%H:%M:%SZ")
    return {"body": body, "created_at": at, "user": {"login": login}}


class SliceComments(unittest.TestCase):
    def test_a_recent_slice_comment_marks_its_class_taken(self):
        taken = slice_tool.comment_slices([comment("Slice: lib/Service/Foo/BarService.php by cx-1", 30)], NOW)
        self.assertEqual(taken, {"BarService": "cx-1"})

    def test_a_slice_comment_two_hours_old_no_longer_counts(self):
        taken = slice_tool.comment_slices([comment("Slice: BarService by cx-1", 120)], NOW)
        self.assertEqual(taken, {})

    def test_the_workers_own_slice_is_not_taken_from_it(self):
        taken = slice_tool.comment_slices([comment("Slice: BarService by dd-6", 10)], NOW, worker="dd-6")
        self.assertEqual(taken, {})

    def test_several_classes_in_one_comment_and_no_by_falls_back_to_the_author(self):
        taken = slice_tool.comment_slices([comment("Progress so far.\nSlice: `Foo`, Bar.php and Baz", 5, "x")], NOW)
        self.assertEqual(taken, {"Foo": "x", "Bar": "x", "Baz": "x"})

    def test_a_method_named_with_the_class_is_the_class(self):
        body = "Slice: lib/Service/AuditHashService.php (verifyChainRow, verifyAll) and Foo::bar by cx-6"
        self.assertEqual(slice_tool.comment_slices([comment(body, 15)], NOW), {"AuditHashService": "cx-6", "Foo": "cx-6"})


class OpenPullRequests(unittest.TestCase):
    def test_refs_to_the_story_in_either_form(self):
        self.assertTrue(slice_tool.refs_story("Refs #19396", "ConductionNL/openregister", 19396))
        self.assertTrue(slice_tool.refs_story("refs ConductionNL/openregister#19396\n", "ConductionNL/openregister", 19396))
        self.assertFalse(slice_tool.refs_story("Refs #193961", "ConductionNL/openregister", 19396))
        self.assertFalse(slice_tool.refs_story("Closes #19396", "ConductionNL/openregister", 19396))

    def test_a_class_an_open_pr_changes_is_taken_without_a_slice_comment(self):
        prs = [{"number": 20688, "body": "Worker: cx-2", "files": [
            "lib/Service/Query/ReferencedRowJoinSql.php",
            "tests/Unit/Service/Query/RelatedRowApplyRunTest.php",
            "scripts/component-map.csv",
        ]}]
        self.assertEqual(slice_tool.pr_slices(prs), {"ReferencedRowJoinSql": "PR #20688"})

    def test_the_workers_own_pr_does_not_block_it(self):
        prs = [{"number": 1, "body": "text\nWorker: dd-6\n", "files": ["lib/A.php"]}]
        self.assertEqual(slice_tool.pr_slices(prs, worker="dd-6"), {})


class ComponentMapRows(unittest.TestCase):
    PATCH = (
        "@@ -10,3 +10,4 @@\n"
        " Old/Thing.php,Area\n"
        "+BackgroundJob/Support/TaskSubstitutionPages.php,Tasks\n"
        "+++ b/ignored\n"
    )

    def test_added_rows_are_read_by_their_first_column(self):
        self.assertEqual(slice_tool.csv_rows(self.PATCH), ["BackgroundJob/Support/TaskSubstitutionPages.php"])
        self.assertEqual(slice_tool.csv_rows(None), [])

    def test_a_csv_only_pr_marks_its_class_as_taken(self):
        prs = [{"number": 21014, "body": "Refs x#1\nWorker: dd-3\n", "files": ["scripts/component-map.csv"],
                "rows": slice_tool.csv_rows(self.PATCH)}]
        self.assertEqual(slice_tool.pr_slices(prs, worker="cx-1"), {"TaskSubstitutionPages": "PR #21014"})

    def test_the_same_worker_name_in_a_later_run_is_named_its_own_pr(self):
        prs = [{"number": 21014, "body": "Refs x#1\nWorker: dd-3\n", "files": ["scripts/component-map.csv"],
                "rows": slice_tool.csv_rows(self.PATCH)}]
        self.assertEqual(slice_tool.pr_slices(prs, worker="dd-3"), {})
        self.assertEqual(slice_tool.own_slices(prs, "dd-3"), {"TaskSubstitutionPages": "PR #21014"})
        self.assertEqual(slice_tool.own_slices(prs, "cx-1"), {})

    def test_a_class_file_of_the_same_worker_is_also_its_own(self):
        prs = [{"number": 7, "body": "Worker: dd-3\n", "files": ["lib/A/Foo.php"], "rows": []}]
        self.assertEqual(slice_tool.own_slices(prs, "dd-3"), {"Foo": "PR #7"})



class Offer(unittest.TestCase):
    def test_a_taken_class_is_never_offered(self):
        taken = {"Foo": "cx-1", "Bar": "PR #2"}
        candidates = ["lib/Service/Foo.php", "lib/Service/Bar.php", "lib/Service/Baz.php"]
        for seed in range(20):
            self.assertEqual(slice_tool.offer(candidates, taken, random.Random(seed)), "lib/Service/Baz.php")

    def test_the_offer_starts_at_a_random_point(self):
        candidates = [f"lib/C{i}.php" for i in range(10)]
        offered = {slice_tool.offer(candidates, {}, random.Random(seed)) for seed in range(40)}
        self.assertGreater(len(offered), 3)

    def test_nothing_is_offered_when_every_class_is_taken(self):
        self.assertIsNone(slice_tool.offer(["lib/Foo.php"], {"Foo": "cx-1"}))

    def test_a_lock_ref_is_unchanged_for_paths_and_names(self):
        self.assertEqual(slice_tool.ref("o/r", "lib/Service/Foo.php"), "o/r#slice-Foo")
        self.assertEqual(slice_tool.ref("o/r", "Foo"), "o/r#slice-Foo")
        self.assertEqual(slice_tool.ref("o/r", "lib/Service/Dir/"), "o/r#slice-Dir")


if __name__ == "__main__":
    unittest.main()
