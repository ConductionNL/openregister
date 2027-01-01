import importlib.util
import os
import tempfile
import unittest

spec = importlib.util.spec_from_file_location("rq", os.path.join(os.path.dirname(__file__), "review-queue.py"))
rq = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rq)

MARKED = "No blockers.\n\nreview-pr ef1c8c6: strictness Standard, 2 findings inline, gates ran"
STYLED = "🟢 No blockers. Looks good."


class SkillMarker(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        os.mkdir(os.path.join(self.tmp.name, "accounts"))
        self.saved, rq.ST = rq.ST, self.tmp.name

    def tearDown(self):
        rq.ST = self.saved
        self.tmp.cleanup()

    def switch(self, text):
        with open(os.path.join(self.tmp.name, "accounts", "review-skill-enforce.txt"), "w") as f:
            f.write(text)

    def test_off_without_the_file(self):
        self.assertEqual(rq.skill_refusal("APPROVE", STYLED), "")

    def test_off_when_the_file_says_off(self):
        self.switch("off\n")
        self.assertEqual(rq.skill_refusal("APPROVE", STYLED), "")

    def test_on_refuses_an_approval_without_the_marker(self):
        self.switch("on\n")
        self.assertIn("review-pr skill", rq.skill_refusal("APPROVE", STYLED))

    def test_on_accepts_an_approval_with_the_marker(self):
        self.switch("on\n")
        self.assertEqual(rq.skill_refusal("APPROVE", MARKED), "")
        self.assertEqual(rq.skill_refusal("APPROVE", MARKED.replace("ef1c8c6", "unversioned").replace(" ran", " skipped")), "")
        self.assertEqual(rq.skill_refusal("APPROVE", MARKED.replace(" ran", " ci")), "")
        signed = MARKED.replace(" ran", " ci") + "\n\nReviewed by cb-8 at 012cc92ac3a1."
        self.assertEqual(rq.skill_refusal("APPROVE", signed), "")

    def test_on_rejects_a_malformed_marker(self):
        self.switch("on\n")
        self.assertNotEqual(rq.skill_refusal("APPROVE", MARKED.replace("Standard", "Normal")), "")
        self.assertNotEqual(rq.skill_refusal("APPROVE", MARKED.replace(" ran", " cached")), "")

    def test_on_leaves_changes_fixed_and_promotions_alone(self):
        self.switch("on\n")
        self.assertEqual(rq.skill_refusal("CHANGES", STYLED), "")
        self.assertEqual(rq.skill_refusal("FIXED", STYLED), "")
        self.assertEqual(rq.skill_refusal("APPROVE", STYLED, promotion=True), "")


if __name__ == "__main__":
    unittest.main()
