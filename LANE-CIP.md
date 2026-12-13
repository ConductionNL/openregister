> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane CIP: finish the shared-CI proposals (.github PRs #1048-#1054), WITHOUT merging

Ruben reviews and merges every change to ConductionNL/.github himself. NEVER merge, never --admin, never enable auto-merge there.

## State
Seven PRs are open on ConductionNL/.github (base main): #1048 Lockfile Sync on engines.npm; #1049 .mjs + committed js/; #1050 e2e-shards up to 16 + e2e-timeout-minutes; #1051 php -S 64M uploads; #1052 e2e-redis input; #1053 Newman [budget] reporting; #1054 fixes workflow_dispatch failing at "Changed paths" on a branch with no PR (pipefail). Each body says "unproven on a caller".
Caller proof: launchpad run 49030376533 (branch `ci-props/quality-proof`, its code-quality.yml points at `.github@ci-props/combined-proof` 4eae6689, which holds all seven; e2e-shards 12, e2e-timeout-minutes 60, e2e-redis true, nextcloud/activity@main in e2e-additional-apps, newman-budget-blocking false).

## Do
1. Read run 49030376533 once (if it never ran or was cancelled, dispatch it again: `gh workflow run code-quality.yml -R ConductionNL/launchpad --ref ci-props/quality-proof`, and read that run once it completes; wait with `gh run watch` is NOT allowed: check with a few `gh run view` calls spaced minutes apart).
2. Per PR, check its effect in that run: Lockfile Sync's npm version line (#1048); "activity commits its js/, so it is not rebuilt" (#1049); 12 shard legs with the 60-minute timeout (#1050); upload limits (#1051); the Redis PING and memcache settings (#1052); the Newman failures table splitting [budget] from functional (#1053); the dispatch got past "Changed paths" (#1054).
3. Edit each PR body's "Caller proof" line with the result and the run id (`gh pr edit <n> -R ConductionNL/.github --body-file ...`). If a change is broken, fix it on its branch (push), and say so.
4. Delete the proof branches: `git push origin --delete ci-props/combined-proof` (.github) and `ci-props/quality-proof` (launchpad).
5. Write DONE as the LAST line of log/CIP.md, with one line per PR: number, proven yes/no.

## Rules
No Co-Authored-By, no Signed-off-by. NEVER merge in .github. Keep gh calls few.
