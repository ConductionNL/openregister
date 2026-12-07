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
- [ ] 2.1 `Db/Schema`, `Db/Register`, `Db/ObjectEntity`: references to Core, Processes and Configuration replaced by Kernel types or ids (80 + 17 + 7)
  - 7 Dec: `getUpsertKeys()`, `getLinkRoles()`, `getPartyKinds()` and `declaredActionNames()` removed from `Schema` (and the first three from `SchemaInterface`); no openregister or fleet caller (GitHub code search), tests ask the Core helpers. Kernel to Core 7 -> 5: `VocabularyEntries` and `UniqueConstraintEvaluator` gone. Left: `validateAuthorization()` (called by `hydrate()`, so it moves with the `ConfigurationValidator` package), `PropertyAuthorization`, `SchemaGrantEvaluator`; see `remaining/U01.md`.
- [x] 2.2 Events naming Integrations and Platform classes (`RegisterLeafProvidersEvent`, `ToolRegistrationEvent`, `CircularReferenceException`) carry ids or Kernel contracts

## 3. Core does not refer upward
- [ ] 3.1 Core to Processes (317): schema declaration validators and task references through contracts Core defines
- [ ] 3.2 Core to Compliance (244): audit and transfer through Core events
- [x] 3.3 Core to Integrations (236): webhooks and sources through Core events and contracts
- [ ] 3.4 Core to Configuration (143), Search (92), Files (60), Platform (57), Notifications (27)

## 4. One direction per pair
- [x] 4.1 Integrations to Processes (82), and the other pairs inside one level
- [x] 4.2 The remaining references to Platform and Configuration from lower areas
- [x] 4.3 Milestone: violation degree at most 0.0375 (entanglement 4.5)
  - violation degree 0.0043 (was 0.0063 in the baseline); the 25 left: Core to Search 13, Kernel to Core 7 (`Db/Schema.php`, U01), Core to Compliance 3 (the `AuditTrail` entity, U06/U08), Core to Processes 1 (`ConfigurationValueRules`, U07), Core to Files 1 (U02). 2.2, 3.3, 4.1 and 4.2 have none left.

## 5. A narrow contract set per area
- [ ] 5.1 Contract set per area in `lib/Kernel/Contracts/<Area>/`, callers outside the area typed against it, starting with Core and Processes
- [ ] 5.2 Entities that cross an area passed as ids or Kernel value objects
- [ ] 5.3 Milestone: exposed code at most 4.1% (independence 4.0)
- [ ] 5.4 Milestone: exposed code at most 2.75% (independence 4.5), modularity at least 4.5

## 6. Documentation and fleet
- [ ] 6.1 `docs/sig/component-analysis.md` updated with the numbers after each milestone
- [ ] 6.2 The scripts and the deptrac recipe in the hydra-gates package (ConductionNL/.github)
- [x] 6.3 Handover note for the fleet in `~/memcap-work/sig/`

## 7. The fleet surface (hydra ADR-119 Decisions 14 and 15)
- [x] 7.1 `tools/sig/fleet_surface.py` and `tools/sig/fleet_checkout.sh`: references from the fleet apps' development branches to OpenRegister classes outside `Contract\` and `Event\`; baseline `tools/sig/fleet-surface-baseline.json` (19 Nov 2026: 6,873 pairs from 19 apps to 433 classes)
- [ ] 7.2 Decide the promotion of `Kernel\Contracts\Value\*`: the published `ObjectServiceInterface` names them, and fleet apps hold 2,958 references to `Kernel\` classes
- [ ] 7.3 Fleet apps type against the published contract instead of `Service\ObjectService` (1,143 references) and `Db\ObjectEntity` (670)
