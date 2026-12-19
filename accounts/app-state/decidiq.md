# decidiq (app-decidiq lane)

## 2026-12-19 cx-2 (12:32Z-)

### Goal 1, main green
- Main CI (run 50485120414 on fa6dc2e9) was red only on `PHP Quality (psalm)`, plus `Quality Report` downstream of it: an UnusedMethod `writeFor` false positive. Psalm could not see that Nextcloud builds NotificationPreferenceController from routes.php, so the whole preference-update chain read as unused.
- decidiq#3095 (feature/fix-main-green-decidiq-20261219, NON-DRAFT): `@psalm-api` on the controller drops 30 false-positive baseline entries. Also fixes the array-to-string warning in DelegationRequest::clears(). Psalm green in CI; PHPUnit and Hydra still running at 12:58Z.
- decidiq#3069 (copyright headers) passes no-new-red, so the merge routine takes it.
- decidiq#3026 (chore/fleet-shared-deps-20261214) has many new reds (phpcs, PHPUnit pgsql matrix, Newman, check-branch, schema-l10n). The branch is 4 days stale; not touched.
- Hydra Gates was red on main on 17 Dec (gate-4 composer-audit, gate-16 spec-coverage). Re-check after #3095 merges, because psalm used to skip it.

### Goal 2, coverage
- decidiq#3096 (feature/cov-decidiq-value-objects-20261219 -> feature/test-coverage, NON-DRAFT):
  - unit tests for 8 classes that had no test
  - 87 backend scenarios marked `@e2e exclude ... proven by <test> (<method>) (phpunit)`, each THEN checked against the test, all named tests run green
  - e2e report: 1467 -> 1380 uncovered
- Method that works: match uncovered scenario titles to test method names, but only in test files that reference that spec (`/tmp` scripts, recipe below). Leave out any scenario whose THEN shows something on screen.
- Still untested lib classes: ReadsRoomSystemObjects, AbstractRenderLeafListener, AfterSaveSubscriptions, ProcessTemplateChecks, PortalFieldSets (constants), MotionSubmissionService (covered through MotionService), ConsultationCloseRun, HttpStatuses/AppIdentity/CommitteeStepGuard (constants only).
- Recipe: `python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py . --mode report` gives the uncovered list. Then score word overlap (Jaccard >= 0.45) between each scenario title and the test methods in files containing `specs/<spec>/`. Read each THEN against the test's asserts.
- Note: gate-19 in diff mode lists every uncovered scenario of a touched spec file. Main's Hydra Gates is already red, so this adds no new red check.

### Goal 3, performance (not started)
- PERF-HANDOFF fleet lazy registry: decidiq src/registry.js still imports 132 SFCs eagerly. Recipe: lazyComponent(() => import(...), name), as in pipelinq#4543. Needs npm install, a build (decidiq's lean build once ran out of memory on 16 GB) and an A/B measurement.

### Goal 4, maintainability refactoring: not started.
