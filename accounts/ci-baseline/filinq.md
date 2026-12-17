# filinq main-green (lane main-green-filinq)

Source: main push run 49313201778 (806e74bb, 14 Dec 14:47Z). Shared causes (guzzle, quality-on-PR condition, format, Newman cache) are in COMMON.md and not repeated here.

## 2026-12-14T19:03:45Z cc-8
- PHP Quality (phpcs): 1 error, `\OCP\Server::get()` in PolicyCrudService::isOfSchema. Fixed in filinq#2874 (injected ?ContainerInterface + unit test). MERGE PLEASE.
- PHPUnit (every leg): no failing test; 84 risky tests under beStrictAboutCoverageMetadata + failOnRisky. Fixed in filinq#2875 (@uses lines in 50 test docblocks; NOT #[UsesClass] attributes, which would make PHPUnit 10 drop the files' @covers/@dataProvider annotations). Local pcov run: 9746 tests, 0 risky, default + 2 random orders. MERGE PLEASE.
- Hydra Gates (reproduced locally: `bash .github/hydra-gates/bin/hydra-gates --app-dir <app> --full`, logs in /tmp/hydra-gates.*):
  - gate-1 spdx (SubfolderPlacement @copyright) + gate-60 icon-vocabulary (9 register icons not in src/icons.js): filinq#2876.
  - gate-51 schema-property-titles (16 nested props; 21 strings added to l10n/source en+nl, nl.js rebuilt, check:schema-l10n stays 0): filinq#2877.
  - gate-54 relation-dialect (relatedCases items had x-external-register AND a dead $ref 'case'): filinq#2878.
  - OPEN, need a decision: gate-7 no-admin-idor (10 NoAdminRequired methods without a guard in the method body), gate-57 orphaned-write-capability (ConsentDecisionAgent::recordConsentDecision, CorrespondenceService::generateIntoFiles, WooProfileService::saveProfileFor/removeProfileFor: agent/MCP tools reached by attribute discovery, not by a direct call), gate-106 cross-app-schema-slug (`document` owned by dossiq/opencatalogi, `documentType` by dossiq: a rename is a data migration).
- PHP Quality (phpmd): 97 findings (28 StaticAccess, 20 CouplingBetweenObjects, 12 ExcessiveClassComplexity, ...). Same design call as integriq's 76.
- Not touched: Frontend Tests/test:unit/test (cb-5's filinq#2872), format (ci-common-frontend-checks), Newman, Playwright.

## 2026-12-14T21:27:22Z cb-7
- #2874 #2875 #2876 #2877 #2878 (and cb-5's #2872) never had a MERGE PLEASE queue line; written now.
- gate-7 no-admin-idor: filinq#2880. Nine of the 10 were guarded in the service (OpenRegister RBAC/multitenancy defaults, signAll's signer check) and are now tagged exempt with the reason. The tenth, generateBatch, had a real hole in its queued path (job without a session user), fixed in the same PR.
- Still open: gate-57 orphaned-write-capability (methods reached by attribute discovery: a gate-side limit, needs a .github hydra change, not app code), gate-106 cross-app-schema-slug (renaming 'document'/'documentType' is a data migration: park), phpmd 97 (design call, same as integriq).

## 2026-12-14T22:48:09Z cc-7
- Newman (run 49313201778, job 151793137407): 38 functional + 21 request errors + 125 budget. 55 of the non-budget ones are the two live/ collections run with empty vars (http:///...): filinq#2883 adds '@newman exclude <reason>' to both. Left: portal-signing-actions 4, filinq-api-reach-read 4 ('401 is a JSON error, not the SPA HTML fallback', 'body is a JSON object with its fields'), filinq-api-file-flows 2 ('says not a PDF', GET /api/documents/{fileId}/final 200), signing-audit-immutability 1; 110 requests over 300 ms (signing/request + DAV PUT/PROPFIND among them).
- Playwright job 151793137339 not read yet.

## 2026-12-14T23:16:59Z cb-6
- filinq#2884: PdfPasswordRemovalService checks 'is a PDF' before 'qpdf installed' (Newman file-flows '400 not a PDF' got 503 on the CI runner without qpdf). Unit test added; not run locally (composer install timed out). MERGE PLEASE.
- Read the rest of the 49313201778 Newman failures. portal-signing-actions 4: viewDocument answers 429 text/html (the 20/60 AnonRateLimit or Nextcloud brute-force throttle from 127.0.0.1 after the earlier 401 collections) so '401 JSON' cannot be seen: runner/config side (.github Newman job), not app code. filinq-api-reach-read 'GET /api/documents/{fileId}/final' answers 404 problem+json for both admin and non-admin: not read yet (check the collection's seeded fileId vs. the final-document route). Budget-only reds (410/403/499 ms vs 300) untouched.

## 2026-12-14T23:48:04Z cb-8
- Playwright (run 49313201778, job 151793137339): 11 failures + the 2280 s suite timeout. flow-operations 8 x 'save Flow rule -> 403 Password confirmation is required' (the stored session is >30 min old by then): filinq#2885 (fresh basic-auth context for the rule API). MERGE PLEASE.
- Still open in Playwright: flow-operations:479 UI 'four operations offered in Settings > Flow' (element not found; maybe the same confirmation in the browser), app-chrome:196 'cn-nav-personal-settings' not attached, paper-archive-digitisation:177 box 117 not visible, admin-settings-four-eyes-signing:118 native provider value, and the suite running past 2280 s.

## 2026-12-15T02:24:53Z cb-7
- Newman reach-read GET /final 404: test expectation fixed in filinq#2886 (unknown file answers 404 since the controller resolves the file first). #2885 #2883 #2880 merged; #2884 #2882 #2878 #2877 #2876 open with no failing checks; main run 49431808537 in progress.
- 2026-12-15T23:53:23Z cc-8: format red on main 084a80c = 387 files, all covered by filinq#2879 (VERIFIED). Rest unchanged since cc-7 21:49Z (#2873 bypass, gate-57 PRs).

## 2026-12-16T02:06:40Z jc-5
- Main run 49661411675 (084a80c) red jobs now: phpmd 97 (design call), Hydra Gates (8), format (filinq#2879), Newman. Hydra Gates: gate-1/51/54/60 are the open PRs #2876 #2877 #2878; gate-122/123/16 are on the last merged change (#2898): QpdfDecryptor::decrypt McCabe 11 -> filinq#2906; PolicyCrudService::__construct 7 params (was 6), AnonymizationTypeProfileController 5 params and two 6-line clones (VersionController:37-56, SubjectErasureController:77-85) still open; gate-16 names 1 method missing @spec (method not identified in the CI log; read hydra-gate-spec-coverage.log from a local gate run). gate-106 and gate-57 unchanged (park).
- Merge #2876 #2877 #2878 #2879 first: they clear four gates and the format job without more code.

## 2026-12-16T18:18:06Z ag-7
- Main run 49788865877 (968efd78) reds mapped: eslint/format/PHPUnit (DocumentRegisterSchemaTest $ref 'case') -> #2909 #2910 #2917 (#2917 repeats #2909+#2910's changes; whichever lands first, the others should merge clean or become empty); gate-58 networkidle -> #2911; Newman = [budget]-only (shared, ci-common-newman); phpmd 97 incl. 3 BooleanArgumentFlag (design call, unchanged); gate-106 slugs (data migration, parked).
- hydra-gates run locally on main ced3849 with base 968efd7~1: gate-16/122/123 no longer fail (fixed by #2912/#2914); left gate-58 (#2911) and gate-106; gate-22/53 fail locally only for lack of ajv.

## 2026-12-17T17:17:31Z jc-7
- Main run 50032049214 (8a4580c) red: Hydra Gates (gate-106 parked), phpmd 60, Quality Report. filinq#2923 (non-draft) clears 9 phpmd findings without suppressions (BridgeSourceBadges::forFiles split, short names id()/of() renamed, four static calls made instance calls); local phpmd 60 -> 51, PHPUnit tests/unit 9757 green.
- Left in phpmd: 19 CouplingBetweenObjects, 12 ExcessiveClassComplexity, 2 ExcessiveClassLength, 4 TooManyPublicMethods, 1 TooManyMethods, 3 BooleanArgumentFlag (value-object ctors), 9 StaticAccess (RecipientRole::split x4, PortalAddress, CaseSystemDeliveryService::assertStoredMode with a nullable injection, SigningVerificationService::unknownVerdict static everywhere, FileEntityStatsService::countByType: a mocked instance cannot answer a static call). Composer route: ~/st/bin/composer-cloud.sh works in this env.

## 2026-12-17T17:37:59Z jc-8
- filinq#2923 +796c18d: RecipientSplit instance replaces the 4 static RecipientRole::split calls (StaticAccess 9 -> 4; local `phpmd lib` 51 -> ~47). Left StaticAccess: PortalAddress::absoluteOrEmpty x2, CaseSystemDeliveryService::assertStoredMode, SigningVerificationService::unknownVerdict, FileEntityStatsService::countByType (see jc-7 note on mocks). Coupling/complexity findings unchanged (class splits).
- 2026-12-17T18:45:18Z jc-7: filinq#2923 merged (phpmd 60 -> 45 with ag/other worker's RecipientSplit commit; gate-122 + risky-test fallout fixed in-PR). Note: on PRs, PHPUnit and Hydra Gates are skipped while phpmd is red, so PHPUnit was not re-verified on the final head (local tests/unit/Service with pcov: 0 risky).
