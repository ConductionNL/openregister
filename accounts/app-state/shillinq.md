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

## 2026-12-19T16:08:30Z rc-3
- Goal 1: unchanged (main green per rn-6/rn-8; nothing new checked).
- Goal 2: gate-19 uncovered 2221 -> 2141 via shillinq#4053-#4058 (all merged into feature/test-coverage, merge commits): 80 scenarios linked '@e2e exclude covered by <test> (phpunit)'; one test strengthened (LandedCostAllocationServiceTest now asserts 34/33/33).
- Method that paid (about 1 link per 2 candidates read, much better than dossiq): list uncovered with check_e2e_coverage.py, match scenario titles to test method names over tests/Unit (Jaccard >= 0.3, skip scenarios that already have @e2e), read Then vs asserts, grep callers (grep -rlw <Class> lib appinfo src, minus its own file) so no orphan service is linked, run the tests, link with a helper that inserts the exclude line under the heading.
- Not linked on purpose: Iv3ReportGenerator, DirectDebitCollectionOutcomeActions, OpenBalanceGuard (no runtime caller found), and every pair where the test asserts less than the Then (message text, HTTP status, UI text, second AND clause).
- NEXT: more of the same: remaining title matches at 0.3-0.45 are mostly wrong pairs; read the spec's own test names (some scenarios name their test in backticks, e.g. budget-known-costs); then strengthen near-misses (period-close message text, explain-requires-reason status stays open, 10 MB file message). Perf and SIG not started.

##  rc-4 (sonnet)
- gate-19 uncovered 2141 -> 2132 via shillinq#4060 (into feature/test-coverage, not merged by me): 9 scenarios linked (three-way REQ-TWM-003-01/02/04/05/06, ifrs15 relative-SSP and residual, cancellation after-notice and too-late); one mutation per file failed as expected.
- Not linked: ifrs15 cost-to-cost (spec says margin 11%, code gives 0.1: drift), variable-constraint (disclosure-pack part untested), schatkistbankieren segregation (asserts false only), cancellation double-cancel (no 409 mapping).
- Title-match candidates are exhausted; next yield needs new tests. Perf and SIG not started.

## 2026-12-19T18:20:14Z cx-5
- Goal 2: uncovered 2107 -> 2085 (22), three commits pushed onto shillinq#4060's branch feature/cov-shillinq-1219-rc4b (open, non-draft, mergeable clean, into feature/test-coverage; one PR per repo, not merged by me).
- New/strengthened tests (all mutation-checked): PeriodCloseServiceTest::testAnAuditLockedPeriodCannotBeReopenedOrClosed (new) and testReopenRequiresCloseReason (message + nothing saved); AansluitingServiceTest::testExplainRejectsBlankReasonText (result stays open); RequisitionServiceTest::testRejectRequisitionRequiresReason (nothing saved, stays submitted).
- Title matches are NOT exhausted: a Jaccard >= 0.5 on camel-split test names (stop words removed) still found 1.0 pairs; about half assert the whole THEN. Linked this run: VAT return file/fiscal unity, BBV KPI/overspend, receivables widget, voluntary contribution, malformed rate, OSS reconciliation, role rate, hotel limit, account swing, NRV write-down, payment-run full/fallback, CoA scoping, web-shop invoice/duplicate, staff end without reason.
- Read and left (test asserts less than THEN): occurrence count (nextRunDate), duplicate tax-id (no second record), intercompany variance (eliminate denial), mixed-mode claim (message), calendar backend (log), disabled category (default prefs unclear), unmapped account (import pipeline, not XBRL), withdrawal passed (page text), dunning stage 3 (attachment/run delivered), no-show fee (status no_show), non-T&M (no batch/invoice), suspense close (message/count), moving average (spec 1150.00 vs code 1149.99: drift). Several are cheap to strengthen.
- Audit-locked 'irreversible' scenario left open: the spec wants an 'audit-locked period is immutable' message, code says 'Period is not in the required state (closed)'.

## 2026-12-19T19:08:01Z rn-4
- Goal 2: uncovered 2110 -> 2094 (gate-19) on shillinq#4060's branch feature/cov-shillinq-1219-rc4b (open, into feature/test-coverage, not merged by me): linked multi-currency revaluation x4, budget projection x3, standards precedence x2, circuit breaker, deadline reminder, indefinite recurring cost, four-eyes release, duplicate tax id, no-calendar, idempotent commitment materialisation.
- Strengthened (mutation-checked): FxRevaluationServiceTest (new-position and immaterial mark refresh), SupplierQualificationServiceTest (no second record), ComplianceDeadlineCalendarServiceTest (reason logged), BudgetProjectionCalculatorTest (constructor takes no store).
- Spec drift found, left open: recurring-invoicing occurrence count (code still schedules nextRunDate on the ended profile); no-show fee (service never sets status no_show); period-close open/closed (tests assert a bool, not the 'reopen first' error).
- Setup: composer-local route works; matcher on test-method names at Jaccard >= 0.6 is exhausted, the 0.45-0.6 band has a few good pairs (trial-balance opening needs a movement assert).
- Perf and SIG not started.

## 2026-12-19T20:15Z rn-3 (sonnet)
- Goal 2: gate-19 uncovered 2094 -> 1999 (95 scenarios) on shillinq#4060's branch feature/cov-shillinq-1219-rc4b (open, non-draft, into feature/test-coverage, not merged by me). Every link was mutation-checked (break the code or the schema, see the test fail, restore); one link (NRV no-op) was withdrawn because the mutation survived.
- Two bulk methods that paid far more than title matching: (1) structural scans: tests/Unit/Scenario/NoParallelStorageScenariosTest.php (one test, 18 'reviewer confirms no parallel ... table' scenarios) and NoEmbeddedBankingCodeScenariosTest.php (bank connectors, proxy controller, XBRL services); (2) validate the scenario's payload against the REAL merged schema with tests/Unit/Service/Support/RegisterSchema::errors(slug, object): InventorySchemaScenariosTest and BookkeepingSchemaScenariosTest (refusals start from a valid base object so the failing field is the one named; mutate the schema fragment to prove it). Seed-file reads: SeedFileScenariosTest.
- Also matched by REQ id and docblock words (not title only): /tmp scripts are gone, but the idea is: collect tests whose docblock cites REQ-X-nnn, compare with the scenarios under that requirement, read the Then, check a runtime caller with grep -rlw, mutate once.
- Spec drift found (spec payload FAILS the real schema, so the 'accepts a minimal X' scenario cannot be linked until spec or schema is fixed): Service needs serviceId; FixedAsset needs assetCategory; FiscalPeriod.fiscalYear is an integer, spec says "FY2026"; SisaReport.reportDate must be date-time; StockMove needs draftedAt; Barcode and InventoryLot need productId (spec says productSku); vat seed codes are high/low/zero, spec says 21pct/9pct/0pct/vrij/verlegd; seeds carry non-nil realistic UUIDs (declarative-object-references); codebase violates 'no lib/Service/Audit*.php', 'at most one Kor*', 'no *Aggregation*' and has upload controllers (statement/invoice import), so those 'reviewer confirms no ...' scenarios stay open.
- Orphans/dangling: TrialBalanceCalculator is marked KNOWINGLY DANGLING, SubmissionWindowGuard/SequenceTypeGuard have no caller: not linked.
- Not linked on purpose: tests asserting less than the Then (messages, notification, second AND clause): ambiguous bank payment (mutation of the ambiguity guard survived), already-settled invoice, PO commitment budget reserve, expense claim message naming ExpenseClaimEntry.
- Perf and SIG not started.
