# Tasks: functional-areas-depend-in-one-direction

## 0. The measure is a test
- [x] 0.1 hydra ADR-119 (revised 2026-11-18) accepted
  - accepted by Ruben on 7 Dec 2026, merged in hydra#820 (coordinator DECISION 2026-12-07T08:18Z)
  - blocked (or-04, 5 Dec): accepting ADR-119 is Ruben's call in hydra; sections 1 to 7 are a staged migration of about 1,500 cross-area references that waits on it, too large for one app-lane run, and today's main already fails four Architecture tests (component map rows, D1 bindings, ContractIsALeaf) that the migration would move.
- [x] 0.1b `scripts/component-map.csv`: every contract in `lib/Kernel/Contracts/<Area>/` assigned to its owning area, so a call through it counts as a line to its owner
- [x] 0.2 `tools/sig/modularity_check.py --check` and `--write-baseline`: exposed lines per area, Kernel size and violation degree in the functional view, no lizard needed
- [x] 0.3 `tools/sig/modularity-baseline.json` recorded on main
- [x] 0.4 The order of the areas (`tools/sig/area-order.json`) and the contract ranks in the same check, with today's references against the order as a shrinking list; CI workflow `modularity.yml`
- [x] 0.5 `tools/sig/deptrac/areas.yaml` follows the order; `areas.baseline.json` recorded
- [x] 0.6 `composer check:modularity` runs 0.2 and 0.5; `check:strict` calls it
- [x] 0.7 Unit tests for the check, the baseline writer and the rank rules

## 1. Wiring stays with its area
- [x] 1.1 Bindings of other areas out of `Db/DbRegistrar.php` into each area's own registrar
  - measured with `tools/sig/modularity_check.py` on main 8979f3cd plus this PR: 25 references against the order, none from a registrar (`Db/*MapperRegistrar.php` per area)
- [x] 1.2 The other registrars that bind classes of another area (183 references in total)
  - same measurement: 0 of the 25 come from a registrar

## 2. Kernel does not refer upward
- [x] 2.1 `Db/Schema`, `Db/Register`, `Db/ObjectEntity`: references to Core, Processes and Configuration replaced by Kernel types or ids (80 + 17 + 7)
  - 7 Dec: `getUpsertKeys()`, `getLinkRoles()`, `getPartyKinds()` and `declaredActionNames()` removed from `Schema` (and the first three from `SchemaInterface`); no openregister or fleet caller (GitHub code search), tests ask the Core helpers. Kernel to Core 7 -> 5: `VocabularyEntries` and `UniqueConstraintEvaluator` gone. Left: `validateAuthorization()` (called by `hydrate()`, so it moves with the `ConfigurationValidator` package), `PropertyAuthorization`, `SchemaGrantEvaluator`; see `remaining/U01.md`.
  - 8 Dec (or-builder-0): `hasPermission(GrantQuery)` removed from `Schema` and `SchemaInterface`; no openregister production caller and no fleet caller (GitHub code search: the fleet calls `PermissionHandler::hasPermission(PermissionAsk)` only). `SchemaTest`, `SchemaAuthorizationGoldenTest` (fixture unchanged) and the legacy `tests/unit` Rbac/BasicCrud tests ask `SchemaGrantEvaluator::allows()` with the schema's authorization block. Kernel to Core 5 -> 4, 21 -> 20 against the order, violation degree 0.0037; baseline lowered. Left: `validateAuthorization()` (with `AuthorizationRulesValidator` and `DeclaredActions`), `PropertyAuthorization`, `ConfigurationValidator`.
  - 8 Dec (or-builder-0): `hasPropertyAuthorization()`, `getPropertyAuthorization()` and `getPropertiesWithAuthorization()` deprecated on `Schema` and `SchemaInterface`; the Core callers in ten files ask `PropertyAuthorization` with `getProperties()` (same values: the entity passed its own properties). Left on the entity: `SaveObject`/`SaveObjects` (their tests override `hasPropertyAuthorization()` on Schema doubles) and the Search caller `TypeMapperHandler` (Search may not name the Core class, ADR-013 Rule 1), then humaniq, then removal.
  - 8 Dec (or-builder-0): `SaveObject` and `SaveObjects` ask `PropertyAuthorization` too; the SaveObject tests declare a real property rule instead of overriding `hasPropertyAuthorization()` on their Schema doubles. Every Core caller is off the entity methods. Left: the Search caller `TypeMapperHandler`, humaniq, then removal.
  - 8 Dec (or-builder-0): the Search caller `TypeMapperHandler` reads the blocks through Core's `PropertyRbacHandlerInterface::propertyAuthorizations()` (it already held that handler), so no openregister code calls the three deprecated entity methods any more. Left: humaniq, then removal from `Schema` and `SchemaInterface`.
  - 8 Dec (or-builder-0): `ConfigurationValidator` package, step 1: `SchemaConfigurationEntryPathsGoldenTest` pins `hydrate()` and `fromRow()` beside the setter's golden. `fromRow()` does not validate (U01 corrected); next is validating in the Core write path and letting `setConfiguration()` only store.
  - 8 Dec (or-builder-0): `ConfigurationValidator` package, step 2: `setConfiguration()` and `hydrate()` only store the configuration and mark it unchecked; the Core `Db/Schema/ConfigurationCheck` validates it first in `SchemaMapper::insert()`/`update()` and right after hydrate in `createFromArray()`/`updateFromArray()`, against the properties the write leaves, with the outcomes the goldens pin. Callers outside Core use the Kernel contract `SchemaConfigurationCheckInterface`. Kernel to Core 4 -> 3, 20 -> 19 against the order. Left in `Schema`: `validateAuthorization()` (AuthorizationRulesValidator, DeclaredActions) and `PropertyAuthorization` (humaniq, then removal).
  - 8 Dec (or-builder-0): `validateAuthorization()` removed from `Schema` and `SchemaInterface` (no openregister production caller besides `hydrate()`, no fleet caller by GitHub code search). `hydrate()` marks a declared authorization block unchecked and the Core `ConfigurationCheck` validates it after the configuration, in the same write-path places. Kernel to Core 3 -> 1, 19 -> 17 against the order. Left in `Schema`: `PropertyAuthorization` (humaniq's `getPropertiesWithAuthorization()`, then removal).
  - 26 Dec (bb-8): measured on main d80577ea with `modularity_check.py`: 0 references against the order in total, violation degree 0.0018: no reference from Kernel goes upward any more.
- [x] 2.2 Events naming Integrations and Platform classes (`RegisterLeafProvidersEvent`, `ToolRegistrationEvent`, `CircularReferenceException`) carry ids or Kernel contracts

## 3. Core does not refer upward
- [x] 3.1 Core to Processes (317): schema declaration validators and task references through contracts Core defines
  - measured 7 Dec 2026 on main 549b888c with `modularity_check.py`: 23 references against the order in total, violation degree 0.0041 (Kernel to Core 5, Core to Search 13, Core to Compliance 3, Core to Processes 1, Core to Files 1); 22 after this branch (Core to Files 0). Each kept reference, why no allowed move fits yet and what lets it go, is in `remaining/U01.md` to `remaining/U07.md`.
  - 1 left: `Db/Schema/ConfigurationValueRules.php` to `Service/Calendar/CalendarDateDeclarationCheck.php` (U07: goes when `Schema::setConfiguration()` validation moves to the Core write path)
  - 8 Dec (or-builder-2): 0 left. Core defines `Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface`; the Processes `CalendarDateDeclarationCheck` implements it (`refuseUnusable()`, the same refusals as `assertDeclarable()`) and `ProcessesServiceBindings` binds it. `MapperWiring` hands it to `SchemaMapper` (through `SchemaMapperServices`), whose `ConfigurationCheck` threads it through `ConfigurationValidator` and `ConfigurationEntryRules` to `ConfigurationValueRules`, so the write path refuses the same blocks with the same messages (`CalendarDateDeclarationCheckGoldenTest`, `SchemaConfigValidatorsGoldenTest` unchanged fixtures). `modularity_check`: 17 -> 16 references against the order (Core to Processes 0); ADR-013 baseline edge swapped for the Processes side's two edges to the Core contract.
- [x] 3.2 Core to Compliance (244): audit and transfer through Core events
  - 7 Dec, main 549b888c: 3 left, all to `Db/AuditTrail.php`: `Db/AuditTrailMapperInterface.php`, `Service/File/FolderAccessDenial.php`, `Service/Object/SaveObject.php` (U06, U01)
  - 7 Dec (or-p1): `FolderAccessDenial` gone through U06 option (b). `FolderManagementHandler` dispatches the Kernel event `FolderAccessDeniedEvent` (plain values: folder, actor, reason, object uuid, register, schema); the Compliance `FolderAccessDeniedAuditListener` stores the same `folder_access_denied` row with the plain single-row insert and keeps the best-effort warning. 22 -> 21 against the order, violation degree 0.0039. 2 left: `AuditTrailMapperInterface` and `SaveObject` (U01)
  - 26 Dec (bb-8): measured on main d80577ea with `modularity_check.py`: 0 references against the order in total, violation degree 0.0018: no reference from Core to Compliance goes upward any more.
- [x] 3.3 Core to Integrations (236): webhooks and sources through Core events and contracts
- [x] 3.4 Core to Configuration (143), Search (92), Files (60), Platform (57), Notifications (27)
  - 7 Dec, main 549b888c: Configuration, Platform and Notifications 0; Files 0 (the last one, `FolderManagementHandler` to `FileHandlerSupportInterface`, goes with U02's option (b): the handler takes the Core port `FileAccountInterface`, which `FileService` now also implements); Search 13 (the geo endpoints of `ObjectsController` and `GeoServices`, U07; `Service/Aggregation` and `GraphQL/ListAggregations` to `Search/Service/Aggregation`, U03)
  - 26 Dec (bb-8): measured on main d80577ea with `modularity_check.py`: 0 references against the order in total, violation degree 0.0018: no reference from Core to Configuration, Search, Files, Platform and Notifications goes upward any more.

## 4. One direction per pair
- [x] 4.1 Integrations to Processes (82), and the other pairs inside one level
- [x] 4.2 The remaining references to Platform and Configuration from lower areas
- [x] 4.3 Milestone: violation degree at most 0.0375 (entanglement 4.5)
  - violation degree 0.0043 (was 0.0063 in the baseline); the 25 left: Core to Search 13, Kernel to Core 7 (`Db/Schema.php`, U01), Core to Compliance 3 (the `AuditTrail` entity, U06/U08), Core to Processes 1 (`ConfigurationValueRules`, U07), Core to Files 1 (U02). 2.2, 3.3, 4.1 and 4.2 have none left.

## 5. A narrow contract set per area
- [ ] 5.1 Contract set per area in `lib/Kernel/Contracts/<Area>/`, callers outside the area typed against it, starting with Core and Processes
  - 27 Dec (bb-7): Application reaches the Processes listener list through `Listener/ListenerBootstrap.php`, now a small Processes entry; the presence push and notify_push batch aliases moved to the Platform area's `PlatformListenerBindings`. `ListenerRegistrar` (287 lines) leaves the exposed list; exposed code on main 36,298 -> 36,047 lines. `Files/FilesRegistrar.php` (37 lines) already is its area's small entry, so it stays.
- [ ] 5.2 Entities that cross an area passed as ids or Kernel value objects
- [ ] 5.3 Milestone: exposed code at most 4.1% (independence 4.0)
- [ ] 5.4 Milestone: exposed code at most 2.75% (independence 4.5), modularity at least 4.5
  - 5.1, 27 Dec (bb-7): `Files/FilesRegistrar.php` keeps only the entry point Application calls; its binding map and service builders moved to `Files/FilesWiring.php`, inside Files, the way `SearchRegistrar` and `SearchWiring` split. Its exposed code goes from 197 to 12 lines (Files 264 -> 79). The "37 lines" noted for it earlier was the stale size in `scripts/component-map.csv`, not what the check measures.

## 6. Documentation and fleet
- [ ] 6.1 `docs/sig/component-analysis.md` updated with the numbers after each milestone
  - 7 Dec: milestone 4.3 recorded (section 'Mijlpalen van de migratie', main 549b888c); stays open for 5.3 and 5.4
- [ ] 6.2 The scripts and the deptrac recipe in the hydra-gates package (ConductionNL/.github)
- [x] 6.3 Handover note for the fleet in `~/memcap-work/sig/`

## 7. The fleet surface (hydra ADR-119 Decisions 14 and 15)
- [x] 7.1 `tools/sig/fleet_surface.py` and `tools/sig/fleet_checkout.sh`: references from the fleet apps' development branches to OpenRegister classes outside `Contract\` and `Event\`; baseline `tools/sig/fleet-surface-baseline.json` (19 Nov 2026: 6,873 pairs from 19 apps to 433 classes)
- [x] 7.2 Decide the promotion of `Kernel\Contracts\Value\*`: the published `ObjectServiceInterface` names them, and fleet apps hold 2,958 references to `Kernel\` classes
  - decided 6 Dec 2026 (coordinator DECISION 09:53:36Z, delegated by Ruben): the `Kernel\Contracts\Value\*` types stay where they are and count as published contract types from now on. No move, no rename: `ObjectServiceInterface` names them and 2,958 fleet references would break. Conservative and reversible.
- [ ] 7.3 Fleet apps type against the published contract instead of `Service\ObjectService` (1,143 references) and `Db\ObjectEntity` (670)
