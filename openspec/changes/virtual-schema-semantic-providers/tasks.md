# Tasks: Virtual schemas + inheritance-aware semantic providers

## 1. Inheritance-aware implemented-types (Q1)

- [x] 1.1 Make implemented-types union in `allOf` ancestors: resolve each `allOf`
  ref to its parent `Schema` and union each parent's implemented-types
  (recursive, visited-set circular guard). Do the walk in `SemanticTypeResolver`
  (has `SchemaMapper`) so `JsonLdContextService` stays dependency-light — or add
  an `implementedTypesWithAncestors()` helper. A child adds, never removes.
- [x] 1.2 Unit-test: a schema `allOf`-extending a `schema:Person` schema resolves
  for `https://schema.org/Person`; own markers still win/merge; no `allOf` ⇒
  unchanged; circular `allOf` doesn't loop.

## 2. NC-entity semantic seed map (Q3)

- [x] 2.1 Add a `NcEntitySemanticMap` constant (user→Person/user-directory-source,
  group→Organization/group-source; leave placeholders for contact/event/file/etc).
- [x] 2.2 A Repair/seed step materialises one virtual register + schema per row
  (idempotent; reuse the register-import-via-Repair pattern). The row's schema.org
  value becomes the schema's `x-schema-org`.

## 3. Directory register + object-source providers (Q2)

- [x] 3.1 `UserDirectoryObjectSourceProvider implements ObjectSourceProvider` —
  `IUserManager` backed (`findAll`/`find`/`count`), read-only, `toObjectEntity`
  no-persist (uuid=uid; displayName, email), user-scoped, `isEnabled()=true`.
- [x] 3.2 `GroupObjectSourceProvider` — `IGroupManager` backed, same shape (gid,
  displayName).
- [x] 3.3 Register both via `registerObjectSourceProviders` /
  `bootObjectSourceProviders` (`Application.php`).
- [x] 3.4 Seed the `directory` virtual register (`application: openregister`) with
  `nc-user` (`x-schema-org: schema:Person`, provider `user-directory-source`) and
  `nc-group` (`x-schema-org: schema:Organization`, provider `group-source`).

## 4. Verify live + tests

- [x] 4.1 `GET /api/schemas/resolve-by-implements?uri=https://schema.org/Organization`
  → resolves to `nc-group` (register `directory`) with NO resolver change.
- [x] 4.2 `GET /api/objects/directory/nc-group` lists live NC groups via the
  provider; `/api/objects/directory/nc-user` lists users; both read-only.
- [x] 4.3 App-enabled gate: `directory` (application openregister) never degrades.
  > 2026-12-05, measured on Nextcloud 34 + PostgreSQL 16 (or-09 lane, a fresh install with OpenRegister main):
  > 4.1 `resolve-by-implements?uri=https://schema.org/Organization` answered `{"resolved":true,"schemaSlug":"nc-group",
  > "registerSlug":"directory","appId":"openregister"}`, and `.../Person` answered `nc-user` on the same register.
  > 4.2 `GET /api/objects/directory/nc-group` listed the instance's 4 groups (`admin`, `openregister`, `redactie`,
  > `translation-editors`, the same set `occ group:list` prints) and `nc-user` its 3 users; POST, PUT and DELETE on
  > them answered 403 and `occ group:list` was unchanged. 4.3 both resolutions came back `resolved: true` through the
  > app-enabled gate on a bare instance with no third-party app installed.
- [x] 4.4 Provider + seed unit tests; strict gates (phpstan/psalm/phpcs) green
  in-container.

Audit of the second pass: 1.x to 3.x were already on main without the ticks.
`SemanticTypeResolver::implementedTypesWithAncestors()` (tested by
`SemanticTypeResolverTest::testChildAllOfInheritsPersonType`, `testOwnAndAncestorMarkersUnion`,
`testNoAllOfIsUnchanged`, `testCircularAllOfDoesNotLoop`), `NcEntitySemanticMap`,
`SeedDirectoryVirtualSchemas` (registered in `appinfo/info.xml`), `UserDirectoryObjectSourceProvider` and
`GroupObjectSourceProvider` (wired in `ObjectSourceWiring`), each with unit tests that pass. phpstan and psalm
report no errors on those files. 4.1 to 4.3 are live checks on a running instance and stay open.

## 5. Follow-ons (OUT of this change — one PR each)

- [x] 5.1 Contacts/Calendar/Files/Deck/Talk/Tasks object-source providers (reuse
  the Integration Registry read code) + their seed-map rows.
  > 2026-11-25, audited on main: `ContactsObjectSourceProvider` (`contacts-source`), `CalendarEventObjectSourceProvider`
  > (`calendar-event-source`), `FilesObjectSourceProvider` (`files-source`), `DeckObjectSourceProvider` (`deck-source`),
  > `TalkObjectSourceProvider` (`talk-source`) and, for Tasks, the existing `CalDavVtodoObjectSourceProvider`
  > (`caldav-vtodo`) are all in `ObjectSourceWiring::BUILTIN_PROVIDERS`. Each has its `NcEntitySemanticMap` row on its own
  > app-named register (`contacts`, `calendar`, `files`, `deck`, `talk`, `tasks`; `nc-` prefixed schemas, gated on the
  > backing app). Tests green: `ContactsObjectSourceProvider{,Failure}Test`, `CalendarEventObjectSourceProvider{,Failure}Test`,
  > `FilesObjectSourceProvider{,Failure}Test`, `DeckObjectSourceProviderTest`, `TalkObjectSourceProviderTest`,
  > `CalDavVtodoObjectSourceProvider{,Failure}Test` and `SeedDirectoryVirtualSchemasTest` (44 tests).
- [ ] 5.2 Physical dedup of leaf `organization`/`Payee` copies behind the stable
  URIs (deferred; needs data migration + go-ahead).
  - Go-ahead given (Ruben, 7 Dec 2026: organisation data migrations GO, with a dry run and a rollback; real-data runs
    follow the CloudEvents rule). Code done (7 Dec, or-p1): the dedup is `occ openregister:organisations:adopt
    --register <slug> [--schema organization|<payee slug>]` (uuid kept, same legal entity recorded through `mergedInto`,
    dry run unless `--apply`), and it now has `--rollback` (`AdoptionRollback`, dry run unless `--apply`): removes only
    the Organisations the adoption created (`adopted-<uuid>`) that nobody joined and nothing outside the rollback was
    merged into; the leaf rows are never touched, so that restores the state before. Tests: `AdoptionRollbackTest`,
    `AdoptLeafOrganisationsCommand{,Golden}Test`.
  - Still open, LOCALHOST then production: the dry run on the local demo per leaf register (count logged in
    COORDINATOR-QUEUE.md), then `--apply`, then production from a host that reaches it.
  - 8 Dec 2026, laptop demo host (localhost-1; NC 34.0.0 + PostgreSQL 16, main 9491864d, zuiddrecht example set):
    two leaf organisation copies on the instance. stackiq `organization`: adopt dry run 5 skipped (already
    Organisations under the same uuids), then pruned with stackiq's 4.4 sequence (5 objects). shillinq `Payee`
    (`--register shillinq --schema Payee`): dry run would adopt 3 (31 properties each without a column), `--apply`
    Adopted=3 / merged 0 / failed 0, the 3 Payee rows untouched; `--rollback` dry run would remove 3 / kept 0. The
    LOCALHOST part is done; production stays open for a host that reaches it.
