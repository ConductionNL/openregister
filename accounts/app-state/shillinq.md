# shillinq (app-owner state)
- 2026-12-19T13:12:23Z rn-5: main CI green (CI run 50485092878 success, 12:04Z). Open: #4042 non-draft (blocked), #4001 draft phpmd rename (dirty, ~295 files, stale; leave or redo on fresh main), #3991 draft.
- Coverage/perf/SIG not started: composer install fails in this sandbox ("Could not authenticate against github.com", gh token 14 chars is not usable by composer), so no PHPUnit could run; wrote no unverified tests. Next owner: try setup.sh env or COMPOSER_AUTH, branch from feature/test-coverage.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- Set materialise:true on the 73 non-materialised x-openregister-calculations (pattern in shillinq#4044), one PR to main. See queue 2026-12-19T13:16:22Z.

## 2026-12-19T14:41:15Z rn-8
- Goal 1: main CI green (CI run 50497592053 on c5222fa, success).
- Setup that works here: composer-local route (WORKER.md) installs fine with --prefer-source; run phpunit directly (composer refuses as root). Full unit suite: 15666 tests OK, 6.5 min.
- Goal 2: gate-19 report says 2225 uncovered of 3319. Added tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php (5 scenario tests, mutation-checked) via #4045, then UNMARKED the scenarios again via #4046 (both merged into feature/test-coverage): the services they drive have NO runtime caller (UrenNormDeterminationService, UrenPrognoseService, UrenTallyService, GrotendeelsCriteriumService). Do not mark scenarios covered by tests of orphaned services.
- Same trap in bookkeeping-sepa-direct-debit: SubmissionWindowGuard and SequenceTypeGuard have no caller; MandateGuard / RepostingEligibilityGuard return bools, no sdd.* error codes exist in lib/. SubmissionWindowGuard also contradicts two scenarios (counts days strictly between: RCUR Mon 13 Jul and B2B Tue 14 Jul for Wed 15 Jul are refused, spec says accept).
- Next: before covering a spec, check its service is wired (grep callers outside its own file, register.d save/guard entries). Good candidates are services referenced from register.d or controllers. Perf and SIG not started.

## 2026-12-19T15:24Z rn-6
- Goal 1: main CI green (run 50497592053 on c5222fa). Open red PRs: none of the app's own; #4001/#3991 drafts untouched.
- Goal 2: gate-19 uncovered 2250 -> 2232 via #4047-#4051 (all merged into feature/test-coverage). Gate script: `python3 /home/user/.github/hydra-gates/scripts/lib/check_e2e_coverage.py .` in the repo root lists every uncovered scenario (`<spec>::<slug> — missing @e2e`); mark with `@e2e exclude covered by <test>::<method> (phpunit)` after the scenario block.
- Env that works: composer-local route (WORKER.md), then `vendor/bin/phpunit -c phpunit-unit.xml <file>`; phpcs `--standard=phpcs.xml`. No NC tree needed for tests/Unit.
- Specs done (wired, tests in tests/Unit/Scenario/): bookkeeping-icp-opgaaf (6), bookkeeping-btw-oss-eu (4), bookkeeping-credit-control-dunning (4), bookkeeping-vat-btw-filing (2 grens, in VatSuppletieDetectionServiceTest), bookkeeping-fixed-assets-depreciation (2).
- Spec/code mismatches found, scenarios left uncovered (a spec fix or code fix is needed first): icp "Divergence exceeds tolerance" (no icp.reconciliation.mismatch code or drill-down); oss "Non-blocking warning" (9,200+900 blocks, spec says warn) and "Save blocked" (no oss.threshold.crossed code); dunning partial-payment (spec says 665, 8,400 example logic gives 645) and B2B/B2C rente type names (spec HANDELSRENTE_B2B_6_119A_BW, code COMMERCIAL_INTEREST_B2_B_6_119_A_BW); fixed-assets retirement-with-salvage THEN says "Debit Gain on Disposal" (a gain is a credit; spec lines do not balance).
- Next: more wired specs by this method (check callers with grep -rlw <Class> lib, then register.d). Candidates not yet looked at: bookkeeping-cashflow-13wk, bookkeeping-schatkistbankieren, recurring-revenue-recognition, expense-capture-core. Perf and SIG not started.

## 2026-12-19T15:25:52Z rn-6 (update)
- Added #4052: recurring-revenue-recognition, 11 scenarios linked to RevenueRecognitionServiceTest (+1 new test). Total this run: uncovered 2250 -> 2221 via #4047-#4052, all merged into feature/test-coverage.
- Cashflow-13wk: the projection/horizon engine is not in lib/ (only export/PDF/report and the recurring guard), so its scenarios have no code to test; do not spend time there until the engine exists.
- Fastest yield: specs whose tests already exist (e.g. tests/Unit/Recognition, tests/Unit/Service/*) but whose scenarios lack the @e2e exclude link; read the test, check it asserts the whole THEN, mutate once, link.
