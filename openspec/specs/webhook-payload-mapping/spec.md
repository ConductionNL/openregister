---
status: done
---
# Webhook Payload Mapping

# Webhook Payload Mapping
## Purpose

Extend OpenRegister's existing CloudEvent-based event and webhook infrastructure with configurable payload mapping. The core webhook delivery (WebhookService, WebhookDeliveryJob, CloudEventFormatter) is already implemented. This spec focuses on the Mapping entity integration for payload transformation, advanced filtering, and delivery management. It documents the complete webhook lifecycle as already implemented: registration with URL/events/secret, payload format selection (standard, CloudEvents, Twig-mapped), delivery retry with exponential backoff, delivery logging, HMAC authentication, event filtering by register/schema/conditions, webhook management API, testing/dry-run, async delivery via background jobs, health monitoring through statistics, multi-tenant webhook isolation via organisation scoping, and request interception for pre-event webhooks. The Mapping entity reference allows any subscriber to receive events in whatever format they require (ZGW notifications, FHIR events, CloudEvents, VNG Notificaties API, custom formats) without any hardcoded format knowledge in OpenRegister.

## Relationship to Existing Implementation
This spec documents an already-implemented system and validates its behavior:

- **Webhook entity and delivery (fully implemented)**: `Webhook` entity with 23 fields including `mapping` reference, `WebhookMapper` with multi-tenancy and RBAC, `WebhookService` with `dispatchEvent()`, `deliverWebhook()`, `buildPayload()` (3-strategy priority), `sendRequest()` with HMAC signing.
- **CloudEvents formatting (fully implemented)**: `CloudEventFormatter` produces CloudEvents 1.0 compliant payloads as the second-priority format strategy.
- **Payload mapping via Twig (fully implemented)**: `WebhookService::applyMappingTransformation()` loads a Mapping entity and transforms payloads via `MappingService::executeMapping()`. This is the highest-priority format strategy.
- **Event listener (fully implemented)**: `WebhookEventListener` handles 36+ event types across 11 entity categories, extracting structured payloads.
- **Retry and async delivery (fully implemented)**: `WebhookDeliveryJob` (QueuedJob) and `WebhookRetryJob` (TimedJob, 5-minute interval) with exponential/linear/fixed backoff policies.
- **Delivery logging (fully implemented)**: `WebhookLog`/`WebhookLogMapper` with `findFailedForRetry()` and `getStatistics()`.
- **Management API (fully implemented)**: `WebhooksController` with full CRUD, test endpoint, event listing, log viewing, statistics, and manual retry.
- **Multi-tenancy (fully implemented)**: Organisation scoping via `MultiTenancyTrait` on WebhookMapper.
- **Database migration (fully implemented)**: `Version1Date20260308120000` adds nullable `mapping` column.
- **What could be extended**: Batch delivery (multiple events per HTTP request), dead-letter queue with admin UI, payload format versioning.

## Requirements

### Requirement: Webhook registration MUST capture URL, events, secret, and delivery configuration
The Webhook entity MUST store all information needed to deliver events to a subscriber, including the target URL, subscribed event classes, optional HMAC secret, HTTP method, custom headers, timeout, and retry policy.

#### Scenario: Create a minimal webhook subscription
@e2e exclude an HTTP contract (201 and server-side defaults on POST /api/webhooks) with no screen of its own; asserted by PHPUnit
- **GIVEN** an administrator wants to receive notifications for object changes
- **WHEN** they create a webhook via `POST /api/webhooks` with:
  ```json
  {
    "name": "Case notifications",
    "url": "https://external.example.nl/hooks/cases",
    "events": ["OCA\\OpenRegister\\Event\\ObjectCreatedEvent"]
  }
  ```
- **THEN** the system MUST create a `Webhook` entity with a generated UUID
- **AND** `method` MUST default to `POST`, `enabled` to `true`, `retryPolicy` to `exponential`, `maxRetries` to `3`, `timeout` to `30`
- **AND** the response MUST return HTTP 201 with the full webhook JSON including the generated `id` and `uuid`

#### Scenario: Create a webhook with full configuration
@e2e exclude an HTTP contract (POST /api/webhooks stores every optional field and masks secret as *** in the JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** an administrator creates a webhook with all optional fields
- **WHEN** the request includes `secret`, `headers`, `filters`, `retryPolicy: "linear"`, `maxRetries: 5`, `timeout: 60`, `configuration: { "useCloudEvents": true }`
- **THEN** the `Webhook` entity MUST store all provided values
- **AND** the `secret` field MUST be stored as-is but serialized as `"***"` in JSON responses via `jsonSerialize()`

#### Scenario: Webhook with wildcard event subscription
@e2e exclude a server-side rule (Webhook::matchesEvent() fnmatch on wildcard event patterns) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `events: ["OCA\\OpenRegister\\Event\\Object*"]`
- **WHEN** an `ObjectCreatedEvent`, `ObjectUpdatedEvent`, or `ObjectDeletedEvent` fires
- **THEN** the webhook MUST match all three events via `Webhook::matchesEvent()` using `fnmatch()` pattern matching
- **AND** non-object events like `RegisterCreatedEvent` MUST NOT match

#### Scenario: Webhook with empty events list subscribes to all events
@e2e exclude a server-side rule (matchesEvent() returns true for an empty events list) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `events: []`
- **WHEN** any OpenRegister event fires (object, register, schema, application, agent, source, configuration, view, conversation, organisation)
- **THEN** the webhook MUST be triggered because `matchesEvent()` returns `true` for empty event lists

#### Scenario: Required fields validation
@e2e exclude an HTTP contract (400 "Name and URL are required" from POST /api/webhooks) with no screen of its own; asserted by PHPUnit
- **GIVEN** a request to create a webhook missing the `name` or `url` field
- **WHEN** `WebhooksController::create()` processes the request
- **THEN** it MUST return HTTP 400 with `{ "error": "Name and URL are required" }`

### Requirement: Webhook entity MUST support an optional mapping reference for payload transformation
The `Webhook` entity MUST have an optional `mapping` field (nullable integer) that references a `Mapping` entity by ID. When set, payloads SHALL be transformed through `MappingService.executeMapping()` before delivery.

#### Scenario: Webhook with mapping configured
@e2e exclude a background outbound delivery (payload transformed by the stored mapping reference) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `Mapping` entity exists with ID `42` and a Twig-based transformation template
- **WHEN** a webhook is created or updated with `mapping: 42`
- **THEN** the webhook MUST store the mapping reference in `protected ?int $mapping`
- **AND** all subsequent deliveries MUST use the mapping to transform payloads before sending

#### Scenario: Webhook without mapping
@e2e exclude a background outbound delivery (CloudEvents or standard body when no mapping is set) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `mapping: null`
- **WHEN** an event triggers delivery
- **THEN** the payload MUST be delivered using either CloudEvents format (if `configuration.useCloudEvents` is `true`) or standard format (default)

#### Scenario: Webhook mapping takes precedence over CloudEvents
@e2e exclude a server-side rule (buildPayload() strategy priority, mapping before CloudEvents) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with both `mapping: 42` and `configuration.useCloudEvents: true`
- **WHEN** an event triggers delivery
- **THEN** `WebhookService::buildPayload()` MUST apply the mapping transformation as Strategy 1 (highest priority)
- **AND** CloudEvents formatting (Strategy 2) MUST only be used if no mapping is configured or mapping fails
- **AND** the raw event payload (not CloudEvents-formatted) MUST be the mapping input

### Requirement: Payload format MUST support three strategies with clear priority
`WebhookService::buildPayload()` MUST select the payload format in priority order: (1) Mapping transformation, (2) CloudEvents format, (3) Standard format.

#### Scenario: Strategy 1 - Mapping transformation produces custom format
@e2e exclude a background outbound delivery (POST body is the Twig mapping output) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `mapping: 42` referencing a Mapping with:
  ```json
  {
    "mapping": {
      "channel": "{{ register.slug }}",
      "resource": "{{ schema.slug }}",
      "action": "{{ action }}",
      "resourceId": "{{ object.uuid }}",
      "timestamp": "{{ timestamp }}"
    }
  }
  ```
- **WHEN** an `ObjectCreatedEvent` fires for object UUID `abc-123` in schema `case` (register `procest`)
- **THEN** `MappingService.executeMapping()` MUST receive the event context merged with `event` and `timestamp` as input
- **AND** the HTTP POST body MUST be the mapping output:
  ```json
  {
    "channel": "procest",
    "resource": "case",
    "action": "create",
    "resourceId": "abc-123",
    "timestamp": "2026-03-19T10:00:00+01:00"
  }
  ```

#### Scenario: Strategy 2 - CloudEvents format when configured
@e2e exclude a background outbound delivery (CloudEvents 1.0 body from CloudEventFormatter) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `mapping: null` and `configuration: { "useCloudEvents": true }`
- **WHEN** an event fires
- **THEN** `CloudEventFormatter::formatAsCloudEvent()` MUST produce a CloudEvents 1.0 compliant payload with:
  - `specversion`: `"1.0"`
  - `type`: the fully qualified event class name
  - `source`: configurable via `cloudEventSource` or defaulting to `"/apps/openregister"`
  - `id`: a unique UUID v4
  - `time`: ISO 8601 timestamp
  - `datacontenttype`: `"application/json"`
  - `data`: the enriched event payload including webhook metadata and attempt number
  - `openregister`: extension with `app` and `version`

#### Scenario: Strategy 3 - Standard format as default
@e2e exclude a background outbound delivery (standard event/webhook/data envelope) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `mapping: null` and no CloudEvents configuration
- **WHEN** an event fires
- **THEN** the payload MUST use the standard format:
  ```json
  {
    "event": "OCA\\OpenRegister\\Event\\ObjectCreatedEvent",
    "webhook": { "id": "<uuid>", "name": "<name>" },
    "data": { ... },
    "timestamp": "<ISO 8601>",
    "attempt": 1
  }
  ```

#### Scenario: Mapping produces ZGW notification format (configured by consuming app, not OpenRegister)
@e2e exclude a background outbound delivery (ZGW notification body produced by a Twig mapping) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with a Mapping configured by Procest app:
  ```json
  {
    "mapping": {
      "kanaal": "zaken",
      "hoofdObject": "{{ baseUrl }}/zaken/v1/zaken/{{ object.uuid }}",
      "resource": "{{ schema.slug }}",
      "resourceUrl": "{{ baseUrl }}/zaken/v1/{{ schema.slug }}en/{{ object.uuid }}",
      "actie": "{{ action }}",
      "aanmaakdatum": "{{ timestamp }}",
      "kenmerken": {}
    }
  }
  ```
- **WHEN** an `ObjectCreatedEvent` fires
- **THEN** the payload MUST be a valid ZGW/VNG Notificaties API format
- **AND** OpenRegister has zero knowledge of the ZGW format -- it just executes the Twig mapping

### Requirement: Event payload input MUST include full context for mapping templates
The input array passed to `MappingService.executeMapping()` MUST include all available event context so Twig templates can reference any field.

#### Scenario: Event payload structure for object lifecycle events
@e2e exclude a background event listener (WebhookEventListener::extractPayload() object payload fields) with no screen of its own; asserted by PHPUnit
- **GIVEN** any object lifecycle event fires (created, updated, deleted)
- **WHEN** the event payload is prepared by `WebhookEventListener::extractPayload()`
- **THEN** the input MUST include at minimum:
  - `objectType`: `"object"`
  - `action`: normalized action string (`"create"`, `"update"`, `"delete"`)
  - `object`: the full object data array via `jsonSerialize()`
  - `objectUuid`: the object's UUID
  - `register`: register ID
  - `schema`: schema ID
  - `timestamp`: ISO 8601 timestamp
- **AND** when passed to `applyMappingTransformation()`, the input MUST be enriched with:
  - `event`: the short event class name (e.g., `"ObjectCreatedEvent"`) via `getShortEventName()`
  - `timestamp`: current ISO 8601 timestamp via `date('c')`

#### Scenario: Object data includes all properties
@e2e exclude a background event listener (full object data exposed to Twig templates) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with properties `title`, `status`, `assignee`, `metadata.priority`
- **WHEN** the event payload is prepared
- **THEN** `object.title`, `object.status`, `object.assignee` MUST all be accessible in Twig templates
- **AND** nested properties MUST be accessible via dot notation in Twig (e.g., `{{ object.metadata.priority }}`)

#### Scenario: Update events include both old and new object states
@e2e exclude a background event listener (ObjectUpdatedEvent payload carries the new object) with no screen of its own; asserted by PHPUnit
- **GIVEN** an `ObjectUpdatedEvent` fires
- **WHEN** `WebhookEventListener` extracts the payload
- **THEN** the payload MUST include `object` (the new state via `getNewObject()`) and optionally the old state accessible through the event

#### Scenario: Non-object events provide entity-specific context
@e2e exclude a background event listener (RegisterCreatedEvent payload shape) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `RegisterCreatedEvent` fires
- **WHEN** the payload is extracted
- **THEN** it MUST include `objectType: "register"`, `action: "created"`, and `register` with the full register data
- **AND** webhooks subscribing to register events MUST receive this payload in the same delivery pipeline

### Requirement: Webhook authentication MUST support HMAC-SHA256 signatures
When a webhook has a `secret` configured, all deliveries MUST include an HMAC-SHA256 signature computed from the final payload.

#### Scenario: HMAC signing with standard payload
@e2e exclude a background outbound delivery (X-Webhook-Signature HMAC-SHA256 header) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `secret: "my-webhook-secret"` and no mapping
- **WHEN** a notification is delivered
- **THEN** `WebhookService::generateSignature()` MUST compute `hash_hmac('sha256', json_encode($payload), $secret)`
- **AND** the result MUST be sent in the `X-Webhook-Signature` header

#### Scenario: HMAC signing with mapped payload
@e2e exclude a background outbound delivery (signature computed over the mapped payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with both a `mapping` and a `secret` configured
- **WHEN** the notification is delivered
- **THEN** the `X-Webhook-Signature` MUST be computed from the mapped (transformed) payload, not the raw input
- **AND** this is guaranteed because `buildPayload()` returns the mapped payload before `sendRequest()` computes the signature

#### Scenario: No signature when no secret
@e2e exclude a background outbound delivery (no X-Webhook-Signature header without a secret) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `secret: null`
- **WHEN** a delivery is sent
- **THEN** the `X-Webhook-Signature` header MUST NOT be included

#### Scenario: Subscriber verifies signature
@e2e exclude an external system (the subscriber verifying X-Webhook-Signature) with no screen of its own; asserted by PHPUnit
- **GIVEN** an external system receives a webhook with `X-Webhook-Signature: <hex-digest>`
- **WHEN** it computes `HMAC-SHA256(request_body, shared_secret)`
- **THEN** the computed digest MUST match the header value, confirming payload integrity and authenticity

### Requirement: Event filtering MUST support register, schema, and property-level conditions
Webhooks MUST support filters that restrict delivery to events matching specific criteria, evaluated before payload transformation.

#### Scenario: Filter by register
@e2e exclude a server-side rule (passesFilters() on a register filter at dispatch time) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `filters: { "register": 5 }`
- **WHEN** an object event fires for register ID `5`
- **THEN** the webhook MUST be triggered
- **AND** events for register ID `7` MUST NOT trigger this webhook

#### Scenario: Filter by nested property using dot notation
@e2e exclude a server-side rule (passesFilters() dot-notation filter on object.status) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `filters: { "object.status": "open" }`
- **WHEN** `WebhookService::passesFilters()` evaluates the payload
- **THEN** `getNestedValue()` MUST traverse the payload using dot-separated keys
- **AND** only events where `object.status` equals `"open"` MUST pass

#### Scenario: Filter with array of allowed values
@e2e exclude a server-side rule (passesFilters() with an array of allowed values) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `filters: { "action": ["create", "update"] }`
- **WHEN** an event with `action: "create"` fires
- **THEN** the webhook MUST be triggered because the value is in the allowed array
- **AND** an event with `action: "delete"` MUST NOT trigger the webhook

#### Scenario: Empty filters match all events
@e2e exclude a server-side rule (passesFilters() returns true for null or empty filters) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `filters: null` or `filters: {}`
- **WHEN** any event fires
- **THEN** `passesFilters()` MUST return `true` without evaluating conditions

#### Scenario: Filtering happens before mapping
@e2e exclude a server-side rule (event matching evaluated before the mapping transformation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `events: ["ObjectCreatedEvent"]` and a mapping configured
- **WHEN** an `ObjectUpdatedEvent` fires
- **THEN** the webhook MUST NOT be triggered (event matching is evaluated first)
- **AND** the mapping transformation MUST NOT execute (no wasted computation)

### Requirement: Delivery retry MUST use configurable backoff policies
Failed webhook deliveries MUST be retried according to the webhook's `retryPolicy` up to `maxRetries` attempts, with retry timestamps tracked in `WebhookLog`.

#### Scenario: Exponential backoff retry
@e2e exclude a server-side rule (calculateRetryDelay() 2^attempt * 60 s and nextRetryAt) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `retryPolicy: "exponential"` and `maxRetries: 3`
- **WHEN** delivery attempt 1 fails
- **THEN** `calculateRetryDelay()` MUST compute `2^attempt * 60` seconds
- **AND** attempt 1 retry delay MUST be 120 seconds (2 minutes)
- **AND** attempt 2 retry delay MUST be 240 seconds (4 minutes)
- **AND** the `WebhookLog.nextRetryAt` MUST be set to `now + delay`

#### Scenario: Linear backoff retry
@e2e exclude a server-side rule (calculateRetryDelay() attempt * 300 s) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `retryPolicy: "linear"` and `maxRetries: 5`
- **WHEN** delivery attempt 2 fails
- **THEN** `calculateRetryDelay()` MUST compute `attempt * 300` seconds (attempt * 5 minutes)
- **AND** retry delay MUST be 600 seconds (10 minutes)

#### Scenario: Fixed delay retry
@e2e exclude a server-side rule (calculateRetryDelay() fixed 300 s) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `retryPolicy: "fixed"`
- **WHEN** any delivery fails
- **THEN** `calculateRetryDelay()` MUST always return 300 seconds (5 minutes)

#### Scenario: Retry limit exceeded
@e2e exclude a server-side rule (no retry scheduled once attempt >= maxRetries) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `maxRetries: 3` and a failed delivery at attempt 3
- **WHEN** `deliverWebhook()` processes the failure
- **THEN** no further retry MUST be scheduled (because `attempt >= maxRetries`)
- **AND** the `WebhookLog` MUST record the final failure without a `nextRetryAt`

#### Scenario: WebhookRetryJob processes pending retries
@e2e exclude a background job (WebhookRetryJob re-delivers due failed logs) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `WebhookRetryJob` cron runs every 300 seconds (5 minutes)
- **WHEN** it finds `WebhookLog` entries with `success: false` and `nextRetryAt <= now`
- **THEN** it MUST call `WebhookService::deliverWebhook()` with `attempt: log.attempt + 1`
- **AND** skip any logs where the webhook is disabled or retry limit is exceeded

### Requirement: Delivery logging MUST capture full request/response details
Every webhook delivery attempt MUST create a `WebhookLog` entry with payload, status, response, and error information.

#### Scenario: Successful delivery log
@e2e exclude a background outbound delivery (WebhookLog row and statistics on HTTP 200) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook delivery succeeds with HTTP 200
- **WHEN** the `WebhookLog` is created
- **THEN** it MUST record: `webhook` (ID), `eventClass`, `payload` (the mapped/formatted payload), `url`, `method`, `success: true`, `statusCode: 200`, `responseBody`, `attempt`, `created` timestamp
- **AND** `WebhookMapper::updateStatistics()` MUST increment `totalDeliveries` and `successfulDeliveries` and update `lastSuccessAt`

#### Scenario: Failed delivery log with error details
@e2e exclude a background outbound delivery (WebhookLog row and statistics on HTTP 503) with no screen of its own; asserted by PHPUnit
- **GIVEN** a delivery fails with a `RequestException` containing an HTTP 503 response
- **WHEN** the `WebhookLog` is created
- **THEN** it MUST record `success: false`, `statusCode: 503`, `errorMessage` with the exception message
- **AND** `requestBody` MUST store the payload JSON for retry purposes
- **AND** `WebhookMapper::updateStatistics()` MUST increment `failedDeliveries` and update `lastFailureAt`

#### Scenario: Connection error without HTTP response
@e2e exclude a background outbound delivery (WebhookLog with null statusCode on a connection timeout) with no screen of its own; asserted by PHPUnit
- **GIVEN** a delivery fails with a connection timeout (no HTTP response available)
- **WHEN** the `WebhookLog` is created
- **THEN** `statusCode` MUST be `null` and `errorMessage` MUST capture the connection error details

### Requirement: Mapping failure MUST NOT block webhook delivery
If the mapping transformation fails (invalid Twig template, missing data, deleted mapping), the webhook MUST fall back to the next payload strategy rather than failing silently.

#### Scenario: Mapping throws Twig exception
@e2e exclude a background outbound delivery (Twig error logged, fallback payload used) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with mapping that references `{{ nonexistent.field }}` causing a Twig error
- **WHEN** `applyMappingTransformation()` catches the exception
- **THEN** a warning MUST be logged with `[WebhookService] Mapping transformation failed, falling back to raw payload`
- **AND** the method MUST return `null`, causing `buildPayload()` to fall through to CloudEvents or standard format

#### Scenario: Referenced mapping entity deleted
@e2e exclude a background outbound delivery (missing mapping logged, fallback payload used) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook references mapping ID `42` but the mapping has been deleted
- **WHEN** `applyMappingTransformation()` catches `DoesNotExistException`
- **THEN** a warning MUST be logged with `[WebhookService] Webhook references missing mapping`
- **AND** delivery MUST proceed with the fallback payload format

#### Scenario: Mapping entity load failure
@e2e exclude a background outbound delivery (mapping load error logged, fallback payload used) with no screen of its own; asserted by PHPUnit
- **GIVEN** a database error occurs when loading the mapping entity
- **WHEN** `applyMappingTransformation()` catches the generic `\Exception`
- **THEN** a warning MUST be logged and delivery MUST continue with the fallback format

### Requirement: Webhook management API MUST provide full CRUD plus operational endpoints
`WebhooksController` MUST expose REST endpoints for creating, reading, updating, deleting webhooks, plus operational endpoints for testing, viewing logs, and retrieving statistics.

#### Scenario: List all webhooks with pagination
@e2e exclude an HTTP contract (GET /api/webhooks?_limit=10&_offset=0 returns results and total) with no screen of its own; asserted by PHPUnit
- **GIVEN** 15 webhooks exist in the current organisation
- **WHEN** `GET /api/webhooks?_limit=10&_offset=0` is called
- **THEN** the response MUST return `{ "results": [...10 webhooks...], "total": 15 }` with HTTP 200
- **AND** results MUST be filtered by the current user's organisation via `MultiTenancyTrait::applyOrganisationFilter()`

#### Scenario: Get a single webhook by ID
@e2e exclude an HTTP contract (GET /api/webhooks/{id} returns the webhook with secret masked) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook with ID `7` exists
- **WHEN** `GET /api/webhooks/7` is called
- **THEN** the response MUST return the full webhook JSON with HTTP 200
- **AND** the `secret` field MUST be masked as `"***"` in the response

#### Scenario: Update a webhook
@e2e exclude an HTTP contract (PUT /api/webhooks/{id} updates via updateFromArray() and refreshes updated) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook with ID `7` exists
- **WHEN** `PUT /api/webhooks/7` is called with `{ "enabled": false }`
- **THEN** the webhook MUST be updated via `WebhookMapper::updateFromArray()`
- **AND** the `updated` timestamp MUST be refreshed

#### Scenario: Delete a webhook
@e2e exclude an HTTP contract (204 and RBAC check on DELETE /api/webhooks/{id}) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook with ID `7` exists
- **WHEN** `DELETE /api/webhooks/7` is called
- **THEN** the webhook MUST be deleted and HTTP 204 returned
- **AND** RBAC permissions MUST be verified via `MultiTenancyTrait::verifyRbacPermission('delete', 'webhook')`

#### Scenario: List available event types
@e2e exclude an HTTP contract (GET /api/webhooks/events lists event classes with their metadata) with no screen of its own; asserted by PHPUnit
- **GIVEN** an administrator wants to know which events can be subscribed to
- **WHEN** `GET /api/webhooks/events` is called
- **THEN** the response MUST list all 36+ event classes with `class`, `name`, `description`, `category`, `type` (before/after), and `properties`

### Requirement: Webhook testing MUST support dry-run delivery
Administrators MUST be able to test a webhook configuration by sending a test payload without requiring a real event to fire.

#### Scenario: Successful test delivery
@e2e exclude an HTTP contract (POST /api/webhooks/{id}/test sends a TestEvent and returns success JSON) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook ID `7` exists and points to a reachable URL
- **WHEN** `POST /api/webhooks/7/test` is called
- **THEN** `WebhookService::deliverWebhook()` MUST be called with event name `OCA\OpenRegister\Event\TestEvent` and a test payload containing `{ "test": true, "message": "This is a test webhook from OpenRegister", "timestamp": "<ISO 8601>" }`
- **AND** the response MUST return `{ "success": true, "message": "Test webhook delivered successfully" }`

#### Scenario: Failed test delivery with error details
@e2e exclude an HTTP contract (500 with error_details on POST /api/webhooks/{id}/test) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook ID `7` points to an unreachable URL
- **WHEN** `POST /api/webhooks/7/test` is called
- **THEN** the response MUST return HTTP 500 with `{ "success": false, "message": "<error>", "error_details": { "status_code": <code>, "response_body": "<body>" } }`
- **AND** the error details MUST be retrieved from the most recent `WebhookLog` entry

#### Scenario: Test non-existent webhook
@e2e exclude an HTTP contract (404 on POST /api/webhooks/{id}/test of an unknown id) with no screen of its own; asserted by PHPUnit
- **GIVEN** no webhook exists with ID `999`
- **WHEN** `POST /api/webhooks/999/test` is called
- **THEN** the response MUST return HTTP 404 with `{ "error": "Webhook not found" }`

### Requirement: Webhook delivery MUST support async processing via background jobs
Webhook retries MUST be processed asynchronously via Nextcloud's `QueuedJob` and `TimedJob` background job system.

#### Scenario: WebhookDeliveryJob processes async delivery
@e2e exclude a background job (WebhookDeliveryJob loads the webhook and delivers) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `WebhookDeliveryJob` is queued with arguments `{ "webhook_id": 7, "event_name": "...", "payload": {...}, "attempt": 2 }`
- **WHEN** the background job runs
- **THEN** it MUST load the webhook via `WebhookMapper::find()`, call `WebhookService::deliverWebhook()`, and log success or failure

#### Scenario: WebhookDeliveryJob with invalid arguments
@e2e exclude a background job (WebhookDeliveryJob logs and returns on missing arguments) with no screen of its own; asserted by PHPUnit
- **GIVEN** a `WebhookDeliveryJob` is queued with missing `webhook_id` or `event_name`
- **WHEN** the job runs
- **THEN** it MUST log an error and return without attempting delivery

#### Scenario: WebhookRetryJob runs on a 5-minute interval
@e2e exclude a background job (WebhookRetryJob TimedJob interval of 300 s) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `WebhookRetryJob` is registered as a `TimedJob` with interval 300 seconds
- **WHEN** the Nextcloud cron executes
- **THEN** `WebhookRetryJob::run()` MUST call `WebhookLogMapper::findFailedForRetry(now)` to find eligible retries
- **AND** for each eligible log, it MUST re-deliver using the stored event class and payload

### Requirement: Webhook health monitoring MUST track delivery statistics
Each `Webhook` entity MUST maintain counters and timestamps for monitoring delivery health.

#### Scenario: Statistics updated on successful delivery
@e2e exclude a background outbound delivery (updateStatistics() counters on success) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `totalDeliveries: 10`, `successfulDeliveries: 8`
- **WHEN** a delivery succeeds
- **THEN** `WebhookMapper::updateStatistics(webhook, success: true)` MUST set `totalDeliveries: 11`, `successfulDeliveries: 9`, `lastTriggeredAt` and `lastSuccessAt` to current timestamp

#### Scenario: Statistics updated on failed delivery
@e2e exclude a background outbound delivery (updateStatistics() counters on failure) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `failedDeliveries: 2`
- **WHEN** a delivery fails
- **THEN** `updateStatistics(webhook, success: false)` MUST set `failedDeliveries: 3` and update `lastFailureAt`

#### Scenario: Log statistics endpoint
@e2e exclude an HTTP contract (GET /api/webhooks/{id}/logs/stats returns total, successful, failed and pendingRetries) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook ID `7` has delivery history
- **WHEN** `GET /api/webhooks/7/logs/stats` is called
- **THEN** the response MUST include `total`, `successful`, `failed`, and `pendingRetries` counts
- **AND** `pendingRetries` MUST be computed from `WebhookLogMapper::findFailedForRetry(now)`

#### Scenario: Manual retry of a failed delivery
@e2e exclude an HTTP contract (POST /api/webhooks/logs/{id}/retry, 400 for a successful log) with no screen of its own; asserted by PHPUnit
- **GIVEN** a failed `WebhookLog` entry with ID `42`
- **WHEN** `POST /api/webhooks/logs/42/retry` is called
- **THEN** the controller MUST verify the log has `success: false` (reject retrying successful deliveries with HTTP 400)
- **AND** extract the payload from `requestBody` or `payload` field
- **AND** call `deliverWebhook()` with `attempt: log.attempt + 1`

### Requirement: Multi-tenant webhook isolation MUST scope webhooks to organisations
In a multi-tenant deployment, webhooks MUST be scoped to the user's organisation so tenants cannot see or modify each other's webhook subscriptions.

#### Scenario: Organisation filter applied on listing
@e2e exclude an HTTP contract (GET /api/webhooks filtered to the caller's organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** organisation A has 5 webhooks and organisation B has 3 webhooks
- **WHEN** a user from organisation A calls `GET /api/webhooks`
- **THEN** only the 5 webhooks from organisation A MUST be returned
- **AND** this is enforced by `WebhookMapper` using `MultiTenancyTrait::applyOrganisationFilter()`

#### Scenario: Organisation auto-assigned on creation
@e2e exclude a server-side rule (organisation set on insert and stripped from request data) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user from organisation A creates a webhook
- **WHEN** `WebhookMapper::insert()` is called
- **THEN** `setOrganisationOnCreate()` MUST automatically set the `organisation` field based on the active session
- **AND** the `organisation` field from the request data MUST be stripped by the controller to prevent spoofing

#### Scenario: RBAC permission check on mutation operations
@e2e exclude a server-side rule (verifyRbacPermission() and verifyOrganisationAccess() on webhook update) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user attempts to update a webhook
- **WHEN** `WebhookMapper::update()` is called
- **THEN** `verifyRbacPermission('update', 'webhook')` MUST verify the user has the required role
- **AND** `verifyOrganisationAccess()` MUST confirm the webhook belongs to the user's organisation

### Requirement: Request interception MUST support pre-event webhooks
`WebhookService::interceptRequest()` MUST allow webhooks to be notified before a controller action executes, enabling pre-processing and validation by external systems.

#### Scenario: Webhook configured for request interception
@e2e exclude a server-side rule (interceptRequest() delivers request data as a CloudEvent to interception webhooks) with no screen of its own; asserted by PHPUnit
- **GIVEN** a webhook with `configuration: { "interceptRequests": true }` and events matching `ObjectCreatingEvent`
- **WHEN** an object creation request arrives
- **THEN** `findWebhooksForInterception()` MUST find this webhook among enabled webhooks
- **AND** `interceptRequest()` MUST deliver the request data as a CloudEvent-formatted payload

#### Scenario: Interception event type to class conversion
@e2e exclude a server-side rule (eventTypeToEventClass() maps object.creating to ObjectCreatingEvent) with no screen of its own; asserted by PHPUnit
- **GIVEN** an interception event type `"object.creating"`
- **WHEN** `eventTypeToEventClass()` converts it
- **THEN** the result MUST be `"OCA\OpenRegister\Event\ObjectCreatingEvent"`

#### Scenario: Multiple intercepting webhooks processed independently
@e2e exclude a background outbound delivery (one failing interception webhook does not stop the others) with no screen of its own; asserted by PHPUnit
- **GIVEN** two webhooks configured for request interception on the same event
- **WHEN** one webhook delivery fails
- **THEN** the error MUST be logged but processing MUST continue for the remaining webhook
- **AND** the original request data MUST be returned unchanged

### Requirement: Webhook entity MUST include mapping field in database migration
The `mapping` column MUST be added to the `oc_openregister_webhooks` table via migration `Version1Date20260308120000`.

#### Scenario: Migration adds nullable mapping column
@e2e exclude a pure migration rule (Version1Date20260308120000 adds a nullable mapping column) with no screen of its own; asserted by PHPUnit
- **GIVEN** the existing webhooks table without a `mapping` column
- **WHEN** the migration runs
- **THEN** a nullable integer column `mapping` MUST be added
- **AND** existing webhooks MUST have `mapping = null` (no change to existing behavior)

#### Scenario: Migration is idempotent
@e2e exclude a database migration run twice; no UI exists for it
- **GIVEN** the `mapping` column already exists
- **WHEN** the migration runs again
- **THEN** it MUST return `null` without modifying the schema (checked via `$table->hasColumn('mapping')`)

#### Scenario: Migration handles missing table gracefully
@e2e exclude a pure migration rule (mapping migration returns null when the webhooks table is absent) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `openregister_webhooks` table does not exist (fresh install before webhooks migration)
- **WHEN** the mapping migration runs
- **THEN** it MUST return `null` without error (checked via `$schema->hasTable()`)

### Requirement: Existing webhook features MUST work with mapped payloads
All existing webhook delivery features (signing, retry, logging, filtering) MUST remain fully functional when a mapping transformation is applied.

#### Scenario: Retry with mapped payload uses same payload
@e2e exclude a background job (WebhookRetryJob resends the stored mapped payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a mapped webhook delivery fails
- **WHEN** the retry policy triggers via `WebhookRetryJob`
- **THEN** the same mapped payload MUST be retried (mapping is applied once during `buildPayload()`, not re-executed on retry)
- **AND** this is guaranteed because the `WebhookLog.payload` stores the final payload and `requestBody` stores the JSON for retry

#### Scenario: Webhook logging records mapped payload
@e2e exclude a background outbound delivery (WebhookLog.payload holds the mapped payload) with no screen of its own; asserted by PHPUnit
- **GIVEN** a mapped webhook is delivered
- **THEN** the `WebhookLog.payload` MUST contain the mapped payload (what was actually sent to the subscriber)

### Requirement: Mapping Transformation Engine Semantics

The system MUST transform an input array into an output array according to a `Mapping`
entity's declarative rules via `MappingService::executeMapping(Mapping $mapping, array
$input, bool $list = false): array`, independent of any caller (webhook delivery, sync,
enrichment). The engine MUST support the following semantics:

- **Dot-notation source lookup**: each mapping rule's value is first looked up against the
  input using dot-notation (`adbario/php-dot-notation`); when the input contains that path,
  the resolved value is copied to the rule's key.
- **Twig rendering**: when the rule value is not a present input path, it MUST be rendered
  as a Twig template against the original input, with HTML entities decoded; a render
  failure MUST throw an `Exception` naming the mapping, key, and value.
- **Pass-through**: when the mapping's `passThrough` flag is true, the full input MUST seed
  the output before rules are applied; otherwise the output starts empty.
- **Key encoding**: input keys MUST have `.` encoded to a safe token before dot-notation
  processing so literal dots in keys are not misread as path separators.
- **List mode**: when `$list` is true, the engine MUST apply the mapping to each element of
  the input, supporting a `listInput` envelope that carries extra shared values merged into
  every element.

#### Scenario: Source path is copied via dot-notation
@e2e exclude a PHP service call (MappingService::executeMapping() dot-notation copy) with no screen of its own; asserted by PHPUnit
- **GIVEN** a mapping rule whose value matches a dot-notation path present in the input
- **WHEN** `executeMapping()` runs
- **THEN** the input value at that path MUST be copied to the rule's output key

#### Scenario: Missing source path is rendered as Twig
@e2e exclude a PHP service call (MappingService::executeMapping() Twig rendering and render-failure exception) with no screen of its own; asserted by PHPUnit
- **GIVEN** a mapping rule whose value is not a present input path
- **WHEN** `executeMapping()` runs
- **THEN** the value MUST be rendered as a Twig template against the original input
- **AND** a Twig render failure MUST throw an exception naming the mapping, key, and value

#### Scenario: Pass-through seeds the output
@e2e exclude a PHP service call (MappingService::executeMapping() passThrough seeding) with no screen of its own; asserted by PHPUnit
- **GIVEN** a mapping with `passThrough` true
- **WHEN** `executeMapping()` runs
- **THEN** the full input MUST be present in the output before the rules overwrite mapped keys

#### Scenario: List mode maps each element
@e2e exclude a PHP service call (MappingService::executeMapping() list mode) with no screen of its own; asserted by PHPUnit
- **GIVEN** `$list` is true and the input is a collection
- **WHEN** `executeMapping()` runs
- **THEN** the mapping MUST be applied to each element and the results returned keyed as the input

### Requirement: Webhook delivery logs MUST be listable per-webhook and globally
`WebhooksController` MUST expose two delivery-log listing endpoints in addition to the
already-specified `logStats` endpoint: `GET /api/webhooks/{id}/logs` (per-webhook) and
`GET /api/webhooks/logs` (all webhooks). Both are `@NoAdminRequired` / `@NoCSRFRequired`, accept
`limit` (default 50) and `offset` (default 0) query parameters, and return `{ results, total }`.
The per-webhook endpoint MUST validate webhook existence first and the global endpoint MUST
support optional `webhook_id` and `success` filtering.

#### Scenario: List logs for a specific webhook
@e2e exclude an HTTP contract (GET /api/webhooks/{id}/logs returns results and total) with no screen of its own; asserted by PHPUnit
- **GIVEN** webhook ID `7` exists with delivery history
- **WHEN** `GET /api/webhooks/7/logs?limit=50&offset=0` is called
- **THEN** the response MUST return HTTP 200 with `{ "results": [...WebhookLog...], "total": <count> }`
- **AND** logs MUST be fetched via `WebhookLogMapper::findByWebhook(webhookId, limit, offset)`

#### Scenario: Logs for a non-existent webhook
@e2e exclude an HTTP contract (404 on GET /api/webhooks/{id}/logs of an unknown id) with no screen of its own; asserted by PHPUnit
- **GIVEN** no webhook exists with ID `999`
- **WHEN** `GET /api/webhooks/999/logs` is called
- **THEN** the response MUST return HTTP 404 with `{ "error": "Webhook not found" }`

#### Scenario: Log retrieval failure
@e2e exclude an HTTP contract (500 "Failed to retrieve webhook logs" when the log mapper throws) with no screen of its own; asserted by PHPUnit
- **GIVEN** the log mapper throws a non-`DoesNotExistException`
- **WHEN** the logs endpoint is called
- **THEN** the error MUST be logged and the response MUST return HTTP 500 with `{ "error": "Failed to retrieve webhook logs" }`

#### Scenario: List all logs with default total
@e2e exclude an HTTP contract (GET /api/webhooks/logs returns paginated logs and the unpaginated total) with no screen of its own; asserted by PHPUnit
- **WHEN** `GET /api/webhooks/logs` is called with no filters
- **THEN** the response MUST return paginated logs from `WebhookLogMapper::findAll(limit, offset)`
- **AND** `total` MUST be the count of all logs (unpaginated)

#### Scenario: Filter all logs by webhook_id
@e2e exclude an HTTP contract (GET /api/webhooks/logs?webhook_id= scopes results and total) with no screen of its own; asserted by PHPUnit
- **GIVEN** `GET /api/webhooks/logs?webhook_id=7`
- **WHEN** `webhook_id` is non-empty and not `"0"`
- **THEN** logs MUST be scoped to webhook `7` via `findByWebhook()` and `total` MUST reflect that webhook's full count

#### Scenario: Filter all logs by success status
@e2e exclude an HTTP contract (GET /api/webhooks/logs?success= filters results and recomputes total) with no screen of its own; asserted by PHPUnit
- **GIVEN** `GET /api/webhooks/logs?success=false`
- **WHEN** `success` is one of `true`/`1`/`false`/`0`
- **THEN** the returned logs MUST be filtered to entries whose `getSuccess()` matches the boolean
- **AND** `total` MUST be recomputed against the success-filtered full set

### Requirement: Webhook transport internals MUST configure delivery and normalize event identifiers

The webhook delivery layer MUST initialize an HTTP client tolerant of webhook endpoints, resolve dot-notation filter keys against the payload, and normalize event identifiers between the dotted event-type form and the fully qualified event class form. These helpers underpin filtering, the standard payload, and request interception.

#### Scenario: HTTP client is configured for webhook delivery
@e2e exclude a PHP service call (initializeHttpClient() Guzzle options) with no screen of its own; asserted by PHPUnit

- **GIVEN** the webhook service is constructed
- **WHEN** `initializeHttpClient()` runs
- **THEN** it MUST build a Guzzle client with `timeout: 30`, `connect_timeout: 10`, `verify: false` (self-signed endpoints allowed), `allow_redirects: true`, and `http_errors: false` so 4xx/5xx responses are handled manually rather than thrown

#### Scenario: Dot-notation filter key resolution
@e2e exclude a PHP service call (WebhookService::getNestedValue() dot-notation traversal) with no screen of its own; asserted by PHPUnit

- **GIVEN** a payload and a filter key such as `object.status`
- **WHEN** `getNestedValue()` traverses the payload
- **THEN** it MUST descend each dot-separated segment and return the nested value, or `null` when any segment is absent

#### Scenario: Short event name derivation
@e2e exclude a PHP service call (getShortEventName() returns the trailing class segment) with no screen of its own; asserted by PHPUnit

- **GIVEN** a fully qualified event class such as `OCA\OpenRegister\Event\ObjectCreatedEvent`
- **WHEN** `getShortEventName()` runs
- **THEN** it MUST return the trailing class segment `ObjectCreatedEvent`, which is the value enriched onto mapping input as `event`

#### Scenario: Event-type to event-class mapping
@e2e exclude a PHP service call (eventTypeToEventClass() capitalisation and created default) with no screen of its own; asserted by PHPUnit

- **GIVEN** a dotted interception event type such as `object.creating`
- **WHEN** `eventTypeToEventClass()` runs
- **THEN** it MUST return `OCA\OpenRegister\Event\ObjectCreatingEvent`, capitalizing the entity and action segments and defaulting the action to `created` when absent

#### Scenario: CloudEvent datacontenttype derives from the request
@e2e exclude a PHP service call (CloudEventFormatter::getContentTypeHeader() fallback to application/json) with no screen of its own; asserted by PHPUnit

- **GIVEN** an intercepted HTTP request being formatted as a CloudEvent
- **WHEN** `CloudEventFormatter::getContentTypeHeader()` runs
- **THEN** it MUST return the request's `Content-Type` header when present, otherwise default to `application/json`

### Requirement: REQ-WHMAP-001 A webhook payload mapping is chosen and previewed on screen

The webhook dialog SHALL let an administrator choose the payload mapping and preview the mapped payload, and the preview SHALL equal what a delivery would send.

#### Scenario: an administrator shapes the payload

- **GIVEN** a mapping `to-zgw-notification` and a webhook on object creation
- **WHEN** the administrator picks the mapping in the webhook dialog and presses preview
- **THEN** the preview shows the mapped payload, and the next delivery sends the same shape
- @e2e exclude covered by src/modals/webhook/EditWebhook.logic.spec.js 'picks a mapping and drops a stale preview' and 'previews the payload for the mapping and event' (jest; the dialog sends the picked mapping to the preview endpoint and shows its answer) and tests/Unit/Controller/WebhookMappingPreviewTest.php::testThePreviewIsWhatTheDeliverySends (phpunit; the previewed payload is the mapped body the delivery builds)

### Requirement: Request interception MUST short-circuit via a cached tenant-agnostic flag when no interception webhook exists

The system SHALL maintain a per-event-type boolean flag — "does ANY enabled webhook configured for request interception exist for this event type, across ALL organisations" — in a distributed cache. Before querying webhooks, `interceptRequest` SHALL consult this flag: a cached `false` SHALL return the original request data without ANY webhook table query; a cached `true` SHALL proceed with the organisation-filtered interception lookup; a cache miss SHALL compute the flag from a tenant-agnostic scan (no organisation filter) and store it. The flag MUST NOT be cached per organisation: the cached answer must be valid for every tenant, so one tenant's "no webhooks" can never disable another tenant's interception hooks. The flag SHALL be invalidated on every webhook insert, update, and delete, and SHALL additionally expire via a short TTL as a safety net. The flag SHALL only be cached when a genuinely DISTRIBUTED memory cache backend is configured (`ICacheFactory::isAvailable()`): without one, the distributed-cache factory falls back to a node-local cache, and a stale node-local `false` could let one node's writes bypass an interception webhook created on another node. Without a distributed backend (or without any cache backend) the system SHALL fall back to computing the flag on each call (pre-cache behaviour).

#### Scenario: Zero interception webhooks — object write skips the webhook table
@e2e exclude a server-side rule (a cached false interception flag skips every webhook table query) with no screen of its own; asserted by PHPUnit
- **GIVEN** the cached flag for `object.creating` is `false`
- **WHEN** an object create request is intercepted
- **THEN** the original request data is returned
- **AND** no webhook table query of any kind is executed

#### Scenario: Cache miss computes and stores the flag
@e2e exclude a server-side rule (interception flag computed tenant-agnostically and cached on a miss) with no screen of its own; asserted by PHPUnit
- **GIVEN** no cached flag exists for `object.creating` and no enabled interception webhook exists in any organisation
- **WHEN** an object create request is intercepted
- **THEN** the tenant-agnostic scan runs once, the flag is stored as `false`, and the original request data is returned without the organisation-filtered lookup

#### Scenario: Global true still applies organisation filtering
@e2e exclude a server-side rule (a cached true interception flag still runs the organisation-filtered lookup) with no screen of its own; asserted by PHPUnit
- **GIVEN** the cached flag for `object.creating` is `true` because another organisation has an interception webhook
- **WHEN** an object create request is intercepted for an organisation without interception webhooks
- **THEN** the organisation-filtered lookup runs and finds no applicable webhooks
- **AND** the original request data is returned

#### Scenario: Webhook CRUD invalidates the flag
@e2e exclude a server-side rule (webhook insert, update and delete invalidate the cached interception flags) with no screen of its own; asserted by PHPUnit
- **GIVEN** a cached `false` flag for `object.creating`
- **WHEN** a webhook is created, updated, or deleted
- **THEN** the cached flags for all event types are invalidated so the next interception recomputes them

#### Scenario: No distributed cache backend disables the fast-path cache
@e2e exclude a server-side rule (no interception flag cached without a distributed cache backend) with no screen of its own; asserted by PHPUnit
- **GIVEN** no distributed memory cache is configured (the cache factory reports unavailable)
- **WHEN** an object create request is intercepted
- **THEN** no flag is read from or written to any cache backend
- **AND** the interception-webhook existence check is computed from the database (pre-cache behaviour)

### Requirement: Request-interception delivery MUST be hard-capped at 2 seconds connect and total

Because interception blocks the object write by design, the synchronous interception delivery SHALL apply a hard cap of 2 seconds to both the connect timeout and the total request timeout, expressed as a named class constant. The cap SHALL only lower timeouts: a webhook whose own configured timeout is shorter keeps it, and a non-positive per-webhook timeout (HTTP-client semantics: wait forever) SHALL be forced to the cap. Asynchronous post-save deliveries SHALL keep the per-webhook timeout and SHALL NOT receive the cap.

#### Scenario: Slow interception endpoint cannot stall writes beyond the cap
@e2e exclude a timing property (2 s connect and total cap on interception delivery) not observable in a page; asserted by PHPUnit
- **GIVEN** an interception webhook whose configured timeout is 30 seconds
- **WHEN** it is delivered on the interception path
- **THEN** the delivery uses a 2-second total timeout and a 2-second connect timeout

#### Scenario: Shorter per-webhook timeout is preserved
@e2e exclude a timing property (a 1 s per-webhook timeout kept on the interception path) not observable in a page; asserted by PHPUnit
- **GIVEN** an interception webhook whose configured timeout is 1 second
- **WHEN** it is delivered on the interception path
- **THEN** the delivery uses a 1-second total timeout (the cap never raises a timeout)

#### Scenario: Async delivery keeps per-webhook timeout
@e2e exclude a timing property (async delivery keeps the 30 s per-webhook timeout, no cap) not observable in a page; asserted by PHPUnit
- **GIVEN** a webhook delivered through the asynchronous post-save path with a configured 30-second timeout
- **WHEN** the delivery request is issued
- **THEN** the total timeout is 30 seconds and no interception connect-timeout cap is applied

### Requirement: A per-target webhook delivers only to the URL it is given (REQ-PTD-001)

A webhook whose `configuration.perTargetDelivery` is true SHALL be a delivery
template. `WebhookService::dispatchTo()` SHALL check the URL it is given with
the same outbound guard as a stored webhook URL and queue one delivery job for
that URL; the job SHALL send to that URL with the webhook's method, headers,
secret and timeout, log the attempt on the webhook, and a retry SHALL go to the
URL of the failed attempt. An event fan-out SHALL never send to a per-target
webhook, and the target SHALL never be stored as the webhook's own URL.
`dispatchTo()` SHALL refuse a webhook that is not per target.

#### Scenario: An app sends one event to a peer
@e2e exclude a PHP service call (WebhookService::dispatchTo() queues one delivery job to the given URL) with no screen of its own; asserted by PHPUnit

- **GIVEN** a webhook with `configuration.perTargetDelivery` true
- **WHEN** an app calls `dispatchTo()` with that webhook, an event and `https://peer.example.org/api/directory`
- **THEN** one delivery job is queued with that URL as its target
- **AND** the delivery is sent to that URL and logged on the webhook

#### Scenario: A failed delivery is retried to the same peer
@e2e exclude a background job (per-target retry sent to the URL of the failed attempt) with no screen of its own; asserted by PHPUnit

- **GIVEN** a per-target delivery to a peer failed
- **WHEN** the retry job runs
- **THEN** the retry is sent to the URL of the failed attempt

#### Scenario: The event fan-out skips the template
@e2e exclude a server-side rule (event fan-out queues nothing for a perTargetDelivery webhook) with no screen of its own; asserted by PHPUnit

- **GIVEN** a per-target webhook subscribed to an event
- **WHEN** that event is dispatched to its webhooks
- **THEN** no delivery is queued for the per-target webhook

#### Scenario: An internal address is refused before anything is queued
@e2e exclude a security property (dispatchTo() refuses an internal address before queueing) not observable in a page; asserted by PHPUnit

- **GIVEN** a per-target webhook
- **WHEN** an app calls `dispatchTo()` with `http://169.254.169.254/`
- **THEN** the call is refused and no job is queued

### Requirement: A webhook may send the event payload as it is (REQ-PTD-002)

A webhook whose `configuration.payloadAsIs` is true SHALL send the event
payload itself as the request body, without the `event`/`webhook`/`data`
envelope, the CloudEvents format or a mapping, so a receiver that reads its
own fields at the top level keeps working when its sender moves onto
OpenRegister's delivery. The headers, signature, timeout and retry policy SHALL
apply as for any other webhook.

#### Scenario: A peer reads the directory field it always read
@e2e exclude a background outbound delivery (payloadAsIs sends the event payload as the body) with no screen of its own; asserted by PHPUnit

- **GIVEN** a webhook with `configuration.payloadAsIs` true
- **WHEN** an event with payload `{directory, timestamp, source}` is delivered through it
- **THEN** the request body is exactly `{directory, timestamp, source}`

### Requirement: A person with the right may own webhook subscriptions

A webhook SHALL have an optional owner. A user holding the `webhook.own` action
right SHALL be able to create, list, read, update, test and delete webhooks they
own, and read their delivery logs, through `/api/webhooks`. They SHALL NOT see
or change any webhook they do not own; such a webhook SHALL answer 404. The
right SHALL be seeded to administrators only. A webhook without an owner SHALL
remain an administrator's.

#### Scenario: a project owner creates a subscription
@e2e exclude an HTTP contract (201 with owner set on POST /api/webhooks by a webhook.own holder) with no screen of its own; asserted by PHPUnit

- **GIVEN** an administrator who granted `webhook.own` to the group `planninq-owners`
- **AND** a project owner in that group who can read the planninq register and its task schema
- **WHEN** the project owner calls `POST /api/webhooks` with a URL, the object created and updated events, and `filters` naming the planninq register and task schema
- **THEN** the response is 201 and the webhook's `owner` is the project owner
- **AND** `GET /api/webhooks` for that owner lists only this webhook

#### Scenario: another user's webhook is not found
@e2e exclude an HTTP contract (404 on GET /api/webhooks/{id} of another owner's webhook) with no screen of its own; asserted by PHPUnit

- **GIVEN** a second member of `planninq-owners`
- **WHEN** they call `GET /api/webhooks/{id}` for the first owner's webhook
- **THEN** the response is 404

#### Scenario: a user without the right is refused as today
@e2e exclude an HTTP contract (403 on GET /api/webhooks without webhook.own) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user who does not hold `webhook.own` and is not an administrator
- **WHEN** they call `GET /api/webhooks`
- **THEN** the response is 403

### Requirement: An owned webhook is limited to object events in one scope

An owned webhook SHALL subscribe to one or more of the object created, updated
and deleted events, never to an empty event list, and SHALL name one register
and one or more schemas that its owner may read. It SHALL NOT intercept
requests or allow private targets. A refusal SHALL name the field.

#### Scenario: an owned webhook without a scope is refused
@e2e exclude an HTTP contract (422 naming events on POST /api/webhooks of an unscoped owned webhook) with no screen of its own; asserted by PHPUnit

- **GIVEN** the project owner from above
- **WHEN** they call `POST /api/webhooks` with a URL and `events: []` and no `filters`
- **THEN** the response is 422 and its message names `events`

### Requirement: An owned webhook delivers only what its owner may read

Delivery for an owned webhook SHALL re-read the record as its owner, with
object and property rules applied, and SHALL send that reading instead of the
event's full record. It SHALL NOT deliver a record the owner cannot read, SHALL
NOT send the previous version of an updated record, and SHALL send identifiers
only for a deleted record. When the owner is disabled, deleted or no longer
holds `webhook.own`, the webhook SHALL be disabled and SHALL deliver nothing.

#### Scenario: a hidden property never leaves
@e2e exclude a background outbound delivery (owned webhook body omits properties the owner may not read) with no screen of its own; asserted by PHPUnit

- **GIVEN** a task schema whose `budget` property the project owner may not read
- **AND** the project owner's webhook on that schema
- **WHEN** a manager updates a task's `budget` and `title`
- **THEN** the receiver gets a signed POST whose `newObject` carries the new `title` and no `budget`, and no `oldObject`

#### Scenario: a revoked right stops delivery
@e2e exclude a background outbound delivery (owned webhook disabled and silent once webhook.own is revoked) with no screen of its own; asserted by PHPUnit

- **GIVEN** the project owner's webhook
- **WHEN** an administrator removes the owner from `planninq-owners` and a task is then updated
- **THEN** nothing is delivered and the webhook reads `enabled: false`

## Current Implementation Status

**Fully implemented.** All core requirements are in place:

- `lib/Db/Webhook.php` -- Webhook entity with 23 fields including `protected ?int $mapping = null` for optional mapping reference, `retryPolicy`, `maxRetries`, `secret`, `filters`, `configuration`, organisation scoping, UUID, and delivery statistics counters
- `lib/Db/WebhookMapper.php` -- Mapper with multi-tenancy via `MultiTenancyTrait`, RBAC verification, `findForEvent()` matching, `findEnabled()`, `updateStatistics()`, `createFromArray()`, `updateFromArray()`, and table existence checks
- `lib/Db/WebhookLog.php` -- Log entity with `webhook`, `eventClass`, `payload`, `url`, `method`, `success`, `statusCode`, `requestBody`, `responseBody`, `errorMessage`, `attempt`, `nextRetryAt`, `created`
- `lib/Db/WebhookLogMapper.php` -- Mapper with `findByWebhook()`, `findFailedForRetry()`, `getStatistics()`
- `lib/Service/WebhookService.php` -- Core service with `dispatchEvent()`, `deliverWebhook()`, `buildPayload()` (3-strategy priority), `applyMappingTransformation()`, `passesFilters()` with dot-notation, `sendRequest()` with HMAC signing, `interceptRequest()` for pre-event webhooks, retry scheduling with exponential/linear/fixed backoff
- `lib/Service/Webhook/CloudEventFormatter.php` -- CloudEvents 1.0 formatter for both events (`formatAsCloudEvent()`) and requests (`formatRequestAsCloudEvent()`)
- `lib/Service/MappingService.php` -- Twig-based mapping engine with `executeMapping()`, supports dot-notation, casting, passThrough, unset
- `lib/Listener/WebhookEventListener.php` -- Event listener handling 36+ event types across 11 entity categories (object, register, schema, application, agent, source, configuration, view, conversation, organisation), extracting structured payloads
- `lib/BackgroundJob/WebhookDeliveryJob.php` -- Async delivery via Nextcloud's `QueuedJob`
- `lib/BackgroundJob/WebhookRetryJob.php` -- Retry processing via `TimedJob` with 5-minute interval
- `lib/Controller/WebhooksController.php` -- Full REST API: `index()`, `show()`, `create()`, `update()`, `destroy()`, `test()`, `events()`, `logs()`, `logStats()`, `allLogs()`, `retry()`
- `lib/Migration/Version1Date20260308120000.php` -- Database migration adding nullable `mapping` column
- `lib/Twig/MappingExtension.php` and `lib/Twig/MappingRuntime.php` -- Twig runtime functions for mapping templates

## Standards & References
- CloudEvents 1.0 Specification (https://cloudevents.io/) -- used for `specversion`, `type`, `source`, `id`, `time`, `datacontenttype`, `subject`, `dataschema`
- Twig Template Engine (https://twig.symfony.com/) -- used for mapping transformations via `MappingService`
- HMAC-SHA256 (RFC 2104) -- used for webhook signature verification via `hash_hmac('sha256', ...)`
- HTTP Webhooks pattern (industry convention) -- POST with JSON body, signature header, retry with backoff
- VNG Notificaties API (https://notificaties-api.vng.cloud/) -- compatible via Twig mapping (not hardcoded)
- Nextcloud IEventDispatcher -- used for internal PHP event dispatch
- Nextcloud QueuedJob / TimedJob -- used for async delivery and retry processing

## Cross-References
- **event-driven-architecture** spec -- defines the CloudEvents event bus that webhooks deliver; webhooks are the HTTP transport mechanism for the event bus
- **notificatie-engine** spec -- webhooks are one of the notification channels (alongside email and in-app); notification rules can trigger webhook delivery
- **workflow-integration** spec -- n8n workflows can be triggered via webhook URLs; `N8nAdapter::executeWorkflow()` sends data to n8n webhook endpoints, and OpenRegister webhooks can POST events to n8n webhook triggers

## Specificity Assessment
- **Specific enough to implement?** Yes -- every requirement has concrete scenarios with exact method names, field names, and expected behaviors grounded in the actual codebase.
- **Missing/ambiguous:** Batch delivery (sending multiple events in a single HTTP request) is not yet specified or implemented. Dead-letter queue handling after all retries are exhausted is referenced in event-driven-architecture but not yet implemented in webhook service.
- **Open questions:** Whether webhook versioning (payload format versioning) should be supported as a separate configuration option.

## Nextcloud Integration Analysis

- **Status**: Fully implemented in OpenRegister
- **Nextcloud Core Integration**: `WebhookDeliveryJob` extends `QueuedJob` and `WebhookRetryJob` extends `TimedJob` for Nextcloud's background job system. Events are dispatched via `IEventDispatcher`. Multi-tenancy uses `IUserSession` and `IGroupManager` for RBAC. HTTP client uses GuzzleHttp. Webhook entity uses `OCP\AppFramework\Db\Entity` base class. Controller extends `OCP\AppFramework\Controller` with `#[NoAdminRequired]` and `#[NoCSRFRequired]` attributes.
- **Recommendation**: Mark as implemented. The architecture provides dual delivery paths: OpenRegister's own webhook system (this spec) and Nextcloud's native webhook forwarding via `IWebhookCompatibleEvent`.
