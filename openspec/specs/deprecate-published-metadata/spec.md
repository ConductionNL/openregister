---
title: Deprecate Published/Depublished Object Metadata
status: implemented
type: refactoring
priority: high
---

# Deprecate Published/Depublished Object Metadata

## Purpose


Remove the dedicated `published`/`depublished` object metadata system from OpenRegister. The RBAC `$now` dynamic variable replaces this functionality, allowing publication control via authorization rules rather than dedicated metadata columns. This eliminates a parallel publication-state mechanism that overlapped with — and frequently conflicted with — the existing RBAC time-based access controls.

## Requirements

### Requirement: Remove Object Published Metadata Columns
The magic tables (`oc_or_*`) MUST NOT contain `_published` or `_depublished` columns, and the legacy `openregister_objects` table MUST NOT contain `published` or `depublished` columns. A database migration MUST handle column removal idempotently so re-running the migration on an already-migrated database is a no-op.

#### Scenario: Object CRUD Without Published Metadata
@e2e exclude a storage rule (no `_published`/`_depublished` column written by MagicMapper on object save) with no screen of its own; asserted by PHPUnit
- **GIVEN** the deprecation migration has run
- **WHEN** a new object is created or updated
- **THEN** no `_published` or `_depublished` columns MUST be written
- **AND** the object MUST be saved successfully

### Requirement: Remove Published Metadata from Code
`MagicMapper` MUST NOT define or reference `_published`/`_depublished` columns, `SaveObject` MUST NOT process `objectPublishedField`, `objectDepublishedField`, or `autoPublish` schema configuration, search and facet handlers MUST NOT include published/depublished in metadata field lists, and the Solr index service MUST NOT accept or filter by the `$published` parameter.

#### Scenario: SaveObject ignores deprecated configuration keys
@e2e exclude a PHP service rule (SaveObject ignores `objectPublishedField`/`autoPublish` and emits no published-column SQL) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema configuration containing `objectPublishedField` and `autoPublish`
- **WHEN** an object is saved through `SaveObject`
- **THEN** the deprecated keys MUST be ignored
- **AND** no `_published`/`_depublished` columns MUST be referenced in the resulting SQL

### Requirement: RBAC $now Replacement
`ConditionMatcher::resolveDynamicValue()` MUST resolve `$now` to an ISO 8601 datetime, and `MagicRbacHandler::resolveDynamicValue()` MUST resolve `$now` to a SQL datetime format. Both resolvers MUST support `$now` inside operator expressions such as `{"$lte": "$now"}` and `{"$gte": "$now"}` so authorization rules can express time-based publication windows.

#### Scenario: RBAC Publication Control
@e2e exclude an authorisation rule (`$now` resolved in a `public`-group read rule) exercised by anonymous API callers, with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with authorization rule `{"read": [{"group": "public", "match": {"publicatieDatum": {"$lte": "$now"}}}]}`
- **WHEN** a public user queries objects
- **THEN** only objects with `publicatieDatum` in the past MUST be returned

### Requirement: Backward Compatibility
Schema configuration containing the deprecated object-publishing keys (`objectPublishedField`, `objectDepublishedField`) MUST be ignored without raising an error, and a deprecation warning MUST be logged when these keys are encountered. The `published`/`depublished` fields on the Register and Schema entities are now also removed (anonymous visibility is expressed via RBAC `public`-group rules — see `auth-system`). Nextcloud file publish/depublish operations remain out of scope (handled by Nextcloud share management). The file auto-share behaviour is preserved but **its config key is renamed from `autoPublish` to `autoShare`** — see the dedicated requirement below; `autoPublish` MUST NOT be acted on for any purpose (object publishing or file sharing); when it is seen, a deprecation warning naming `autoShare` MUST be logged.

#### Scenario: Deprecated Config Keys Ignored
@e2e exclude a PHP service rule (deprecated `objectPublishedField` ignored and a deprecation warning logged) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `objectPublishedField` in its configuration
- **WHEN** an object is saved
- **THEN** the config key MUST be ignored
- **AND** a deprecation warning MUST be logged

### Requirement: Migration Guide
The deprecation MUST ship with documentation that explains how to migrate from `objectPublishedField` to RBAC authorization rules using `$now`, including a working example for the most common publication-window pattern.

#### Scenario: Operator follows the migration guide
@e2e exclude a documentation requirement (the `$now` RBAC migration guide) with no screen in the app
- **WHEN** an operator with a schema using `objectPublishedField` consults the migration documentation
- **THEN** the documentation MUST provide a step-by-step replacement using a `$now`-based RBAC rule
- **AND** the example MUST be runnable against the current OpenRegister codebase

### Requirement: REQ-5: The multi-tenancy filter MUST NOT bypass on published state
`MultiTenancyTrait::applyOrganisationFilter()` MUST decide visibility from the organisation column alone and MUST NOT read a `published` or `depublished` column on any entity, including `Register` and `Schema`. The former published/depublished bypass — which widened a query for anonymous callers whenever a Register or Schema was marked published — is removed; anonymous visibility is now governed exclusively by RBAC (`authorization.read` containing `public` on the register/schema entity).

The filter's remaining behaviour MUST be: it is skipped entirely when the caller passes `multiTenancyEnabled = false` or when the `openregister`/`multitenancy` app config declares `enabled: false`; an active organisation MUST match the caller's active organisation together with its parent organisations; an admin MUST see all entities only when `adminOverride` is enabled, and never in SaaS mode; and a caller with no active organisation MUST see `NULL`-organisation rows only when the caller explicitly passes `allowNullOrg`, otherwise the query MUST match nothing.

#### Scenario: No published column is consulted
@e2e exclude a query rule (MultiTenancyTrait SQL never references a `published` column) with no screen of its own; asserted by PHPUnit
- **GIVEN** any register, schema or object query that applies the organisation filter
- **WHEN** the resulting SQL is inspected
- **THEN** it MUST NOT reference a `published` or `depublished` column
- **AND** visibility MUST be decided by the organisation column and RBAC alone

#### Scenario: A published register is not anonymously visible by that fact alone
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a register whose legacy `published` field is set but whose RBAC `authorization.read` does not contain `public`
- **WHEN** an anonymous caller lists registers
- **THEN** the register MUST NOT be returned

#### Scenario: No active organisation blocks results unless null-org is permitted
@e2e exclude a query rule (MultiTenancyTrait `allowNullOrg` handling for a caller with no active organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller with no active organisation
- **WHEN** the filter is applied without `allowNullOrg`
- **THEN** the query MUST match nothing
- **AND** with `allowNullOrg` it MUST match only rows whose organisation is `NULL`

### Requirement: Remove Register and Schema Published Entity Columns
The `oc_openregister_registers` and `oc_openregister_schemas` tables MUST NOT contain `published` or `depublished` columns, and the `Register` and `Schema` entities MUST NOT define `$published`/`$depublished` properties, getters, or setters. The `RegisterMapper` and `SchemaMapper` MUST NOT accept a `$published` filter parameter, `RegistersController`/`SchemasController` MUST NOT contain an `isPublishedEntity()` gate, and `MultiTenancyTrait` MUST NOT contain a published-bypass branch. A database migration MUST drop these columns and their indexes (`*_published_idx` and related) idempotently so re-running it on an already-migrated database is a no-op.

#### Scenario: Register/Schema CRUD without published columns
@e2e exclude a storage rule (Register/Schema persistence without `published`/`depublished` columns) with no screen of its own; asserted by PHPUnit
- **GIVEN** the column-removal migration has run
- **WHEN** a register or schema is created, read, updated, or deleted
- **THEN** no `published`/`depublished` columns MUST be referenced in the resulting SQL
- **AND** the entity MUST be persisted and serialised successfully without those fields

#### Scenario: Anonymous Register/Schema visibility uses RBAC, not columns
- **GIVEN** the published columns have been removed
- **AND** a register has an authorization rule granting the `public` group `read`
- **WHEN** an anonymous caller lists or shows that register
- **THEN** visibility MUST be decided by RBAC rule evaluation (see `auth-system`), not by a `published` column
- @e2e exclude covered by tests/Unit/Controller/RegistersControllerTest.php::testIndexAnonymousFiltersUnpublishedRegisters, ::testShowAnonymousUnpublishedRegisterReturns401, ::testShowAnonymousPublishedRegisterReturns200 and the same three in tests/Unit/Controller/SchemasControllerTest.php (phpunit; an anonymous list or show is decided by the `public` read rule in the authorization block)

### Requirement: Register/Schema Published-Column to RBAC Migration Path
Removal of the Register/Schema `published`/`depublished` columns is a BREAKING change for instances that relied on those columns to expose definitions to anonymous callers. The change MUST ship a documented migration path that lets operators preserve existing anonymous visibility by re-expressing it as an RBAC authorization rule granting the `public` group `read` (optionally time-windowed via `publicatiedatum`/`$now`). Anonymous read access MUST NOT silently break: the documentation MUST state that any register/schema previously published (had `published` set, `depublished` null) requires a `public`-group `read` rule to remain anonymously visible after the migration.

#### Scenario: Operator preserves anonymous visibility after column removal
@e2e exclude a documentation requirement plus an anonymous HTTP contract (200 on GET /api/registers/{id}) with no screen of its own
- **GIVEN** a register that was anonymously visible via the legacy `published` column
- **WHEN** the operator follows the migration documentation
- **THEN** the documentation MUST instruct the operator to add an authorization rule `{"read": [{"group": "public"}]}` (or a `publicatiedatum`/`$now` time-window) to that register
- **AND** after applying the rule, anonymous `GET /api/registers/{id}` MUST return HTTP 200 as before

### Requirement: File auto-share config key renamed from autoPublish to autoShare
The file auto-share behaviour (auto-creating a Nextcloud share link for a file uploaded as an object property value) is preserved, but its configuration key MUST be renamed from the ambiguous `autoPublish` to the clearly file-scoped `autoShare`. `FilePropertyHandler` MUST read `autoShare` (at the property level, falling back to the schema-level `autoShare`) to decide whether to share an uploaded file. `autoPublish` MUST NOT be acted on: not as an object-publishing key and not as a file-share fallback. The only remaining use of the legacy key is detecting it to log the deprecation warning below. This is a BREAKING config rename: schemas/properties that used `autoPublish` to auto-share files MUST be migrated to `autoShare`, and the change MUST ship documentation describing the manual migration (consistent with the manual operator-migration approach used for the published-column removal). When a legacy `autoPublish` key is encountered it MUST be ignored (no auto-share) and a deprecation warning MUST be logged so operators can find and migrate it. The schema-editor file-config UI MUST expose the toggle under the `autoShare` name.

#### Scenario: New autoShare key auto-creates the file share
@e2e exclude no screen exists yet for the `autoShare` toggle in the schema-property file configuration; FilePropertyHandler share request asserted by PHPUnit
- **GIVEN** a schema/property whose file configuration sets `autoShare: true`
- **WHEN** a file is attached to an object through that property
- **THEN** `FilePropertyHandler` MUST request a Nextcloud share link for the uploaded file (`share: true`)
- **AND** the behaviour MUST be independent of the removed object/register/schema publishing

#### Scenario: Legacy autoPublish key is ignored and logged
@e2e exclude no screen exists yet for setting file `autoPublish`/`autoShare` config, and the deprecation warning is a log entry; asserted by PHPUnit
- **GIVEN** a schema/property whose file configuration still sets `autoPublish: true` and no `autoShare`
- **WHEN** a file is attached to an object through that property
- **THEN** the file MUST NOT be auto-shared (the legacy key is ignored)
- **AND** a deprecation warning naming `autoPublish` → `autoShare` MUST be logged

#### Scenario: autoShare default is no auto-share
@e2e exclude no screen exists yet for the `autoShare` toggle in the schema-property file configuration; FilePropertyHandler default asserted by PHPUnit
- **GIVEN** a schema/property whose file configuration sets neither `autoShare` nor `autoPublish`
- **WHEN** a file is attached to an object through that property
- **THEN** the file MUST NOT be auto-shared
