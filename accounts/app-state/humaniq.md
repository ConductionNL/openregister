# humaniq (app-humaniq)

## 2026-12-19T12:48:32Z rn-8
- Goal 1 (green): main 25de5951: CI success. The only red on main is the Release workflow ('unstable / release'), failing every push since at least 17 Dec on a signing secret: "The secret is set but does not contain a '-----BEGIN ... CERTIFICATE-----' line". Not fixable in code; flagged to the coordinator for Ruben. Open PRs into main are only dependabot.
- Goal 2 (coverage), merged into feature/test-coverage (merge commits): humaniq#1604 (payroll-sepa-netpay-shillinq: 10 scenarios + new test that found the non-month-period errorMessage did not name the period; PayrollNetPayService now quotes it, golden updated), humaniq#1605 (payroll-core-engine: 6 scenarios), humaniq#1606 (hrm-rule-engine: 2 audit exit-code scenarios). 18 scenarios marked, each cited test run green first.
- Next for goal 2: payroll-sepa-netpay 'Same-instance only, no SEPA XML' (write a source-scan test), 'Instance without shillinq' (occ exit-code test); payroll-core-engine AOW-age case (no test asserts 17,85% / AHK 1556), approved-run refusal via endpoint/occ; hrm-rule-engine evaluator scenarios (shared DecisionTableEvaluator, vacuous pass, missing evaluator fails closed, table-vs-legacy parity): look in tests/Unit/Standards/Checks. Biggest specs left: asset-management 32, hours-leaf 30, humaniq-docudesk-documents 28 (measure with the per-spec count: scenarios without an @e2e line).
- Note: this run opened 3 coverage PRs into feature/test-coverage (no CI there); next owner: one branch per run.

## 2026-12-19T13:15Z cx-2 (short pass after app-decidiq)
- Goal 2: humaniq#1607 (MERGED into feature/test-coverage 13:15Z, 3ac559f6) marks 57 backend scenarios in 30 specs as PHPUnit-covered. The tests are named after the scenarios (title match >= 0.85 within test files that reference the spec); THENs mentioning anything on screen are left out; all 61 named tests ran green. e2e report: 968 -> 911 uncovered.
- Next: about 130 more candidates at match 0.5-0.85. They need THEN-vs-assert reading: some tests cover only half a THEN (e.g. time-attendance 'Open day passes vacuously' tests only nl-atw-pauze; avg-dsr failed rectification does not assert the exit code). Recipe in accounts/app-state/decidiq.md (goal 2).

## 2026-12-19T13:31Z rn-6
- humaniq#1608 (feature/cov-humaniq-rn6-1219 -> feature/test-coverage, non-draft): 12 scenarios linked (jurisdiction-packs 5, audit-trail-payroll 4, avg-dsr 3), each test read against its THEN and run green. Gate-19 uncovered on the base 914 -> 902.
- Left out on purpose (partial match, not marked): audit-trail-payroll 'A clean payslip reproduces exactly' and 'A generated payslip carries its exact input snapshot' (no assertion on the exit code or the named fields), avg-dsr 'Confirm after a recorded preview' (the afgewezen branch is untested), jurisdiction-packs 'Reservation' uses synthetic numbers not the NL 308117/65094 figures.
- Next: hours-leaf (33), humaniq-docudesk-documents (24), cao-library (19), payroll-glpost-shillinq (17), offboarding-wizard (16), humaniq-mcp-surface (16). Name-overlap script: match scenario slug tokens to test method names under tests/Unit, then read both.
