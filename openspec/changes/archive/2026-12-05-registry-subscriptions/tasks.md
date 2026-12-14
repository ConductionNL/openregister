# Tasks: registry-subscriptions

## 1. Declaration and state

- [x] 1.1 Validate `x-openregister-registry` at schema save.
      `RegistryAnnotationValidator` (`lib/Service/Registry/`), wired as a
      BLOCKING check (unlike most `x-openregister-*` dialects, which only
      warn) in `SchemaMapper::validateRegistryAnnotation()`. Added to
      `Schema::ANNOTATION_VOCABULARY`, or `setConfiguration()` silently
      drops the key on save — see the vocabulary's own comment history for
      why that check exists.
- [x] 1.2 Subscription state table and `@self.registry` marker.
      Table `openregister_registry_subs`
      (`lib/Migration/Version1Date20260911170000.php`), entity/mapper
      `RegistrySubscription`/`RegistrySubscriptionMapper` (`lib/Db/`).
      `@self.registry` materialised via `ObjectEntity::$registryState` +
      `RenderObject::renderEntity()`, the same "materialise unconditionally
      at the render boundary" pattern as `@self.translationCompleteness`
      and `@self._retention` — looked up only when the schema actually
      declares the annotation, so the common case costs no extra query.

## 2. Endpoints and events

- [x] 2.1 Request and end subscription endpoints, dispatching the events.
      `RegistrySubscriptionController::subscribe()`/`unsubscribe()`
      (`POST`/`DELETE` `/api/objects/{register}/{schema}/{id}/registry-subscription`),
      per-object `update` guard via `PermissionHandler::hasPermission()`.
      Dispatches `RegistrySubscriptionRequestedEvent` /
      `RegistrySubscriptionEndedEvent` (the latter added beyond the
      original design — REQ 2 says "each" action dispatches an event, and
      the spec's own scenario only illustrated the request half).
- [x] 2.2 Inbound update endpoint applying owned properties only, audited
      with the registry as actor.
      `RegistryUpdatesController::update()` (`POST /api/registry/{registry}/updates`),
      `RegistrySubscriptionService::applyInboundUpdate()`. The owned-vs-
      supplied decision is a pure class, `RegistryOwnedPropertyGuard`, so
      it is unit-testable without a database. The "registry as actor" audit
      requirement is met with a SECOND, explicit audit row
      (`AuditTrailMapper::createAuditTrailEntry()`, extended with optional
      `$actorId`/`$actorName` params, backward compatible) alongside
      whatever `ObjectService::saveObject()`'s own ordinary-save-path audit
      records for the connector's actual Nextcloud app-password account —
      see design.md addendum below for why.

## 3. Query

- [x] 3.1 `_registry[state]` and `_registry[updatedBefore]` lenses.
      Built: `lib/Db/MagicMapper/RegistryLens.php` parses the lens and writes
      one EXISTS over `openregister_registry_subs` (plus a NOT EXISTS for
      `none` / a moment alone: an object without a row is `none` and never
      updated), bound on the outer query; `MagicSearchHandler::applyLensAndSearchFilters()`
      applies it, the UNION route is skipped and the raw-SQL builders refuse
      it, an unreadable lens is a 400 (`RegistryLensException`). Unit tests:
      `tests/Unit/Db/MagicMapper/RegistryLensTest.php` (parser, SQL, handler,
      union refusal). The generated SQL is still unverified against a live
      database; the earlier note on that stands:
      ORIGINALLY DEFERRED, deliberately, not silently dropped. The injection point
      exists (`MagicSearchHandler::applyAccessControlFilters()`, beside
      `MagicRbacHandler::applyRbacFilters()` — both build `WHERE`/`EXISTS`
      SQL against the schema's magic table), but wiring a new EXISTS join
      against `openregister_registry_subs` into that hot, heavily-shared
      query path without a live database to verify the generated SQL
      against is not a change to make blind. This is also not what blocks
      dossiq `contacts-domain` task 4.3 (that needs the annotation + state
      + inbound endpoint above, not a list-query filter). Left for a
      follow-up change with DB-backed integration tests.

## 4. Tests

- [x] 4.1 Unit tests for validation and the owned-property guard: real,
      run, and mutation-checked in this session —
      `tests/Unit/Service/Registry/RegistryAnnotationValidatorTest.php` (9
      cases) and `RegistryOwnedPropertyGuardTest.php` (5 cases), both pure
      PHP with no Nextcloud/DB dependency. Lenses excluded (3.1 deferred).
      `tests/Unit/Service/Registry/RegistrySubscriptionServiceTest.php` (10
      cases, mocked collaborators, standard convention for this codebase's
      Service-layer tests) is WRITTEN but could not be EXECUTED in the
      sandbox this change was authored in: it needs `nextcloud/ocp`'s
      classes loaded from a real Nextcloud boot (`../../lib/base.php`),
      which this checkout's location does not provide — confirmed as a
      pre-existing, unmodified-code limitation by running an existing test
      in this repo (`LockHandlerRunLockTest`) and observing the identical
      `Class "OCP\AppFramework\Db\QBMapper" not found` failure. Expected to
      run green under `code-quality.yml`, which boots inside a real
      Nextcloud container.
- [x] 4.2 `tests/e2e/api-direct/registry-subscriptions.spec.ts`: request a
      subscription, post an inbound update, read the changed property and
      the audit actor.
      - 2026-12-05, sandbox Nextcloud 34 on PostgreSQL 16, main 49b2d993: 6 passed.
        A fixture `person` schema declares the annotation in its configuration
        (registry, identity `bsn`, owned `address` and `name`); the admin account
        stands in for the connector's app-password account (design D-3). A new
        person reads `none`, a request makes it `requested`, the connector's
        confirmation makes it `active`, a move changes `address` only, with
        `lastUpdateSource` set and an audit row `registry.update` by
        `registry:<id>`; touching `notes` is 422 naming it and writes nothing;
        `_registry[state]=active` lists the person and `none` lists nothing on
        PostgreSQL, which the lens unit tests could not show; ending makes it
        `ended` and a later update answers 404. Run it with a config that does
        not ignore `api-direct/` (the regression project skips that folder).
