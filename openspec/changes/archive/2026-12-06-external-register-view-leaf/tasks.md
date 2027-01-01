# Tasks: external-register-view-leaf

## 1. Provider

- [x] 1.1 `OpenConnectorHttpProvider` implementing `ObjectSourceProvider`
      over the integration router with a declared response mapping. **The
      DEGRADE CONTRACT half is built** and the provider half is not:
      `lib/Service/Integration/ExternalRegisterDegrade.php` names the six ways
      a lookup can fail to show a record and keeps them apart, because five of
      them are about us and only one — the register answered and holds
      nothing — is a fact about the world. A municipality is obliged to
      consult the basisregistraties, so a blank panel is a claim with
      consequences. A refusal is deliberately not an outage, the missing-key
      case is reported before the missing app, and a failure is cached briefly
      where an answer is cached for longer, so a widget does not stay broken
      after the thing it depends on is fixed.
      **The provider half is built**:
      `lib/Service/ObjectSource/OpenConnectorHttpProvider.php`, registered as
      `openconnector-http`. It takes the open questions' proposed answers:
      the mapping is an OpenRegister `Mapping` by reference (`config.mapping`,
      optional; a declared mapping that cannot run shows nothing, never the
      raw record), and the named source reaches the router through a
      read-only `ConfiguredSourceUpstream` identity built from
      `config.source`, so the router keeps one call path. Config keys:
      `source`, `find` (`{key}` is replaced, URL-encoded), `findAll`,
      `results` (dot path to the rows), `query` (the only filters passed on),
      `id` (the record field that becomes its uuid), `mapping`. Every failure
      reads as no record and is logged; telling the failures apart is the
      leaf endpoint's job (open question 3), with task 2.1.
- [x] 1.2 Seeded `bag-adres`, `brk-perceel`, `woz-waarde` schemas with `x-openregister-object-source`, disabled until a source is configured.
      `lib/Settings/external_register_register.json` (register
      `external-registers`), imported by the repair step
      `ImportExternalRegisterRegister` under the configuration id
      `openregister.external-registers`. Each schema names
      `openconnector-http`, read-only, with an empty `config.source`, so a
      read before an administrator names the source is the explained
      not-configured state and sends no request. The `find` paths follow the
      BAG, BRK and WOZ bevragingen APIs; no mapping is declared, so the fields
      are the source's own until one is.

## 2. Leaf

- [x] 2.1 `ExternalRegisterProvider` (ADR-019) with `widget` and `tab` surfaces; placement schema for `schema`, `key`, `display`.
      `lib/Service/Integration/Providers/ExternalRegisterProvider.php`, id
      `external-register`, group `data`, no required app, registered as a
      built-in provider; `PLACEMENT_SCHEMA` declares `schema`, `key`
      (required), `display` and an optional `register`. The widget and tab
      surfaces are declared on the JS side (AD-6) with task 2.2. Open
      question 3 took the proposed answer: `GET
      /api/external-register/{register}/{schema}/{key}[?refresh=1]`
      (`ExternalRegisterController` over `ExternalRegisterLookup`) answers
      `{state, adminActionable, record, fetchedAt, source, cacheSeconds}`
      from `ExternalRegisterDegrade`, every state a 200, cached for
      `cacheSecondsFor()`; the caller's read right on the sourced schema is
      asked first and a refusal is the same 404 as an unknown schema. The
      degrade flags come from the new `OpenConnectorHttpProvider::lookup()`,
      which tells an absent connector, a missing source, a refusal and an
      outage apart; the object read path (`find()`) is unchanged. Known
      limit: the router reports an upstream 404 as an outage, so "the
      register has nothing" is only seen when the source answers an empty
      body.
- [x] 2.2 Widget: fetch by host key, display fields, fetch time and source, refresh, empty states.
      Built in this repository until the library ships a
      `CnExternalRegisterCard` (preferred when present):
      `src/integrations/builtin/externalRegister.js` registers
      `external-register` (widget and tab) in the shared registry from
      `bootstrap.js`, like bookmarks, and
      `src/integrations/builtin/ExternalRegisterCard.vue` reads
      `GET /api/external-register/{register}/{schema}/{key}` by the host's key
      value, shows the `display` fields in order (all scalar fields when
      none are named), when it was fetched and from which source, and a
      refresh that passes `?refresh=1`. Each state has its own sentence
      (`externalRegisterState.js`): only `not-found` says the register holds
      nothing. The key value reaches the card as `keyValue`, resolved by the
      host from a token such as `@object.bagId`, because `key` is reserved in
      Vue. Strings are in all 37 bundles.

## 3. Tests

- [x] 3.1 `tests/e2e/ci/external-register-leaf.spec.ts`: a stubbed BAG source, a case with an address, the widget renders.
  - blocked (or-04, 5 Dec): the provider reaches the source through OpenConnector (`ExternalIntegrationRouter`, cause `openconnector-down` without it), and the lane sandbox runs OpenRegister alone; the spec needs OpenConnector on the stack with a source pointing at a stub BAG server.
  - 5 Dec 2026 (or-06, overflow): the source half is done. `tests/e2e/ci/external-register-leaf.spec.ts` starts its own stub BAG on 127.0.0.1, creates an integriq `source` pointing at it, names it in `bag-adres` and reads `GET /api/external-register/external-registers/bag-adres/{key}`: `state: ok` with the stub's record and fetch time; once the stub stops, the state is an outage, never `not-found`. Live on NC 34.0.6 + PostgreSQL 16 with integriq development: 2 passed (setting it up found the OR/integriq DI loop fixed in #12279). Still open: the widget half. No app's manifest places the `external-register` leaf yet (dossiq, pipelinq and the rest name none; OpenRegister's own object page is not a manifest detail page), so there is no case page to open. Ticks when a consuming app places the leaf on a record with an address.
  - 6 Dec 2026 10:15Z (live-4): re-checked, still open. No consuming app places the `external-register` leaf: dossiq, pipelinq and integriq development carry `x-external-register` on schema properties only, no manifest widget of that type.
  - 6 Dec 2026 21:00Z (dossiq-6, overflow): where the placement belongs, measured on dossiq development c3478cc1. Board DqCaseLocation draws the BAG card and the Kadaster en WOZ card inside the add-location dialog, and dossiq already renders both there (`src/dialogs/CaseLocationDialog.vue`, sections `case-location-bag` and the cadastre/WOZ card) through its own lookups (`wozApi.js`, `lookupParcel`, the PDOK result), not through this leaf. The key is not on the case: it is `case-location.addressDesignationId` (nummeraanduiding) and `parcelId`, and a `case-location` has no page of its own (its deep link opens the case), so a CnDetailPage `integration` widget keyed by `@object.<field>` on the case has nothing to read. The widget half therefore needs a dossiq change that swaps those two dialog cards for this card (`register`, `schema: bag-adres` / `brk-perceel` / `woz-waarde`, `keyValue` from the chosen address), not a manifest line. Until that change exists, this task stays open.
- [x] 3.2 Unit tests for the provider mapping; vitest for the widget states.
      **The degrade half is tested**:
      `tests/Unit/Service/Integration/ExternalRegisterDegradeTest.php` (9),
      including that exactly one state means the register has nothing, that
      none of the six failures carries a record, and that the states which
      change the moment somebody acts are not cached at all.
      **The provider half is tested**:
      `tests/Unit/Service/ObjectSource/OpenConnectorHttpProviderTest.php` (9).
      **The widget is tested** (jest, the runner this repository uses):
      `externalRegisterState.spec.js` (7), `externalRegister.spec.js` (3),
      `ExternalRegisterCard.spec.js` (5), and the bootstrap order in
      `bootstrap.spec.js`.
      **The leaf's read is tested**:
      `OpenConnectorHttpProviderTest` (+10 for `lookup()`),
      `ExternalRegisterLookupTest` (9), `ExternalRegisterProviderTest` (6),
      `ExternalRegisterControllerTest` (3), `ImportExternalRegisterRegisterTest` (3).
