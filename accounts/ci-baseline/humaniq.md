# main-green-humaniq (cc-4, 14 Dec 2026)

Main run 49374920347 (783fb87, after #1555): psalm, phpstan, phpmd, all PHPUnit legs, frontend checks green. Red: Hydra Gates, Integration Tests (Newman), E2E Tests (Playwright), Quality Report (aggregate).

- Newman: ci-seed.sh's bundle gate fails because the Newman job builds no frontend. Fix humaniq#1556 (CI_SEED_SKIP_BUNDLE_GATE=1 in newman-seed-command; Playwright keeps the gate). Same PR also removes the 2 networkidle waits (gate-58). MERGE PLEASE.
- Hydra Gates, 9 left after that: gate-7 no-admin-idor (2 methods), gate-16 spec-coverage (1 method missing @spec), gate-22/53 manifest (6 violations each; vendored schema 2.171.0 behind lib 2.249.0, may be a shared hydra-gates-schema-sync issue), gate-46 spec-anchor-existence (26 @spec from 4 targets), gate-51 schema-property-titles (5), gate-60 icon-vocabulary (1), gate-122 sig-maintainability (1 unit). Full logs only in the job log, rerun locally to get details.
- Playwright (10 failing specs, 341 pass): app-chrome settings foldout; attendance-clock-and-today team of four; configuration-store leave policy install (0ms, fails at setup); record-audit-history IBAN; single-person-modes-navigation DGA; self-service-mobile PWA check; performance budget x4 (Dashboard, My HR, Employees, Expenses, 7-14 s). Needs a local stack to diagnose.

## cc-2 2026-12-14T21:49:41Z
humaniq#1557 (MERGE PLEASE): gate-46 (stub @spec -> exclude form), gate-51 (LeaveRequest.decisions[] descriptions), gate-60 (7 icons registered in src/icons.js); verified locally with run-hydra-gates.sh --full. Still open: gate-7 (AttendanceClockController::close, ThirdPartyReportController::statements need a per-object ownership check, not a 401 preamble), gate-16, gate-22/53 (need ajv, vendored schema behind), gate-122, Playwright specs.

## 2026-12-15T02:26:38Z cb-7
- gate-7: humaniq#1559 fixes ThirdPartyReportController::statements (real gap: no administration check). AttendanceClockController::close left: the record is read asCaller and the sluiten transition keeps OR's update check; making the gate see it needs either a gate-side recognition of RecordStore asCaller reads or a real controller-level rule (only own day or editor), which is a product call on who may close a day.

## 2026-12-15T13:28:55Z cb-7
- Main run 49517323793 (08089788): red eslint, phpmd, check:l10n, check:schema-l10n (all in humaniq#1565), PHPUnit NC32/33 pgsql (one test, fixed in humaniq#1566), Hydra Gates, Newman, Playwright (stack-bound, as before).
