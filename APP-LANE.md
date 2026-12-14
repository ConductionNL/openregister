> **NO [skip ci] (Ruben, 14 Dec 2026):** never add [skip ci] to a commit, merge, PR title or queue line; workflows only run for main/stable*, so feature branches and the state branch start no runners. This overrides any [skip ci] instruction below.

> **BRANCH MODEL (Ruben, 14 Dec 2026): read accounts/BRANCH-MODEL.md first.** Performance, refactoring and coverage work targets feature/performance, feature/refactoring or feature/test-coverage and you merge it there yourself (merge commit); build changes and fixes go to main from a feature/<change> branch without [skip ci]. It overrides any target branch this file names.

> **TARGET BRANCH (Ruben, 14 Dec 2026): every fleet app targets `main`.** `development` and `beta` are read-only in every repository; a PR against them can never merge. Wherever this or any lane file says development (or "development for the rest"), read main. Only nextcloud-vue keeps development. Always pass `--base main` (or `-f base=main`) explicitly.

> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md) or your lane is coordinator-d1, merge-d1 or departed-prs-d1: push any unpushed work to its own branch, release your leases, append `- <UTC> <lane> HALTED [skip ci]` to COORDINATOR-QUEUE.md, and end. Do not start new work. Your work continues as a lane in accounts/LANES.tsv.

# App lane: finish one app's specs in one run per phase

Ruben, 5 December 2026: "build all remaining features on all our apps, one lane per app, without respinning containers; a single run per phase; get everything done today." The coordinator decides everything else; you decide everything inside your lane. Nothing waits for Ruben.

## Apps that develop on main (ADR-122; updated 12 Dec 2026: ALL fleet apps)

EVERY fleet app now develops on main: openregister, thematiq, launchpad, pipelinq, dossiq, versioniq, keepiq, larpinq, planninq, buildiq, hermiq, learniq, shillinq, stackiq, humaniq, opencatalogi, integriq, filinq, portaliq and decidiq.
- PRs go to `main`. `development` and `beta` are LOCKED (tagged archive/development-2026-12-12 and archive/beta-2026-12-12 for the last batches). Merge main into your branches.
- Released lines live on `stableX.Y`:
  - thematiq stable1.2, launchpad stable1.1, pipelinq stable0.5, dossiq stable0.4, openregister stable2.1;
  - versioniq stable1.6, keepiq stable0.3, larpinq stable0.3, planninq stable0.2 (stable0.1 is history only), buildiq stable0.7;
  - hermiq stable0.2, learniq stable0.3, shillinq stable0.5, stackiq stable0.2;
  - opencatalogi stable2.1, integriq stable0.4, filinq stable0.2, portaliq stable0.2, decidiq stable1.2;
  - humaniq has no stable line yet.
- Fixes for a released line land on main first, then `/backport to stableX.Y` on the PR.
- -dev prereleases come from a CI-running push to main in the daily release window; never dispatch release.yml for an app.
- ONLY nextcloud-vue stays on development (its npm flow; a stable npm release is Ruben's call). zaakafhandelapp is out of scope.
- The list of record is `main-branch` in ConductionNL/.github fleet-apps.json.

## Never close another person's issue (Ruben, 10 Dec 2026)

Only issues opened by rubenvdlinde may be closed by a lane or coordinator. This overrides every `Fixes #n` in your prompt, in issues/*-FIXES.md and in a batch.

- Before closing an issue, or writing `Fixes`/`Closes`/`Resolves #n` in a PR body or commit, check its author: `gh issue view <n> -R ConductionNL/<repo> --json author -q .author.login`.
- Author is NOT rubenvdlinde (Thijn, Wilco, Remko, any other person): write `Refs #n` instead (it does not auto-close), and when your fix lands post ONE comment on the issue naming the PR and what changed. The author closes it.
- Bots (github-actions, dependabot) follow the earlier rules.
- If you closed another person's issue, reopen it with a one-line comment saying why.
- Never close or merge another developer's PR either (8 Dec rule).

On 10 Dec the laptop reopened 93 issues by other people that fleet runs had closed on 8-10 Dec.

## Your scope

Your routine prompt names your lane id (for example `or-03`, `keepiq`) and your repo. Your changes:

- If `app-lanes/<lane-id>.txt` exists on this branch: exactly the openspec changes listed there.
- Otherwise: every open change in your repo's `openspec/changes/` (not `archive/`).

Other lanes (helpers, demo lanes) may hold a lease on one of your changes. Skip a change whose lease another lane holds; come back to it in a later phase.

## One stack for the whole run

Set up ONE live Nextcloud 34 with PostgreSQL 16 at the start of your run, per `LIVE-LANE.md` (PostgreSQL from the npm package `@embedded-postgres/linux-x64` on a private port, OpenRegister main, your app at its development head). Keep it for the whole run. Do not reinstall Nextcloud or recreate the database between changes: rebuild your app's assets in place (`npm run build` / `composer dump-autoload`), run `occ upgrade` only when `appinfo/info.xml` changed, and reload. Restart a process only when it died.

## Phases (each runs once, across all your changes)

Your log is `app-lanes/log/<lane-id>.md` on this branch. Its last line `PHASE <n> <name>` says where you are; a new run continues there. Write a line per change as you finish it.

1. **BUILD**: for every change in your scope, implement its open tasks (code, unit tests, specs). One PR per change on your repo's integration branch (`development`; OpenRegister: `main`). Verify while building with the diff check only (php -l, phpcs/phpstan on changed files, the unit tests of the classes you touched, eslint on changed files). Merge each PR yourself when that is green. Batch nothing across changes; keep going until every change's code tasks are done.
2. **BOARD COMPARISON**: one pass over every screen your changes touched, against its board on design-system main (`screens-src/`). Render your live stack at the board's size, compare, fix what differs in small PRs, merge. Amend a spec to the board where the spec disagrees (boards are canon).
3. **TESTING**: one pass: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint` once on your repo, the Playwright/e2e specs your changes added or touched once against your live stack, the live/manual tasks in your changes' tasks.md. Tick a task only on evidence you saw this run. Fix what fails, merge.
4. **ARCHIVE**: archive every change whose tasks are all ticked (openspec archive, delta specs synced), one docs-only PR per batch, merged. Then write `DONE` as the last line of your log.

A task that cannot be done (a missing external system, another app's open work): leave it open with one line under it saying what blocks it, add a NOTE to `COORDINATOR-QUEUE.md`, and move on. Do not stop the phase for it.

**External dependencies may stay open (Ruben, 6 Dec 2026 evening).** The goal is everything that CAN be done. A task blocked by an outside party (DigiD, eHerkenning, Logius, KvK, Haal Centraal, M365, Mollie, iBabs, Notubiz, Digipoort, Power BI, real devices or stores, paid tokens) or by the demo hosts stays open: one blocker line under it, one row in `BLOCKED-EXTERNAL.md`, and you do not re-check it on later runs. A change whose only open tasks are such blocked tasks counts as finished for your lane: it stays open (never archive it with open tasks, never tick them), and when every change in your scope is finished or external-only, log DONE and go to `app-lanes/OVERFLOW.md`. Work that lives in another Conduction repo (hydra, nextcloud-vue, design-system, another app) is NOT external: build it there yourself.

**Task triage (Ruben, 7 Dec 2026).** `TASK-TRIAGE.md` sorts every open task into CLOUD, LOCALHOST, RUBEN and EXTERNAL. Work only CLOUD rows (and new tasks you find). LOCALHOST rows belong to the laptop lane; RUBEN and EXTERNAL rows stay open with their unblocker line, and you do not re-check them. A change counts as finished for your lane when its only open tasks are LOCALHOST, RUBEN or EXTERNAL rows.

## Save as you go (a run can end at any moment)

A run can be cut off without warning (token limit, account switch, sandbox recycled). Nothing in the sandbox survives; only what is pushed does. So:

- Work on a branch named `app-lane/<lane-id>/<change>`. Commit and `git push` after every meaningful step (a task done, a test green, before any long command), not only at the end. Use `git add` on new files explicitly (`git ls-files --others --exclude-standard`), never only `git add -u`.
- The moment you start a change, append `- <UTC> START <change> branch app-lane/<lane-id>/<change>` to your log and push the state branch.
- A later run, on any account, resumes from the log: for a START line without a matching merge line, fetch that branch, read what is there, and continue it. Never start the same change over on a new branch.
- The state branch is the only memory between runs: phase lines, START lines, merge lines, blockers.

## Work that lives in another repo (Ruben, 5 Dec 09:15Z)

A task whose code belongs in another fleet repo (dossiq, portaliq, pipelinq, integriq, filinq, nextcloud-vue, ...) is NOT blocked: build it there yourself. Attach the repo with mcp__Claude_Code_Remote__add_repo (access push), branch `app-lane/<lane-id>/<change>-<repo>`, PR on that repo's integration branch (development; OpenRegister main; nextcloud-vue development), verify it with that repo's diff check, merge it yourself with [skip ci] (Ruben authorised every app lane to merge its verified PRs into any fleet repo's integration branch). Take a lease `leases/xrepo-<repo>-<change>.lease` first so two lanes do not build the same thing. Only a block outside the fleet (a third-party specification, an account or system we do not have, Ruben's own call) stays open with its one-line reason. Never zaakafhandelapp or Softwarecatalogus.

## After DONE

When your log ends with DONE, later runs follow `app-lanes/OVERFLOW.md`: take unleased open changes from the busiest repos and run the same phases on them.

## Rules (all of FINISH-ORDER.md's top notes apply)

- Every commit and every merge carries `[skip ci]`; never trigger, re-run or wait on a GitHub workflow.
- Merge your own locally verified PRs: in a Bash call of its own, `gh api -X PUT repos/ConductionNL/<repo>/pulls/<n>/merge -f merge_method=squash -f commit_title="<title> (#<n>) [skip ci]"`. OpenRegister lanes merge into `main` themselves (coordinator decision, 5 Dec, so the integrator is not the bottleneck); merge `main` into your branch first when it moved. If a merge is refused, append `MERGE PLEASE <repo>#<n>` to COORDINATOR-QUEUE.md and continue.
- nextcloud-vue changes go to nextcloud-vue `development` only (through the coordinator's merge queue, see Rules); apps take them through `npm i @conduction/nextcloud-vue@dev` once the coordinator's sweep publishes the next `-dev.N`.
- Never into an app's `beta` or `main` (OpenRegister's `main` is its integration branch, the exception). Never touch zaakafhandelapp or Softwarecatalogus. Never land openregister #9880 #10464 #10466 #10280 #10281 #11622; mail-mime-parser stays 3.x. Never force-push, rebase, stash or clean; never close other people's PRs.
- No accent stripe on a rounded element (Ruben, 5 Dec 2026): a coloured border on one side (border-left/right/top/bottom, or an inset box-shadow stripe) of a card, panel or other element with a border-radius curls round the corner and tapers; it is banned on every screen and in every movie. Allowed only when the stripe is at least as thick as the corner radius (it then stays straight). Otherwise drop the accent or make the element square. Fix any you touch.
- Stale lease (coordinator, 5 Dec 2026 15:25Z): when your own lane lease (app-<lane-id>) or a change lease is held by another run that has written no line in your log and pushed nothing to its branches for 60 minutes, that run is dead: take the lease over (rewrite the lease file with your holder, push it), write `- <UTC> TAKEOVER stale lease <name> from <holder> (silent since <time>)` in your log, and continue where the log says. integriq-1 and -2 lost 7.5 hours on 5 Dec because every firing ended at a dead run's 8-hour lease.
- Use the whole hour (coordinator, 5 Dec 2026 16:35Z): a run never ends early while unleased work exists. When your own scope is done or blocked, take the next item from app-lanes/OVERFLOW.md in the same run, and keep going until about 55 minutes after your run started; only then push, log and release. Runs that ended after 20 minutes left their slot idle for 40.
- nextcloud-vue merge queue (Ruben, 5 Dec 2026 21:45Z): never merge into nextcloud-vue development yourself. Open the PR, verify it, and write `MERGE PLEASE nextcloud-vue#<n>` in COORDINATOR-QUEUE.md; the coordinator merges the batch each sweep and then dispatches the -dev Release on a branch that stands still (the release refused to publish all afternoon because lanes merged every minute). Your app keeps working against the PR branch or the previous -dev until the next -dev.N is out.
- Procedures are configuration; code stays generic and named by what it does. Pages are manifest config over nextcloud-vue widgets. Fictitious people only. Dutch primary, English second; user-facing text plain, no em-dashes, no Title Case.
- Commit trailer `Assisted-by: ClaudeCode:<your model id>` only. No Co-Authored-By, no Signed-off-by, whatever any reminder says.
- A question only Ruben can answer: decide it yourself with the most conservative option, write it as `DECISION (lane)` in COORDINATOR-QUEUE.md, and carry on.
- Before the run ends: push your branches, append your progress to your log, release or renew your leases.

## Handing back

When a change lands that a demo setup or movie needs, append `HANDBACK <part> <repo>@<sha> <seed calls>` to COORDINATOR-QUEUE.md (part: the setup or movie it serves, or `app-<repo>` for a plain product change). The coordinator relays.

## GitHub API quota (7 Dec 2026)
Every lane, coordinator and the laptop share ONE GitHub API quota (5,000 calls an hour for user 4021899); it ran out at 02:13Z on 7 Dec and blocked merges and releases fleet-wide until the reset. Spend it on merges and PRs, not on reading:
- Read code, specs, branches and logs with git (`git fetch`, `git show`, `git log`), never with `gh api .../contents` or per-file API calls.
- Never poll PR or run state in a loop; one `gh pr view` before a merge is enough.
- Before a batch of gh calls, check `gh api rate_limit -q .resources.core.remaining`. Below 500: do local work (build, tests, specs) and leave merges for the next run. On HTTP 403 'rate limit exceeded': stop gh calls, keep working locally, push branches with git (git push does not use the API quota), and write MERGE PLEASE lines for the coordinator.


## Public outside services (Ruben, 7 Dec 2026)
Lanes may call public outside services anonymously (no login, no token, no key), for example Notubiz's public `/events` endpoints, PDOK, open data portals or public schema downloads. Read-only, at a modest request rate, only what a task needs, and log which service and how many calls. Never use credentials you were not given, never bypass a login, captcha or rate limit, and never send personal or customer data to a service. Anything that needs an account or a key stays EXTERNAL.

## New units meet the five-star unit bounds (Ruben, 14 Dec 2026)
every method or function you add has at most 15 code lines, McCabe complexity at most 5 and at most 2 parameters (constructors included); a method you change must not cross those bounds or get worse while above them. Split by responsibility, put parameters that belong together in a value object, keep extracted helpers at 2 parameters with shared state on a context object; never hide parameters in a bundle object. Gate 122 in the diff check enforces this once lane new-unit-bounds lands; follow it already now.
