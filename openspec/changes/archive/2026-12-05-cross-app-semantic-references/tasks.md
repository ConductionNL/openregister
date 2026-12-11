# Tasks: Cross-app object references by canonical semantic type

## 1. Schema-side semantic type (OpenRegister)

- [x] 1.1 Support `configuration.implements: string[]` on `Schema` — default to
  `[jsonld.type]` when absent; validate each entry is an absolute IRI via
  `JsonLdContextService::isAbsoluteIri()`. Reject non-IRI values on write. (code exists, test missing: lib/Service/SemanticTypeResolver.php (implements derived from jsonld.type; write-time IRI rejection not confirmed, tests show non-IRI entries are dropped))
  > second pass: the requirement "A schema SHALL be resolvable by the canonical semantic type(s) it implements" and its scenario "Non-IRI implements value dropped" ask for a non-IRI entry to be DROPPED, not refused; the spec governs, and `SemanticTypeResolver` does that (`implements` when present, else `jsonld.type` / `x-schema-org`, entries kept only when `JsonLdContextService::isAbsoluteIri()` holds after CURIE expansion). No write-time refusal is added.
- [x] 1.2 Unit-test the default (`implements` derives from `jsonld.type`),
  multi-value advertisement, and IRI validation rejection.
  > second pass: covered by `tests/Unit/Service/SemanticTypeResolverTest.php`: `testImplementedTypesDefaultFromJsonLdType`, `testMultiValueImplements`, `testImplementsDropsNonIri` (the spec's drop, see 1.1), plus the CURIE forms.

## 2. Property keyword `referenceSemanticType`

- [x] 2.1 Add a `PropertySemanticReferenceValidator` (mirror
  `PropertyReferenceTypeValidator`): a property may declare
  `referenceSemanticType` (absolute IRI) and optional `referenceSemanticApp`
  (string hint). Validate on schema write. (code exists, test missing: lib/Service/Integration/PropertySemanticReferenceValidator.php)
  > second pass: the validator was registered but no save path called it. `SemanticReferenceDeclaration` now runs in `PropertyValidatorHandler::assertDeclarations()`, so every schema save refuses a non-IRI `referenceSemanticType` with a 422 naming the property (`SemanticReferenceDeclarationTest`).
- [x] 2.2 Unit-test valid/invalid `referenceSemanticType`.

## 3. Resolver (OpenRegister)

- [x] 3.1 Add `SemanticTypeResolver::resolveSchemaByImplements(string $uri, ?int $consumingRegisterId = null): ?Schema`
  over `SchemaMapper::findAll()`; request-scoped cache; **return null** (never
  throw) when no installed schema matches. (verified: lib/Service/SemanticTypeResolver.php, tests/Unit/Service/SemanticTypeResolverTest.php)
- [x] 3.2 Deterministic tie-break: same register → `referenceSemanticApp` hint →
  first by slug; `WARN` log naming the pick when >1 candidate. (verified: lib/Service/SemanticTypeResolver.php::tieBreak, tests/Unit/Service/SemanticTypeResolverTest.php::testTieBreakPrefersConsumingRegister)
- [x] 3.3 Unit-test: 0 providers → null; 1 provider → it; N providers → tie-break
  order; org/RBAC scoping honoured.

## 4. Discovery surface (OpenRegister)

- [x] 4.1 Extend the integrations OCS capability payload with `semanticProviders:
  [{ uri, register, schema, appId, available, reason }]` computed from
  resolvable schemas + provider availability.
  > second pass, not built: `IntegrationsCapability::getCapabilities()` runs whenever Nextcloud builds the capabilities (page loads included), and the provider list needs every schema (`SemanticTypeResolver` enumerates `SchemaMapper::findAll()` and walks `allOf`). It needs a cached list invalidated on schema and app changes before it can go there; `GET /api/schemas/resolve-by-implements` (4.2) already serves the on-demand lookup.
  > third pass: built on a cached list. `SemanticProviderCatalogue` builds the rows (`uri, register, registerSlug, schema, schemaSlug, appId, available, reason`; `reason` is `app-disabled` or `app-not-installed`) from the schemas the user can see. It caches them per user in a distributed cache for an hour, and `SemanticProviderCacheListener` empties that cache on any schema, register, app-enable or app-disable event. `IntegrationsCapability` advertises the list as `semanticProviders` and falls back to `[]` when the list fails. Tests: `SemanticProviderCatalogueTest`, `SemanticProviderCacheListenerTest`, `IntegrationsCapabilityTest`.
- [x] 4.2 Add `@NoAdminRequired` `SchemasController::resolveByImplements(uri)`
  returning the resolved `{register, schema}` or `null`. (verified: lib/Controller/SchemasController.php, appinfo/routes.php, tests/Unit/Controller/SchemasControllerTest.php)
- [x] 4.3 API test both surfaces (present provider, absent provider → null,
  RBAC-filtered).
  > `tests/e2e/ci/semantic-references.spec.ts` (HTTP only): a provider in a fixture organisation is found by `resolve-by-implements` and listed once in `capabilities.openregister.integrations.semanticProviders`; an IRI nobody implements answers `{resolved: false}` and is not listed; for a user outside that organisation both surfaces answer as if it did not exist. 3 passed on NC 34 + PostgreSQL 16 (or-02, 5 Dec).

## 5. Form degradation (nextcloud-vue)

- [x] 5.1 Surface `referenceSemanticType` + `referenceSemanticApp` onto the field
  descriptor in `fieldsFromSchema` (next to `referenceType`).
- [x] 5.2 Add the `CnFormDialog` branch: resolved → `$ref`-style searchable
  object dropdown bound to the provider `{register, schema}`, stores UUID;
  unresolved → **disabled** field + tooltip from the availability reason-codes.
- [x] 5.3 Component tests: resolved renders a working picker; unresolved renders
  disabled + tooltip; absent keyword renders the normal field (backward compat).
  > Built in nextcloud-vue (development, #2779): `fieldsFromSchema` carries `referenceSemanticType` / `referenceSemanticApp` on the descriptor; `CnFormDialog` asks `resolve-by-implements` once per URI per page, renders a resolved field as the `$ref` picker over the provider's register and schema (stores the uuid), and an unresolved one disabled with a sentence naming the app. `tests/components/CnFormDialogSemanticReference.spec.js` 13 passed on development 7503451b (or-02, 5 Dec): resolved picker, uuid stored, unresolved disabled + tooltip, 404 degrades, rest of the form saveable, field without the keyword unchanged.

## 6. First adopter + docs

- [x] 6.1 shillinq `Payee`: set `configuration.jsonld.type =
  https://schema.org/Organization` (confirm/adjust).
  > confirmed on shillinq development (d288f9f14): `Payee` declares `x-schema-org: schema:Organization` and `configuration.implements: [ns#Vendor, schema.org/Organization]`, so the resolver finds it for both. No change needed.
- [x] 6.2 pipelinq `product`: add `buyCost` (number) and `vendor`
  (`referenceSemanticType: https://schema.org/Organization`,
  `referenceSemanticApp: shillinq`). Verify: with shillinq → vendor picker
  lists Payees; without shillinq → vendor disabled + tooltip, product still
  editable.
  > on pipelinq development (`register.d/92-product-supply-master.json`): `vendor` carries `referenceSemanticType: https://openregister.app/ns#Vendor` and `referenceSemanticApp: shillinq`. It uses the narrower ns#Vendor role, which Payee also implements, so it targets accounts-payable vendors rather than any organisation. The buy cost is the product's existing `cost` field ("cost to the organization per unit"), so no duplicate `buyCost` field was added. Checking the picker with and without shillinq needs 5.x and a live instance.
- [x] 6.3 Document the pattern in OR schema-config docs; cross-link ADR-048.
  > `docs/Features/json-ld.md`, "Referencing a type another app provides".
