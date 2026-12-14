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
