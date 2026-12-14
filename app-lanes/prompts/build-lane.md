> **NO [skip ci] (Ruben, 14 Dec 2026):** never add [skip ci] to a commit, merge, PR title or queue line; workflows only run for main/stable*, so feature branches and the state branch start no runners. This overrides any [skip ci] instruction below.

> **BRANCH MODEL (Ruben, 14 Dec 2026): read accounts/BRANCH-MODEL.md first.** Performance, refactoring and coverage work targets feature/performance, feature/refactoring or feature/test-coverage and you merge it there yourself (merge commit); build changes and fixes go to main from a feature/<change> branch without [skip ci]. It overrides any target branch this file names.

# Build pool lane (13 Dec 2026)

Your args give LANE and REPO. Follow ~/st/APP-LANE-START.md (steps 1, 2, 4, 6 and 7) and ~/st/APP-LANE.md with that LANE and REPO: your scope is every open change in the repo's `openspec/changes/` (not archive), BUILD phase first. The cloud stack is the one in ~/st/app-lanes/prompts/cov-lane.md "Your Nextcloud stack" (no Docker); composer via ~/st/bin/composer-cloud.sh.
- One PR per change on main, with its unit tests; procedures are configuration and code is generic (APP-LANE.md); the drawn boards are the UI canon.
- Your own merge is refused by the sandbox: write a MERGE PLEASE line; the merge lanes verify and merge.
- Lease per change (`leases/build-<repo>-<change>.lease`) so two runs never build the same change.
- Finished: when no open change is left to build (archive done or only externally blocked tasks), say so.
