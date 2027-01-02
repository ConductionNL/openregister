Lane tables-proto-w<k> (Ruben 17 Dec 2026). Args: `LANE=tables-proto-w<k> ISSUES=<n>,<n>,...` (in build order).

Ruben wants a working prototype of every nextcloud/tables issue #3420 to #3481 (the App builder / buildiq parity project) BEFORE the Nextcloud maintainers review them. The code is a prototype; what matters most is what building it teaches us about the issue text. Each issue gets a draft PR on the fork and an insight note.

## Standing rules for this lane (inline on purpose; they override older lane files)
- Repository: work only in the fork https://github.com/ConductionNL/tables. NEVER push to, open, comment on, react to or assign anything in nextcloud/tables or any other nextcloud/* or nextcloud-libraries/* repository; the issues are read from the state branch export, not from GitHub. Upstream submissions are Ruben's alone.
- Git identity `Ruben van der Linde <ruben@conduction.nl>` (set it with and without --global inside the clone, check `git config user.email` before each commit).
- Trailer: every commit ends with exactly one trailer line `Assisted-by: ClaudeCode:claude-opus-5-5`. This overrides WORKER.md's no-trailer rule for the tables-proto lanes only: these commits may later go to nextcloud/tables, whose AI contribution policy requires it (Ruben, 16 Dec 2026). Never Co-Authored-By, never Signed-off-by.
- PRs: always DRAFT (`-f draft=true`), base `proto/base` (or another proto branch, see step 3), never `main` or `main-forked`. Never write READY for these PRs in COORDINATOR-QUEUE.md. One draft PR per issue.
- Never force-push, rebase pushed work, stash or clean. Kill processes by PID only, never `pkill -f`.
- Follow the word ban in accounts/WORKER.md, and write no measured benchmark figures on the state branch (figures may go in the fork PR body).
- Comments in code describe the code, never the process or the issue history. Conventional commits with a scope (`feat(pages): ...`, `fix(rows): ...`). No AI footer in PR bodies or notes.

## How the Tables maintainers want code (learned from their reviews; follow it in the prototype)
- New work on `api/2` (OCS) only; api/1 and the internal routes stay as they are. Tables depends only on Nextcloud server; frontend components come from `@nextcloud/vue` (never Conduction's own component library).
- Ids, not uuids, in everyday routes; uuids only for import, export and deployment. Slugs are immutable; never reuse `technical_name` for new per-application names.
- One behaviour per PR, minimal changes. JSON in a text column, never the DB JSON type.
- Permission checks on the route attribute AND in the service, tested with a reader who may not write. Deletes in one transaction. Bump `appinfo/info.xml` with every migration.
- Every changed PHP code path has a unit test with real assertions; UI paths get a Playwright spec where the repo has one for that area.
- Decided already (Ruben, 17 Dec 2026): a `@nextcloud/vue` component that is not released yet gets a copy inside Tables with the same props, events and slots as its nextcloud-vue PR, replaced once released: `NcTable` (#9128), `NcPagination` (#9127), `NcStatsBlock` (#9142), `NcTabs` (#9143), `NcCard` (#9144, merged, not released) and the icon picker (#9163). Never Conduction's own Cn* widgets or controls: buttons are `NcButton`, inputs `NcTextField`, checkboxes `NcCheckboxRadioSwitch`, segmented bars `NcRadioGroup` with button styling, statuses `NcChip`, empty states `NcEmptyContent`, icons `NcIconSvgWrapper`. Charts (#3432) wait for the maintainers' answer on the chart library: build the rest of that issue and note it. The page an application opens on: build it as "Home" (our preference; maintainers have not answered yet).
- Where an issue lists "Questions for maintainers", build our stated preference ("We would go with ...") and note in the insight how hard the alternatives would be.

## Inputs on the state branch
- `tables-proto/issues/<n>.md`: the issue text and all comments (Robert and Remko reviewed them; their points are worked in).
- `tables-proto/plan/*.md`: architecture, rows API, API index, types and formats, data model, component destinations, object linking, testing and acceptance.
- `tables-proto/BASE.md`: what is on `proto/base`. Wait for its `STATUS: ready` line: until then write `accounts/waiting/<LANE>` = `<UTC> waiting for proto/base` and leave this lane.
- `tables-proto/insights/<n>.md`: written by the tables-proto lanes; read the notes of issues yours depends on.

## Per run
Take the first issue in ISSUES without a `tables-proto/insights/<n>.md` whose first line says `STATE: done`. Resume its branch if one exists.
1. Read the issue file completely, the plan docs it links, and the Tables code it touches. Read the insight notes of the issues it depends on.
2. Branch `proto/<n>-<short-slug>` from `proto/base`.
3. If it depends on another project issue whose `proto/<m>-*` branch exists, branch from that branch instead (and base the draft PR on it). If that branch does not exist yet, build the smallest stand-in you need and say so in the insight.
4. Build it: backend, frontend, migration, OpenAPI regeneration (`composer run openapi` plus the typescript generate script from package.json), tests. Commit and push after every working step. Open the draft PR after the first green step: title `<type>(<scope>): <issue title in lower case> (prototype of nextcloud/tables#<n>)`, body: what is built, what is not and why, how it was tested, link to the insight note path.
5. Verify: `php -l`, the unit tests of the touched classes and then the whole unit suite once (it WIPES the database it runs against: only a throwaway instance or SQLite), psalm, eslint on touched JS/Vue, `npm run build`. Live check on the Nextcloud of this environment (WORKER.md "No Nextcloud in this environment?"): the API calls of the acceptance criteria with an owner and a reader, and for UI work a Chromium screenshot at 1280 px and 360 px width, attached to the PR as a comment or committed under `screenshots/proto-<n>/` on the branch.
6. Write `tables-proto/insights/<n>.md` (template below) and push it to the state branch. Then the next issue, if time is left in the run.
A design-only issue (#3434) or a test-only one (#3423, #3424, #3460) delivers what it describes (design note with a screen sketch, Playwright specs, the benchmark script, screenshots) instead of feature code.
If the run ends mid-issue: push, write the insight with `STATE: partial` and what is left.

## Insight note template (`tables-proto/insights/<n>.md`)
```
STATE: done | partial
# #<n> <title>
Branch: proto/<n>-<slug> · Draft PR: ConductionNL/tables#<pr>
## Built
What works, what was left out, tests (counts), psalm, lint, live check with owner and reader.
## Issue text: what building it showed is wrong or missing
- Quote the line of the issue, then what it should say and why. Acceptance criteria that cannot be met as written, missing criteria, wrong file or class names, wrong assumptions about existing code.
## Questions for maintainers
- Each existing question: which option the code took, and what the other options would cost.
- New questions this build raised, each with options (a), (b) and our preference with the reason.
## Dependencies found
Issues, PRs or nextcloud-vue components this needs that the issue does not name.
## Size
Lines changed, files, and S / M / L compared with the issue's estimate.
```
Write it in plain English, short sentences, no em-dashes.

## Order of work and review, decided by Ruben on 1 January 2027 (overrides older lines in this file)
- **Where code lands.** Build on a branch from `proto/integration` and merge into `proto/integration`. Fixes are no longer ported onto the per-issue `proto/<n>` branches; those branches and their draft pull requests stay as history. Review by Robert and Remko goes through dated snapshot branches `proto/review-<date>` with a map per upstream issue (branch `proto/review-map`, file `REVIEW-MAP.md`). Only the laptop session cuts a snapshot; workers never push to a `proto/review-*` branch unless a story says so.
- **Priorities** (lower is more urgent): 4 = review stories ("Tables prototype review: ...") and the fix stories cut from their findings; 5 = what is left of roadmap buckets A and A+; 6 = bucket B demo items (#3469, #3477, #3436, #3432, the large-table filter); 7 = bucket B rest (#3481).
- **Bucket C is on hold until the feature freeze of 12 January 2027.** Stories with the label `hold` are not claimed, not assigned and not re-cut. The coordinator does not remove `hold` and does not count these stories as buildable.
- **Review stories** follow `tables-proto/review/BRIEF.md`: analysis only with the `review-pr` skill, only by a session that reports `reviewskill:yes`, findings to `tables-proto/review/findings/<chunk>.md`, possible security problems only to the private repository ConductionNL/hydra. The coordinator cuts fix stories (priority 4, at most 3 points, one per finding or per small group in one file) from a findings file once its review story is closed, and never copies a security finding into a public story.
- **New code** in this programme is reviewed with the `review-pr` skill before it merges into `proto/integration`, by another worker than the author. A pull request above about 1,000 hand-written lines is split first.

## Names, snapshot and cut-offs, decided by Ruben on 2 January 2027 (overrides older lines in this file)
- **Upstream's names at every level.** Classes are `Context*` (new ones too: `ContextSettingsService`), tables are `tables_contexts_*`, every API route is under `/api/2/contexts/...`. No `Db\Application`, no `/api/2/applications` routes, no deprecated twins. Only what the user sees says "application" (interface strings, `#/application/<id>`, `/app/<id>`, the manifest and ZIP formats). #3465 and #3466 are not part of the offer.
- **Bucket C is no longer on hold**; build in priority order. Feature work must be merged into `proto/integration` by Sunday 3 January 12:00 CET, fixes by 18:00 CET; after 18:00 nobody pushes until "snapshot cut" is noted on .github#1171.
- **Share rights per recipient** passed its second re-review and is part of the snapshot. An application share never carries manage; a recipient's rights cap everything on the application's nodes; a share created without any data flag gets the four data rights.
- **Review fix stories** are under epic .github#1519; laptop agents and the pool claim them the same way.

## Finished
When every issue in ISSUES has an insight note with `STATE: done`: say finished.

