---
status: done
retrofit_extensions:
  - REQ-005
---

# Tenant Lifecycle

## Purpose

Define the provisioning, suspension, and deprovisioning workflow for tenant organisations in a SaaS multi-tenant OpenRegister deployment. Each tenant maps to an Organisation entity with a lifecycle state machine that governs API access, data retention, and administrative operations.

**Source**: SaaS deployment requirements; BIO/ISO 27001 tenant management; 67% of government tenders require demonstrable tenant isolation with controlled provisioning.

## Requirements

### Requirement: Organisation entities MUST have a lifecycle status field with defined state transitions
The Organisation entity MUST include a `status` field representing the tenant lifecycle state. Valid states are: `provisioning`, `active`, `suspended`, `deprovisioning`, `archived`, `retained`. State transitions MUST follow the defined state machine and MUST be enforced at the service layer.

#### Scenario: New organisation starts in provisioning state
@e2e exclude a server-side rule (a new organisation stored as provisioning with provisionedAt, its scoped API blocked until active) with no screen of its own; asserted by PHPUnit
- **WHEN** an administrator creates a new Organisation via the API with `name: "Gemeente Utrecht"`
- **THEN** the Organisation MUST be created with `status: "provisioning"`
- **AND** the Organisation MUST have a `provisionedAt` timestamp set to the current time
- **AND** the Organisation MUST NOT be accessible for regular API operations until status transitions to `active`

#### Scenario: Organisation transitions from provisioning to active
@e2e exclude a background provisioning workflow (provisioning to active, OrganisationActivatedEvent dispatched) with no screen of its own; asserted by PHPUnit
- **WHEN** the provisioning workflow completes (default schemas, groups, and configuration created)
- **THEN** the Organisation status MUST transition to `active`
- **AND** an `OrganisationActivatedEvent` MUST be dispatched
- **AND** the Organisation MUST become accessible for all API operations

#### Scenario: Active organisation can be suspended
- **WHEN** an administrator suspends an active Organisation via `PUT /api/organisations/{uuid}/suspend`
- **THEN** the Organisation status MUST transition to `suspended`
- **AND** a `suspendedAt` timestamp MUST be set
- **AND** all API requests scoped to this Organisation MUST return HTTP 403 with message "Organisation is suspended"
- **AND** an `OrganisationSuspendedEvent` MUST be dispatched
- @e2e exclude covered in part by tests/Unit/Service/TenantLifecycleServiceTest.php::testSuspendSetsStatusAndTimestamp (phpunit; status suspended, suspendedAt set), tests/Unit/Controller/OrganisationControllerLifecycleDispatchTest.php::testSuspendAnswersTheSuspendedOrganisation (phpunit; the suspend route hands the organisation to the suspend step and answers it) and tests/Unit/Middleware/AccessMiddlewareGoldenTest.php::testTenantRefusesTheseStatuses (phpunit; case 'suspended': a request is refused with "Organisation is suspended"). Not asserted: an `OrganisationSuspendedEvent`, which the code does not dispatch (the suspension is recorded through the status auditor instead)

#### Scenario: Suspended organisation can be reactivated
- **WHEN** an administrator reactivates a suspended Organisation via `PUT /api/organisations/{uuid}/activate`
- **THEN** the Organisation status MUST transition to `active`
- **AND** the `suspendedAt` field MUST be cleared
- **AND** all API operations MUST resume normally
- @e2e exclude covered by tests/Unit/Controller/OrganisationControllerLifecycleDispatchTest.php::testActivatingASuspendedOrganisationReactivatesIt (phpunit; PUT .../activate on a suspended organisation reactivates it), tests/Unit/Service/TenantLifecycleServiceTest.php::testReactivateClearsSuspendedAt (phpunit; status active, suspendedAt null) and tests/Unit/Middleware/AccessMiddlewareGoldenTest.php::testTenantAllowsThese (phpunit; case 'active': requests pass again)

#### Scenario: Organisation deprovisioning initiates graceful teardown
- **WHEN** an administrator initiates deprovisioning via `PUT /api/organisations/{uuid}/deprovision`
- **THEN** the Organisation status MUST transition to `deprovisioning`
- **AND** an automatic configuration export MUST be created as a backup
- **AND** all API requests MUST return HTTP 403 with message "Organisation is being deprovisioned"
- **AND** an `OrganisationDeprovisioningEvent` MUST be dispatched
- @e2e exclude covered in part by tests/Unit/Service/TenantLifecycleServiceTest.php::testDeprovisionSetsStatusAndTimestamp (phpunit; status deprovisioning, deprovisionedAt set), tests/Unit/Controller/OrganisationControllerLifecycleDispatchTest.php::testDeprovisionAnswersTheDeprovisioningOrganisation (phpunit; the deprovision route hands the organisation to the deprovision step and answers it) and tests/Unit/Middleware/AccessMiddlewareGoldenTest.php::testTenantRefusesTheseStatuses (phpunit; case 'deprovisioning': a request is refused with "Organisation is being deprovisioned"). Not asserted: the automatic configuration export and an `OrganisationDeprovisioningEvent`, which the code does not do (the transition is recorded through the status auditor)

#### Scenario: Invalid state transitions MUST be rejected
@e2e exclude an HTTP contract (409 with current status and valid transitions on PUT /api/organisations/{uuid}/activate of an archived organisation) with no screen of its own, as the usage panel offers no action on an archived organisation; asserted by PHPUnit
- **WHEN** an administrator attempts to transition an `archived` Organisation to `active`
- **THEN** the API MUST return HTTP 409 Conflict
- **AND** the response MUST include the current status and valid transitions

### Requirement: Tenant provisioning MUST create default resources automatically
When an Organisation transitions from `provisioning` to `active`, the system MUST automatically create the configured default resources for the tenant.

#### Scenario: Provisioning creates default configuration
@e2e exclude a background provisioning step (slug-prefixed Nextcloud groups, admin-group assignment and default RBAC created on activation) with no screen of its own; asserted by PHPUnit
- **WHEN** Organisation "Gemeente Utrecht" completes provisioning
- **THEN** the system MUST create default Nextcloud groups prefixed with the organisation slug (e.g., `gemeente-utrecht-admin`, `gemeente-utrecht-users`)
- **AND** the system MUST assign the creating user to the organisation's admin group
- **AND** the system MUST set the organisation's `authorization` with default RBAC rules

#### Scenario: Provisioning failure rolls back partial resources
@e2e exclude a background provisioning failure (organisation stays provisioning, partial resources kept, error logged) with no screen of its own; asserted by PHPUnit
- **WHEN** provisioning fails partway through (e.g., group creation fails)
- **THEN** the Organisation MUST remain in `provisioning` state
- **AND** any successfully created resources MUST be preserved for retry
- **AND** an error event MUST be logged with details of the failure

### Requirement: Deprovisioned organisations MUST transition to archived with data retention
After deprovisioning completes, the Organisation MUST transition to `archived` state with configurable data retention.

#### Scenario: Deprovisioning completes and archives the organisation
@e2e exclude a background job (deprovisioning completes: objects soft-deleted, status archived, OrganisationArchivedEvent dispatched) with no screen of its own; asserted by PHPUnit
- **WHEN** the deprovisioning background job completes for Organisation "Gemeente Utrecht"
- **THEN** all objects belonging to the Organisation MUST be soft-deleted (marked as deleted, not physically removed)
- **AND** the Organisation status MUST transition to `archived`
- **AND** the configuration export backup MUST be retained
- **AND** an `OrganisationArchivedEvent` MUST be dispatched

#### Scenario: Archived organisation data is purged after retention period
@e2e exclude a background job (TenantPurgeJob permanently deletes an archived organisation after its retention period, with an audit entry) with no screen of its own; asserted by PHPUnit
- **WHEN** an archived Organisation has exceeded the configured retention period (default: 90 days)
- **THEN** a background job MUST permanently delete all objects, schemas, and configuration for that Organisation
- **AND** the Organisation entity itself MUST be permanently deleted
- **AND** an audit trail entry MUST be created recording the permanent deletion

### Requirement: A terminated organisation MUST be able to keep its data in the retained state
An organisation whose tenancy ended can carry a legal duty to keep its records, often for a fixed period. The lifecycle MUST offer a terminal `retained` state for it: access is blocked as for `suspended`, and nothing is deleted. `retained` MUST be enterable from `active` and `suspended` only, the same two states `deprovisioning` is entered from, so an operator ending a tenancy chooses between deleting it and keeping it. There MUST be no transition from `retained` back to `active`. The one transition out of `retained` MUST be to `deprovisioning`, taken on purpose when the retention period is over, so the data leaves through the same deletion path and grace period as every other organisation. No background job may select a `retained` organisation, and `TenantPurgeJob` MUST NOT delete one.

#### Scenario: An active organisation is retained
@e2e exclude no screen exists yet for retaining an organisation (PUT /api/organisations/{uuid}/retain; the usage panel offers no Retain action); asserted by PHPUnit
- **WHEN** an administrator retains an active Organisation via `PUT /api/organisations/{uuid}/retain`
- **THEN** the Organisation status MUST transition to `retained`
- **AND** a `retainedAt` timestamp MUST be set, marking the start of its retention period
- **AND** `deprovisionedAt` MUST NOT be set, because the purge job measures its deletion window from it

#### Scenario: A suspended organisation is retained
@e2e exclude no screen exists yet for retaining an organisation (the usage panel offers no Retain action on a suspended organisation); asserted by PHPUnit
- **WHEN** an administrator retains a suspended Organisation
- **THEN** the Organisation status MUST transition to `retained`

#### Scenario: A retained organisation has its API access blocked
@e2e exclude an HTTP contract (403 with status retained from the middleware on API requests scoped to a retained organisation) with no screen of its own; asserted by PHPUnit
- **WHEN** an API request is scoped to an Organisation with `status: "retained"`
- **THEN** the middleware MUST return HTTP 403 Forbidden
- **AND** the response MUST include `{"error": "Organisation access has ended and its data is retained", "status": "retained"}`

#### Scenario: A retained organisation cannot be reactivated
@e2e exclude an HTTP contract (409 on PUT /api/organisations/{uuid}/activate of a retained organisation) with no screen of its own, as the usage panel offers only Remove on it; asserted by PHPUnit
- **WHEN** an administrator attempts to transition a `retained` Organisation to `active`
- **THEN** the API MUST return HTTP 409 Conflict

#### Scenario: Retention ends through deprovisioning
- **WHEN** an administrator deprovisions a `retained` Organisation after its retention period
- **THEN** the Organisation status MUST transition to `deprovisioning` and `deprovisionedAt` MUST be set
- **AND** it MUST then follow the ordinary path to `archived` and, after the retention window, to purge
- @e2e exclude a state transition with no screen of its own; asserted by phpunit:Service\TenantLifecycleServiceTest::testDeprovisioningARetainedOrganisationStartsTheDeletionClock (status, `deprovisionedAt`, the retention start kept), ::testValidTransitions (deprovisioning to archived) and ::testOnlyTheArchivedStateIsPurgeable

#### Scenario: The purge job never deletes a retained organisation
@e2e exclude a background job rule (TenantPurgeJob never deletes a retained organisation or its usage records) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `retained` Organisation, even one carrying a `deprovisionedAt` older than the retention window
- **WHEN** `TenantPurgeJob` runs, including when its status filter is not applied
- **THEN** the Organisation MUST NOT be deleted
- **AND** its usage records MUST NOT be deleted

### Requirement: A purge MUST touch only the organisation it purges
When `TenantPurgeJob` permanently deletes an archived Organisation, every delete it issues MUST be scoped to that Organisation. The usage records of every other Organisation MUST survive, whatever their period. An Organisation without a uuid MUST be skipped, because a delete that cannot name its Organisation cannot be scoped.

#### Scenario: Purging one organisation leaves another's usage records intact
@e2e exclude a background job rule (TenantPurgeJob scopes every delete to the purged organisation, leaving other usage records) with no screen of its own; asserted by PHPUnit
- **GIVEN** usage records for an archived Organisation past its retention window and for a second, active Organisation
- **WHEN** `TenantPurgeJob` runs
- **THEN** the archived Organisation and its usage records MUST be deleted
- **AND** every usage record of the second Organisation MUST still exist

#### Scenario: An organisation without a uuid is not purged
@e2e exclude a background job rule (TenantPurgeJob skips an archived organisation without a uuid) with no screen of its own; asserted by PHPUnit
- **GIVEN** an archived Organisation past its retention window with no uuid
- **WHEN** `TenantPurgeJob` runs
- **THEN** no usage record MUST be deleted and the Organisation MUST NOT be deleted

### Requirement: Database migration MUST add lifecycle fields to Organisation entity
The migration MUST add the required fields to support tenant lifecycle management.

#### Scenario: Migration adds status and timestamp fields
@e2e exclude a migration rule (Version1Date20260322000000 adds status and lifecycle timestamp columns, existing rows active, reversible) with no screen of its own; asserted by PHPUnit
- **WHEN** the database migration `Version1Date20260322000000` runs
- **THEN** the `openregister_organisations` table MUST have columns added: `status` (varchar(20), default 'active'), `provisioned_at` (datetime, nullable), `suspended_at` (datetime, nullable), `deprovisioned_at` (datetime, nullable)
- **AND** all existing organisations MUST have `status` set to `active`
- **AND** the migration MUST be reversible (columns can be dropped without data loss)

### REQ-005: The system MUST validate OTAP environment values and enforce unidirectional promotion order

The `TenantLifecycleService` MUST expose utility methods for validating OTAP (Development, Test, Acceptance, Production) environments in multi-environment SaaS deployments. Validation MUST confirm that a given environment name is one of the four recognised OTAP stages, and that promotions only flow in the canonical upward direction (development → test → acceptance → production). Reverse promotions or same-environment promotions MUST be rejected.

#### Scenario: Valid OTAP environment names are accepted
@e2e exclude a PHP service call (TenantLifecycleService::isValidEnvironment) with no screen of its own; asserted by PHPUnit
- **GIVEN** the system knows four OTAP stages: `development`, `test`, `acceptance`, `production`
- **WHEN** `isValidEnvironment("acceptance")` is called
- **THEN** the method MUST return `true`
- **AND** `isValidEnvironment("staging")` MUST return `false`
- **AND** `isValidEnvironment("")` MUST return `false`

#### Scenario: Unidirectional promotion is enforced
@e2e exclude a PHP service call (TenantLifecycleService::isValidPromotionOrder upward-only order) with no screen of its own; asserted by PHPUnit
- **GIVEN** OTAP order is development (0) < test (1) < acceptance (2) < production (3)
- **WHEN** `isValidPromotionOrder("test", "acceptance")` is called
- **THEN** the method MUST return `true` (upward promotion)
- **AND** `isValidPromotionOrder("production", "test")` MUST return `false` (reverse — not allowed)
- **AND** `isValidPromotionOrder("test", "test")` MUST return `false` (same-stage — not allowed)

#### Scenario: Invalid environment names are rejected in promotion checks
@e2e exclude a PHP service call (TenantLifecycleService::isValidPromotionOrder with an unknown environment) with no screen of its own; asserted by PHPUnit
- **GIVEN** an unknown environment string (e.g. `"staging"`) is passed as source or target
- **WHEN** `isValidPromotionOrder("staging", "production")` is called
- **THEN** the method MUST return `false`

### Requirement: Organisation and multitenancy configuration API
The system SHALL expose an admin-gated API for reading and writing organisation settings
and multitenancy configuration that govern tenant isolation. `ConfigurationSettingsController`
provides `getOrganisationSettings`/`updateOrganisationSettings` (delegating to
`SettingsService::getOrganisationSettingsOnly()` / `updateOrganisationSettingsOnly()`) and
`getMultitenancySettings`/`updateMultitenancySettings` (delegating to
`getMultitenancySettingsOnly()` / `updateMultitenancySettingsOnly()`). All four return HTTP
500 with an `error` field on service failure.

#### Scenario: Read multitenancy settings
- **WHEN** `getMultitenancySettings` is called
- **THEN** it MUST return the multitenancy settings from `SettingsService::getMultitenancySettingsOnly()`
- @e2e exclude an HTTP route with no screen of its own; asserted by phpunit:Controller\Settings\ConfigurationSettingsControllerTest::testGetSettingsSuccess with data set "multitenancy" (200 with exactly what SettingsService::getMultitenancySettingsOnly() returned)

#### Scenario: Update organisation settings
- **GIVEN** an admin posts updated organisation defaults
- **WHEN** `updateOrganisationSettings` runs
- **THEN** it MUST persist them via `SettingsService::updateOrganisationSettingsOnly()` and return the result
- @e2e exclude covered by tests/Unit/Service/SettingsServiceTest.php::testUpdateOrganisationSettingsOnly (phpunit)

### Requirement: OrganisationService MUST resolve per-user organisation membership and active context

`OrganisationService` MUST provide the runtime membership-resolution layer that sits
beneath the tenant provisioning state machine. The system MUST always guarantee a user
has at least one organisation: a user with no memberships MUST be auto-added to the
default organisation, which MUST itself be auto-created on first demand. Every user MUST
have an active organisation; when none is explicitly set the system MUST auto-select the
oldest organisation the user belongs to, falling back to the default organisation. Joining
and leaving MUST be guarded — a user MUST NOT be able to leave their last organisation, and
setting an active organisation the user does not belong to MUST be rejected.

#### Scenario: User with no organisations is added to the default
@e2e exclude a PHP service call (OrganisationService::getUserOrganisations adds a user without memberships to the default organisation) with no screen of its own; asserted by PHPUnit
- **WHEN** `getUserOrganisations()` is called for a user with no memberships
- **THEN** the default organisation MUST be ensured (created if absent) and the user added to it
- **AND** the returned list MUST contain that default organisation

#### Scenario: Active organisation auto-selects the oldest membership
@e2e exclude a PHP service call (OrganisationService::getActiveOrganisation auto-selects the oldest membership, else the default) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user with two organisations and no explicitly-set active organisation
- **WHEN** `getActiveOrganisation()` resolves from the database
- **THEN** the oldest organisation (by created date) MUST be selected and persisted as active
- **AND** when the user belongs to none, the default organisation MUST be used as the fallback

#### Scenario: Setting an active organisation requires membership
@e2e exclude a PHP service call (OrganisationService::setActiveOrganisation refuses a non-member or unknown uuid, persists to user config) with no screen of its own; asserted by PHPUnit
- **WHEN** `setActiveOrganisation($uuid)` is called
- **THEN** an organisation the user does not belong to MUST raise an exception
- **AND** a non-existent organisation UUID MUST raise an exception
- **AND** on success the choice MUST be persisted to user config so it survives across sessions

#### Scenario: Leaving the last organisation is forbidden
@e2e exclude a PHP service guard (OrganisationService::leaveOrganisation refuses the last organisation) with no screen of its own, as the page hides Leave on a user's only organisation; asserted by PHPUnit
- **WHEN** `leaveOrganisation($uuid)` would remove the user's only remaining organisation
- **THEN** an exception MUST be raised preventing the user from being orphaned
- **AND** when the left organisation was the active one, the active selection MUST be cleared and re-resolved

#### Scenario: Admin users bypass membership for access checks
@e2e exclude a PHP service call (OrganisationService::hasAccessToOrganisation grants admin-group users access without membership) with no screen of its own; asserted by PHPUnit
- **WHEN** `hasAccessToOrganisation($uuid)` is called for a user in the `admin` group
- **THEN** access MUST be granted regardless of explicit membership
- **AND** for non-admin users access MUST require explicit membership

#### Scenario: Active-organisation resolution includes the parent chain
@e2e exclude a PHP service call (OrganisationService::getUserActiveOrganisations returns the active uuid plus its parent chain) with no screen of its own; asserted by PHPUnit
- **WHEN** `getUserActiveOrganisations()` is called with a hierarchical organisation active
- **THEN** the result MUST contain the active organisation UUID followed by every ancestor UUID resolved via the parent chain
- **AND** this list is what multi-tenancy query filtering uses to grant children visibility of parent resources

#### Scenario: Creating an organisation never takes over the organisation holding its slug
@e2e exclude a PHP service and storage rule (createOrganisation refuses a taken slug with 409 and never updates the holder; OrganisationMapper::save inserts only) with no screen of its own; asserted by PHPUnit
- **WHEN** `createOrganisation($name, ...)` produces a slug that another organisation already holds
- **THEN** the create MUST be refused with an `OrganisationSlugConflictException`, and `POST /api/organisations` MUST answer 409
- **AND** the organisation holding the slug MUST keep its owner, members, authorization and uuid; a requested uuid MUST NOT be written onto it
- **AND** `OrganisationMapper::save()` on an organisation without an id MUST insert or fail, never update an existing row, also when the unique index rejects a slug taken after the check
- **AND** when the auto-generated default organisation's slug is taken, the organisation holding it MUST be used as the default unchanged
- **AND** a newly-created organisation MUST seed the `admin` group into its RBAC authorization and add all admin-group users as members

### Requirement: Active and default organisation lookups MUST be cached with bounded staleness

`OrganisationService` MUST cache organisation lookups to keep RBAC-path resolution cheap.
The active organisation MUST be cached in the session (per user) and the default
organisation in static (cross-instance) memory, both with a 15-minute TTL. Cached
organisations MUST be stored as plain arrays and reconstructed into `Organisation` entities
on read to avoid serialization issues. The cache MUST self-invalidate when the underlying
membership becomes stale: a cached active organisation the user no longer belongs to, or
that no longer exists, MUST be cleared and re-resolved.

#### Scenario: Active organisation is served from session cache within TTL
@e2e exclude a PHP service call (OrganisationService::getActiveOrganisation serves the session-cached organisation within its 15-minute TTL) with no screen of its own; asserted by PHPUnit
- **GIVEN** an active organisation cached less than 15 minutes ago
- **WHEN** `getActiveOrganisation()` is called
- **THEN** the organisation MUST be reconstructed from the cached array without a database query

#### Scenario: Stale active-organisation membership is invalidated
@e2e exclude a server-side rule (a stale persisted active-organisation uuid clears user config and session cache, then falls back) with no screen of its own; asserted by PHPUnit
- **GIVEN** a persisted active organisation UUID the user no longer belongs to
- **WHEN** the active organisation is resolved from the database
- **THEN** the stale user-config value and session cache MUST be cleared
- **AND** resolution MUST continue to the oldest-membership / default fallback

#### Scenario: Switching the active organisation clears and re-primes the cache
@e2e exclude a PHP service call (OrganisationService::setActiveOrganisation clears and re-primes the session cache) with no screen of its own; asserted by PHPUnit
- **WHEN** `setActiveOrganisation($uuid)` succeeds
- **THEN** the prior session caches MUST be removed and the new active organisation cached immediately

#### Scenario: Cache reconstruction round-trips DateTime fields
@e2e exclude a PHP service call (OrganisationService::reconstructOrganisationFromCache parses ISO strings back into DateTime) with no screen of its own; asserted by PHPUnit
- **GIVEN** a cached organisation whose `created`/`updated` were stored as ISO strings
- **WHEN** `reconstructOrganisationFromCache()` runs
- **THEN** the string timestamps MUST be parsed back into `DateTime` instances on the rebuilt entity

### Requirement: An organisation's lifecycle is on the audit trail

Every change of an organisation's status through TenantLifecycleService (suspend, reactivate, deprovision, retain,
archive) SHALL write one sealed audit-trail entry with action `organisation.status_changed`, `object_uuid` the
organisation's uuid, the acting user, and `changed.status` holding the old and new status. An edit through
`PUT/PATCH /api/organisations/{uuid}` that changes the name, description or slug SHALL write one entry with action
`organisation.updated` holding the changed fields. A refused transition SHALL write nothing, and a failure to write the
entry SHALL NOT fail the change.

#### Scenario: Suspend an organisation

- **GIVEN** an active organisation
- **WHEN** an administrator suspends it
- **THEN** `GET /api/audit-trails?object_uuid={uuid}` lists an `organisation.status_changed` entry from active to
  suspended, with the administrator as its user
- @e2e exclude the entry is read over the audit-trail API, not a screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\OrganisationLifecycleAuditTest::testEachTransitionWritesOneEntry

### Requirement: Only an administrator or the organisation's administrator changes an organisation

`PUT` and `PATCH /api/organisations/{uuid}` SHALL answer 403 to a caller who is neither a Nextcloud administrator nor
the organisation's administrator (its owner), before anything is written, with a message saying members can read the
organisation. A Nextcloud administrator and the organisation's administrator SHALL be able to change its name and
description.
They SHALL also be able to set its identity facet (ADR-022 §3): `summary`, `oin`, `tooi`, `rsin`, `kvk`, `legalName`,
`pki`, `image` and `contactEmail`. A key that is present is written trimmed, `null` or a blank value clears it, a key
that is absent is left alone and a non-scalar value is skipped. DiWoo publishing needs the organisation's TOOI URI,
which before this the update ignored (b-opencatalogi, 28 November 2026).

#### Scenario: The organisation's administrator sets the TOOI URI
@e2e exclude no screen exists yet for an organisation's identity facet (TOOI URI via PATCH /api/organisations/{uuid}); asserted by PHPUnit

- **GIVEN** Marieke, the owner of "Gemeente Waterland"
- **WHEN** she sends `PATCH /api/organisations/{uuid}` with `tooi: "https://identifier.overheid.nl/tooi/id/gemeente/gm0852"`
- **THEN** the answer is 200 and the organisation carries that TOOI URI, its other identifiers unchanged

#### Scenario: A member renames the organisation
@e2e exclude an HTTP contract (403 on PUT /api/organisations/{uuid} from a member who is not the owner) with no screen of its own, as the page hides Edit from such a member; asserted by PHPUnit

- **GIVEN** Pieter, a member but not the owner of "Gemeente Waterland"
- **WHEN** he sends a new name
- **THEN** the answer is 403 and the name is unchanged

#### Scenario: The organisation's administrator renames it

- **GIVEN** Marieke, the owner of "Gemeente Waterland"
- **WHEN** she sends a new name
- **THEN** the answer is 200 and the organisation carries the new name
- @e2e exclude covered by tests/Unit/Controller/OrganisationUpdateRoleTest.php::testTheOrganisationsAdministratorMayChangeIt (phpunit)

### Requirement: Membership and parents take a right on the organisation they open

Membership and a parent both open an organisation's data: a member reads and writes it, and a child organisation reads
its parents' data. `POST /api/organisations/{uuid}/join` SHALL therefore answer 403, before anything is written, unless
the caller is a Nextcloud administrator or the organisation's owner, also when the caller adds themselves. Leaving an
organisation yourself SHALL stay self-service; removing another user takes the same right as adding one.
`PUT` and `PATCH /api/organisations/{uuid}` SHALL answer 403 to a `parent` naming an organisation the caller neither
administers as a Nextcloud administrator nor owns, and leave the parent unchanged. Clearing the parent needs no such
right.

#### Scenario: A user joins an organisation they hold no right on

- **GIVEN** Pieter, who is neither an administrator nor the owner of "Gemeente Waterland"
- **WHEN** he sends `POST /api/organisations/{uuid}/join` for "Gemeente Waterland"
- **THEN** the answer is 403 and he is not a member
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\OrganisationControllerTest::testAUserWithoutTheRightCannotJoinThemselves

#### Scenario: The owner adds a member

- **GIVEN** Marieke, the owner of "Gemeente Waterland"
- **WHEN** she sends `POST /api/organisations/{uuid}/join` with `userId: "pieter"`
- **THEN** the answer is 200 and Pieter is a member
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\OrganisationControllerTest::testTheOwnerAddsAMember

#### Scenario: An owner attaches a parent they hold no right on
@e2e exclude no screen exists yet for setting an organisation's parent (PATCH /api/organisations/{uuid} with parent); asserted by PHPUnit

- **GIVEN** Marieke, the owner of "Gemeente Waterland" but not of "Provincie Noord"
- **WHEN** she sends `PATCH /api/organisations/{uuid}` with `parent` set to "Provincie Noord"
- **THEN** the answer is 403 and the parent is unchanged

### Requirement: The organisations page shows each organisation's lifecycle status

The organisations page's Status column SHALL show the organisation's lifecycle status (Provisioning, Active, Suspended,
Being removed, Archived, Retained; Active when none is stored), as the board OrOrganisations does. Whether it is the
reader's active organisation SHALL stay the badge in the name column. Suspended and provisioning SHALL read as a
warning, being removed as an error.

#### Scenario: Oostwold is suspended

- **GIVEN** Werkvoorzieningsschap Oostwold suspended over PUT /api/organisations/{uuid}/suspend
- **WHEN** an administrator opens Organisations
- **THEN** Oostwold's Status reads Suspended, and an organisation with no stored status reads Active
