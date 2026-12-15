# launchpad main-green notes (cb-4, 14 Dec 2026 ~22:30Z, main 0f35271)

Checked locally on current main (npm 11 `npx -y npm@11 ci --ignore-scripts`; composer-local route; phpstan phar):
- Already green on main, no work needed: eslint (0 errors; the 12:13Z sort-imports error is gone), vitest incl. bootReads.firstLoad (all pass), phpcs (0 errors), phpmd (both rulesets), psalm, phpstan.
- Frontend Check (format): 1253 files unformatted. Do NOT just run `prettier --write` over everything (PR #4370 does that and is conflicting): on main it makes eslint report new errors (antfu/top-level-function, vue/new-line-between-multi-line-property) and ~10 src/views/__tests__/Views.*.spec.js files fail to load. Needs a decision: align prettier config with the eslint stylistic rules, or drop `format` from the caller's frontend-checks list.
- Hydra gates still failing in the 14 Dec dispatch run (gate-4 is the shared composer row): gate-6 orphan-auth (2), gate-7 no-admin-idor (6), gate-10 initial-state (1), gate-16 spec-coverage (54), gate-26 visual-coverage (4), gate-32 semantic-controls (1), gate-42 link-text-quality (1), gate-46 spec-anchor-existence (10), gate-51 schema-property-titles (55), gate-57 orphaned-write-capability (1), gate-58 e2e-networkidle (5), gate-60 icon-vocabulary (1), gate-70 walkthrough-flows-stop (2). Cheap ones to start with: 32, 42, 58, 60, 10.
- Not touched: PHPUnit DB legs (PR #4373 open), Newman, Playwright shards (need the stack).
- Main code-quality runs since 21:27Z are cancelled/queued by concurrency; no fresh completed run exists.

2026-12-15T02:19:35Z cc-3 note: launchpad#4378 head 8627d43 Hydra run shows gate-58 cleared; remaining FAIL gates 6,7,10,26,32,42,46,51,57,60,70 (gate-16 now passes/absent). Gate logs only in /tmp of runner; next worker: read job 152134711601 log.
## cc-4 gate-7 notes (2026-12-14T23:58:05Z) — no code change pushed
Ran gate-7 locally (python3 check_no_admin_idor.py from ConductionNL/.github hydra-gates/scripts/lib over lib/**/*Controller.php): 7 hits on main 035a5b9.
- PreferencesController getPreference/setPreference: only the caller's own user values, key is sanitised; flagged because `(new PreferenceKey())->safe(key:)` is a collaborator call without identity. Cheapest honest fix: `@no-admin-idor-exempt <reason>` in the docblock (reason required), or move sanitising into a same-class pure helper.
- AnalyticsOptOutController::update: a real guard (userId param compared to session uid, 403) but reported as request-sourced-object-guard; drop the unused `userId` param or exempt with a reason.
- DashboardApiController show/byPath/schedule: guarded via services scoped by `$this->context->userId`; the gate only recognises `$this->userId`, `->getUID()`, `getCurrentUserId(` as identity, so `$this->context->userId` is invisible. A private `currentUserId()` helper returning it (name matches getCurrentUserId) may clear Pattern 6 for show; byPath/schedule need an explicit exemption or ->authorize*/->require* wrapper around canViewDashboard.
- DashboardApiController::computePath is a REAL gap: returns the slug path for any uuid with no view check. Fix = findByUuid + canViewDashboard, empty path when not visible; needs DashboardApiControllerComputePathTest updated (mock permissionService + dashboardService).
- 2026-12-15T00:39:43Z cc-7: launchpad#4388 closes the computePath gap. gate-7 left: identity spelling ($this->context->userId not in the gate's _SESSION_IDENTITY_RE / _IDENTITY_CONSULTED_RE) for show/byPath/schedule/computePath; Preferences/AnalyticsOptOut as cc-4 described.
2026-12-15T05:57:15Z cc-4 gate-42 fixed in launchpad#4397 (bookmarks fixture renamed); gate-7 and gate-26 still open
2026-12-15T08:12:00Z cc-6 note: launchpad#4401 clears gate-7 except computePath (#4388). Left: gate-26 visual-coverage, format decision.
2026-12-15T08:22:31Z ag-7 gate-26 fixed in launchpad#4402 (e2e section table names the components; gate PASS 5/5 locally). Left: format decision.
