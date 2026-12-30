# Tasks: portable flows

## 1. Identity (finding 7)

- [x] 1.1 Migration: `slug` and `configuration` columns on `openregister_flows`, unique index on (organisation, app, slug), index on configuration.
- [x] 1.2 `Flow` entity and field types carry both; `FlowEditableFields` accepts both.
- [x] 1.3 `FlowIdentity`: slugify, requested uuid (malformed or taken is refused), slug settled on every save (requested and taken is refused, derived and taken is numbered).
- [x] 1.4 `FlowService::save()` uses it; `FlowSelection` filters on slug and configuration.
- [x] 1.5 PHPUnit: FlowIdentityTest, FlowServiceIdentityTest.

## 2. Export and import (findings 7, 8, 9)

- [x] 2.1 `FlowPortableDocument`: the portable shape, webhook tokens left out.
- [x] 2.2 `FlowPortability`: export by ids or configuration, preview, import; match by uuid then app and slug; new flows disabled drafts; changed graph on published opens a new draft version; webhook tokens carried over on update.
- [x] 2.3 `FlowTransferController` and routes, administrator only.
- [x] 2.4 PHPUnit: FlowPortabilityTest, FlowTransferControllerTest.
- [x] 2.5 Newman: `openregister-portable-flows`, export in organisation A and import in organisation B, then a changed graph onto the published flow.

## 2b. Flow references by slug

- [x] 2b.1 `FlowReferences`: resolve a uuid or slug in an organisation (holder's app first), `refersTo()` for lists, `asSlugs()` for export.
- [x] 2b.2 Sub-flow step resolves `flowId`/`flow` through it at run time, in the calling flow's organisation.
- [x] 2b.3 Export writes sub-flow and `ignoreWritesFrom` uuids as slugs; the import comparison treats a uuid and its slug as equal.
- [x] 2b.4 `ignoreWritesFrom` matching calls `FlowReferences::refersTo()` (lives in the trigger filter of WP1b, not on main yet). Done as: `FlowTriggerFilter::namesWriter()` resolves each entry through `FlowLocator::resolveFlowReference()`, which is `FlowReferences::resolveFrom()`, the lookup `refersTo()` uses, in the holder flow's organisation. Covered by `FlowTriggerFilterTest` (a slug in `ignoreWritesFrom`).
- [x] 2b.5 PHPUnit: FlowReferencesTest, SubFlowNodeTest.

## 3. UI

- [x] 3.1 `src/modals/flow/ImportFlows.vue`: choose a file, preview per flow (new, changed, unchanged, failed) with the version outcome, import.
- [x] 3.2 Flows page manifest: Import flows header action and Export bulk action, both `adminOnly`.
- [x] 3.3 Jest: ImportFlows.spec.js, flowTransfer.spec.js, flows-page-transfer.spec.js.

## 4. Save semantics (findings 10, 12)

- [x] 4.1 `MagicBulkHandler::upsert()` writes rows per shape (`rowsByShape`).
- [x] 4.2 `SaveObjects::UPDATE_MODE` and `updateMode` in the bulk result; docblocks of saveObjects.
- [x] 4.3 `ObjectEntity::markDroppedProperties()` and `@self.droppedProperties`; `MagicDroppedProperties::forgetOn()` marks the entity.
- [x] 4.4 `BulkDroppedProperties`: warning plus `droppedProperties` per uuid in the bulk result.
- [x] 4.5 PHPUnit: DroppedPropertiesReportedTest.
