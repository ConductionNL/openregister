# Lane portaliq-check-specs-1222: stop every PR from editing the one check:specs line

Repo: ConductionNL/portaliq (base `main`). One small PR, ready as soon as green.

## Why
`package.json` has `"check:specs": "npm run check:json-strict && npm run check:manifest-v2 && ..."`: one line with ~300 `npm run check:<name>` entries. Every feature PR adds its own `check:<name>` script AND appends it to that line. So whenever one PR merges, every other open PR conflicts on that line. On 21 and 22 Dec this re-broke nine portal board PRs after every merge round (two lanes spent whole runs only merging main back in).

## Task
1. Make `check:specs` independent of the list: a small node script (e.g. `scripts/run-spec-checks.mjs`) that runs every `check:*` script in package.json except `check:specs` itself and any explicitly excluded ones, in a stable order (sorted, or the current order kept in a data file that is append-friendly, one name per line). Keep the current behaviour: stop on the first failure, exit non-zero, print which check failed.
2. `"check:specs": "node scripts/run-spec-checks.mjs"`.
3. Prove it runs the same set: the PR body lists the count before (from the current line) and after, and any name that differs (a check defined but not in the line today, or the reverse; if some are deliberately left out today, exclude them by name).
4. A node test for the runner (order, exclusion, first failure stops).
5. Document in CONTRIBUTING or the package.json-adjacent README: a new check needs only its own `check:<name>` script; never edit `check:specs`.

## Verify
Touched tests, `npm run lint`, `npm run check:specs` once (it is the thing you changed), `composer check:strict` once before push (COMPOSER_PROCESS_TIMEOUT=0). Write `READY <pr>` in `accounts/lastrun/portaliq-check-specs-1222` and stop; the laptop coordinator merges.

## Rules
Never rebase a pushed branch (merge origin/main). No AI trailers in commits. Kill processes by PID only.
