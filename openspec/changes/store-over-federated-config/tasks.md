# Tasks

## 1. Engine

- [x] 1.1 `StoreManifest` parses `types` and exposes `declaredTypes()`
- [x] 1.2 `StoreDescriptor` carries the declared type ids
- [x] 1.3 `GenericStoreService::searchFederated()` calls
      `FederatedConfigService::discover()` per declared topic and normalises the
      results to the same card shape the objects path returns
- [x] 1.4 A card carries `type`, `publisher` and `source` alongside the existing
      fields, so the surface can show where a set came from
- [x] 1.5 `GenericStoreService::resolveFederated()` maps a card slug back to its
      repo, path and type id

## 2. Install

- [x] 2.1 `GenericStoreController::install()` routes a card with a type id
      through `FederatedConfigService::install()`
- [x] 2.2 A source outside the org allowlist is refused before any fetch, and
      the refusal names the source
- [x] 2.3 The object install path is unchanged for a card with no type id

## 3. Selection

- [x] 3.1 A descriptor with no declared types keeps the objects API, verified by
      a test that asserts no discovery call is made

## 4. Surface

- [x] 4.1 `CnStorePage` renders the card's type and publisher
      - nextcloud-vue: the card's kind line reads `<typeName> · <publisher>`;
        pinned by `CnStorePage.spec.js` "shows a federated card's type and
        publisher on its kind line" (nextcloud-vue#2824).
- [x] 4.2 Kind filters fall back to type display names when an app declares no
      kinds
      - OpenRegister serves the declared type ids as `kinds` when the app names
        none (`GenericStoreController::searchKinds()`); nextcloud-vue#2824 names
        each such chip after the type (`card.typeName`), remembered across
        searches. Red first: 2 of the new jest tests fail without it.

## 5. First consumer

- [x] 5.1 Decidiq declares `store.types` and a Store menu entry at footer 92
      - decidiq development 75479b8: `src/manifest.json` `store.types` = `openregister.configset`, `openregister.flows`; menu `StoreMenu` (Marketplace, footer, order 92) opens page `Store` (type `store`).
        Live 5 Dec (or-x4, NC 34.0.6 + PG 16.14, OpenRegister main 720cfab3): `GET /apps/decidiq/api/store/items` answers `ok` with kinds `openregister.configset`, `openregister.flows`.
- [x] 5.2 Decidiq marks the schemas that may travel with
      `x-openregister-shareable`
      - decidiq marks `DecisionTemplate` (register.d/68) and `ProcessTemplate` (register.d/43). Live: `FederatedConfigService::types()` lists `decidiq.decision-template` and `decidiq.process-template` beside the three built-in types.
- [ ] 5.3 A default gemeente configuration set is published and installs onto a
      clean instance
      - Installs, live 5 Dec (or-x4, same stack): decidiq's `profiles/municipality.json`, signed with the instance key (key trusted, publisher `ConductionNL` allowlisted), installed through `FederatedConfigService::install('openregister.configset', ...)` onto an instance with decidiq and no example data: 305 objects, 4 workflows, 3 processing activities. A source off the allowlist and a tampered bundle are refused with nothing written; a second install adds no objects.
      - Open: published. No repository carries the `openregister-configset` topic yet (GitHub search: 0), and publishing needs an instance with a brokered GitHub credential, which a lane sandbox does not have.
- [x] 5.4 The four example sets in `lib/Settings/profiles/` are offered as
      built-in store items, so the store names what decidiq already ships
      rather than rendering blank without a registry
      - decidiq's `store.builtIn` names municipality, association, corporate and works-council. Live: the store answer carries `builtIn` with those four slugs, which `CnStorePage` renders while no registry answers.
- [x] 5.5 An example set serialises to a configuration set, so the seed data an
      app bundles and the configuration it publishes are one artefact rather
      than two formats holding the same thing
      - An example set already is one: a decidiq profile (OpenAPI document, `x-openregister.seedData`) installs unchanged as an `openregister.configset` bundle (5.3 above), and `serialise()` with `includeObjects` emits the same shape. Re-installing the same set no longer adds a second Configuration (or-x4: `installedBefore()`, `ConfigSetShareableConfigTypeTest::testInstallingTheSameSetAgainReusesItsConfiguration`, red without the fix; live, a third install kept the existing record).

## 6. Verification

- [x] 6.1 Unit tests for descriptor selection, discovery normalisation and
      install routing
- [x] 6.2 An e2e test opens a store declaring types and asserts a config-set
      card renders
      > 5 Dec 2026 (or-03): `tests/e2e/ci/store-federated-config.spec.ts`, green on NC 34 + PG 16 (1 passed). OpenRegister's own Store page; the engine answer is real (200, `ok`, kinds `openregister.configset` and `openregister.flows`) and one configuration-set card is added to it, since a fresh instance has no registry. The card shows its type name and publisher, and the type chip its name. Writing it found `/api/store/items` answering 404 for OpenRegister itself (fixed in openregister#11817).
- [x] 6.3 Live check on a throwaway instance: publish a set from one instance,
      > 5 Dec 2026 (or-03, TESTING): not run, needs two instances and a registry; this run has one. 5.x waits on decidiq.
      install it on another
      > 6 Dec 2026 (live-4): two throwaway instances, NC 34.0.6 on PostgreSQL 16.16 (databases nc and nc2), OpenRegister main 1fb79120, each with its own instance key. The registry is a local GitHub-API fixture (repos, topics, contents, topic search); A's `github` provider base URL pointed at it in the sandbox copy only, B reads it through `federated_config_api_base`. A: register Voorzieningen, schema Fietsenstalling, 2 objects, a Configuration over them; `POST /api/federated-config/publish` (configset, `includeObjects`) answered `published`, 201, and the broker made the repo, set topic `openregister-configset` and wrote the signed bundle. B: `discover` lists the repo; install refused 403 off the allowlist, 403 with no trusted key, 403 with only B's own key ("publisher key is not trusted"), 403 for a copy with one value changed ("signature is invalid"); with the source allowlisted and A's key trusted it installed the register, the schema and one `store` Configuration.
      > Found doing it: the 2 objects did not arrive (`objects: []`, nothing skipped, nothing failed). The export emits an object without a slug as `slug: null` and the import passes over a listed object without a slug, silently. Fixed in the same PR: an exported object without a slug travels under its uuid (`ExportHandler::withImportableSlug`, `ExportHandlerObjectSlugTest`, red without the fix), and the import counts a slugless object in `skipped.objects` with a warning instead of dropping it unseen. Re-published and re-installed: both objects on B (Stalling Stationsplein 850 overdekt, Stalling Markt 120); a second install wrote nothing (`unchanged.objects` 2, still 2 objects, still one Configuration).

## Build notes (second pass)

1.1–1.5, 2.1–2.3, 3.1 and 6.1 were already implemented on main but not ticked:
`StoreManifest::declaredTypes()` and `StoreDescriptor::$types` (1.1, 1.2);
discovery, the card shape (`type`, `publisher`, `source`) and slug resolution
live in `lib/AppHost/Store/FederatedStoreCatalog.php` (`search()`, `resolve()`)
rather than on `GenericStoreService` (1.3–1.5); `GenericStoreController`
routes search, resolve and install through that catalogue when the descriptor
declares types, and through the objects path otherwise (2.1, 2.3); the install
refuses a source `isSourceAllowed()` rejects before any fetch and names it
(2.2). Evidence: `tests/Unit/AppHost/FederatedStoreCatalogTest.php`
(the refusal now also asserts the named source) and
`GenericStoreControllerTest::testAStoreWithoutTypesNeverAsksTheConfigurationCatalogue`
(3.1: no discovery, resolve or catalogue install for an app without types).


> 5 Dec (or-04): the apphost-store-plane delta archives now: its MODIFIED block keeps the canonical descriptor text and the scenario "Two apps reach two different remote schemas" (scoped to descriptors without type ids) beside the type-ids paragraph. `openspec archive` dry run on a copy: + 3, ~ 1, applied. 5.3 and 6.3 stay open.
