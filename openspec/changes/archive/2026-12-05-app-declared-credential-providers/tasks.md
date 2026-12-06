# Tasks: App-declared credential providers

## 1. Declaration model and register

- [x] 1.1 Add the `credentialProviderApproval` schema to `lib/Settings/credential_broker_register.json` (properties per design D7, register version bump) and add the two `example-` prefixed, `status: revoked`, nil-digest seed rows under `components.objects[]` per the Seed Data section.
- [x] 1.2 Document the app declaration file format (path, entry shape, `extends`, the `inject_only` prohibition, namespacing) in `docs/Features/credential-broker.md`, with the hydra-console `codeberg` entry as the worked example.

## 2. Discovery, validation and admission

- [x] 2.1 Add `lib/Service/Credential/DeclaredProviderLoader.php` walking `IAppManager::getInstalledApps()` + `getAppPath()`, reading each app's `lib/Settings/credential-providers.json`, caching per request and failing soft to empty on read/parse error.
- [x] 2.2 Add `lib/Service/Credential/DeclarationValidator.php` rejecting: a colon-free (unnamespaced) identifier, `inject_only: true`, a missing `baseUrl`, an empty `allowRules[]`, and any unknown/extra field.
- [x] 2.3 Implement the narrowing test in the validator — same `method`, and the base `pathPattern` must match every path the declared pattern can produce; anything not provably narrower is rejected, never escalated to pending.
- [x] 2.4 Compute the per-entry `declarationDigest` over a canonical serialisation of the single entry (not the whole file), so an unrelated entry change never invalidates a standing approval.
- [x] 2.5 Add `lib/Service/Credential/DeclaredProviderResolver.php` returning the admission state (`admitted` via narrowing, `admitted` via matching approval, `pending`, `rejected`, `revoked`, `invalid`) and a catalogue-shaped entry array only when admitted.

## 3. Approval plane

- [x] 3.1 Add an approval service writing `credentialProviderApproval` objects through `ObjectService::saveObject()` (entity/array first arg) recording `decidedBy`, `decidedAt`, `declarationDigest`, `baseUrl` and `allowRulesSnapshot`. Built: `DeclaredProviderDecisions` (one new record per decision, pinned to the current digest; refuses unknown, invalid and narrowing declarations and transitions that mean nothing).
- [x] 3.2 Add admin-only approve / reject / revoke routes on `CredentialController` (or a dedicated controller) with the correct Nextcloud auth attributes and registered entries in `appinfo/routes.php`. Built: `CredentialProviderApprovalController` (`AuthorizedAdminSetting` plus the in-body `AdministratorOnlyGate`), `POST /api/credentials/providers/{identifier}/approve|reject|revoke`.
- [x] 3.3 Keep approval records on app disable/uninstall and re-apply a kept approval on re-enable only when the digest still matches.

## 4. Broker and controller wiring

- [x] 4.1 Change `CredentialBrokerService::resolveProvider()` to try `ProviderCatalogue` first and the declared resolver second, denying on anything not admitted — leaving `isInjectOnly()`, `assertRuleAllowed()`, `resolveAndLockUrl()`, `injectAuth()` and the guard order untouched.
- [x] 4.2 Make `resolveInjectable()` return `null` for every declared provider, so a declared credential is always a `request()` credential.
- [x] 4.3 Extend `CredentialController::create()` to accept an admitted namespaced identifier, refuse a non-admitted one, and force `allowedApps` to the declaring app; block widening `allowedApps` for such credentials in the update path. Built: `CredentialController::usableAllowedApps()` / `widensDeclaredProvider()`; `tests/Unit/Controller/CredentialControllerDeclaredProviderTest.php`.
- [x] 4.4 Extend `GET /api/credentials/providers` to return `origin` and `status` alongside `identifier` and `title`, and verify no `allowRules` or `baseUrl` leaks into that response. Built: `DeclaredProviderResolver::listing()` and `CredentialController::declaredProviderListings()`; reviewed entries carry `origin: catalogue`, `status: admitted`; invalid declarations are not offered.

## 5. Admin UI

- [x] 5.1 Add a "Declared providers" section to the credential admin settings listing declared providers with origin, status, resolved host and the full method+path rule set, plus approve / reject / revoke actions and an auto-admitted (narrowing) label.
  - Built 2026-11-25: `GET /api/credentials/providers/declared` (`DeclaredCredentialProvidersController`, `AuthorizedAdminSetting` plus the in-body administrator check the decision routes use) answers `DeclaredProviderResolver::review()`: every discovered declaration with origin, status, lane, `autoAdmitted` (narrowing), host, base URL, the full method+path rule set and, for an invalid one, the reason. The admin Settings page shows it as the "Declared credential providers" section (`src/views/settings/sections/DeclaredCredentialProviders.vue`): approve and reject on a pending one, approve on a rejected or revoked one, revoke on an approved one, nothing on one admitted by itself or an invalid one. Tests: `DeclaredProviderResolverTest` (review), `DeclaredCredentialProvidersControllerTest`, `DeclaredCredentialProviders.spec.js`. Nine new strings in all 37 bundles.

## 6. Tests and verification

- [x] 6.1 Unit-test the validator and the narrowing test, including the adversarial cases (`*` at the pattern head, `/repos/*` vs `/repos/*/../../admin`, method mismatch, wider host).
- [x] 6.2 Unit-test every deny path on the broker: pending, rejected, revoked, digest drift, disabled declaring app, cross-app borrow, shadowing attempt, `inject_only` declaration, mint against a non-admitted declaration. Built: `tests/Unit/Service/Credential/CredentialBrokerDeclaredDenyPathsTest.php` (real loader, validator, approvals and resolver).
- [x] 6.3 Assert no regression for reviewed providers — existing `CredentialBrokerServiceTest`, `ProviderCatalogueTest`, `DoffinProviderTest` and the organisation-scope tests stay green, and `generic-*` inject_only behaviour is unchanged.
- [x] 6.4 Live-verify end to end on the dev instance with a real declaration: pending denies, approval admits, an edited declaration re-pends; confirm opencatalogi and softwarecatalog show no regression and run `composer check:strict`. (live pass, decision 139)
  - OpenRegister half measured 2026-12-05 (or-09 lane, Nextcloud 34 + PostgreSQL 16, OpenRegister main): a sandbox app `declprobe` shipping `lib/Settings/credential-providers.json` with `declprobe:codeberg` (GET `/repos/*`). `GET /api/credentials/providers/declared` listed it `pending` (lane `approval`); `POST /api/credentials` on it answered 400 and created nothing; `POST .../declprobe:codeberg/approve` answered `admitted`, and the same create then answered 201 with `allowedApps: ["declprobe"]`; adding a second rule to the entry made it `pending` again and the create was refused again. Still open: the no-regression check on opencatalogi and softwarecatalog (neither runs on this stack, and lanes do not touch Softwarecatalogus), and `composer check:strict` on the instance that runs them.
  - Closed 2026-12-05 (opencatalogi lane, overflow), Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main f769dd5c with opencatalogi development e38a84c installed and seeded (ci-seed.sh). The same `declprobe:codeberg` round on the stack that runs opencatalogi: pending, create 400; approve, `admitted`, create 201 with `allowedApps: ["declprobe"]`; a new rule, `pending` again, create 400 (repeated after the refactor below: same answers; returning to an approved digest admits again, as the digest requirement says). The reviewed catalogue answered by `GET /api/credentials/providers` is identical with and without a declaring app installed (34 entries, `github` with the publiccode harvest rule unchanged); the only difference is the one declared row.
  - opencatalogi, no regression: 11 e2e specs (publication create/delete/lifecycle, publish and withdraw, public boundary, search endpoint, capability rights, app chrome, federation directory, shared organisation, harvest feed): 29 passed, 2 red, 3 did not run. Both reds are red the same with `declprobe` disabled and touch no credential: publication-create looks for a text input the create dialog no longer draws (it is now a click-to-edit properties table), harvest-feed's run-by-hand waits on a run the sandbox does not complete. opencatalogi uses no credential-broker API itself.
  - softwarecatalog: not run. Lanes never touch Softwarecatalogus (standing rule). It holds only reviewed-catalogue providers, and the catalogue answer above is byte-identical with and without a declaration installed, which is the acceptance line "with no app shipping a declaration, broker behaviour is byte-identical". DECISION (opencatalogi lane) in COORDINATOR-QUEUE.md.
  - `composer check:strict` on that instance: red on tree-wide debt, none of it in this change after the fix: lint passed; check:migration-version gives no verdict without `origin/development`; check:modularity lists 188 newly exposed files, none of this change; phpcs clean; psalm out of memory at 2G; phpmd has 2192 unbaselined findings across the tree, of which five were in this change's files and four are fixed here: `DeclarationValidator` (class complexity 85, `rulesError()` 12) split into `DeclarationNarrowing` and `DeclarationDigest`, `DeclaredProviderDecisions` coupling (date via `gmdate`), `DeclaredProviderLoader::loadApp()` (the poisoning loop is its own method). The fifth, `CredentialBrokerService::loadAdmittedCredential()` at 103 lines, sits in the broker's pre-existing body. phpmd and phpcs on the touched files: clean; phpstan on `lib/Service/Credential`: no errors; unit tests `tests/Unit/Service/Credential` 708 OK and the three declared-provider controller tests 21 OK.

## Acceptance criteria

- No app can reach a host or a path the reviewed catalogue does not already permit without an administrator approval recorded against a named user.
- A narrowing declaration grants strictly less than its base provider and is admitted without a click; anything not provably narrower is rejected outright.
- Editing an approved declaration returns it to `pending` and denies until re-approved.
- A declared provider is usable only by the app that declared it, and cannot shadow or override any reviewed catalogue entry.
- `inject_only` remains reviewed-catalogue-only; `request()` still refuses `inject_only` and `resolveInjectable()` returns `null` for every declared provider.
- The four broker guards run unchanged, in the same order, for declared and reviewed providers alike, and every denial is a static 403 with a secret-free reason.
- Every approve, reject and revoke is retrievable from the audit trail with the deciding user, the time, and the rule set that was approved.
- With no app shipping a declaration, broker behaviour is byte-identical to today.
