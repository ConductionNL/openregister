# Tasks: schema import from external sources

Lanes are independently buildable PRs against `main`. Each lane runs the diff check while building and `composer check:strict` plus `npm run lint` once before push. Every changed method carries `@spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#<requirement-anchor>` until archive. No AI trailers in commits.

Dependency graph: L1 first. L2, L3, L4, L5 and L7 depend on L1's merged interfaces. L6 depends on L1's API contract (section 11 of design.md) and can start against a mocked server, merging after L1. L8 and L9 are independent.

## L1. Providers, fetcher, references, provenance (backend core)

- [ ] 1.1 `SchemaProvider` value object, `SchemaProviderPresets` (don, ggm, schemaorg declared in PHP), `SchemaProviderStore` over `IAppConfig` (list in `schema_providers`, secrets in `schema_provider_secret_<id>` with `sensitive: true`). Presets merge over stored state; only `enabled` and the secret of a preset are stored. @spec REQ-SIE-001
- [ ] 1.2 `SchemaProvidersController`: `GET /api/schema-providers` (`NoAdminRequired`, admins see disabled ones, never a secret), `POST`, `PUT /{id}`, `DELETE /{id}` (admin; preset: 422 on delete or on a changed config field), `POST /{id}/probe` (admin). Routes in `appinfo/routes.php`. Gates route-auth, no-admin-idor, route-reachability green on the diff. @spec REQ-SIE-001
- [ ] 1.3 `SchemaDocumentFetcher`: `SafeFetchUrl::assert` on the URL and on each redirect hop (manual redirects, max 3), 10 s connect, 30 s total, 8 MiB cap, credential header per kind sent to the configured host only, `ICacheFactory` distributed cache keyed by provider and URL with TTL from `max-age` (cap 3,600 s, default 300 s), `If-None-Match` revalidation on `fresh`, `304` accepted as live, never a cached body on error. GitHub trees helper using `github_api_token` when stored; rate-limit 403 mapped to `provider_unreachable` with the token hint. @spec REQ-SIE-002
- [ ] 1.4 `SchemaDialectImporter` changed to `dialect()`, `probe()`, `browse()`, `import(provider, reference, options)`, `upstreamVersion()`; `BrowseQuery`, `BrowseResult`, `ProbeResult`, `UpstreamVersion` value objects; `ImportOptions` gains `include`, `referencePlan`, `slug`, `title`, `targetRegister`; `ImportedSchema` gains `warnings`, `references`, `license`. `SchemaImportService` keeps the dialect registry and gains `browse`, `preview`, `importBatch`, `checkUpdate`, `applyUpdate`. @spec REQ-SIE-003, REQ-SIE-004
- [ ] 1.5 `RefResolver`: base URI from `$id` or fetch URL, `idRewrite`, local `#/$defs`, `#/definitions`, `#/components/schemas`, inline for non-object definitions, reference list with `bound` suggestion by `importSource.upstream.url` or `Schema::source`, plan validation (`reference_plan_required`), recursive batch with visited set, depth 5, cycle closed by binding, `allowedHosts` check, `ref_unresolvable` kept as string with `x-source-ref`. Relation shape verified against `ValidateObject` lines 519 and 700 before writing. @spec REQ-SIE-003
- [ ] 1.6 `OpenRegisterMapper` guard rails: no type arrays, `nullable` dropped, `format` allowlist read from `PropertyValidatorHandler::STRING_FORMATS`, `x-source-format`, no presentation keys, `required` only from source, slug proposal and collision check, count-in count-out result (`requested`, `created`, `updated`, `skipped`, `dropped`), 207 for partial batches. @spec REQ-SIE-004
- [ ] 1.7 Provenance block extended (`provider`, `upstream`, `license`, `importedBy`, `include`, `references`, `lastCheck`), `Schema::source` set to `upstream.url`; `ConfigurationEntryRules` comment updated. @spec provenance requirement
- [ ] 1.8 `SchemaImportController`: `GET /api/schema-providers/{id}/browse`, `POST .../preview`, `POST .../import` (`NoAdminRequired` with the create-right guard `SchemasController::createSchema()` applies, named in the tests), `GET /api/schemas/{id}/source-update`, `POST /api/schemas/{id}/reimport` extended with `acknowledgeBreaking`, `changeNotice`, `resolvedConflicts`, `addProperties`; the update flows through the standard update path and classifier; `relink` action. Deprecated aliases `/api/schema-import/{dialect}/*` onto the preset providers. Error model of design.md section 3.4 through `handleApiException()`. @spec provenance requirement, REQ-SIE-004
- [ ] 1.9 Repair step `MigrateImportSourceSnapshots` (idempotent) and removal of `BundledImporters::bundled()` from DI; `BundledImporters::at()` moves to `tests/Unit/Service/SchemaImport/Support/FixtureImporters.php`; `lib/Resources/{ggm,schemaorg}` move to `tests/fixtures/schema-import/`; `GgmSnapshot`, `GgmUpload`, `importGgmUpload()`, `tools/generate-ggm-snapshot.php` deleted. @spec REQ-SIE-009
- [ ] 1.10 Optional `CheckSchemaSourcesJob` (nightly, records `lastCheck.updateAvailable`, applies nothing), behind app config `schema_import_nightly_check` default off until Ruben answers open question 2.
- [ ] 1.11 Unit tests (PHPUnit, fake transport for the fetcher): store round trip without secrets in `list()`; preset immutability; fetcher redirect to private address refused; credential not sent cross-host; `If-None-Match` and `304`; cache never served on error; rate-limit message; `RefResolver` DON rewrite, bound suggestion, cycle, undecided plan 409, depth cap, unsafe ref kept as string; mapper union, format, required, slug collision, 207 result; repair step twice; alias routes answer like before for the preset providers. Expectation: every scenario of REQ-SIE-001 to 004 and 009 named in a test method.

Acceptance: all L1 scenarios green in PHPUnit; `GET /api/schema-providers` lists the three presets on a fresh instance; `POST /api/schema-providers/don/preview` for the `api` schema returns two references suggested `imported` against the live DON (manual, noted in the PR body).

## L2. JSON Schema, DON and OpenAPI adapters

- [ ] 2.1 `JsonSchemaImporter` (dialect `json-schema`) serving kinds `json-schema-url` (document plus `$defs`) and `json-schema-tree` (GitHub trees listing of `*.json`, `*.schema.json` under the path; `fetchBase + path` or raw URL). DON preset: `idRewrite`, `Accept: application/schema+json`, `beta` flag, optional `X-Api-Key` search through `schema-register/v1/schemas?q=`. `upstreamVersion` = commit date and SHA. @spec REQ-SIE-006, REQ-SIE-003
- [ ] 2.2 `OpenApiImporter` (dialect `openapi`, kind `openapi-document`): browse `components.schemas`, import one component, `#/components/schemas/*` as local refs, `nullable` dropped. @spec REQ-SIE-006
- [ ] 2.3 `DialectDetector`: no change for these two; regression tests kept.
- [ ] 2.4 Unit tests over recorded fixtures (`tests/fixtures/schema-import/don/*.json` recorded 22 Dec 2026, an OpenAPI 3.0 petstore): DON `api` preview with two references, `organisation` bound when a local schema exists, tree browse from a recorded trees response, OpenAPI `Pet`/`Category`, rate-limit 403 message. Expectation: scenarios of REQ-SIE-006 and the DON scenarios of REQ-SIE-003.

Acceptance: importing DON `api` with both references set to `imported` creates `api`, `organisation`, `apilifecycle` on a live instance (manual, in the PR body), result 3 requested 3 created.

## L3. GGM v3.0.0 adapter

- [ ] 3.1 `GgmImporter` rewritten over kind `ggm-release`: trees listing of `<tag>/jsonschema/**` (one call, cached), browse as domain, sub-folder, diagram, class with property counts; percent-encoding of names with spaces and commas; class identity by `$defs` title; union across diagrams with the "defined differently" warning; reference `<tag>/<domain>/<diagram>#<Class>`. @spec GGM requirement
- [ ] 3.2 `GgmTurtleReader`: minimal reader for `mim:Relatiesoort`, `mim:Attribuutsoort`, `mim:Enumeratiewaarde` triples (`rdfs:domain`, `rdfs:range`, `mim:kardinaliteit`, `mim:lengte`, `rdfs:label`), no new composer dependency; subject local name matched to `$defs` title case-insensitively; relation property name camelCase of the IRI's last segment, title from `rdfs:label`; upper bound `*` or `n` to array; lower bound 1 to `required`; range class into the reference plan; unreadable file to the warning "relations could not be read for this diagram". @spec GGM requirement
- [ ] 3.3 Fixtures: `IMBAG.json` and `imbag.ttl` from `v3.0.0` (recorded), a trees response, a second diagram sharing the `Gemeente` title.
- [ ] 3.4 Unit tests: Nummeraanduiding metadata and types, `ligtInBuurt` relation required and referencing `Buurt`, `Gemeente` once with two diagrams, missing `.ttl` warning, tree browse at three depths. Expectation: all GGM scenarios named.

Acceptance: browsing the live GGM provider shows twelve domains; importing `Nummeraanduiding` from `99 Kern/BAG/IMBAG` creates it with `ligtInBuurt` required (manual, PR body).

## L4. Objecttypen API adapter

- [ ] 4.1 `ObjecttypenImporter` (dialect `objecttypen`, kind `objecttypen-api`): browse objecttypes with pagination, versions per objecttype, import the chosen or latest published version's `jsonSchema` through the JSON Schema mapper, title from `name`, description from `description`, `Authorization: Token` to the base host only, `upstream.version` integer and version URL; `upstreamVersion()` = latest published version. @spec REQ-SIE-005
- [ ] 4.2 `DialectDetector` gains `objecttypen` for a document with `jsonSchema` and `objectType` keys; regression tests for the other dialects.
- [ ] 4.3 Unit tests against a fake transport built from the Objecttypen v2 OpenAPI: browse, versions, import latest, update when version 3 appears, token not sent elsewhere. Expectation: both REQ-SIE-005 scenarios.

Acceptance: probe and import against a demo Objecttypen instance (manual, PR body).

## L5. schema.org live

- [ ] 5.1 `SchemaOrgVocabulary` built from a fetched `schemaorg-current-https.jsonld`; `upstream.url` pinned to `/version/<schemaVersion>/`; `SchemaOrgImporter` on the new interface; `configuration['x-schema-org']` written as a `schema:` CURIE; class ranges into the reference plan; `supersededBy` skipped; `Time` to `format: time`. @spec Schema.org requirement, REQ-SIE-007
- [ ] 5.2 Fixture: the current 20 KB subset renamed, plus a recorded header set with `schemaVersion: 30.1`.
- [ ] 5.3 Unit tests: existing mapping tests migrated to the fetched document, offline 502, version pin, marker, licence `CC-BY-SA-3.0`. Expectation: all Schema.org scenarios and REQ-SIE-007.

Acceptance: `Person` subset import against live schema.org with `upstream.version` `30.1` or later (manual, PR body).

## L6. Import wizard and Source panel (frontend)

- [ ] 6.1 `src/modals/schema/ImportSchemaWizard.vue` with the five steps of design.md section 10; `src/stores/schemaImport.js` (providers, browse, preview, import); entry "Import from provider" in `SchemasIndex.vue` beside "Add schema" and in `RegisterDetail.vue` with the register locked. Every `NcSelect` has `inputLabel`; tree with `aria-expanded`; focus returns to the opener on close. Strings per the writing voice. @spec REQ-SIE-008
- [ ] 6.2 Source panel in `SchemaDetails.vue` beside Catalogue, "Update available" badge in the schemas list, actions "Check for updates", "Update from source", "Relink". @spec REQ-SIE-008
- [ ] 6.3 `src/modals/schema/UpdateSchemaFromSource.vue`: old and new version, classified diff table, per-conflict radio, breaking rows, acknowledgement checkbox, `changeNotice`, "Apply update" or "Apply breaking update". @spec REQ-SIE-008
- [ ] 6.4 Vitest: wizard step gating (no next without a pick, no import with an undecided reference), include toggles alter the payload, result table renders drops, Source panel states (up to date, update available, reference not found), update dialog disables apply until conflicts are decided, `inputLabel` present on every select. Golden DOM specs per the repo convention.
- [ ] 6.5 Playwright: `tests/e2e/schema-import/import-wizard-don.spec.ts` and `update-from-source.spec.ts` against a fake provider served by the test fixture route (no live egress in CI). @e2e of REQ-SIE-008

Acceptance: the two Playwright specs green; axe clean on the wizard and the dialog; pixel diff against `OrSchemaImport` and `OrSchemaSource` boards recorded in the PR body.

## L7. Admin section Schema providers

- [ ] 7.1 `src/views/settings/sections/SchemaProviders.vue` under tab `integrations` (`SECTION_TABS['schema-providers'] = 'integrations'`), list with toggle, credential state, last probe, actions; `src/modals/settings/EditSchemaProvider.vue` with kind select, per-kind fields, licence fields, write-only credential with "Replace", `allowedHosts`, "Test connection" through `ConnectionTestIcon`. Initial state from `OpenRegisterAdmin.php`. @spec REQ-SIE-001, REQ-SIE-008
- [ ] 7.2 Vitest: preset rows hide Remove and lock config fields, credential field empties after save and shows "Credential stored", test connection renders the probe result, `inputLabel` on every select.
- [ ] 7.3 Playwright `tests/e2e/schema-import/admin-schema-providers.spec.ts`. @e2e of REQ-SIE-008

Acceptance: spec green; pixel diff against `OrAdminSchemaProviders` recorded.

## L8. Security fix: external schema fetch in validation (separate PR, independent)

- [ ] 8.1 `ValidateObject::externalSchema()` moves onto `SchemaDocumentFetcher` with no provider: `SafeFetchUrl::assert`, redirect hops checked, timeouts, body cap, no credentials. Behaviour with `allowExternalSchemas` off unchanged.
- [ ] 8.2 Unit tests: private address refused, redirect to private refused, size cap, off switch returns empty.
- [ ] 8.3 PR body states the hole plainly without a CVE claim; Ruben decides whether a HackerOne note is due (OpenRegister is Conduction's own app, so this is an internal fix).

## L9. Boards into the design-system repository (design lane, independent)

- [ ] 9.1 Fold `boards/OrSchemaImport.html`, `boards/OrSchemaSource.html`, `boards/OrAdminSchemaProviders.html` into `screens-src/zuiddrecht/` as `.dc.html` (DqHeader import, `--sc-*` tokens), register in `screens-src/zuiddrecht/apps/openregister.json` with `cap_*` notes naming `mod-import-standard`, run `build.py --only`, `capabilities.py --no-fetch`, `components.py`, `i18n.py extract --app openregister` and translate. Small fix on `OrSchema.dc.html`: the "Nieuw type uit een standaardmodel" dialog becomes a link to the wizard board.
- [ ] 9.2 Update this change's `screens.md` and `openspec/specs/schema-import/screens.md` with the three board URLs once deployed.

## Verification (once per lane before push)

- `hydra/scripts/diff-check.sh` while building; `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint` once before push; PR on `main` (openregister cut over, `development` locked).
- Each lane's PR body: what ran locally, the manual live check named above, inherited findings in one sentence.
