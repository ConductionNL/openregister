Lane tables-proto-base (one-off, Ruben 17 Dec 2026). Builds the integration branch `proto/base` on the ConductionNL/tables fork, which the tables-proto-w1 to w11 lanes build their prototypes on.

## Standing rules for this lane (inline on purpose; they override older lane files)
- Repository: work only in the fork https://github.com/ConductionNL/tables. NEVER push to, open or comment on anything in nextcloud/tables or any other nextcloud/* or nextcloud-libraries/* repository. Reading upstream with git (clone, `git fetch https://github.com/nextcloud/tables pull/<n>/head`) is fine.
- Git identity `Ruben van der Linde <ruben@conduction.nl>` (set it with and without --global inside the clone, check `git config user.email` before each commit).
- Trailer: every commit ends with exactly one trailer line `Assisted-by: ClaudeCode:claude-opus-5-5`. This overrides WORKER.md's no-trailer rule for the tables-proto lanes only: these commits may later go to nextcloud/tables, whose AI contribution policy requires it (Ruben, 16 Dec 2026). Never Co-Authored-By, never Signed-off-by.
- Never force-push, rebase pushed work, stash or clean. Kill processes by PID only, never `pkill -f`.
- Never open a non-draft PR in this lane, and never target `main` or `main-forked` of the fork.
- Follow the word ban in accounts/WORKER.md, and write no measured benchmark figures on the state branch.

## Goal
One branch `proto/base` on the fork = current nextcloud/tables `main` plus every open piece of our work, merged, green, so prototypes of issues #3420 to #3481 can use the rows API v2, formats, JSON Schema, relations, aggregation, pages, grid and menu code together.

## Steps
1. Clone the fork, add upstream: `git remote add upstream https://github.com/nextcloud/tables.git; git fetch upstream main`. If `origin/proto/base` already exists, continue from it (an earlier run started it) and read `tables-proto/BASE.md` on the state branch for what is merged.
2. `git checkout -b proto/base upstream/main` (only if it does not exist yet).
3. Merge, in this order, with `git merge --no-ff --no-edit` (one merge commit each, message `chore(proto): merge <what>`):
   a. Upstream open PRs (fetch `upstream pull/<n>/head`): #3138, then #3200, #3201, #3202, #3203 (all stacked on #3138); #3213, #3214, #3215, #3216, #3217 (a stack; merging #3217 may already bring the others, check with `git merge-base --is-ancestor`); #3482, #3509, #3412, #3415, #3416, #3178, #3196.
   b. Fork branches (origin): `feat/3092/cell-value-indices`, `feat/3093/row-uuid`, `feat/3094/1-technical-names`, `feat/3094/2-row-routes-by-name`, `feat/aggregation/3-timeseries`, `feat/3351/nested-schema-import`, `feat/3350/1-relation-delete-behaviour`, `feat/3347/2-relation-extend`, `feat/3207/search-index`, `feat/3206/2-tag-column-ui`. These are the leaves of the data layer stacks; their parents come with them. Skip one that is already an ancestor (some 3092-3094 work merged upstream as #3249 and #3229).
   Do NOT merge the older prototype stacks (`stack/*`, `stack-4-main`, `stack-5-main`, `main-forked`): the upstream PRs above replace them.
   Conflicts: keep the intent of both sides. Migrations must keep unique class names and run in a sensible order; `appinfo/info.xml` gets one version above the highest of all merged branches. Never resolve `openapi.json` or `src/types/openapi/openapi*.ts` by hand: take either side, then regenerate with `composer run openapi` and the package.json typescript generate script and commit the result. If a merge cannot be made to work within reason, `git merge --abort`, leave it out and record why.
4. After each merge: `php -l` on the conflicted PHP files; push `proto/base` (so a session that ends loses nothing) and update `tables-proto/BASE.md` on the state branch (table: what, sha, merged / left out and why, conflicts and how resolved).
5. When all merges are done: `composer install` per WORKER.md, the PHP unit suite (warning: the Tables unit suite WIPES the database it runs against; run it only against a throwaway instance or SQLite), psalm, `npm ci && npm run build`, `npm run lint`. Fix what the merges broke with small `fix(proto): ...` commits. Install the app on the Nextcloud of this environment (see WORKER.md "No Nextcloud in this environment?"; if Tables' info.xml max-version refuses that Nextcloud, raise it locally and do not commit that) and check that the app opens, an application with a grid page opens, and `GET /ocs/v2.php/apps/tables/api/2/tables/{id}/rows` answers.
6. Record the results in `tables-proto/BASE.md`: test counts (no timings), psalm, lint, the live check, known red with its cause.

## Scope decided by Ruben (17 Dec 2026, overrides step 3b where they differ)
- Drop `feat/3093/row-uuid`: upstream #3229 (merged on main) replaced it. Record it as "superseded by #3229" in BASE.md and do not try it again.
- Every other fork branch gets one serious attempt. One that still conflicts after it is left out with its resolve plan in BASE.md; do not retry it in later runs. The issue lanes that need it build on that branch themselves.
- As soon as every branch was merged or left out: run step 5 (tests, psalm, build, live check), then write `STATUS: ready`. Do not hold the issue lanes back for branches that were left out.

## Finished
When `proto/base` is pushed, builds, and BASE.md says what is in it and what is red: say finished. The tables-proto-w* lanes wait until this file has a line `STATUS: ready`, so write that line last.
