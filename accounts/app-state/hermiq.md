# hermiq (app lane notes)

2026-12-19 rn-1 (sonnet):
- Main red on phpmd only (8 findings, 6 classes). Branch feature/fix-main-green-hermiq-20261219 / PR #2479 (draft) from an earlier run already split 7 of them; rn-1 pushed 4a994bb (TurnSetup extraction) clearing the last one. Local `phpmd lib text phpmd.xml` is now clean.
- Still red on that PR in CI at d1c7ec5: `quality / PHP Quality (psalm)` and `(phpstan)`. Not looked at yet: read both job logs first, fix, then mark READY.
- Unit tests: ResponseGenerationHandlerTest::testUnsetAgentSettingsReachTheFactoryAsNull fails on the branch before and after (stale arg count; the fix is on feature/test-coverage). Engine dir: 100 failures from the missing sibling ../openregister checkout, identical before and after.
- Goals 2-4 (coverage, performance, SIG) not started.
