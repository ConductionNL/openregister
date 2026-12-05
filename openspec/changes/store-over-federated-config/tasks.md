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

- [ ] 5.1 Decidiq declares `store.types` and a Store menu entry at footer 92
      - blocked: decidiq's own repository, outside the OpenRegister lane (NOTE in COORDINATOR-QUEUE.md, or-03).
- [ ] 5.2 Decidiq marks the schemas that may travel with
      `x-openregister-shareable`
      - blocked: decidiq's own repository (as 5.1).
- [ ] 5.3 A default gemeente configuration set is published and installs onto a
      clean instance
      - blocked: needs 5.1 and 5.2 in decidiq first.
- [ ] 5.4 The four example sets in `lib/Settings/profiles/` are offered as
      built-in store items, so the store names what decidiq already ships
      rather than rendering blank without a registry
      - blocked: the profiles live in decidiq's `lib/Settings/profiles/`; the
        engine side (a `store.builtIn` block served as `builtIn`) is on main.
- [ ] 5.5 An example set serialises to a configuration set, so the seed data an
      app bundles and the configuration it publishes are one artefact rather
      than two formats holding the same thing
      - blocked: needs the decidiq store declaration of 5.1 to name the type a
        serialised example set belongs to.

## 6. Verification

- [x] 6.1 Unit tests for descriptor selection, discovery normalisation and
      install routing
- [x] 6.2 An e2e test opens a store declaring types and asserts a config-set
      card renders
      > 5 Dec 2026 (or-03): `tests/e2e/ci/store-federated-config.spec.ts`, green on NC 34 + PG 16 (1 passed). OpenRegister's own Store page; the engine answer is real (200, `ok`, kinds `openregister.configset` and `openregister.flows`) and one configuration-set card is added to it, since a fresh instance has no registry. The card shows its type name and publisher, and the type chip its name. Writing it found `/api/store/items` answering 404 for OpenRegister itself (fixed in openregister#11817).
- [ ] 6.3 Live check on a throwaway instance: publish a set from one instance,
      > 5 Dec 2026 (or-03, TESTING): not run, needs two instances and a registry; this run has one. 5.x waits on decidiq.
      > 5 Dec 2026 (or-03, run 3): still blocked. `FederatedConfigService::publish()` pushes to a GitHub repository with a token from the broker, and `discover()` finds it by GitHub topic search, so the check needs a GitHub token and a public repository carrying the topic. The sandbox has neither; the second instance alone does not make it runnable.
      install it on another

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

