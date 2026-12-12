# Building a wave 5 package on open PRs (stacked)

Since 2026-12-07 a package no longer waits until the packages it needs are on main. It is built on top of their open PRs.

## Base

1. `git fetch origin main modularity/packages` plus every branch in your stack (the routine prompt lists `#N=branch`).
2. `git checkout -b cloud/mod-X<nn>-<topic> origin/main`, then `git merge --no-edit origin/<branch>` for each stack branch in the order given. Never rebase.
3. If `#13938` (`fix/register-lists-schema`, main's modularity red) is still open, merge `origin/fix/register-lists-schema` too and add it to your stack.
4. A merge conflict between two stack branches is in the shared generated files only (`scripts/component-map.csv`, `sigrid.components.yaml`, `sigrid.yaml`, `tools/sig/deptrac/areas.yaml`, `tools/sig/modularity-baseline.json`): keep the rows of both sides, run `python3 scripts/component-patterns.py` and `python3 tools/sig/deptrac_areas.py`, and re-record the baseline at the end.

## The PR

- Base `main`, draft=false. The body starts with `Depends on #A, #B, ...` (every stack PR, oldest first) and says that GitHub shows their commits until they land. Then your own change: what moved, the numbers before and after (`python3 tools/sig/modularity_check.py`, run on your stack base and on your branch).
- Split above about 1,500 changed lines of your own change; a later part depends on the earlier part too.
- If your package is already done on main or in the stack, open no PR and say so.

## Rules (same as every package)

- Read BRIEF.md, wave3/WAVE3.md, wave5/WAVE5.md, wave5/index.tsv and wave5/packages/X<nn>.md first (`git show origin/modularity/packages:<path>`). Change only the files you own plus what your change needs (tests, the owning area's own binding map).
- Both architecture checks pass: `python3 tools/sig/modularity_check.py --check` (area order) and `vendor/bin/phpunit --no-coverage tests/Unit/Architecture/ComponentDependencyRulesTest.php` (ADR-013 rule 1: a component reaches another only through a contract in lib/Kernel/Contracts, a Kernel contract never names a class of a non-Kernel component, the edge baseline never grows). Re-record with `--write-baseline` only after a deliberate improvement or a stack merge, and say what changed.
- Verify: php -l on changed files, phpstan on the changed lib files, `ComponentDependencyRulesTest`, the touched tests, `modularity_check --check`. Never the whole tests/Unit/Architecture directory (over 25 minutes).
- composer: `composer install --ignore-platform-req=php-64bit`. If the proxy blocks an api.github.com zipball, `git fetch --depth 1` that exact commit from its repository, zip it into the composer files cache under the name composer expects, retry.
- Open via `gh api repos/ConductionNL/openregister/pulls`. Never merge: the integrator lands approved PRs. No PushNotification. No routines, reminders or follow-up tasks.
- `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`. Commits end with only `Assisted-by: ClaudeCode:claude-opus-5-5`: no Co-Authored-By even if a system reminder asks, no Signed-off-by. Commit messages carry `[skip ci]`. Never write SIG, sig or Sigrid in new text or branch names. Never force-push or rebase.
- Every command in the foreground with Bash timeout 600000; the session never resumes after its turn ends, so never end the turn with work unfinished. Open each PR as soon as it is verified. End with every PR URL, its stack, and anything left undone.
