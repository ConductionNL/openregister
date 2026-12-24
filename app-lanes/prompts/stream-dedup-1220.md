# Lane stream-dedup-1220 (coordinator, 20 Dec 2026): find double work after the workstream backlog merge

Read accounts/WORKER.md first. Repos: the 20 fleet apps; start with hermiq, stackiq, then the rest by number of PRs merged into feature/* on 20 Dec.

Why: from 19 Dec evening to 20 Dec 21:00Z nobody merged the ~240 ready PRs into feature/{test-coverage,performance,refactoring}, so each lane run branched from a workstream branch that lacked its predecessors' work. The laptop merged the backlog on 20 Dec 21:00Z. Git caught overlapping edits as conflicts; it does not catch the same work done twice under different names.

## Per repo, on each of the three workstream branches (compare with main)
1. Duplicate tests: two test methods or test files that assert the same @spec scenario or exercise the same class method with the same inputs. Keep the stronger one (more assertions, mutation-checked), delete the other.
2. Duplicate production code: two new helpers, services or extracted classes that do the same thing (a refactor of the same class landed twice under different names). Keep one, route callers to it.
3. Duplicate spec edits: the same scenario tagged twice, or @e2e exclude lines pointing at two different tests for one scenario.
4. Open CONFLICTING PRs into the workstream branch: for each, decide superseded (write `WITHDRAWN <repo>#<n> superseded by <sha>`) or still needed (merge the base in, resolve, push).

One PR per repo per run into the workstream branch it fixes, non-draft when the unit suite passes. Log per repo in accounts/app-state/<repo>.md: duplicates found and removed, PRs withdrawn. End heartbeat: `end stream-dedup-1220 <repo>: <n> duplicates removed, <n> PRs withdrawn`. Create accounts/done/stream-dedup-1220 when all 20 are checked.

## Added 20 Dec 22:30Z: silent duplicate methods
A clean textual merge can leave two test methods with the same name in one class (found in thematiq CustomCssValidatorTest after the backlog merge): no conflict shown, but a PHP fatal. First step per repo, on each workstream branch: `find tests -name '*.php' -print0 | xargs -0 -n1 php -l | grep -v 'No syntax errors'` and, for JS, `grep -n "^\s*\(it\|test\)('" ` duplicates per spec file. Fix any hit before anything else.
