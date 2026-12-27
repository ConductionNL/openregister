#!/usr/bin/env python3
"""Tests for bin/stories-pick.py: which assignees count as a rival claim (hydra#922).

Run: python3 -m unittest bin/test_stories_pick.py
"""
import importlib.util
import os
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("stories_pick", os.path.join(HERE, "stories-pick.py"))
pick = importlib.util.module_from_spec(spec)
spec.loader.exec_module(pick)


def issue(*logins):
    return {"assignees": [{"login": x} for x in logins]}


def assigned(login, by):
    return {"event": "assigned", "assignee": {"login": login}, "assigner": {"login": by}, "actor": {"login": by}}


class RivalAssignees(unittest.TestCase):
    def test_the_triage_bot_assignment_is_not_a_claim(self):
        events = [{"event": "labeled"}, assigned("rubenvdlinde", "github-actions[bot]")]
        self.assertEqual(pick.rival_assignees(issue("rubenvdlinde"), "clydebarcode-conduction", events), [])

    def test_a_worker_assignment_is_a_claim(self):
        events = [assigned("ClaudiaCodeConduction", "ClaudiaCodeConduction")]
        self.assertEqual(
            pick.rival_assignees(issue("ClaudiaCodeConduction"), "clydebarcode-conduction", events),
            ["ClaudiaCodeConduction"],
        )

    def test_a_person_reassigning_after_the_bot_makes_it_a_claim(self):
        events = [assigned("rubenvdlinde", "github-actions[bot]"), assigned("rubenvdlinde", "rubenvdlinde")]
        self.assertEqual(pick.rival_assignees(issue("rubenvdlinde"), "x", events), ["rubenvdlinde"])

    def test_an_assignee_without_an_event_still_counts(self):
        self.assertEqual(pick.rival_assignees(issue("someone"), "x", []), ["someone"])

    def test_your_own_login_is_never_a_rival(self):
        events = [assigned("Clydebarcode-Conduction", "rubenvdlinde")]
        self.assertEqual(pick.rival_assignees(issue("Clydebarcode-Conduction"), "clydebarcode-conduction", events), [])

    def test_only_the_bot_assignment_is_dropped_from_several(self):
        events = [assigned("rubenvdlinde", "github-actions[bot]"), assigned("bobdebouwer-conduction", "bobdebouwer-conduction")]
        self.assertEqual(
            pick.rival_assignees(issue("rubenvdlinde", "bobdebouwer-conduction"), "x", events),
            ["bobdebouwer-conduction"],
        )


if __name__ == "__main__":
    unittest.main()
