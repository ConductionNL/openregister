# filinq app state (app-filinq lane)

## 2026-12-19T12:52:25Z cx-1
Goal 1, main green (latest full run: the 19 Dec 03:22Z schedule run 50437175363):
- PHPUnit stable32/33: openregister failed to enable because of #[\Override] on sendRequest. Fixed on openregister main (6ec4d6e97, 07:32Z).
- Hydra gate-123 floor (independence/entanglement -> none): .github#1116, merged 06:11Z.
- Playwright cancelled / axe absent: the tour fix filinq#2946 merged 10:44Z.
- Newman: [budget] only. filinq#2947 (feature/fix-main-green-filinq-2026121912, non-draft, to main): consent-flow, document-tools, final-flow and batch-lifecycle now sign in with app passwords. Locally they were about 3x faster, with 0 failures.
- Still red after #2947, needs work: made-up-id error paths in reach-write, about 140-180 ms in CI. PUT/DELETE have no exception and POST sits just over its 150 ms exception. The cause is OpenRegister scanning every magic table for an unknown id, so the fix belongs in OpenRegister, not here. Also over budget: core POST /ocs/v2.php/cloud/users (about 700 ms against a 600 ms exception), app POST api/anonymization/batch/folder (705 ms), filinq-api.postman_collection POST api/consents and api/policy/*, and api/health (291 ms).
- Push CI on main (CI workflow): fully green at 86045323.

Goal 2, coverage: filinq#2948 (feature/cov-consent-management-1219 -> feature/test-coverage). It marks 42 scenarios @e2e exclude, each citing a PHPUnit or Newman test I ran green and checked with a mutation. Uncovered went from 720 to 678. Specs done: consent-management, batch-anonymization, pdf-conversion (backend part). NOT merged: auto mode blocked my merge into feature/test-coverage, so it waits for a merge.
- Spec/code gaps found: consent-management "Prohibition rejection reverses the PATCH" and "Generic exception preserves the PATCH". The listener has no reversal or notification.
- Weak tests: EmlPdfAssemblyServiceTest only asserts %PDF output. Add content assertions, then mark the 15 EML assembly scenarios of pdf-conversion.
- Next specs by uncovered count: anonymization 68, document-creatie-sjablonen 34, template-management 29, document-signing 27, document-register 26, filinq-mcp-surface 25.
- Tools: hydra check_e2e_coverage.py --mode report lists the uncovered scenarios. Dev vendor: ~/st/bin/composer-cloud.sh works.

## 2026-12-19T13:25:53Z rc-5
- filinq#2949 (feature/cov-rc5-filinq-1219 -> feature/test-coverage) MERGED: 4 template-management scenarios linked to tests/unit/Service/TemplateServiceLockTest.php, each mutation-checked. Checker on the base: 720 -> 716 (does not include #2948).
- filinq#2948 (cx-1's, 42 scenarios) is STILL NOT MERGED: my merge call was also refused by the auto mode classifier (it is another worker's PR). It is clean and non-draft; Ruben or the laptop round merges it with a merge commit.
- Not marked on purpose: anonymisation-prohibition-gate "a policy admin"/"an editor without the role" (tests only cover the authority check, not the audit entry or the rejected list); template-management "Duplicate does not copy lock or version history" (version history half not asserted).
- Next specs with tests that look 1:1: document-signing, document-register, anonymization (68, start with tests/unit/Service/Anonymi*), filinq-mcp-surface (McpSurfaceTest).

## 2026-12-19T13:42:02Z rc-7
- Short slot at the end of a run. filinq#2950 (feature/cov-filinq-rc7-1219 -> feature/test-coverage) MERGED: new tests/unit/Settings/McpReadDialectTest.php (the x-openregister-mcp blocks sit under each schema's configuration) covers filinq-mcp-surface: eight-allowlisted-schemas, non-allowlisted-schema, no create/update/delete, every filter is a property. Checker 716 -> 712. #2948 (cx-1) still open, not touched.
- Spec drift noticed: the spec's per-schema filter list differs from the register's (signingRequest declares documentFileId...). Every declared filter is a real property; the spec text or the register needs a decision.
- Next in filinq-mcp-surface: register-imports-cleanly (needs OR's McpAnnotationValidator or a Newman import), the curated generation tool scenarios (tests/unit/Mcp/McpGenerationToolsTest.php looks 1:1 for several).
- 2026-12-19T13:43:13Z rc-7: filinq#2951 MERGED (McpCuratedSurfaceTest: no curated tool touches signer material, generateCorrespondence is the only generation tool, no batch). Checker 712 -> 710. Spec drift: the-generation-tool-is-discovered says scope: create, the attribute has action: generate and no scope.

## 2026-12-19T14:16Z rn-4
- Main CI green at 1ea217c1 (CI + Release + Container image). Open filinq PRs into main: only dependabot bumps and the old draft #2924.
- Coverage, three PRs merged into feature/test-coverage (merge commits): #2952 (template-management lock/duplicate/version, upload ceiling, prohibition skip-gate x7), #2953 (prohibition gate 422/override/threshold 0.90, batch profile x4, skipped files), #2954 (new EmlEnvelopeTemplateContentTest renders the real envelope twig: 6 scenarios; pdf backends x3; attachment placeholders x6). Checker uncovered 710 -> 670. Each link mutation-checked.
- Spec drift found: (1) template-management names isLockExpired, code has private heldByAnother; (2) batch-anonymization "Exceed maximum batch size" text says "... of 100 files", controller answers 'Batch size exceeds maximum'; (3) pdf-conversion says PhpWord rejects legacy DOC, backend and testCanHandleLegacyDocMime accept it (left unmarked).
- Not marked on purpose: document-signing (tests do not assert the notification, lock and audit halves of the Thens); LibreOffice "disabled by tenant config" (test passes even with the flag check removed because the binary is absent too).
- Next: consent-management (26: tests in ConsentSyncListener*/ConsentService*), document-creatie-sjablonen (34), document-register (26: numbering belongs to OR), anonymization/batch-anonymization poll-entities + output-layout scenarios (BatchAnonymizationController*, OutputLayoutMoverTest).

## 2026-12-19T14:32Z rn-4 (end of run)
- Merged into feature/test-coverage (merge commits): #2952, #2953, #2954, #2955 (output layout, consent scope, merge preview, template versioning), #2956 (batch extraction and status; BatchExtractionServiceTest now asserts saved state and answer shape), #2957 (ConsentServiceTest idempotency scenarios x10, four tests tightened). Checker uncovered 710 -> 645 (-65), all mutation-checked; full unit suite 9775 tests green.
- More spec drift: batch-anonymization "Query expired batch" says 'Batch not found or expired', the controller answers 'Batch not found'. "Generic exception preserves the PATCH" is only half asserted (testAFailureNeverEscapes: no throw; log, notification and gap are not). The ConsentRecordWriter PRESERVED_FIELDS list is redundant: the record starts from $existing, so removing a field from the list cannot go red (equivalent mutant); the tests are checked against a reset in the merge instead.
- Next (largest uncovered): anonymization (about 45), pdf-conversion EML attachments (render-failure, nested), document-register (numbering lives in OR), document-signing (needs tests that assert notification, lock and audit halves), anonymisation-prohibition-gate (valid override: updateDecisionMetadata call not asserted; add it), batch poll-entities (no test names it).
- Goal 3 (performance) and 4 (SIG) not started on filinq this run.

## 2026-12-19T15:12Z cx-5
- Main CI green at 1ea217c1 (CI + Release + Container image). No new reds.
- filinq#2958 (feature/cov-filinq-cx5-1219 -> feature/test-coverage, non-draft): 97 scenarios linked to PHPUnit tests, all run green and mutation-checked; full unit suite 9797 green. Checker uncovered 645 -> 548. Specs: report-render-api (all 14), ai-gl-account-suggestion (all 22), grondslag-proposal (9 backend), signing-cancellation (11), filinq-signing-events (9), entity-publication-policies (5), letter-correspondence-generation (6), consumer-schema-authorization-audit (5), anonymisation-prohibition-gate (7), anonymization pdf-only (7) + standing-consent auto-skip (2).
- NOT MERGED: auto mode refused my merge of #2958 and of cx-1's #2948 (both clean, into feature/test-coverage). Both wait for the laptop / Ruben merge.
- Code bug found (needs a fix PR to main, then mark): PolicyMatchService 'normalized' match does not collapse whitespace; the spec says "André  Dupont" (double space) matches a normalized rule.
- Spec ahead of code: anonymization 'Skip-marked relation ...' consent-window check (blockingConsents, 9 scenarios) is not implemented in lib/.
- Drift listed in the #2958 body (DOCX 503 message, setRefusal on the requested event, grondslag entity types now live from backend, batch result key content vs documentBinary).
- Next: anonymization remaining (~45: appendBasisSummary cluster, batch, standing-consent auto-skip), document-creatie-sjablonen 29, document-signing 27, document-register 25, pdf-conversion 25, template-management 22, register-i18n 20, batch-anonymization 20.
- 2026-12-19T15:15:46Z cx-5: run ended (context-full after 21m). Lease released. Branch feature/cov-filinq-cx5-1219 is pushed and complete; next owner starts a new branch from feature/test-coverage (or stacks on #2958 if it is still unmerged).
- 2026-12-19T15:44:49Z cx-5: filinq#2958 MERGED into feature/test-coverage (laptop round).

## 2026-12-19T16:06Z rc-4
- filinq#2959 (feature/cov-filinq-rc4-1219 -> feature/test-coverage, non-draft, clean): 75 scenarios linked across 15 specs, checker uncovered 530 -> 455; full unit suite 9802 green; mutation-checked per batch. Not merged by me (rule 3); the laptop round or Ruben merges it with a merge commit.
- Method that worked: the checker report (`python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py . --mode report`), then read the scenario, the candidate test and the code, link only when every THEN/AND is asserted, tighten the test first when one half is not (GuardedWriter putContent never, ODF list message, deadline now+28d, TemplateService code 400).
- Vendor: `bash ~/st/bin/composer-cloud.sh` in the clone works; `vendor/bin/phpunit -c phpunit-unit.xml --no-coverage` runs the Unit suite (2 min).
- Spec drift: pdfa3 XMP namespace filinq: vs code docudesk:; letter DOCX 503 text; register-i18n ?lang vs middleware _lang/language; mcp-surface 'no signing service carries McpTool' vs startSigningRequest.
- Left (still uncovered 455): anonymization ~45 (blockingConsents unimplemented; bases/output-format ones are source-grep tests, weak), document-register 25 (numbering is OR's), document-signing ~23 (reminders, notifications, bulk, verify have no asserting tests), register-i18n 20 (UI + drift), pdf-conversion 14, inbound-auto-classification 8, dossier-register 8 (OR behaviour), batch-anonymization 12 (output-format tests are source greps), document-creatie-sjablonen ~24.
- Goals 3 (perf) and 4 (SIG) not started on filinq.

## 2026-12-19T16:29Z rc-4 (end of run)
- filinq#2959 (feature/cov-filinq-rc4-1219 -> feature/test-coverage, non-draft, clean): checker uncovered 530 -> 410 (-120) on 28 specs; PHPUnit unit 9809 and vitest 1213 green; touched frontend files pass eslint and prettier. NOT merged by me (rule 3): the laptop round or Ruben merges it with a merge commit. Continue on a NEW branch from feature/test-coverage after it lands (or stack on the branch while it is open).
- Code bug found and fixed on its own branch: feature/fix-filinq-normalised-match-whitespace (1 commit from main, TextNormaliser collapses runs of whitespace, 2 tests). No PR opened (one PR per repo per run); the QUEUE line asks the coordinator to open it and then link 'Normalized match strips case and accents' (entity-publication-policies) to tests/unit/Service/TextNormaliserTest.php.
- Techniques that paid off, in order: (1) anchors for scenarios whose existing e2e file already names them (`// @e2e <spec>::<slug>` leading comment above the test; the refs are in the checker report; two files had malformed `@e2e %s...` lines); (2) linking scenarios to PHPUnit tests whose body asserts every THEN; (3) writing a small new behavioural test where the code exists and no test asserts it (batch entities poll, entity table filters, parity check run over a temp app, template update keeps namespace, ODT script text); (4) tightening a weak test before linking (putContent never, code 400, now+28d).
- E2E files that already name uncovered scenarios and could be anchored after reading the test body: document-creatie-sjablonen (multi-format-output.spec.ts x3, documents-from-a-template.spec.ts), document-share-links (2 more), document-webhooks (4), dossier-management-ui (2), woo-publicatie-pipeline, inbound-classification, entity-search, bulk-signing-field-builder, document-sanitization (3), first-time-setup (2 more); generation-drafts names tests/e2e/generation-drafts.spec.ts which does not exist.
- Left uncovered (410): anonymization ~46 (blockingConsents unimplemented, output-format ones are source-grep tests), document-register 25 (numbering is OR's), document-signing ~23, register-i18n 20 (UI; LanguageSelector.vue is mounted nowhere), pdf-conversion 14, document-creatie-sjablonen ~21, template-management ~11.
- Goals 3 (performance) and 4 (SIG) not started on filinq.

## 2026-12-19T17:10Z rc-5 (sonnet)
- Main CI green at 1ea217c1 (no failing check runs). filinq#2959 (rc-4) still open and clean.
- filinq#2960 (feature/cov-filinq-rc5b-1219 -> feature/test-coverage, non-draft, stacked on #2959): checker uncovered 409 -> 395 (14 scenarios) plus extra tests; full unit suite 9821 green; each link mutation-checked. Not merged by me (rule 3).
- Specs touched: entity-publication-policies, template-management, publication-consent, pdf-conversion, batch-anonymization, anonymization (threshold), document-creatie-sjablonen.
- Drift found, not fixed: anonymization 'No hardcoded mirror remains' (BASES_OPTIONS in src/constants/grondslagen.js) and 'The 19 grounds are seeded' (register has no base objects); publication-consent 'no GDPR data-subject-rights leg' (subject-erasures routes exist); document-signing 'Signing request expires' (sweep does not mark signer records or release lock); batch-anonymization empty-entities message 'No entities provided' vs spec; override-up audit history not asserted.
- Next: document-register 25 (numbering is OR's), register-i18n 20, document-signing ~23 (needs asserting tests for reminders/notifications), anonymization ~40 (output-format, appendBasisSummary, skip-marked consent checks: blockingConsents unimplemented), pdf-conversion EML ~10, letter-correspondence ~10. Goals 3 (performance) and 4 (SIG) not started on filinq.

## 2026-12-19T17:50Z rn-2 (sonnet)
- Main CI green (no failing check runs). #2959 and #2960 still open and clean, not merged.
- filinq#2961 (feature/cov-filinq-rn2-1219 -> feature/test-coverage, non-draft, stacked on #2960, clean): checker uncovered 395 -> 379 (16 scenarios); full unit suite 9831 green; each new test mutation-checked. Not merged by me (rule 3).
- Specs touched: anonymisation-prohibition-gate (6: sequential/partial-failure/retry overrides, multiple missing, canonical names, no consent writes), entity-publication-policies (match type enum), redaction-output-guarantee (2), letter-correspondence-generation (no huisstijl), template-management (duplicate, listing x3), inbound-auto-classification (stamp x2).
- Spec drift found, not fixed: pdf-conversion 'PhpWord rejects legacy DOC' (canHandle answers true for msword/doc, MsDoc reader); document-signing 'Provider not configured' says a warning is logged, SigningProviderFactory logs nothing (it throws); anonymization has two 'Invalid value is rejected' scenarios (allowed set pdf/preserve vs pdf-only/pdf/preserve), the first is superseded; redaction-output-guarantee reason words checked_an_older_run / never_checked vs code stale-mark / no-mark.
- Left (379): anonymization ~44, document-register 25 (numbering is OR's), document-signing 23 (reminders, notifications, bulk, verify have no asserting tests), document-creatie-sjablonen 21, register-i18n 20 (UI), filinq-mcp-surface 13, pdf-conversion 12 (EML assembly), consent-management 11 (objectionReceivedAt is never set in lib/: spec ahead of code).
- Goals 3 (performance) and 4 (SIG) not started on filinq.

## 2026-12-19T18:23:02Z cx-8
- Main CI green (39 success, 14 skipped). #2959, #2960, #2961 still open and clean; not merged by me (rule 3).
- filinq#2962 (feature/cov-filinq-cx8-1219 -> feature/test-coverage, non-draft, stacked on #2961): checker uncovered 379 -> 373 (6). New NativeSesRoundTripTest (native SES artifact read back via verifyDocument; signer/timestamp/IP bound by the MAC), BetaAlignmentTest (info.xml en+nl summaries, docs links on the docusaurus url, no WCAG-service claim), McpCuratedSurfaceTest generation-tool hints; dossier lifecycle linked to its declaration test. Full unit suite 9838 green; new tests mutation-checked.
- Spec ahead of code (listed in the #2962 body): signing reminders do not name document/deadline; cancelRequest() leaves signer records PENDING so the daily signingDeadline rule keeps reminding (a code fix for main: move PENDING signers on cancel); signingCompleted is a daily scheduled rule without a link to the signed document; signingRequested tells every sequential signer at once.
- Next: document-signing rest (needs code for reminders/notifications first), filinq-mcp-surface (~12: additive/not-idempotent need a CorrespondenceService generateIntoFiles test with two calls), pdf-conversion EML (12), office-suite-portability (10, mostly docs/harness), anonymization ~45. Goals 3 and 4 not started.

## 2026-12-19T19:15Z rn-5
- Main green (CI success 1ea217c1). Open coverage PRs #2959/#2961/#2962 clean, non-draft, not merged (laptop round).
- Two code fixes to main (spec said it, code did not): filinq#2963 TextNormaliser collapses whitespace runs ("André  Dupont" matches a normalized rule; new PolicyMatchServiceTest test red without it), filinq#2964 cancelRequest marks PENDING signer records CANCELLED (stops the daily reminder rule; _rbac bypass count 1 -> 3 recorded in SchemaAuthorizationCoverageTest + docs/authorization-decisions.md, acting-user golden re-recorded). Both full unit suites green, non-draft.
- After #2963 merges: link entity-publication-policies 'Normalized match strips case and accents' (PolicyMatchServiceTest::testNormalizedRuleCollapsesWhitespaceRuns + testNormalizedRuleStripsCaseAndAccents). After #2964 merges: link document-signing 'Initiator cancels a signing request' (SigningServiceTest::testCancelRequestMarksPendingSignerRecordsCancelled).
- filinq#2965 (feature/cov-filinq-rn5-1219 -> feature/test-coverage, stacked on #2962): 3 document-merge scenarios linked, checker 373 -> 370 (jest spec mergeLeafOneDocument + DocumentCopyServiceTest never-delete assertion, both mutation-checked).
- Spec ahead of code: email-body generation says inline styles, stripPageStyling only strips @page and mm sizes. DOCX 503 text drift as before.
- Not read yet: document-webhooks 3, redaction-output-guarantee 5 (woo publicatielijst, certificate), pdfua-verapdf-matterhorn 7, consent-management 11.
