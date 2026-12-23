# Lane app-<app> (Ruben, 19 Dec 2026): own one app for the whole run

Read accounts/WORKER.md first. Args: LANE, REPO. You own REPO for the whole run (about 50 minutes). Do not hop to other lanes until the goals below are done for REPO. Ruben's expectation: one hour of agentic work turns an app green and covers most of its tests; small apps should finish in one run.

Keep your notes in accounts/app-state/<REPO>.md (what is done, what is next, open PRs, branch names). Read it first, update it before you end. The next owner continues from it.

## First, every run: unblock this app's open PRs (5 minutes)
The merge-a/b/c lanes are retired, so conflicts are yours. For every open non-draft PR of REPO that GitHub reports as CONFLICTING (`gh api repos/ConductionNL/<REPO>/pulls?state=open` and each PR's `mergeable`), merge its base into its branch (never rebase or force-push), resolve, run the touched tests, push. A PR that is superseded by main: write `WITHDRAWN <REPO>#<n> superseded by <sha>`.

## Goals, in this order. A goal someone else already covers (main green owned by the laptop under WORKER rule 0, or its reds already fixed by open PRs) counts as covered: go straight to the next goal, never end the run on it (WORKER rule 0b). Coverage alone has thousands of open scenarios per app.
1. **Main fully green.** Read the latest completed ci.yml (code-quality.yml until 18 Dec; the ADR-141 workflow sync renamed it) run on main and every failing job. Fix the causes in code or tests (never skip, exclude, lower a floor or raise a threshold). Also: this app's open red PRs into main (bin/no-new-red.sh names their reds), and a held promotion PR (feature/* -> main) of this app. Fixes go on one branch `feature/fix-main-green-<app>-<UTC date>` with one PR to main.
2. **Build functionality (Ruben, 23 Dec 2026: functionality before cleanup).** OPUS workers only; a Sonnet worker skips this goal. First the hub migrations for cloud.conduction.nl this app takes part in (hub-*, iafc-* and jira-* lanes in accounts/LANES.tsv and their notes; take an open task there). Then this app's open OpenSpec changes in openspec/changes/ (tasks.md unchecked items), following its design.md and the drawn boards. Procedures are configuration, code is generic, named after what it does. Branch from main, feature/<change>-<n>, PR into main, non-draft when green locally (diff check + touched tests under Xdebug), READY line. Run each new or changed test under XDEBUG_MODE=coverage with pcov off until 0 risky.
3. **Performance.** This app's open items in PERF-HANDOFF.md (sized S/M/L). Branch from feature/performance.
4. **SIG rating (cleanup).** Refactor the units gate-122 and the floor report name (never lower a floor). Branch from feature/refactoring.
5. **Full test coverage (cleanup, last).** accounts/remaining-work/cov.md has this app's numbers. Per spec, uncovered scenarios: BROWSER ones get a Playwright test; NON-BROWSER ones get a Newman or PHPUnit test that asserts the Then, linked with `@spec` and marked `@e2e exclude covered by <test> (<newman|phpunit>)` only after you ran it green. Unit: classes without any test get one. Work on a branch from feature/test-coverage, PR into feature/test-coverage. Take whole specs, many scenarios per run; write tests in batches.

## Way of working
- Set up once at the start (clone, composer, npm, the stack only when a Playwright test needs it). Reuse it for the whole run.
- Verify once per goal batch, not per test: the diff check while working, then one `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint` before you push, plus one mutation check per batch of new tests (break the code, see it fail, restore).
- Format what you touch before you push. One push per PR per batch, non-draft when green locally, READY line in COORDINATOR-QUEUE.md if it started as a draft.
- Do not stop before about 45 minutes. If all four goals are done for REPO, write `DONE <REPO>` in accounts/app-state/<REPO>.md and take the next free app-* lane.
- End heartbeat: `end app-<REPO> green:<yes|n reds left> scenarios:<covered X->Y> perf:<n done> sig:<n units>`.
