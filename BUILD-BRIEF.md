> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# KvK gap build lanes: shared brief

Read this whole file, then your lane file LANE-<id>.md and its handoff (if any) in this branch, then feasibility.md
(the gap analysis: your gap's section has file:line pointers; read it against CURRENT development, lines may have moved).

## Context
KvK demo (Ruben, 30 Nov 2026). Boards are the UI canon: design-system branch `feat/kvk-screens` (PR #1271), sources
screens-src/kvk/*.dc.html, built boards preview/screens/boards/kvk-*.html. Read them with
`git clone --depth 1 -b feat/kvk-screens https://github.com/ConductionNL/design-system ~/w/design-system`
or `git show origin/feat/kvk-screens:<path>`. Boards may have English names after main's ADR-007 rename; old kvk/<Dutch> ids keep resolving via preview/screens/board-aliases.json.
Ruben decided (30 Nov): build ALL 10 gaps; case transitions on the case page are BUTTONS declared as case-type header
actions (stage clicks keep working too); app names capitalised in copy (Dossiq, Pipelinq); bars and coloured edges
straight (radius 0), no rounded coloured left-border accents; nothing in the KvK demo refers to Zuiddrecht.

## Hard rules (Ruben)
- GENERIC, NOT KVK: every capability is generic and named by what it does (company officers, anchored deadlines,
  step progress). Nothing named after KVK or a KVK procedure in PHP/JS. KVK specifics live in configuration:
  case-type packages, manifests, Buildiq deltas, example sets. Every fleet app should be able to use what you build.
- Pages are manifest config over abstract, configurable nextcloud-vue widgets. Contact person and organisation screens
  are (almost) identical across pipelinq/dossiq/shillinq. Grids full width, no inner scrollbars. No /settings/user
  pages (user settings in a modal). Theming via CSS variables only, no hardcoded colours.
- Spec first: open an OpenSpec change in the repo you change (openspec/changes/<name>/: proposal, design, tasks, spec
  delta with scenarios), then build it. Small PRs, one concern each; warn if a PR nears several thousand lines.
- Dutch user copy, sentence case, no em-dashes, no Title Case (hydra writing skill voice.md).
- Seed data uses date offsets; fictional data only.

## Git and checkouts
- Own fresh clones ONLY, under ~/w/ (`git clone --depth 50 https://github.com/ConductionNL/<repo>`). Never use the
  workspace checkouts under apps-extra/ (stale, shared with other sessions). One clone belongs to one agent.
- Base branch (verified 30 Nov 12:20 UTC): APPS (dossiq, pipelinq, launchpad, thematiq, buildiq) take PRs on
  `development`; their default branch `main` is stale, so ALWAYS `git clone -b development` (a plain clone lands on main).
  LIBRARIES openregister and nextcloud-vue take PRs on `main` (nextcloud-vue's `development` is 255 commits behind main
  and is NOT released: a PR merged there never reaches an app). design-system: `main`.
  An app sees a nextcloud-vue change only after a release from main (semantic-release, roughly hourly) and a lock bump.
- Before building, search for parallel work: `git log origin/<base> -10 -- <files>` and `gh pr list -R <repo> --search <topic>`.
- Commit new files too: `git add -u && git ls-files --others --exclude-standard -z | xargs -0 -r git add`.
- Conventional Commits, NO Co-Authored-By trailer, NO Signed-off-by. Merge development into your branch, never rebase a pushed branch.
- The GitHub REST API is often rate limited: plain git push/fetch still work; use `gh pr create`/`gh pr merge` when
  available, wait (do not loop) if they are rate limited.

## Verification (once per PR, in this order)
1. While building: php -l, phpcs, phpstan and the unit tests of touched classes; eslint/stylelint/vitest on changed
   files (hydra `scripts/diff-check.sh` is on hydra origin/main: `git show origin/main:scripts/diff-check.sh`).
2. Before push, once: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` (read Failures:; a green suite exits 1 without
   a coverage driver: use --no-coverage) and `npm run lint`.
3. Open the PR, merge on local green with `gh pr merge --admin` (fallback `gh api -X PUT repos/<o>/<r>/pulls/<n>/merge`).
   Do not poll CI. Report inherited reds in one sentence; do not fix them.
- nextcloud-vue changes: an app only gets them after an npm release and a lock bump; say in your report which release
  and bump the app's lock in a follow-up PR if the release exists.
- Live checks: never :8080 or any container you did not start; never `occ upgrade` on a mounted clone; if you start a
  throwaway instance, stop and remove it (by name, only yours) when done. C: has little disk left: avoid new images.

## Safety
Kill processes by PID only, never pkill by name. Never rm -rf your cwd (`cd <stable> && rm -rf <target>` in one command).

## Cloud lane rules
- You are a cloud routine that fires every hour. Each run: clone this state branch (depth 1), read your LANE file and
  log, continue where the log says, and end the run when no work is left for you.
- SAVE OFTEN: commit + push every ~15 min and before every long check (open a draft PR early with a task checklist),
  so a limit or timeout loses at most 15 minutes. Merge development into a pushed branch, never rebase it.
- Log: after each step append a dated line to log/<lane-id>.md on this state branch and push it
  (`git pull --rebase` on this state branch only before pushing; it is not a PR branch). The last line says DONE when
  every PR of your lane is merged; a later run that reads DONE ends at once.
- Composer in the cloud: `env -u GH_TOKEN -u GITHUB_TOKEN COMPOSER_ALLOW_SUPERUSER=1 composer ...` and
  `composer config -g use-github-api false`. `gh api --paginate` past page 1 is refused: page with &page=N.
- Decide everything yourself per the rules here and in feasibility.md; never ask. A product question you cannot settle:
  choose the option closest to the boards, write the choice in the PR body under "Decisions to confirm", continue.

## Report
Your PR bodies carry what is generic, how KVK configures it (exact config), what was verified and what not.

## Pixel-perfect rule (Ruben, 1 Dec 2026)
The dashboards, the main navigation (header bar) and the navigation modal (app menu) must match their KvK boards pixel for
pixel, WITHOUT harming the pixel-perfectness of Zuiddrecht on the same stack. So:
- Everything KvK-specific is a setting of the kvk token set / its layout block / launchpad config for the kvk story. A
  change to shared thematiq/launchpad/nextcloud-vue code must be neutral for the zuiddrecht set (and the other sets).
- The measure is design-system's `scripts/screens/compdiff` (read its README): per component, live page vs board, with
  `--ds kvk` for KvK and `--ds zuiddrecht` for Zuiddrecht. Lane PX wires it into the Actions of ConductionNL/kvk-demo and
  ConductionNL/zuiddrecht. A KvK change is done when its boards show no high flags; it may never raise Zuiddrecht's flag
  counts above PX's recorded baseline. To measure a branch, open a draft PR on kvk-demo / zuiddrecht that pins your branch
  (the repos pin app refs, see their workflows) and read the PX job's report artifact once at the end.
- The current gaps per board: compare-report.json on this branch (measured 1 Dec 06:30 UTC on a local KvK instance).

## Lease (1 Dec 2026, routines now fire every 20 minutes)
A run may overlap the previous one. FIRST thing after reading your log: if its last line is `RUNNING <ISO time>` younger than
45 minutes, end at once (another run of your lane is working). Otherwise append `RUNNING <now ISO>` to your log, push it, then
work. Push a progress line at least every 15 minutes (it also refreshes the lease) and finish with a normal log line (which
releases it). If you find nothing to do, write one line and end within a minute.

## No artificial waits (Ruben, 1 Dec 2026 08:55)
- Never wait for an app release. kvk-demo builds every app from a commit: set OPENREGISTER_REF / DOSSIQ_REF /
  PIPELINQ_REF / THEMATIQ_REF / LAUNCHPAD_REF in kvk-demo's Dockerfile to the merged commit you need, rebuild, measure.
  Release pins come back only when the demo is handed over.
- nextcloud-vue publishes to npm by itself minutes after a merge to main (check `npm view @conduction/nextcloud-vue
  time --json | tail`). Bump the app's lock the moment it appears; meanwhile work on your next item, never end idle.
- "No live instance" is not a blocker: if docker works in your run, start `ghcr.io/conductionnl/kvk-demo:latest`
  (throwaway, remove by name after). If it does not, log `NEEDS-LOCAL: <what to check, URL, expected>` and move on;
  the coordinator checks it on the local stack.
- A run that has nothing it can do RIGHT NOW writes why in one line, names the exact event it needs, and ends. Waiting on
  CI is not a reason to stop building the next item.

## Pixel-perfect exit (Ruben, 1 Dec 2026 10:30)
A board lane is DONE only when its board measures 0 high and at most 2 medium in compdiff on kvk-demo main, each
remaining medium explained in the log (e.g. live data that differs from the board text), AND zuiddrecht's baseline
guard stays green. Not when your PR list is merged. Board owners: SignIn/Header/AppMenu/Sidebar TQB, Dashboard KD,
LpStart KD2, LpTeamLead KD3; demo seed and data KH; menu policy TM; the measuring tool PX. A difference caused by seed
or data: write it as `NOTE KH: <what>` in log/KH.md, do not wait for it. After every image build, read your board's
report and fix the next flag; repeat until the exit holds.

## Zuiddrecht and La Frankendesk guards (1 Dec 2026 10:40)
Both demos build launchpad and thematiq from development. Any change you merge into launchpad, thematiq or
nextcloud-vue reaches them. Before merging a visual change, check it is scoped to the kvk set or opt-in config. Lane ZG
owns the currently red zuiddrecht guard.

## Differences between KvK, Zuiddrecht and La Frankendesk are CONFIGURATION (Ruben, 1 Dec 2026 10:55)
When boards of the three demos want different things from the same widget, page or chrome, do not pick one: add a
generic option (thematiq per-set option, launchpad widget/page config, manifest key, nextcloud-vue prop or CSS
variable) whose DEFAULT is today's behaviour, and set it in the demo that needs the new behaviour (kvk set, kvk-demo
seed, zuiddrecht seed, frankendesk seed). Name options by what they do, never by demo.
Keep speed: this does NOT block anyone. Keep merging; just ship every visual change behind such an option with the
old default. If you notice your change already leaked into another demo, make it an option in your next PR and write
`NOTE ZG: <commit> now behind <option>` in log/ZG.md. ZG turns the changes that already leaked into options; it does
not revert them and does not stop other lanes.

## NO CI/CD FOR THIS WORK (Ruben, 1 Dec 2026 14:00) - overrides every earlier line about Image runs and CI
GitHub Actions is reserved for RELEASES. This work must not start workflow runs. Verify in your own cloud box only.
- Every commit you push ends its message with `[skip ci]` (GitHub then skips push and pull_request workflows for it).
  Squash merges too: `gh pr merge <n> --admin --squash --subject "<title> [skip ci]"` (or the API with
  commit_title "... [skip ci]"). Merging into development/main without [skip ci] starts release pipelines: never do that.
- NO draft "measure"/"build" PRs or branches on kvk-demo, zuiddrecht or frankendesk to get an Image run. No
  workflow_dispatch, no `gh run rerun`, no empty commits to trigger CI. Do not read CI as your verification.
- Required checks will not report on [skip ci] commits: merge with --admin on LOCAL green (that is already the rule).
  If a merge is refused, write NEEDS-COORDINATOR as before.
- Verify locally in your cloud box: php -l, phpcs, phpstan, phpunit (touched classes; full suite once per PR), vitest,
  eslint, stylelint, the app build (npm run build). For design-system boards: the scripts/screens build and unittest.
- Pixel measurement: run compdiff in your own box against a stack you start there (lane PX writes the recipe to
  LOCAL-MEASURE.md on this branch: Docker Hub images only, apps built from the refs, no ghcr/quay, password login).
  Until LOCAL-MEASURE.md exists, verify visually by rendering the changed component/page in your box (vitest/storybook,
  headless chromium on a built page) and measure later; do not fall back to CI.
- Pins in kvk-demo/zuiddrecht/frankendesk Dockerfiles may still be updated by PR (with [skip ci]); the coordinator
  builds images for releases.

## Pixel measurement runs on Ruben's laptop (Ruben, 1 Dec 2026 14:50) - replaces "measure in your box"
Cloud boxes have no docker daemon; CI is for releases. The coordinator measures locally: it builds the demo image
from the demo repo's Dockerfile with the requested *_REF pins, starts it, seeds it and runs design-system compdiff.
- To ask: append to YOUR log `MEASURE-REQUEST <demo kvk|zuiddrecht|frankendesk> <ref>=<sha> ... boards=<list>`
  (refs you leave out = the demo repo's main pins). One request per lane per hour; newest request wins.
- Reports land on this branch under reports/<demo>/<UTC yyyymmdd-hhmm>/ (counts.md, <Board>.md/.json, board and live
  PNGs) plus a line `MEASURED <demo> <time> reports/... <board high/medium list>` in your log. Read them there.
- Until your report lands, keep building the next flag; do not wait idle. PX: stop trying to run the stack in the
  cloud; keep improving compdiff itself (design-system), the coordinator runs it.

## Demo repos merge into ConductionNL/workspace-demo (Ruben, 1 Dec 2026 ~17:30, via apps-extra-24)
kvk-demo, zuiddrecht and frankendesk become one public repo ConductionNL/workspace-demo (Ruben renamed it; not ConductionNL/demo) after this round. From now on: land the
PRs you already have open in those three repos ([skip ci]), and start NO new work there (no new PRs, no new branches).
Work in the app repos (thematiq, launchpad, dossiq, pipelinq, openregister, nextcloud-vue, design-system) continues as
normal. Pin changes for a demo: write `NOTE PIN <demo> <APP>_REF=<sha>` in your log; the coordinator carries them into
the new repo. Write `QUIET <demo repos>` in your log once you have nothing open in them.

## La Frankendesk PARKED; KvK until pixel perfect (Ruben, 2 Dec 2026 08:35)
Ruben wants new La Frankendesk designs later. Lanes FD, FD2, FD3 are parked (routines off); no more frankendesk
measurements. Every remaining lane works on KvK until every kvk board meets the pixel-perfect exit. Shared-code
changes still go behind options with the old default (Zuiddrecht and La Frankendesk must not change).

## ConductionNL/workspace-demo is live (2 Dec 2026 09:45, via apps-extra-24; workspace-demo#1 merged)
All three demos now live in ConductionNL/workspace-demo under demos/{kvk,zuiddrecht,frankendesk}/; pins are in
demos/<demo>/apps.env (KvK runs on 8750/8752 via `./demo up kvk`; compdiff specs and .github/compdiff/measure.sh are in
that repo). The old repos kvk-demo, zuiddrecht and frankendesk are FROZEN: no commits there at all. Pin changes: PR to
workspace-demo demos/kvk/apps.env ([skip ci]), or write `NOTE PIN kvk <APP>_REF=<sha>` and the coordinator does it.

## La Frankendesk UN-PARKED to build the v2 "tricolore" style (Ruben, 2 Dec 2026 ~13:35)
Ruben: "first build the new style in", then measure. Lanes FD, FD2, FD3 resume. Target = the v2 tricolore boards on
design-system main (screens-src/frankendesk, LFX #1307 #1310 #1311 #1312 #1317; LFX's study and NOTE FD2 lines are in
log/FX.md is old: read log/LFX.md and log/FD2.md). The demo now lives in ConductionNL/workspace-demo
demos/frankendesk (pins in demos/frankendesk/apps.env); the old ConductionNL/frankendesk repo is frozen. KvK stays the
first priority for measuring; when FD2+FD3 have the style in, write `MEASURE-REQUEST frankendesk` and the coordinator
measures it locally and publishes the comparison.

## The coordinator answers fast now (Ruben, 3 Dec)
A watcher on this branch wakes the coordinator within about a minute of a new NEEDS-COORDINATOR, NEEDS-LOCAL, MEASURE-REQUEST, NOTE, HANDBACK or DONE line. Merges you cannot do yourself are done at once; NEEDS-LOCAL checks are answered by the coordinator on the local KvK stack; a MEASURE-REQUEST starts a measurement as soon as the lock is free (styling-only re-measures take about 4 minutes). A nextcloud-vue release for a merged fix npm lacks needs no separate approval today. So: write the line, release your lease and end the run; you are fired again when the answer lands. Do not wait inside a run.

## nextcloud-vue PRs target `development`, never `main` (Ruben, 3 Dec, 11:15 UTC)

All nc-vue PRs: `gh pr create --base development`. Retarget your own open nc-vue PRs on `main` with `gh pr edit <n> --base development`. Nothing more is merged into nc-vue `main` and no more releases come from it. The `dev` npm channel is live (3 Dec, #2736): every merge to nc-vue `development` publishes `2.x.y-dev.N` under the `dev` dist-tag about 10-15 min later (first: 2.312.0-dev.1). An app that needs an nc-vue fix: merge it into `development`, check `npm view @conduction/nextcloud-vue dist-tags`, then `npm i @conduction/nextcloud-vue@dev` in the app and commit the lockfile. nc-vue `development` merges carry NO `[skip ci]` (Ruben, 3 Dec): that tag also skips the `-dev` npm publish. Never merge into nc-vue `main` or `beta`; promotions are Remko's, a `hotfix/*` into `main` only with Ruben's go. Do not ask the coordinator for an nc-vue release any more.

## Measurements paused, night of 3 to 4 December (coordinator, 23:20 UTC)

C: is at its 3 GB crash floor, so no local measurement runs until Ruben compacts the WSL and Docker disks in the morning. A lane that only waits for a MEASURED report ends its run at once without new work. Work that needs no report (code, seed data, PRs) goes on as usual; the coordinator merges NEEDS-COORDINATOR requests through the night. The first runs after the compaction: kvk (Dashboard, LpStart, LpTeamLead at the newest launchpad, dossiq and thematiq), then zuiddrecht STYLE=baarn, then frankendesk, one at a time.

## Measurements run on GitHub runners from 4 December (Ruben)

The laptop's C: drive cannot take local demo builds any more. The coordinator dispatches workspace-demo's Image workflow (push off) for each MEASURE-REQUEST and publishes the compdiff report to reports/<demo>/<stamp> with the usual MEASURED line. A run takes about 40-60 minutes. MEASURE-REQUEST lines stay as they are; pins are taken at the development heads unless the request names refs.

## Lanes measure themselves from 4 December (Ruben: everything runs in the lanes)

A lane no longer waits for the coordinator to measure. It dispatches the measurement itself and reads the result:

1. `gh workflow run image.yml -R ConductionNL/workspace-demo --ref main -f demo=<kvk|zuiddrecht|frankendesk|ministry> [-f style=baarn] -f push=false -f boards="<spec row names, comma separated>" [-f launchpad_ref=<sha>] [-f thematiq_ref=<sha>] [-f dossiq_ref=<sha>] [-f pipelinq_ref=<sha>] [-f openregister_ref=<sha>]`. Unset refs use the demo's pins in apps.env; pass the development heads you need. Never `push=true`.
2. Note the run id (`gh run list -R ConductionNL/workspace-demo --workflow image.yml -L 1`) in your log as `MEASURING <demo> run <id>`. Do not wait on it inside a run (no polling, no sleep): end the run; the next run reads it.
3. When `gh run view <id> -R ConductionNL/workspace-demo --json status` says completed: `gh run download <id> -R ConductionNL/workspace-demo -n compdiff-<demo>[-<style>] -D /tmp/m`, read counts.md and the board/live PNGs, copy the folder to reports/<demo>[-<style>]/<UTC yyyymmdd-hhmm>/ on this branch and write `MEASURED <demo> <stamp> ...` in your log. A failed smoke test does not stop compdiff; read the report anyway.
4. One run at a time per lane; cancel your own superseded run (`gh run cancel <id> -R ConductionNL/workspace-demo`), never another lane's.

Merges: if a merge is refused in your box, write NEEDS-COORDINATOR as before; the coordinator merges when it is online.

## Feedback before movies (Ruben, 4 Dec)

No new movie round until this list is done. Per item, the owning lane writes `FOR workspace-demo: #<n> DONE <APP>_REF=<sha> ...` (or `FOR workspace-demo: #<n> BLOCKED <reason>`); the coordinator relays it to the workspace-demo session.
- #3 ministry header: the voorbeeld map mark at the left of the bar, per rijkshuisstijl-Header (RHP)
- #4 loading state = the loaded design (background, square blocks) with the boards' animated skeletons, every house style (KD)
- #5 Sanne's and Ruud's start page regression at /apps/launchpad/ (KD2)
- #6 Sendent hero tile: logo mark only (KD)
- #10 ministry demo matches the 17 rijkshuisstijl-* boards (RHP; DONE when its measurement says so)
- #11 Baarn demo matches the 9 baarn boards (BHP; DONE when its measurement says so)

RHP and BHP: as soon as the screens a movie shows (login, header, start/Vandaag page, app menu) look like their boards to a viewer, write `FOR workspace-demo: #10 GOOD ENOUGH TO FILM <pins>` (or #11), with the per-board high/medium of your last measurement; keep building toward 100% afterwards. Speed (Ruben 4 Dec): the coordinator fires the lanes of open items every 20 minutes; finish an item in as few runs as possible and write its DONE line the run it lands.


## NEEDS-LOCAL is retired (4 Dec)

Nothing runs on the laptop any more (C: is full), so the coordinator cannot answer NEEDS-LOCAL. Check it yourself on a GitHub runner: a compdiff spec row or a small Playwright step in workspace-demo (via a PR you merge), dispatched per "Lanes measure themselves", and judge the PNGs or the DOM numbers it writes.

## Laptop in standby (4 Dec, about 10:00 UTC)

The coordinator and workspace-demo sessions are offline until the laptop is back. Keep working from your hourly routine. Write every `FOR workspace-demo: #<n> DONE / GOOD ENOUGH TO FILM <pins>` line here as usual; workspace-demo reads them when it is back. A merge refused in your box (NEEDS-COORDINATOR) waits for the coordinator: put the PR in the request, then go on with the next item instead of waiting.

## Faster measurement runs (5 Dec, workspace-demo #110 on main)
The Image workflow now keeps a built app per commit on ghcr and reuses it for every demo and branch. A warm KvK run takes about 21 min, down from about 34. When nothing in the input changed it pulls the ready images and skips both build and seed, about 8 min. `-f rebuild=true` forces a full build. Dispatch at `--ref main` (or merge main into your workspace-demo branch first) to get it. Zuiddrecht cannot skip yet: its smoke is red on main.

## BANNED: an accent border that bends round a rounded corner (Ruben, 5 Dec 2026)
"I want a ban on this graphic effect across all screens and movies; it is super recognisable as Fable." The effect: a coloured side border (left/right/top accent, or an inset box-shadow stripe) on a card or panel with rounded corners, so the stripe curls round the corner and tapers (example: the "Wat nu? Besluiten" card in the KvK movie).
Rule: a coloured edge on a rounded element is allowed only if the border is at least as thick as the corner radius, so it stays straight and does not bend. Otherwise drop the accent or make the element square (square is the rule in every demo style since today anyway).
Every lane: sweep your own set and screens (thematiq set CSS, nextcloud-vue components you touch, and design-system boards for design lanes) for `border-left|right|top: <w> solid <colour>` or an inset shadow stripe on an element whose border-radius is greater than <w>, and fix each one. Design lanes (KPD, KMY): never draw it. The "Wat nu?" next-step card is a shared nextcloud-vue component: KC fixes it at the component level (border width >= radius, or square) on nextcloud-vue development, so it is fixed in every app at once.

## design-system merges with [skip ci] do not deploy identity.conduction.nl (5 Dec)
The `pages` workflow only runs on a push without [skip ci], or by hand. After merging boards into design-system main with [skip ci], start the deploy yourself: `gh workflow run pages -R ConductionNL/design-system --ref main`, and say so in your log. Ruben reviews on identity.conduction.nl/screens, so a board that is merged but not deployed is not done.

## nextcloud-vue development goes through a merge queue (Ruben, 5 Dec 21:45Z)
Do not merge into nextcloud-vue development yourself, and do not ask the coordinator to. Write `NEEDS-COORDINATOR MERGE PLEASE nextcloud-vue#<n>` in your log: the coordinator hands it to the app-lanes merge queue, which merges a batch and dispatches Release straight after, so the -dev package is actually published.

## A pin never goes backwards (6 Dec)
Two lanes write thematiq pins for the same demo (KC and KPB both for kvk). Before you write a NOTE PIN or FOR line, check that your ref contains the demo's current pin (`git merge-base --is-ancestor <current> <yours>`); if it doesn't, pin the newer one that contains both (usually the development head). A pin that goes backwards silently undoes another lane's visible fix in the movie.

## When the GitHub API limit is exhausted
All lanes share one token (5,000 core calls an hour). If `gh` returns 'API rate limit exceeded', use git over https (clone, fetch, ls-remote, merge-base) for reading, and wait for the reset (`gh api rate_limit` shows it and doesn't count against the limit) before gh pr / gh workflow calls. Don't loop on failing calls.

## identity.conduction.nl deploys through design-system identity-worker.yml (8 Dec 2026, Ruben approved)
design-system `.github/workflows/identity-worker.yml` (#1450-#1452) stages the site, runs `wrangler versions upload` and deploy with the repo's Cloudflare secrets, then checks for a 200. It runs on every push to main and on workflow_dispatch.
- **A merge with [skip ci] does NOT trigger it.** After a [skip ci] design-system merge, run `gh workflow run identity-worker.yml -R ConductionNL/design-system --ref main`. This replaces the older advice to dispatch `pages`, which publishes GitHub Pages, not identity.
- **Never run a plain `wrangler deploy` with that token:** it may not edit the zone route. No local wrangler is needed any more.

## Other people's issues are never closed by us (Ruben, 10 Dec 2026)
Never close an issue opened by someone other than rubenvdlinde. For those issues, write `Refs #n` in commits and PRs, never `Fixes`/`Closes`/`Resolves` (they auto-close on merge). Comment on the issue when the fix lands and let its author close it. If you closed one, reopen it with a one-line comment. Same rule as LANES.md rule 7 on openregister sig-pipeline/state.

## Demo stacks run on production images (Ruben, 11 Dec 2026)
Demo stacks (workspace-demo, the KvK stack, any other) run the way Nextcloud recommends for production, the same setup the Common Ground Checker benchmark measures:
- the official nextcloud image at a pinned tag, never `:latest`; no demo-only or dev images; no `ghcr.io/conductionnl/*-nextcloud:latest` (the KvK stack used those);
- APCu for memcache.local, and Redis (REDIS_HOST) for memcache.distributed and memcache.locking, at a pinned Redis tag, e.g. `redis:7.4.9-alpine`, not `redis:7-alpine`;
- opcache sized for all apps, debug off, and background jobs on system cron, never ajax;
- apps built with `npm run build` and `composer install --no-dev --optimize-autoloader --classmap-authoritative`.

Speed is measured against Maykin's products, and the demo is what people judge us on. Questions go to the checker coordinator session.
