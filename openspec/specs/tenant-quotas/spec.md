---
status: done
retrofit_extensions:
  - REQ-001
---

# Tenant Quotas

## Purpose

Define enforcement of per-organisation resource quotas (storage, bandwidth, API requests) to prevent any single tenant from monopolizing shared resources in a SaaS deployment. The Organisation entity already has `storageQuota`, `bandwidthQuota`, and `requestQuota` fields; this spec defines their enforcement, tracking, and overage handling.

**Source**: SaaS resource management; BIO availability requirements; fair-use policies for shared government platforms.

## Requirements

### Requirement: Request quota MUST be enforced via middleware before controller execution
A `TenantQuotaMiddleware` MUST check the active organisation's request quota before any controller method executes. Quota counters MUST be cached in APCu for performance.

#### Scenario: Request within quota is allowed
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** Organisation "Gemeente Utrecht" has `requestQuota: 10000` (per hour) and current usage is 5000
- **AND** a new API request arrives scoped to this Organisation
- **THEN** the middleware MUST allow the request to proceed
- **AND** the APCu counter for this Organisation MUST be incremented by 1

#### Scenario: Request exceeding quota is rejected
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** Organisation "Gemeente Utrecht" has `requestQuota: 10000` (per hour) and current usage is 10000
- **AND** a new API request arrives scoped to this Organisation
- **THEN** the middleware MUST return HTTP 429 Too Many Requests
- **AND** the response MUST include `Retry-After` header with seconds until quota reset
- **AND** the response body MUST include `{"error": "Request quota exceeded", "quota": 10000, "resetAt": "<ISO8601>"}`

#### Scenario: Null request quota means unlimited
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** Organisation "Gemeente Utrecht" has `requestQuota: null`
- **AND** an API request arrives
- **THEN** the middleware MUST allow the request without quota checking

### Requirement: Storage quota MUST be enforced on object creation and file upload
Storage quota MUST be checked when creating or updating objects that would increase the organisation's total storage usage.

#### Scenario: Object creation within storage quota
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** Organisation "Gemeente Utrecht" has `storageQuota: 1073741824` (1 GB) and current usage is 500 MB
- **AND** a new object with 100 KB of data is created
- **THEN** the object MUST be created successfully
- **AND** the organisation's storage usage counter MUST be updated

#### Scenario: Object creation exceeding storage quota is rejected
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** Organisation "Gemeente Utrecht" has `storageQuota: 1073741824` (1 GB) and current usage is 1023 MB
- **AND** a new object with 10 MB of data is created
- **THEN** the API MUST return HTTP 507 Insufficient Storage
- **AND** the response MUST include `{"error": "Storage quota exceeded", "quota": 1073741824, "used": <bytes>, "required": <bytes>}`

### Requirement: Bandwidth quota MUST be tracked per response payload
Outgoing response bandwidth MUST be tracked per organisation and enforced against the `bandwidthQuota` (bytes per hour).

#### Scenario: Response within bandwidth quota
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** Organisation "Gemeente Utrecht" has `bandwidthQuota: 10737418240` (10 GB/hour) and current hourly usage is 5 GB
- **AND** a response of 1 MB is sent
- **THEN** the response MUST be sent normally
- **AND** the bandwidth counter MUST be incremented by the response size

#### Scenario: Bandwidth quota exceeded
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** Organisation "Gemeente Utrecht" has exceeded its `bandwidthQuota`
- **AND** a new API request arrives
- **THEN** the middleware MUST return HTTP 429 Too Many Requests with `Retry-After` header
- **AND** the response MUST indicate bandwidth quota exceeded

### Requirement: Usage counters MUST be persisted via background job
APCu-based counters MUST be flushed to the `openregister_tenant_usage` database table by a background job for dashboard display and historical tracking.

#### Scenario: Background job persists usage data
@e2e exclude a background job (TenantUsageSyncJob) with no screen of its own
- **WHEN** the `TenantUsageSyncJob` runs (every 5 minutes)
- **THEN** it MUST read all APCu counters for all organisations
- **AND** it MUST upsert rows in `openregister_tenant_usage` with columns: `organisation_uuid`, `period` (hourly bucket), `request_count`, `bandwidth_bytes`, `storage_bytes`
- **AND** it MUST reset the APCu hourly counters after successful persistence

#### Scenario: Usage data is available for dashboard
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an administrator calls `GET /api/organisations/{uuid}/usage`
- **THEN** the response MUST include current-hour usage (from APCu if available, database otherwise)
- **AND** the response MUST include historical usage for the last 30 days (from database)
- **AND** the response MUST include quota limits and percentage utilization

### Requirement: Database migration MUST create tenant usage tracking table

The database migration MUST create the `openregister_tenant_usage` table, which counts usage per organisation and period.

#### Scenario: Migration creates usage table
@e2e exclude a database migration with no screen of its own
- **WHEN** the database migration runs
- **THEN** a table `openregister_tenant_usage` MUST be created with columns: `id` (bigint, primary key), `organisation_uuid` (varchar, indexed), `period` (datetime, indexed), `request_count` (bigint, default 0), `bandwidth_bytes` (bigint, default 0), `storage_bytes` (bigint, default 0), `created` (datetime), `updated` (datetime)
- **AND** a composite index MUST exist on (`organisation_uuid`, `period`)

### REQ-001: The middleware SHALL convert tenant status and quota exceptions raised during the request lifecycle into deterministic JSON error responses

The middleware SHALL convert tenant status and quota exceptions raised during the request lifecycle into deterministic JSON error responses.

> Added by retrofit-2026-05-24-2b-command-repair-middleware (archived).

`OCA\OpenRegister\Middleware\TenantQuotaMiddleware::afterException(controller, methodName, \Exception $exception)` is the Nextcloud controller-middleware exception hook. When the request pipeline throws — including from `beforeController()` (status / quota checks) and from controller bodies — the framework invokes `afterException`. The middleware translates two exception families into 4xx responses and re-throws everything else.

`TenantStatusException`: raised by `beforeController()` when the active organisation's status is `SUSPENDED`, `DEPROVISIONING`, `RETAINED`, or `PROVISIONING` (the last only for non-admins). The middleware returns a `JSONResponse` with body `{ "error": <exception-message>, "status": <organisation-status> }` and the HTTP status taken from the exception's own `getCode()` (always `403` in current call sites). No headers beyond the JSON envelope are added.

`TenantQuotaExceededException` — raised by `checkRequestQuota()` (and, structurally, by future bandwidth / storage gates). The middleware returns a `JSONResponse` with body `{ "error": <message>, "quota": <effective-quota>, "resetAt": <ISO8601-of-next-hour> }`, HTTP status hard-coded to `429`, and a `Retry-After` header containing the integer second count until the next hour boundary (`max(1, <next-hour> - <now>)`).

Any other exception type is re-thrown so the upstream pipeline can apply its own handling.

#### Scenario: Suspended organisation rejection
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** `beforeController()` threw `TenantStatusException("Organisation is suspended", "suspended", 403)`
- **WHEN** the controller middleware pipeline invokes `afterException()`
- **THEN** the returned response is a `JSONResponse` with body `{ "error": "Organisation is suspended", "status": "suspended" }`
- **AND** the HTTP status is `403`
- **AND** no `Retry-After` header is set

#### Scenario: Request quota exceeded — Retry-After header is set
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** `checkRequestQuota()` threw `TenantQuotaExceededException("Request quota exceeded", 10000, "2026-05-24T15:00:00+00:00", 1234)`
- **WHEN** `afterException()` runs
- **THEN** the response is `JSONResponse({ "error": "Request quota exceeded", "quota": 10000, "resetAt": "2026-05-24T15:00:00+00:00" }, 429)`
- **AND** the response carries header `Retry-After: 1234`

#### Scenario: Non-tenant exception is re-thrown
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the controller body threw `\OCP\AppFramework\Http\BadRequestException("bad input")`
- **WHEN** `afterException()` runs
- **THEN** the middleware does NOT match either tenant family
- **AND** the original exception is re-thrown so upstream middleware can handle it

### Requirement: Bandwidth is the size of the body sent, measured without encoding it again

The tenant quota middleware SHALL add to the active organisation's bandwidth
counter the byte length of the body Nextcloud rendered for a JSON answer, taken
from the rendered output, and SHALL NOT encode the answer's data a second time
to measure it. Answers that are not JSON SHALL count nothing.

#### Scenario: A JSON list counts its rendered size
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a user whose active organisation has a bandwidth quota
- **WHEN** an OpenRegister endpoint answers with a 2.6 MB JSON body
- **THEN** the organisation's hourly bandwidth counter grows by the length of that body
- **AND** the answer's data was encoded once, by Nextcloud

#### Scenario: A page is not counted

- **GIVEN** the same user
- **WHEN** an OpenRegister page (a template response) is rendered
- **THEN** the bandwidth counter does not change
- @e2e exclude covered by tests/Unit/Middleware/TenantQuotaMiddlewareCountersTest.php::testAPageIsNotCounted (phpunit, real APCu)

### Requirement: A schema MAY cap how many of its objects one organisation holds (REQ-OQP-001)

A schema MAY declare `x-openregister-quota` with a `perOrganisation` positive
integer. The annotation SHALL survive a schema save. Any other value
(absent, zero, negative, a string, a float) SHALL mean no quota.

#### Scenario: the annotation survives a save

- **WHEN** a schema is saved with `x-openregister-quota: {"perOrganisation": 4}`
- **THEN** reading the schema back returns the annotation unchanged
- @e2e exclude {schema configuration allow-list, covered by ObjectQuotaListenerTest}

#### Scenario: an invalid cap is no quota

- **GIVEN** a schema whose `perOrganisation` is 0, negative, a string or a float
- **WHEN** an object is created
- **THEN** no count is made and the create is not refused by a quota
- @e2e exclude {annotation parsing, covered by ObjectQuotaListenerTest}

### Requirement: A create past an organisation's cap is refused (REQ-OQP-002)

When a schema declares a cap and the new object belongs to an organisation,
a create SHALL be refused with code `object-quota-exceeded`, the count and
the cap, when the organisation already holds at least the cap of that
register and schema. The count SHALL be the organisation's real total,
counted without the creating user's RBAC or organisation filter. An update
SHALL never be refused by a quota, and an object in no organisation SHALL
not be counted. A count that cannot be made SHALL refuse the create with code `object-quota-unchecked`, never let it through.

#### Scenario: a create at the cap is refused

- **GIVEN** a schema with `perOrganisation: 2` and an organisation that holds 2 of its objects
- **WHEN** a user of that organisation creates a third
- **THEN** the create is refused with `object-quota-exceeded`, count 2 and limit 2
- @e2e exclude {listener on the create pipeline, covered by ObjectQuotaListenerTest}

#### Scenario: rows the creator cannot read still count

- **GIVEN** a creator who may read only their own objects of that schema
- **WHEN** they create an object
- **THEN** the count includes every object of their organisation in that register and schema
- @e2e exclude {count query shape, covered by ObjectQuotaListenerTest}

#### Scenario: an update is never refused

- **GIVEN** an organisation at its cap
- **WHEN** one of its objects is updated
- **THEN** no count is made and the update is not refused by a quota
- @e2e exclude {listener event filter, covered by ObjectQuotaListenerTest}

#### Scenario: a quota that cannot be checked refuses the create

- **GIVEN** schema `schedule` declares `perOrganisation: 2`
- **WHEN** an object of organisation A is created and the count of A's objects cannot be made
- **THEN** the create is refused with `object-quota-unchecked`, saying the limit could not be checked
- **AND** nothing is created and an error is logged
- @e2e exclude {count failure, no page; covered by ObjectQuotaThroughMagicMapperTest}

### Requirement: An app can read an organisation's quota status (REQ-OQP-003)

`ObjectQuotaService::status(register, schema, organisation)` SHALL return
the organisation's count, the cap (null when none) and whether the next
create would be refused.

#### Scenario: status at the cap

- **GIVEN** a schema with `perOrganisation: 3` and an organisation holding 3
- **WHEN** an app asks for the status
- **THEN** it reads `{"count": 3, "limit": 3, "atLimit": true}`
- @e2e exclude {service read, covered by ObjectQuotaListenerTest}
