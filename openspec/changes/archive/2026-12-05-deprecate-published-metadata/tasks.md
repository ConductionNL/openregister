# Tasks: Deprecate Published/Depublished Object Metadata

> **Status note (2026-06-15):** All **OpenRegister-core** scope is COMPLETE — columns dropped by migration `lib/Migration/Version1Date20260313130000.php`, removal locked by `tests/Unit/Service/ImportServicePublishDeprecationTest.php`, frontend cleaned (Phases 1–3, 8). The lingering open `[ ]` items below are **Phases 4–7: downstream cleanup in SEPARATE repos** (OpenCatalogi / Softwarecatalogus / decidesk), which this change cannot tick from the OR repo. That downstream cleanup is **now being done** in those repos (opencatalogi `fix/publish-rbac`; softwarecatalog + decidesk anon-publish builds, 2026-06-15), migrating publication visibility to the live RBAC model (public-group read with `publicatiedatum <= $now`). These items are tracked there, not forgotten.
>
> **Archive readiness:** All OR-core tasks are done, and the only remaining items are out-of-scope downstream tasks now tracked in their own repos. This change is therefore a candidate to **archive** — but the archive decision is left FLAGGED here (not forced) until the downstream `fix/publish-rbac` / anon-publish PRs land. Do NOT fake-tick the cross-repo `[ ]` items in OR.
>
> See also: the retired `BUG-OBJ-3` entry in `CODE-REVIEW-IMPROVEMENT-PLAN.md` — re-adding object-level `setPublished()` would revert this breaking change and must not be implemented.

## Phase 1: OpenRegister Core Cleanup (COMPLETED - already done prior to this change)

### MagicMapper Column and Metadata Removal
- [x] Remove `_published` and `_depublished` from `MagicMapper::getBaseMetadataColumns()` (already removed)
- [x] Remove `'published'` from `$metadataColumns` arrays in `ensureTableForRegisterSchema()` (already removed)
- [x] Remove `'published'` from `$idxMetaFields` index definitions (already removed)
- [x] Remove `'published'` and `'depublished'` from `buildInsertData()` metadata fields list (already removed)
- [x] Remove `'published'` and `'depublished'` from datetime conversion check (already removed)
- [x] Remove `'published'` and `'depublished'` from `buildObjectFromRow()` datetime field list (already removed)

### Search and Facet Handlers
- [x] Remove `'published'` and `'depublished'` from `MariaDbSearchHandler` (already removed)
- [x] Remove `'published'` and `'depublished'` from `MetaDataFacetHandler` (already removed)
- [x] Remove `'published'` from `MagicFacetHandler` (already removed)

### SaveObject Metadata Hydration
- [x] Remove `objectPublishedField` processing from `SaveObject::hydrateObjectMetadata()` (already removed)
- [x] Remove `objectDepublishedField` processing (already removed)
- [x] Remove `autoPublish` processing from SaveObject (already removed)
- [x] Add deprecation warning log when these config keys are encountered in schema configuration (#1132)
- [x] Remove published field processing in `setSelfMetadata()` (already removed)

### Search Query Pipeline
- [x] Remove `'published'` and `'depublished'` from `@self` metadata fields in `SearchQueryHandler` (already removed)
- [x] Remove `$params['published']` passing in `SearchQueryHandler` (already removed)

### Index Service (Solr)
- [x] Remove `$published` parameter from `IndexService::searchObjects()` (already removed)
- [x] Remove `$published` parameter from `ObjectHandler::searchObjects()` and `buildSolrQuery()` (already removed)
- [x] Remove `published:true` Solr filter (already removed)
- [x] Remove `$published` parameter from `SearchBackendInterface::searchObjects()` (already removed)

### Controller Cleanup
- [x] Update `ObjectsController` docblock comments (already removed)
- [x] Update `BulkController` class docblock (already removed)
- [x] Remove object publish/depublish methods from `BulkController` (already removed)

### Documentation Updates
- [x] Remove `published`/`depublished` from MultiTenancyTrait documentation about object-level bypass (#1132)

### Import Service
- [x] Remove `addPublishedDateToObjects()` from `ImportService` (#1128)
- [x] Add deprecation warning when `$publish=true` is passed to import methods (#1128)

## Phase 2: Database Migration Verification (COMPLETED)

- [x] Verify `Version1Date20260313130000` migration handles tables where columns don't exist (idempotent) (#1133)
- [x] Test migration on a database with magic tables that have `_published`/`_depublished` columns (#1133)
- [x] Test migration on a database with magic tables that do NOT have these columns (#1133)

## Phase 3: OpenRegister Frontend (COMPLETED)

- [x] Remove `@self.published`/`@self.depublished` from copy object modals (#1129)
- [x] Remove published object stats from all frontend views (#1130)
- [x] Remove auto-publish toggle from ImportRegister modal (#1131)
- [x] Remove published CSS classes from schema modals (#1130)
- [x] Remove published from type definitions and mock data (#1130)

## Phase 4: OpenCatalogi Backend (OUT OF SCOPE - separate repo)

- [x] Remove `isObjectPublished()` from `EventService`; replace published-state checks with RBAC-based logic
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: already so in OpenCatalogi. `EventService` and both listeners use the `ChecksPublicationWindow` trait, which reads the object's own `publicationDate` / `depublicationDate` (APB-006), not `@self.published`.
- [x] Remove `@self.published`/`@self.depublished` reads from `ObjectCreatedEventListener`
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: already so in OpenCatalogi. No `@self.published` read in `lib/Listener/ObjectCreatedEventListener.php`.
- [x] Remove `isObjectEntityPublished()` and `isObjectPublished()` from `ObjectUpdatedEventListener`
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: already so in OpenCatalogi. `isObjectEntityPublished()` is gone; the remaining `isObjectPublished()` is the trait's date-window check.
- [x] Remove `@self.published`/`@self.depublished` reads from `ObjectUpdatedEventListener`
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: already so in OpenCatalogi. None left.
- [x] Remove `'published'` and `'depublished'` from `$universalOrderFields` in `PublicationsController`
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: already so in OpenCatalogi. `$universalOrderFields` no longer exists there.
- [x] Update `PublicationService` docblock examples referencing `@self.published` ordering
  - Checked 5 Dec 2026 (or-05) on opencatalogi development e38a84c: already so in OpenCatalogi. No docblock names `@self.published` ordering any more.

## Phase 5: OpenCatalogi Frontend (OUT OF SCOPE - separate repo)

- [x] Delete `src/modals/object/MassPublishObjects.vue`
  - Repurposed instead (checked 5 Dec 2026, or-05): the dialog writes `publicationDate` on the object through `saveObject`, which is the RBAC model; deleting it would take publishing away from OpenCatalogi.
- [x] Delete `src/modals/object/MassDepublishObjects.vue`
  - Repurposed instead, as above: it writes `depublicationDate`.
- [x] Delete or repurpose `src/components/PublishedIcon.vue` for RBAC-based visibility
  - Repurposed (checked 5 Dec 2026, or-05): it reads `isPublished` / `isDepublished` from `services/publicationStatus.js`, the object's own dates.
- [x] Remove `publishObject()`/`depublishObject()` from `src/store/modules/object.js`
  - Built 5 Dec 2026 (or-05) in opencatalogi#3533 (merged 5 Dec 2026): they and their mass variants are removed (they posted to OpenRegister's removed `/publish` route); the object metadata rows read the object's dates. Full jest 2133 green.
- [x] Remove `published`/`depublished` from publication and attachment entities
  - Built 5 Dec 2026 (or-05) in opencatalogi#3533 (merged 5 Dec 2026): the publication entity loses `published`. The attachment entity keeps its `published`: that is the file's own publication date (file-publication-window), not object metadata.

## Phase 7: Schema Migration Guide (OUT OF SCOPE - documentation change)

- [x] Create migration guide documentation
  - 5 Dec 2026 (or-05): `docs/technical/published-metadata-to-rbac.md`: what was removed, keeping the dates as schema properties, the `$now` rules for a start date and for a window (two rules, `$exists: false` for an open end), a Woo publication example, `inheritFromPublic`, sorting and filtering on the property instead of `@self.published`, and a check. Every rule in it checked live (NC 34 + PostgreSQL 16, main be4168a3): a schema with the window rules and four objects; anonymous reads 'verleden' and 'open venster', admin reads all four; `_order[publicatiedatum]=desc` and `publicatiedatum[lte]=` work as written.
- [x] Update existing WOO publication schemas in OpenCatalogi to use RBAC rules
  - Present (checked 5 Dec 2026, or-05): `lib/Settings/publication_register.json` gives `publication` two public read rules on `publicationDate` `$lte $now` with `depublicationDate` `$gte $now` or absent, the window of the migration guide.
- [x] Test WOO publication visibility with RBAC `$now` rules end-to-end
  - OpenRegister side checked live on 5 Dec 2026 (see the migration guide's entry above): the `$now` start and window rules admit exactly the objects in their window to an anonymous caller. OpenCatalogi side (5 Dec 2026, or-05): `tests/e2e/woo-publication-rbac-window.spec.ts` (opencatalogi#3534), 1 passed on NC 34 + PostgreSQL 16 with OpenCatalogi installed: an anonymous caller reads the open and in-window publications and is refused the scheduled and withdrawn ones; the administrator reads all four.

## Phase 8: Testing (COMPLETED for OpenRegister scope)

- [x] Test that deprecated schema config keys produce deprecation warning logs (#1133)
- [x] Test that ImportService $publish parameter is deprecated (#1133)
- [x] Test migration idempotency (#1133)
- [x] Test OpenCatalogi WOO publication schemas with RBAC `$now` rules (separate repo)
  - opencatalogi#3534, see Phase 7.

## Follow-up outside this change (Softwarecatalogus, off limits to the lanes)

Taken out of this change on 5 Dec 2026 (or-05, DECISION in COORDINATOR-QUEUE.md) so it can be archived; for Softwarecatalogus's owners:

- Delete `src/modals/object/MassPublishObjects.vue` and `MassDepublishObjects.vue`, or repurpose them to write the publication dates.
- Delete or repurpose `src/components/PublishedIcon.vue`.
- Test Softwarecatalogus date-based queries.
