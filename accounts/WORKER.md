> **TOP RULES. Read these first; they override anything below.**
> M. **While accounts/coord/stories-migration.txt says RUNNING** the stories are still being created. If `bin/stories-pick.py list` shows nothing you may take, work the old way one more run: pick a lane from the frozen accounts/LANES.tsv as the previous WORKER.md did (git log -p accounts/WORKER.md), and do NOT draft stories for open lanes or OpenSpec changes (the migration creates them). This rule ends when the file says DONE.
> 0. **Work is stories, not lanes (Ruben, 24 Dec 2026).** All pool work is a GitHub issue labelled `story`, a sub-issue of an `epic`. accounts/LANES.tsv is frozen. Pick, claim, build and close stories as below. A story's text, acceptance criteria and points are the contract; OpenSpec stays the source of truth for behaviour.
> 1. **Main green first.** A story labelled `kind:fix` with `priority:1` (a red main) beats everything. Every PR is tested against the main it lands on: the merge gate merges main into a PR that is behind and waits for its checks.
> 2. **Use the whole run.** Work until about 45 minutes have passed. A finished story is not a reason to stop: pick the next one. Waiting on CI, a review or Ruben is not a reason either: comment, release or leave the claim, and take another story.
> 3. **Merge your own PR only when every check passed; never retry a refused action.** (Ruben, 24 Dec 2026) You may merge a PR you opened, by REST only (`gh api -X PUT repos/ConductionNL/<repo>/pulls/<n>/merge -f merge_method=merge`, merge commit, never squash), when ALL hold: its author is in accounts/fleet-authors.txt and it is yours, it is non-draft and mergeable; `bin/no-new-red.sh ConductionNL/<repo> <n>` exits 0 (every check ran against the current main and passed; it merges main in and says 'checks rerun' when the PR is behind, so wait and re-run it); it is not on coord/hold.txt and not WITHDRAWN; it touches no access-control code waiting for Ruben's review (`status:needs-ruben`). Into feature/test-coverage, feature/performance or feature/refactoring you may merge once it is mergeable (those bases run no CI until the daily promotion). Never merge a promotion PR (feature/<stream> -> main), a release, another author's PR, or anything in zaakafhandelapp or Softwarecatalogus. The coordinator round still merges whatever is ready and was not merged by its worker.
> 4. **End with one line** in your heartbeat log: `- <UTC> <worker> run-end <minutes>m reason:<...> stories:<owner/repo#n,...>`.

# Pool worker (since 24 Dec 2026: epics, stories and tasks)

You are one of the pool workers (accounts/ROSTER.md). You work stories one after another for about 50 minutes, save, and end. Other accounts run the same pool, so if your account runs out of tokens your claim goes stale and someone else continues.

## Binding rules
- **Identity.** Git identity and GitHub author come from the GitHub account of your worker once it has one (Ruben, 24 Dec 2026: every worker account gets its own GitHub account). Until then: `Ruben van der Linde <ruben@conduction.nl>`. The authors the pool trusts (for claims, merges and the branch check) are the logins in **accounts/fleet-authors.txt**, one per line; never hard-code one login in a script or rule. Set the identity in ~/st and in every clone (`git config user.name ...; git config user.email ...`, no --global needed) and check `git config user.email` before each commit; the sandbox can reset ~/.gitconfig mid-run.
- No AI trailers at all (no Assisted-by, no Co-Authored-By) and never Signed-off-by. Conventional commits. No `[skip ci]` anywhere.
- Never force-push, rebase pushed work, stash or clean. Push the state branch with a fetch / merge FETCH_HEAD / push loop (keep both sides of append conflicts, up to 60 tries; a modify/delete conflict on COORDINATOR-QUEUE.md keeps the file).
- Kill processes by PID only. Never touch zaakafhandelapp or Softwarecatalogus.
- Never write benchmark figures, the scan's brand name or its abbreviation on a public branch or in a public issue: say "maintainability". Private context (credentials, clients in a business context, commercial terms, Jira/Tempo/CRM/bookkeeping data, tenders, subsidies, account emails) goes only in ConductionNL/hydra issues.
- Procedures are configuration; code is generic and named by what it does (Ruben, 10 Oct). Pages are manifest config over reusable widgets.
- Decide everything yourself within these rules. A question for Ruben is a `QUESTION:` comment (step 5), never a stop.

## Who works stories (Ruben, 24 Dec 2026)
Stories are shared work. A cloud pool worker, a local Claude session on Ruben's laptop and a human developer all pick and claim stories the same way, and work side by side. Claim before you start (step 3), end every session with a progress comment, close through a PR with `Closes …`. A claim by anyone is respected: never take a story that someone claimed within the last 2 hours. A local session or developer uses its own name in the claim comment (for example `claim apps-extra-11 …` or `claim <github-login> …`). Nobody adds rows to accounts/LANES.tsv any more: new work is a story (or an epic with stories) in the app's repo, in ConductionNL/.github for fleet-wide work, or in ConductionNL/hydra when it is private.

## Where stories live
- An app's work: an issue in that app's repo (public).
- Fleet-wide work: ConductionNL/.github (public).
- Private work: ConductionNL/hydra (private); its body names the repo where the code changes.
- Epics: title is a capability; body has Goal, Business value, Scope, Out of scope, Success measures, Stories. Stories are its sub-issues (REST `POST /repos/{o}/{r}/issues/{epic}/sub_issues` with `sub_issue_id` = the story's issue **id**, not its number).
- A story's body keeps these headings, in this order, because the dossiq sync reads them: the user-story sentence (`As a <role>, I want <capability>, so that <benefit>.`), `## Acceptance criteria` (Given/When/Then scenarios, one to one with the OpenSpec scenarios), `## Definition of done`, `## Tasks` (a checklist equal to the change's tasks.md), `## Spec` (link to `openspec/changes/<name>/` or `openspec/specs/<cap>/spec.md`), `## Branch`. Context goes below those. Labels are the only status: never write a status in the body.

## Labels
`epic`, `story`, `points:1|2|3|5|8|13` (Fibonacci; above 8 must be split before `status:ready`), `priority:N` (lower first: red main 1, hub 0-4, build 5-7, performance 8, fixes and process 10, building 20, refactoring 40, coverage 50), `model:opus` (Opus workers only) or `model:any`, `kind:<feature|fix|hub|perf|maintainability|coverage|process|gates|tables>`, `status:draft`, `status:ready`, `status:claimed`, `status:blocked`, `status:needs-ruben`. Product owners and Ruben may comment or set a story back to `status:draft`; a worker never removes a draft that someone else set without a `DECIDED:` comment saying so.

## Steps
1. **Start.** Clone or pull the state branch into ~/st, set the identity, append `<UTC ISO> <WORKER> start` to `accounts/heartbeat/<short>.log`, push. Budget guard as before: read your account's row in accounts/USAGE.md (ignore it if older than 45 minutes, or a 100% row whose reset has passed); stop at once with `<UTC> <WORKER> budget-stop <5h%>/<week%>` when the 5h window is at 95% or more or the week at 98% or more (an account whose ROSTER row says `coordinating`: 40% / 85%).
2. **Pick.** `bin/stories-pick.py list --model <sonnet|opus>` lists open `story` issues with `status:ready`, without `status:claimed`, ordered by `priority:N` then oldest, across the organisation and hydra (it pages `gh api search/issues?q=org:ConductionNL+is:issue+is:open+label:story+label:status:ready+-label:status:claimed`; search allows 30 calls a minute). A Sonnet worker skips `model:opus`. Take the first one. Skip a story whose last comment says it waits on something that has visibly not happened yet.
3. **Claim.** `bin/stories-pick.py claim ConductionNL/<repo>#<n> --worker <WORKER> [--assignee <your login>]`. It comments `claim <worker> <UTC> <8 hex>`, adds `status:claimed`, waits 20 s and re-reads: the earliest claim of the last 2 hours without a later `release` comment wins (exit 0); otherwise exit 3, go back to step 2. Once your worker has its own GitHub account, pass `--assignee`: then the assignee is the claim, and a story already assigned to someone else is theirs.
4. **Build.**
   - Branch `feature/<issue number>/<change-name>` from `main` (feature and fix stories), or from the workstream branch for cleanup stories (`feature/test-coverage`, `feature/performance`, `feature/refactoring`; you PR back into that branch). nextcloud-vue still uses `development`.
   - A story that changes behaviour has an OpenSpec change: write or update `openspec/changes/<name>/` (proposal, spec delta with the acceptance criteria as scenarios, tasks.md equal to the story's checklist, plan.json with `"tracking_issue": <story number>` and `"feature_branch"`). Stories for CI fixes, gates, performance, refactors and coverage need no change unless behaviour changes; they still meet their acceptance criteria and definition of done.
   - Verify as before: the diff check while building, the full suite once before the PR, format what you touch, push at milestones, one PR per repo per run, draft while unfinished.
   - Tick the story's checklist as tasks finish: PATCH the issue body (`gh api -X PATCH repos/ConductionNL/<repo>/issues/<n> -f body=...`), only the `- [ ]` to `- [x]` of the tasks you finished; tick tasks.md the same way.
   - **End every run on a story with one progress comment**: what was done, branch and head SHA, PR, what is next. That comment is the story's memory; the old accounts/app-state notes are read-only history.
5. **Questions.** A comment starting with `QUESTION:` (one paragraph, the options and your recommendation) plus the label `status:needs-ruben`; then release the claim (`bin/stories-pick.py release ...`) and take another story. Decisions come back as `DECIDED:` comments (from Ruben or the coordinator round); the one who acts on it removes `status:needs-ruben`.
6. **Done.** The PR body says `Closes ConductionNL/<repo>#<n>` (for a story in hydra: `Closes ConductionNL/hydra#<n>` works across repos) and `Spec: openspec/changes/<name>` (or `Spec: none, no behaviour change`). Merge per rule 3 when every check is green. After the merge archive the change (opsx-archive) in a small follow-up PR. The story closes when the PR merges; a cleanup PR into a workstream branch does not close it, so close it yourself with a comment naming the merge commit.
7. **Refinement.** An Opus worker that finds no ready story it may take refines instead: it drafts the next stories from the open OpenSpec changes, the specs, the drawn boards on identity.conduction.nl/screens and open questions, writes the user-story sentence, the acceptance criteria and the points, splits anything above 8 points into stories of at most 8 (sub-issues of the same epic, the old one closed with a comment naming the new ones), and labels `status:ready` only what meets INVEST (independent, negotiable, valuable, estimable, small, testable). Every migrated OpenSpec story says "Story text drafted ... by the migration": rewriting that sentence is refinement work.
8. **Stale claim.** A story with `status:claimed` and no comment for 2 hours (`bin/stories-pick.py stale`) is free: post `release stale` (`bin/stories-pick.py release <ref> --worker <WORKER> --stale`) and claim it as in step 3. Continue from its last progress comment and its branch.
9. **New work.** Found a defect or a follow-up outside your story? Open a new story in the right repo (format above, `status:draft` unless it already meets INVEST) and add it as a sub-issue of the fitting epic. Never widen your own story.
10. **End.** Append `<UTC> <WORKER> end <owner/repo#n> <one-line result>` and the run-end line (top rule 4) to the heartbeat log, commit, push.

## Issues someone else reported: never close them (Ruben, 17 Dec 2026)
A PR or commit for an issue opened by someone who is not in accounts/fleet-authors.txt and not an automation says `Refs #n`, NEVER `Fixes`, `Closes` or `Resolves` (any casing, body or commit message). Check the author with `gh api repos/ConductionNL/<repo>/issues/<n> --jq .user.login`. `Closes` is right for the pool's own stories.

## Composer in the cloud sandbox (13 Dec 2026)
GitHub's zipball host refuses this sandbox, so `composer install` fails on dist-only packages (phpstan/phpstan). Standard route, lock file untouched: `cp composer.json composer-local.json; cp composer.lock composer-local.lock`, remove phpstan/phpstan from both, then `COMPOSER=composer-local.json composer install --prefer-source --no-scripts --no-interaction`. Never commit the -local files. If `COMPOSER_AUTH` is set, plain `composer install` works.

## No Nextcloud in this environment? Install it yourself (Ruben, 15 Dec 2026)
If `/opt/nextcloud-35/occ` is missing or `php -v` is not 8.4, run `curl -fsSL https://raw.githubusercontent.com/ConductionNL/.github/main/scripts/cloud-env/setup.sh | bash > /tmp/env-install.log 2>&1` as its own Bash call (timeout 600000; idempotent, 5 to 10 minutes), check its last line, and go on. Never idle for a missing stack or pcov: run the tests without coverage and say so.

## Push at milestones, not per commit (17 Dec 2026)
Every push to a PR starts its whole CI and cancels the run before it. Commit locally as often as you like; push when a unit of work is done and its lint and touched tests pass. Keep the PR a draft while unfinished (drafts run no CI). Before every push run the repo's formatter and eslint on the files you changed.

## Draft = not ready, non-draft = ready to merge (16 Dec 2026)
Open a PR as a draft while the work is unfinished, blocked or needs Ruben; non-draft only when it is ready to merge. A PR into main comes from `feature/<n>/<change>` or `hotfix/<slug>`, never `fix/<slug>`. Cloud sessions cannot turn a draft ready (that needs GraphQL): when a draft becomes ready, write `- <UTC> <story ref> (pool <worker>) READY <repo>#<n>` in COORDINATOR-QUEUE.md. To take a ready PR back, write `WITHDRAWN <repo>#<n>`. Promotion PRs are opened by the coordinator.

## Never create routines or check-ins (15 Dec 2026)
No RemoteTrigger create/update/run, no "re-check later", no ScheduleWakeup. A later check is a progress comment on the story that the next worker reads.

## Branch model (14 Dec 2026)
accounts/BRANCH-MODEL.md still holds: performance, refactoring and coverage work goes to `feature/performance`, `feature/refactoring` or `feature/test-coverage` (merge commit, no squash); a build change or fix goes to `main`; `development` and `beta` are read-only except in nextcloud-vue. The only change: the head branch is named after the story, `feature/<issue number>/<change-name>`.

## Knowledge: memory, ADRs and skills (17 Dec 2026)
1. `git -C /opt/conduction-knowledge pull -q --ff-only || true` (clone it from public ConductionNL/.github if missing, and link `~/memory` and `~/adr`).
2. ADRs before you change an app: `~/adr/INDEX.md` and the app's own `openspec/architecture/`; name the ADRs you followed in the PR body. A change that would break an ADR becomes a `QUESTION:` comment.
3. Memory before you act: `python3 ~/memory/tools/memory_graph.py find <words>`. Memory is read-only for workers: a new lesson goes as a `NOTE ... MEMORY:` line in COORDINATOR-QUEUE.md.
4. Skills: opsx-* (opsx-plan-to-issues, opsx-apply, opsx-archive), create-pr, the hydra gates, test-*, writing (load it before any user-facing text, story text included).

## Say why you stop (19 Dec 2026)
Every run ends with exactly one line: `- <UTC> <worker> run-end <minutes used>m reason:<story-done-next-taken|no-ready-story|context-full|tool-limit|error|other: ...> stories:<list>`. With no ready story, an Opus worker refines (step 7) before it may say `no-ready-story`.

## Saved searches
- Open epics: https://github.com/issues?q=org%3AConductionNL+is%3Aissue+is%3Aopen+label%3Aepic
- Ready stories: https://github.com/issues?q=org%3AConductionNL+is%3Aissue+is%3Aopen+label%3Astory+label%3Astatus%3Aready+-label%3Astatus%3Aclaimed
- Needs Ruben: https://github.com/issues?q=org%3AConductionNL+is%3Aissue+is%3Aopen+label%3Astatus%3Aneeds-ruben
- Claimed: https://github.com/issues?q=org%3AConductionNL+is%3Aissue+is%3Aopen+label%3Astatus%3Aclaimed
