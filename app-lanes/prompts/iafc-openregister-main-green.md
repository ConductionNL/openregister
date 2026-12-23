> **STOPPED 23 Dec 10:40Z by the coordinator (Ruben: make main green with local agents).** If you are running this lane: push what you have to your branch now, write its name in `iafc/RESULTS.md`, open no new PRs, and stop.

# Lane iafc-openregister-main-green: get openregister main green again after the 23 Dec admin merges (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: openregister, branch main.

## What happened

Ruben, 23 Dec 2026: "admin merge them and then get main back to green". With the Actions queue over 200 runs deep, ten PRs were admin-merged into main at about 08:50Z without green CI: #16806, #16779, #16765, #16822, #16641, #16760, #16650, #16758, #16746, #16730. #16730 (github provider rules for an organisation sync) was red at merge time on phpcs, phpstan, Security (composer), ratchet and Newman. The others had cancelled or queued runs, so they were never checked.

## The job

1. Find main's red. Read the Code Quality run on the newest main commit once. If it is still queued, run the same gates locally on a clean clone of main: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, `npm run lint`, and the Newman collection if the run has one. Compare with `main` before the merges (the parent of #16806's merge commit) so you fix only what the merges brought in, not older debt.
2. Fix forward in small PRs to main, one concern each. Never silence an analyser: no new baseline entries, no suppressions, no lowered levels. If a finding cannot be fixed in under an hour, revert the change that caused it, in a PR that says why.
3. "Green" means every required check on main passes. Write the check list and each one's result in RESULTS.md.
4. The coordinator resolves the conflicting PRs itself on 23 Dec (Ruben: "resolve the conflicts and merge the rest") and is admin-merging every open own PR and minor dependabot bump into main. Do not touch other PR branches. Start from the newest main when you begin, since more merges land through the morning.

The coordinator admin-merges your PRs on local green. When main is green, append to `iafc/RESULTS.md` (PR numbers, the check list), create `accounts/done/iafc-openregister-main-green`, say finished.
