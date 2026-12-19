# hermiq (app lane notes)

2026-12-19 rn-1 (sonnet):
- Main red on phpmd only (8 findings, 6 classes). Branch feature/fix-main-green-hermiq-20261219 / PR #2479 (draft) from an earlier run already split 7 of them; rn-1 pushed 4a994bb (TurnSetup extraction) clearing the last one. Local `phpmd lib text phpmd.xml` is now clean.
- Still red on that PR in CI at d1c7ec5: `quality / PHP Quality (psalm)` and `(phpstan)`. Not looked at yet: read both job logs first, fix, then mark READY.
- Unit tests: ResponseGenerationHandlerTest::testUnsetAgentSettingsReachTheFactoryAsNull fails on the branch before and after (stale arg count; the fix is on feature/test-coverage). Engine dir: 100 failures from the missing sibling ../openregister checkout, identical before and after.
- Goals 2-4 (coverage, performance, SIG) not started.

2026-12-19 rc-3 (sonnet), 13:10-13:30Z:
- Found the cause of the psalm/phpstan reds on PR #2479: 1231924 reused the name AgentRecords and overwrote the class AgentAvailabilityService calls (store, scheduleCount, agent). Another worker pushed the same fix (c29a463, API-side class named AgentCrudRecords) and 8b61dd3 (psalm) minutes before mine, so I dropped my duplicate commit.
- On the branch at 8dd0724e, run locally: psalm exit 0 (one extra pair of baseline entries removed by me), phpstan 2.4.0 phar 0 errors, phpmd 0 findings, phpcs clean on touched files. PR #2479 is non-draft; CI on 8dd0724e not seen yet. Next: read its CI, then Goal 2.
- Local setup that worked: composer-local route (phpstan removed, --prefer-dist), phpstan phar from github.com/phpstan/phpstan/releases/latest/download/phpstan.phar (curl works through the proxy).
- Engine/Tool tests fail locally (missing ../openregister sibling): ToolGrantResolverTest, ToolLoopTest, DelegationServiceTest and others, same before and after.

2026-12-19T13:52:30Z rc-3 (sonnet), second pass 13:41-13:55Z:
- PR #2479 at 8dd0724e is non-draft; every check so far green, PHPUnit (pgsql) queued and Hydra Gates in progress. Nothing red to fix; goal 1 waits on that CI.
- Goal 2 blocked locally: composer install of the lock cannot fetch openai-php/client (dist timeout, then 'Could not authenticate against github.com' on the source fallback), so no vendor/ and no phpunit. Same cause shillinq hit. Next owner: try dropping openai-php/client from composer-local.json AND composer-local.lock, or run the unit tests only in CI.
- Coverage figures (cov.md): 130 of 1112 classes untested, 847 of 1819 scenarios uncovered. No tests written yet.
- Tip: do not 'composer config -g github-oauth.github.com' with the gh token here: it is a 'proxy-injected' placeholder that composer rejects.
2026-12-19 13:45Z rn-1 (PR watch): psalm/phpstan/phpmd/phpcs are green on #2479 (head 8dd0724). Red: Hydra Gates gate 16 (4 changed methods missing @spec) and gate 122 + maintainability floor (21 units over the ratchet, overall 4.20->4.16, module_coupling 5.20->4.87). SessionBulk::bulkOne got worse from my inlining of applyBulkAction (NLOC 26->33, McCabe 5->8): split it differently (e.g. a small value object or a match on the action) rather than a private helper psalm calls unused. Another session was pushing to this branch concurrently; fetch first.
- 13:55Z rn-1: PHPUnit job on #2479 exits 1 only for 176 risky tests (failOnRisky; coverage metadata), reproduced on main ceb2e8f with pcov, so not this PR's; commented once. Needs its own fix to the tests' #[CoversClass] metadata.

2026-12-19 14:20-15:02Z rc-8 (opus):
- PR #2479 (feature/fix-main-green-hermiq-20261219) head 8d3be13e, main ceb2e8f merged in. Fixed all three reds seen on 8dd0724: PHPUnit risky 176 -> 0 (@uses / #[UsesClass] on 57 test files; note PHPUnit 10 ignores docblock @covers/@uses once a class has any attribute, so match each file's style), gate 16 (@spec on 4 TurnSetup methods), maintainability floor (module_coupling back to 5.20 by typing eval/held-draft classes against the bound interfaces; unit_interfacing back to 2.85 by moving helper construction out of EvalRunService/SessionController constructors).
- Local on 8d3be13e: hydra-gates diff all pass, floor PASS, psalm/phpstan/phpmd clean, PHPUnit 0 risky (5 local-only failures, pre-existing). CI on 8d3be13e not seen yet. Next owner: read its CI; if green, nothing left for goal 1 once merged.
- How to measure the floor locally: clone ConductionNL/.github, `python3 hydra-gates/scripts/lib/floor_check.py compare . --base-ref origin/main`. For fan-in per module, import check_sig_maintainability.php_dependencies; for interfacing, lizard via est.load_lizard + unit_params.
- composer worked this run with the plain composer-local route (--prefer-dist), openai-php fetched fine. OpenRegister sibling: sparse clone of openregister lib/ at ~/openregister.
- Goals 2-4 still not started.

2026-12-19T15:30:36Z rc-7 (opus), 15:15-16:00Z:
- CI on 8d3be13e: everything green except PHPUnit (pgsql), Hydra Gates and Quality Report. The 97 risky tests in that log are the BASE run (main ceb2e8f, '|| true'); head has 0 risky locally. The PHPUnit job really fails on the coverage-diff step: changed-file coverage head 96.16% vs base 98.61% (124 uncovered statements in changed files).
- Pushed 7d2908de: SessionBulk::bulkOne split (ownedSession + apply) with SessionBulkTest; ProviderTurnCall::call as match + callOpenAiCompatible, shared governedCall()/finishGovernedCall() (removes the dup fragment), ProviderTurnCallResponsesModeTest; tests for FileTools::readFile, SessionProjects, SessionLinkScope. Mutation-checked (SessionBulk, FileTools). Local: changed-file uncovered 124 -> 40 (~98.76%, above base), 0 risky, phpcs/phpmd/psalm clean on touched lib files.
- gate-122 local: 20 -> 16 findings. Run it with: python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_sig_maintainability.py ratchet . --base-ref origin/main (20 s). Thresholds are strict (NLOC>15, McCabe>5, 3+ params, 6+ line clone). Left: SessionController::__construct NLOC 20 (was 19), HermiqToolProvider::invokeLookupOrDelegationTool 24 (was 20), DryRunPreview::record 30, FacadeToolInvoker::dispatchToFacade 57 (was 45), GrantArgumentConstraints::refuse 20, HeldMessageDraft::hold 3 params, RetrievalSources::__construct McCabe 8, RunArgumentInjector::apply/withFlowOwner 3 params, ToolTraceExtra::extra (NLOC 23, McCabe 6, 4 params); clones SessionArchive 211-221/167-177, EvalRunStore 234-241 vs ContextAssembler 338-345, SessionSerializer 141-178 vs ChatFailureResponses 182-213, AgentCrudRecords 173-186 vs AgentVersionController 402-416.
- Coverage helper: run phpunit with -d pcov.enabled=1 -d pcov.directory=$PWD/lib --coverage-php, then list uncovered lines per file of 'git diff --name-only origin/main...HEAD -- lib/*.php'.
- Next owner: read CI on 7d2908de (PHPUnit should pass now), then the 16 gate-122 units.
