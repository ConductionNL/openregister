# Lane or-phpmd-<part> (coordinator, 20 Dec 2026): work off openregister's inherited phpmd findings

Read accounts/WORKER.md first. Args: LANE, RULES (comma-separated phpmd rule names). REPO: ConductionNL/openregister.

openregister main is red only on phpmd: 940 findings outside phpmd.baseline.xml (296 CouplingBetweenObjects, 216 ExcessiveClassComplexity, 183 TooManyMethods, 151 StaticAccess, 56 BooleanArgumentFlag, 33 TooManyPublicMethods; counted 20 Dec 12:15Z by app-openregister). Ruben's rule: fix, never hide. No baseline refresh, no new baseline entries, no ruleset or threshold change, no @SuppressWarnings. Refactor the code.

## First, every run (added 21 Dec 2026)
Before new work, take every open PR of an or-phpmd lane in openregister that GitHub reports CONFLICTING (several lanes refactor the same code, so merges keep breaking siblings): merge main into it (never rebase), resolve, run the touched tests and phpmd for the touched files, push. If main already contains the refactor, write `WITHDRAWN openregister#<n> superseded by <sha>` in COORDINATOR-QUEUE.md. Only then claim new classes.

## Work
1. Run phpmd for your RULES only, sorted by file. Take whole classes, largest count first; skip classes listed under 'or-phpmd claims' in accounts/app-state/openregister.md by another or-phpmd lane, and add your own claims there before you start.
2. Refactor: split classes by responsibility (extract collaborators, inject them through the constructor), replace static calls with injected services, replace boolean flags with two methods or a small value object. Keep public behaviour and routes identical; keep @spec tags on moved methods.
3. Per batch: the diff check, the touched unit tests, and phpmd for your RULES on the touched files must show fewer findings and none new for any rule. Once per run before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` (or the PHPUnit suite with --no-coverage if check:strict exceeds the run).
4. One branch per run: feature/fix-main-green-openregister-phpmd-<part>-<UTC date>, one PR to main, non-draft when green. Write the before/after count for your RULES in the PR body and in accounts/app-state/openregister.md.

Work the whole run. End heartbeat: `end <LANE> <rule>: <before>-><after>`. When your RULES report zero findings on main, create accounts/done/<LANE>.
