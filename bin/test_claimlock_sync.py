#!/usr/bin/env python3
"""Tests for the sync in bin/claimlock.py (.github#1309): a claim from a state clone far behind still lands, an
append-only log conflict keeps both sides, and any other conflict is reported as a failed sync, not as a lost claim.

Each test builds a scratch bare repository with a sig-pipeline/state branch, so nothing touches the real state branch.

Run: python3 -m unittest bin/test_claimlock_sync.py
"""
import importlib.util
import os
import shutil
import subprocess
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("claimlock", os.path.join(HERE, "claimlock.py"))
claimlock = importlib.util.module_from_spec(spec)
spec.loader.exec_module(claimlock)

BRANCH = "sig-pipeline/state"


def git(cwd, *args):
    return subprocess.run(["git", "-C", cwd, *args], capture_output=True, text=True, check=True).stdout


def write(path, text, mode="w"):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    with open(path, mode) as f:
        f.write(text)


class ClaimlockSync(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.mkdtemp()
        self.bare = os.path.join(self.tmp, "bare")
        self.url = "file://" + self.bare
        git(self.tmp, "init", "-q", "--bare", self.bare)
        self.other = self.clone("other")
        git(self.other, "checkout", "-q", "-b", BRANCH)
        write(os.path.join(self.other, "accounts", "claims", ".keep"), "")
        write(os.path.join(self.other, "accounts", "coord", "round-log.md"), "# Round log\n")
        write(os.path.join(self.other, "accounts", "WORKER.md"), "rules\n")
        git(self.other, "add", "-A")
        git(self.other, "commit", "-qm", "seed")
        git(self.other, "push", "-q", "origin", BRANCH)

    def tearDown(self):
        shutil.rmtree(self.tmp, ignore_errors=True)

    def clone(self, name, *extra):
        path = os.path.join(self.tmp, name)
        git(self.tmp, "clone", "-q", *extra, self.url, path)
        git(path, "config", "user.name", "t")
        git(path, "config", "user.email", "t@t")
        return path

    def worker_clone(self):
        """A shallow single-branch clone, as workers make it, used as the claiming worker's state dir."""
        path = self.clone("mine", "--depth", "1", "--single-branch", "--branch", BRANCH)
        claimlock.ST = path
        claimlock.sync_error = None
        return path

    def push_other(self, files, message):
        for name, text in files.items():
            write(os.path.join(self.other, name), text, "a")
        git(self.other, "add", "-A")
        git(self.other, "commit", "-qm", message)
        git(self.other, "push", "-q", "origin", BRANCH)

    def landed(self, ref):
        name = "accounts/claims/" + ref.replace("/", "_").replace("#", "_")
        return subprocess.run(["git", "-C", self.bare, "show", f"{BRANCH}:{name}"],
                              capture_output=True, text=True).stdout.split()[:1]

    def test_a_clone_more_than_50_commits_behind_still_claims(self):
        mine = self.worker_clone()
        for i in range(60):
            self.push_other({f"accounts/heartbeat/x{i}.log": f"line {i}\n"}, f"heartbeat {i}")

        self.assertTrue(claimlock.claim("ConductionNL/x#1", "dd-3", 2))
        self.assertIsNone(claimlock.sync_error)
        self.assertEqual(self.landed("ConductionNL/x#1"), ["dd-3"])
        self.assertFalse(os.path.exists(os.path.join(mine, ".git", "MERGE_HEAD")))

    def test_a_round_log_conflict_keeps_both_sides(self):
        mine = self.worker_clone()
        self.push_other({"accounts/coord/round-log.md": "- their round\n"}, "their round")
        write(os.path.join(mine, "accounts", "coord", "round-log.md"), "- my round\n", "a")
        git(mine, "commit", "-qam", "my round")

        self.assertTrue(claimlock.claim("ConductionNL/x#2", "dd-3", 2))
        log = git(self.bare, "show", f"{BRANCH}:accounts/coord/round-log.md")
        self.assertIn("- their round", log)
        self.assertIn("- my round", log)
        self.assertNotIn("=======", log)

    def test_another_conflict_is_a_failed_sync_not_a_lost_claim(self):
        mine = self.worker_clone()
        self.push_other({"accounts/WORKER.md": "their rule\n"}, "their rule")
        write(os.path.join(mine, "accounts", "WORKER.md"), "my rule\n", "a")
        git(mine, "commit", "-qam", "my rule")

        self.assertFalse(claimlock.claim("ConductionNL/x#3", "dd-3", 2))
        self.assertIsNotNone(claimlock.sync_error)
        self.assertIn("accounts/WORKER.md", claimlock.sync_error)
        self.assertIsNone(claimlock.holder("ConductionNL/x#3", 2))
        self.assertFalse(os.path.exists(os.path.join(mine, ".git", "MERGE_HEAD")))
        self.assertEqual(self.landed("ConductionNL/x#3"), [])

    def test_a_claim_held_by_another_worker_is_lost_without_a_sync_error(self):
        self.worker_clone()
        self.push_other({"accounts/claims/ConductionNL_x_4": "dd-5 2099-01-01T00:00:00Z\n"}, "claim x#4 dd-5")

        self.assertFalse(claimlock.claim("ConductionNL/x#4", "dd-3", 2))
        self.assertIsNone(claimlock.sync_error)
        self.assertEqual(self.landed("ConductionNL/x#4"), ["dd-5"])


if __name__ == "__main__":
    unittest.main()
