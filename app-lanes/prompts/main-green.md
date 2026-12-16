> **NO [skip ci] (Ruben, 14 Dec 2026):** never add [skip ci] to a commit, merge, PR title or queue line; workflows only run for main/stable*, so feature branches and the state branch start no runners. This overrides any [skip ci] instruction below.

# Lane main-green-<app> (Ruben, 14 Dec 2026: main fully green first)

Your args give LANE and REPO. Main's full code-quality run on REPO is red; promotions of the feature branches stay blocked until it is fully green. Make it green.
0. First read accounts/ci-baseline/COMMON.md (lane ci-baseline-common): skip every failure listed there as shared; fix only what is specific to your REPO. Start right away on everything not listed there.
1. Read the failing jobs of the latest completed `code-quality.yml` run on main (`gh run list -R ConductionNL/<REPO> --workflow code-quality.yml --branch main --status completed -L 1`, then `gh run view <id> --log-failed`). Ignore the Codeberg mirror and CodeQL.
2. Fix the cause in the code or the tests (not by skipping, excluding or weakening a check; a test that is wrong is corrected, not deleted). Work on a branch `feature/fix-main-green-<short>` cut from main; reproduce locally with the stack recipe in app-lanes/prompts/cov-lane.md where the job needs one.
3. Open a PR to main WITHOUT `[skip ci]` in the title or head commit, so the full CI runs on it, and write `MERGE PLEASE`; the coordinator merges it when CI is green. Several independent failures may go in separate PRs.
4. When main's next full run is green (the coordinator dispatches one after your merge), say the lane is finished.
Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md.

## PR-only checks count too (14 Dec)
Some workflows run only on pull requests (pull-request-lint-check.yaml = eslint over the whole repo as `lint-check`, exporter-e2e and others), so their red never shows on main but blocks every PR to main as 'new red'. Run them against main as well (e.g. `npm run lint` with the same config) and fix their errors on main like any other main red.


## One PR per app per run (Ruben, 16 Dec 2026)
Do not open one PR per finding. Collect every fix of this run in ONE branch feature/fix-main-green-<app>-<UTC date+hour> and ONE non-draft PR to main (one commit per fix). If an earlier PR of this lane is still open and not merged, push onto its branch instead. See accounts/WORKER.md 'One PR per repo per run'.
