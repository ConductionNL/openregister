#!/usr/bin/env python3
"""Tests for bin/slice.py: which classes of a cleanup story another worker is already changing (.github#1297).

Run: python3 -m unittest bin/test_slice.py
"""
import importlib.util
import os
import random
import sys
from unittest import mock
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

    def test_the_workers_own_open_pr_from_an_earlier_run_blocks_the_same_slice(self):
        prs = [{"number": 1, "body": "text\nWorker: dd-6\n", "files": ["lib/A.php"]},
               {"number": 2, "body": "Worker: cx-1", "files": ["lib/B.php"]}]
        self.assertEqual(slice_tool.pr_slices(prs, worker="dd-6"),
                         {"A": "PR #1 (your own open PR)", "B": "PR #2"})
        self.assertEqual(slice_tool.offer(["lib/A.php", "lib/C.php"], slice_tool.pr_slices(prs, worker="dd-6")), "lib/C.php")

    def test_the_workers_own_recent_slice_comment_still_does_not_block_it(self):
        taken = slice_tool.comment_slices([comment("Slice: Foo by dd-2", 20)], NOW, worker="dd-2")
        self.assertEqual(taken, {})


class Offer(unittest.TestCase):
    def test_a_class_an_open_pr_only_maps_in_the_component_map_is_taken(self):
        patch = ("@@ -5920,0 +5921,2 @@\n BackgroundJob/Support/AutoTransitionServices.php,,BackgroundJob,,,,,Processes\n"
                 "+BackgroundJob/Support/AutoTransitionActorCheck.php,,BackgroundJob,,,,,Processes\n"
                 "+Service/Sparql/,,Service,,,,,Core\n")
        files = slice_tool.pr_files([{"filename": "scripts/component-map.csv", "patch": patch}])
        taken = slice_tool.pr_slices([{"number": 21126, "body": "Refs #16986", "files": files}])
        self.assertEqual(taken, {"AutoTransitionActorCheck": "PR #21126"})

    def test_a_lib_file_counts_as_before_and_a_pr_without_a_class_takes_nothing(self):
        files = slice_tool.pr_files([{"filename": "lib/Service/FooService.php", "patch": "+<?php"},
                                     {"filename": "README.md", "patch": "+Foo.php,,x"}])
        self.assertEqual(files, ["lib/Service/FooService.php", "README.md"])
        self.assertEqual(slice_tool.pr_slices([{"number": 1, "body": "", "files": files}]), {"FooService": "PR #1"})
        self.assertEqual(slice_tool.pr_files([{"filename": "scripts/component-map.csv"}]), ["scripts/component-map.csv"])

    def test_a_coverage_pr_that_only_adds_a_test_takes_its_class(self):
        files = ["tests/Unit/Search/Service/Reporting/HtmlReportWriterTest.php", "tests/javascript/store/fooStore.spec.js",
                 "tests/Unit/bootstrap.php"]
        taken = slice_tool.pr_slices([{"number": 21617, "body": "Refs #21587", "files": files}])
        self.assertEqual(taken, {"HtmlReportWriter": "PR #21617", "fooStore": "PR #21617"})

    def test_a_test_with_a_suffix_takes_the_class_it_tests(self):
        files = ["tests/Unit/Service/FlowStepConditionReaderBehaviourTest.php", "tests/Unit/Service/AuditCoverageTest.php"]
        taken = slice_tool.pr_slices([{"number": 21583, "body": "Refs #17037", "files": files}])
        self.assertEqual(taken["FlowStepConditionReader"], "PR #21583")
        self.assertEqual(taken["Audit"], "PR #21583")
        self.assertEqual(taken["AuditCoverage"], "PR #21583")

    def test_a_test_only_pr_refuses_the_claim_and_hides_the_class_from_pick(self):
        pull = {"number": 21583, "body": "Refs ConductionNL/openregister#17037\nWorker: dd-1"}
        files = [{"filename": "tests/Unit/Service/FlowStepConditionReaderTest.php"}]
        calls = []

        def fake_gh(path):
            calls.append(path)
            if "/comments" in path:
                return []
            return [pull] if path.startswith("repos/ConductionNL/openregister/pulls?") else files

        story = "ConductionNL/openregister#17037"
        with mock.patch.object(slice_tool, "_gh", fake_gh):
            self.assertEqual(slice_tool.taken_for(story, "rc-3"), {"FlowStepConditionReader": "PR #21583"})
            with mock.patch.object(sys, "argv", ["slice.py", "claim", "ConductionNL/openregister",
                                                 "lib/Service/FlowStepConditionReader.php", "--worker", "rc-3", "--story", story]):
                self.assertEqual(slice_tool.main(), 3)
            self.assertIsNone(slice_tool.offer(["lib/Service/FlowStepConditionReader.php"], slice_tool.taken_for(story, "rc-3")))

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
