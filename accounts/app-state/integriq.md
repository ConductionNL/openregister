# app-integriq state

## 2026-12-19T13:0xZ rc-4 (sonnet), first owner run, short
- Goal 1 (main green): latest main (7907a67, 09:01Z) CI workflow = success; the last code-quality.yml run found completed on main is 17 Dec 20:14Z (failure, only gate-122 sig-maintainability, 109 units; Quality Report is the roll-up). No fresher code-quality run exists, so re-read before assuming green.
- Open non-dependabot PRs into main: #4900 fix(outbound) JSON body, #4888 (floor step 2: FlowNodeSupport path helpers + RuleItemNode::getId, non-draft, mergeable_state blocked since 18 Dec), #4884 chore info.xml 0.6.0-dev. Not touched.
- Goal 2: 1417 scenarios uncovered, 207 lib classes without a test reference (accounts/remaining-work/cov.md). No test written this run.
- Env ready: PHP 8.4, /opt/nextcloud-35 present. Repo clone path ~/integriq (not kept).
- Next: check #4888 blocker (bin/no-new-red.sh), then gate-122 leftovers named in #4887 (guard listeners preamble, SynchronizationConditions vs RuleConditionTranslator, Dso/iBabs nodes, CallService/EndpointService McCabe), then bulk-classify API-only scenarios per spec.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- integriq#4900 may merge past the base-side 'merge-base coverage' red only. Spec question decided: a failed call outside a window stores NEITHER body (drop replayRequest body); fix to main. See queue 2026-12-19T13:16:22Z.

## 2026-12-19T13:17:32Z rn-7 correction
- CORRECTION: do NOT drop replayRequest. REQ-OCD-009 requires a failed call to keep it (hidden outside a window, replay permission only). The 13:2xZ decision above is withdrawn; the code is right.

## 2026-12-19T13:52:27Z rn-7 (opus) app-integriq run
- Goal 1: main 7907a67 CI fully green (code-quality jobs all success; PHPUnit skipped by changed-paths). #4900 is the only red PR (base-side 'merge-base coverage' only; coordinator decided it may merge past that one job). #4888 has NO failing checks, mergeable_state=blocked = the org ruleset's required approving review only.
- Goal 2 (unit): 6 PRs into feature/test-coverage, all MERGED by me (merge commit): #4901 #4902 #4903 #4904 #4905 #4906. ~70 classes covered; lib classes with no test reference 191 -> ~121. Full tests/Unit green locally (14159 tests). Each logic class mutation-checked.
- Untested list method: `for f in $(find lib -name '*.php'); do c=$(basename $f .php); grep -rqw "$c" tests/ || echo "$(wc -l <$f) $f"; done | sort -n`. Left (largest first): IntakeConnectionSettingsController (319), PassworkSourceCall, StufEnvelopeReceivedEvent, SynchronizationRunConfigForm, ExchangeJobRunEvent, FrameworkImportRun, RegistrationAdapterSupport (trait; needs IdpRegistration/TrustLevelMapper/IdpSecretSeam), OutboundBindings, FlowNodeContract, StufChildWriter, SynchronizationStepRun, ContractPageWriter, plus ~40 small value objects and the *Interface files.
- Sandbox: PHP 8.4 + composer-local route (no phpstan) works; `vendor/bin/phpunit -c phpunit.xml tests/Unit` runs without a Nextcloud tree in ~1 min. phpcs.xml only covers lib/ (tests are not style-gated).
- FINDING for goal 1 / a fix to main: lib/Controller/LogPageListing.php merges the request filters OVER ['register' => 'integriq', 'schema' => $schema] (array_merge order), so ?register=x&schema=y on the jobs/synchronizations log endpoints lists another register's objects (OR RBAC still applies). Fix: swap the merge order so the fixed register/schema win, add a unit test (LogPageListingTest exists on feature/test-coverage). Not done this run (one-PR-per-repo rule).
- Goal 2 scenarios (1417 uncovered) not started; goals 3/4 not started.
- 2026-12-19T14:20:57Z cx-3: main green per rn-7. FINDING fixed: integriq#4907 (feature/fix-log-filters-integriq-20261219 -> main, non-draft): LogPageListing now merges the fixed register/schema last (array_merge($fixed, $request, $fixed), so key order and the log-listing golden stay unchanged); new LogListingGoldenTest::testARequestCannotOverrideTheRegisterOrSchema (fails on main, passes with the fix). Full tests/Unit 13977 OK, phpcs + psalm clean on the file. Scenarios (goal 2) still not started.

## 2026-12-19T15:01:34Z rc-4 (sonnet) app-integriq run
- Goal 2 (unit): integriq#4908 merged into feature/test-coverage: StufEnvelopeReceivedEvent, ExchangeJobRunEvent, OutboundBindings, SynchronizationRunConfigForm, StufChildWriter (all mutation-checked). tests/Unit 14181 OK.
- Left untested (list method above): IntakeConnectionSettingsController (319), PassworkSourceCall, FrameworkImportRun, RegistrationAdapterSupport, ContractPageWriter, SynchronizationStepRun, interfaces. Goals 1 (main green per earlier owners; #4907 open), scenarios, 3, 4 not started.

## 2026-12-19T16:01Z cx-3 (opus) app-integriq run
- Goal 1: main 8ee4e837 (after #4907 merged) CI, Release, Container image all success. Open non-dependabot PRs into main: #4900, #4888, #4884 (unchanged, not touched).
- Goal 2 unit: integriq#4909 MERGED into feature/test-coverage: PassworkSourceCallTest, ContractPageWriterTest (both mutation-checked), AcknowledgementReceivedEventTest, FrameworkImportRunTest. tests/Unit 14195 OK. Left without a direct test: IntakeConnectionSettingsController (abstract; exercised by DsoPki/OpenFormulierenSettingsControllerTest), RegistrationAdapterSupport (trait), ~40 property-bag value objects, interfaces.
- Goal 2 scenarios: #4909 (96) + #4910 (152) MERGED: 248 backend scenarios marked `@e2e exclude covered by <test>::<method> (phpunit)`, each THEN read against the asserts, cited tests run green. gate-19 report: uncovered 1411 -> 1163.
- Method: `check_e2e_coverage.py . --mode report` -> Jaccard of scenario title vs test method tokens (+0.1 if the test file cites specs/<spec>/), threshold 0.6, then a view printing THEN lines next to each test's assert lines. Requirement-level `@e2e exclude` lines do NOT count for gate-19; the line must sit inside the scenario block.
- Left out on purpose (see #4909/#4910 bodies): oso/rod/stuf-zkn/verzuimloket "one failing retry does not abort the sweep" (only an iWMO test exists: write one per adapter), case-system-operations unknown operation (THEN names the five operations), stuf-zkn zakLk01 toevoeging (verwerkingssoort T not asserted), XXE test (assertTrue(true)).
