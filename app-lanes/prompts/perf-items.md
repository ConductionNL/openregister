# Lane perf-<repo> (Ruben, 19 Dec 2026): work this repo's open performance items, alongside the app lanes

Read accounts/WORKER.md first (top rules: use the whole run, never merge yourself). Args: LANE, REPO. Ruben decided on 19 Dec that performance runs in parallel with green and coverage, so this lane sits at priority 3 next to the app-* lanes.

Work list: the open `- [ ]` items in PERF-HANDOFF.md that name REPO (sized [S]/[M]/[L] on 19 Dec; accounts/remaining-work/perf.md explains the sizes). Take them in order S, M, L, as many as fit in the run.
For each item:
1. Re-measure first on the sandbox reference stack (nginx, php-fpm 8.4 with opcache, PostgreSQL, Redis; see app-lanes/prompts/cov-lane.md), using the budget rule at the top of PERF-HANDOFF.md. If it already meets the budget, tick it `(met: <measurement>, 19 Dec)` and move on.
2. Otherwise build the fix on a branch from feature/performance (PR into feature/performance, one PR per repo per run), measure again, and write the before/after numbers in the PR body and next to the item.
3. Never trade correctness or a gate for speed; a change that needs a decision goes to COORDINATOR-QUEUE.md as QUESTION.
Tick items `[x]` with `(done: <PR>, <before> -> <after>)` in PERF-HANDOFF.md. End heartbeat: `end perf-<REPO> items <done>/<open at start> PR <n>`.
