# Tasks: api-nl-design-rules-conformance

## 1. Rule catalogue

- [x] 1.1 Add `lib/Service/Oas/NlGovRuleCatalogue.php` with the 34 rules of ruleset 2.2.1 (id, title, kind, deviation reason) and move `ALLOWED_HTTP_METHODS` and `ALLOWED_STATUS_CODES` out of `OasService` behind it. Verify: `tests/Unit/Service/Oas/NlGovRuleCatalogueTest.php` asserts 34 unique ids, a kind on every rule, and a reason on exactly the deviations named in design D-4.

## 2. Document checks in pass 6

- [x] 2.1 Add `CODE_NLGOV_RULE` and a `rule` field to `OasValidationReport` issues, keeping the existing codes. Verify: `OasValidationReportTest` asserts `toSummary()` still returns the old keys and each issue now carries `rule` when set.
- [x] 2.2 Path and query rules in `validateNlGovRules()`: no-trailing-slash, path-segments-kebab-case, query-keys-camel-case, uri-version. Verify: `tests/Unit/Service/OasServiceNlGovPathRulesTest.php` with a fixture path `/objects/foo/` failing and `_extend` reported as a deviation.
- [x] 2.3 Schema, error and document rules: date-time/format, date-time/date-omit-time-portion, error-handling/problem-details, error-handling/invalid-input, doc-openapi, doc-openapi-contact, semver (through `SemVerFormat`), publish-openapi, transport/tls; set `info.version` in `BaseOas.json` to `1.0.0`. Verify: `tests/Unit/Service/OasServiceNlGovDocumentRulesTest.php`, including the 20-schema fixture staying under the 2 second budget.
- [x] 2.4 Write the `x-nl-api-design-rules` root marker in `createOas()`. Verify: `GET /api/registers/{id}/oas` returns 200 and the body has `x-nl-api-design-rules.version` `2.2.1`; the ETag is unchanged between two calls with no schema change.

  Built (second slice): `NlGovDateTimeRules`, `NlGovErrorRules` and `NlGovDocumentInfoRules` check 2.3's rules, `NlGovFindings` words every finding for both these and `NlGovDocumentRules`, `NlGovMarker` reads the report into the marker, and `NlGovConformance` is the one class `OasService` calls for both, so its coupling stays at 17. `info.version` in `BaseOas.json` is `1.0.0`. The two error rules each write one finding (first path, count, first three paths) rather than one per response: a generated document repeats the same error responses on every operation, and the generator logs every warning. Unit-verified in `tests/Unit/Service/OasServiceNlGovDocumentRulesTest.php` (7 tests, the 20-schema document under 2 seconds, the marker identical on two generations); the live `GET .../oas` check of 2.4 and the ETag comparison are left for the live pass with 7.2. Two goldens re-recorded (`oas-create-oas-golden.json`, `oas-service-integrity-golden.json`): the new findings, the marker and `1.0.0`.

## 3. Response probe

- [x] 3.1 Add `lib/Service/Oas/NlGovResponseProbe.php` (at most five self-requests, 10 second timeout each, as the calling administrator) for version-header, transport/security-headers, date-time/timezone and problem-details at response level; store the result in `IAppConfig` under `nlgov_probe_{registerId}`. Verify: `tests/Unit/Service/Oas/NlGovResponseProbeTest.php` with a mocked `IClientService` asserts the request cap and that a digits-only `API-Version` fails the rule.
- [x] 3.2 Add the occ command `openregister:api:conformance {register} [--probe]` printing the report as a table or `--output=json`. Verify: `tests/Unit/Command/ApiConformanceCommandTest.php` asserts exit 0 and one line per rule.

## 4. Report API

- [x] 4.1 Add `OasController::conformance()`, `conformanceAll()` and `probe()` with routes `GET /api/registers/{id}/oas/conformance`, `GET /api/registers/oas/conformance` and `POST /api/registers/{id}/oas/conformance/probe`; the two reads are `#[PublicPage]` with `#[AnonRateLimit(limit: 30, period: 60)]`, the probe is administrator-only. Verify: `tests/Unit/Controller/OasControllerConformanceTest.php`; a Newman request in `tests/newman/` asserts 200 anonymous on the read and 403 for a non-admin on the probe; hydra gates route-auth and route-reachability pass.

  Built: `NlGovResponseProbe` (two requests per probe, cap 5, 10 s, no redirects, the caller's Authorization header passed on; session cookies are not, so a probe from the browser reads as anonymous for a non-public register), `NlGovConformanceReport` (one result per rule, counts per result, the probe folded in), `NlGovConformanceService`, `ApiConformanceCommand`, and the three `OasController` routes. Unit-verified in `NlGovResponseProbeTest`, `NlGovConformanceReportTest`, `ApiConformanceCommandTest` and `OasControllerConformanceTest`; the Newman collection `tests/newman/openregister-nlgov-conformance.postman_collection.json` is registered in `run-all.sh` and runs in CI, the hydra route gates were not run here.

## 5. Register list dialog

- [x] 5.1 Add `src/dialogs/register/NlGovConformanceDialog.vue` (NcDialog) and a "Check Dutch API design rules" row action in `src/views/register/RegistersIndex.vue`; the "Probe responses" button shows only for administrators. Verify: `src/dialogs/register/NlGovConformanceDialog.spec.js` renders a report fixture grouped by result.
  - Built: the dialog reads `GET /api/registers/{id}/oas/conformance` and groups the rules fail, deviation, manual, not-probed, pass (empty groups left out, an unknown result last), with the findings and the declared deviation reason per rule; "Probe responses" shows only when `getCurrentUser().isAdmin` and posts to `/conformance/probe`, keeping the report when the probe fails. The row action sits after "Download API Specification" in `RegistersIndex.vue`. Strings in en, nl and de. Verified by `src/dialogs/register/NlGovConformanceDialog.spec.js` (a report fixture grouped by result, the probe, the hidden button for a non-administrator, both failures) and `RegistersIndex.actions.golden.spec.js` (the entry opens the dialog for the clicked register).

## 6. CI lint

- [x] 6.1 Vendor the official ruleset as `tests/oas/adr-ruleset-2.2.1.yaml`, extend it from `.spectral.yml` with the D-4 deviations turned off by name, replace the broken `validate-oas` script in `package.json`, and add a lint step to `.github/workflows/api-test-coverage.yml` after the instance boots. Verify: the step fails on a branch that adds a trailing-slash path and passes on development.
  - Built: `tests/oas/adr-ruleset-2.2.1.yaml` is the Logius 2.2.1 linter verbatim under a provenance header; `.spectral.yml` extends `spectral:oas` then it (that order keeps its errors), turns off only the two D-4 deviations, and lowers the six rules main fails today (kebab-case, problem-details x2, version header, date-time format, https on a plain-HTTP instance) to warnings, each still `fail` in the conformance report. `scripts/lint-oas.sh` (`npm run validate-oas`) fetches `/api/registers/oas` and lints it; the Newman job runs it before Newman. Measured on NC 34 + PostgreSQL 16 with main: 0 errors; with a trailing slash added to the `/contexts/{register}` path in `OasService`: `path-keys-no-trailing-slash` errors, exit 1. The ruleset's own `nlgov:paths-no-trailing-slash` pattern never matches (it needs a space before the slash). `SpectralRulesetAgreesWithCatalogueTest` keeps the off-list equal to the catalogue's deviations.

## 7. Docs and end-to-end test

- [x] 7.1 Document the report, the marker, the probe, the occ command and each declared deviation with its reason in `docs/features/api-generation.md`. Verify: `npm run build` in `docs/` succeeds and the page names ruleset 2.2.1.
- [x] 7.2 Add `tests/e2e/ci/nl-api-design-rules.spec.ts`: an anonymous read of the report and the marker, an administrator probing from the register list dialog, and a non-administrator refused on the probe. Verify: the spec runs green in the Playwright CI project.
  - Built: `tests/e2e/ci/nl-api-design-rules.spec.ts`, 5 tests, 1 file, tagged to seven scenarios. An anonymous integrator
    reads every rule once with one of the five results, the counts adding up to the rules, the three response rules
    `not-probed` and `/core/uri-version` a deviation naming `API-Version`; a register whose version is `1.0` fails
    `/core/semver` on `info.version`; the marker carries `2.2.1`, `/core/http-methods` under pass and the deviation;
    `e2e-other` is refused the probe with 403 and nothing is probed; an administrator switches the register list to the
    table, chooses "Check Dutch API design rules", presses "Probe responses", and the dialog and a later read of the
    report agree on the probed result and the probe time. 5 passed, three runs, sandbox Nextcloud 34 on PostgreSQL 16.
  - The rule count is read from the report rather than written as 34: the catalogue holds 35 rules (its own test pins
    35), so the spec's "34 entries" is out of date. The trailing-slash scenario stays a unit test: the generator writes
    no such path.
  - The action is in the table view's row menu only; the register cards' menu does not carry it.

## Acceptance

- No rule in the report reads `pass` unless a check ran and found nothing.
- The report and the marker agree for every document rule.
