---
status: done
---

# Realtime Updates

**OpenSpec changes**: `add-live-updates` (in-progress — implements the deferred notify_push transport; see [change delta](../../changes/add-live-updates/specs/realtime-updates/spec.md))

## Purpose

Provide live data synchronization to connected clients so that register object mutations (create, update, delete) are pushed immediately without manual page refresh. The system MUST offer Server-Sent Events (SSE) as the primary transport, with Nextcloud's notify_push integration as a complementary channel, and graceful fallback to polling. All realtime channels MUST be authorization-aware, meaning users only receive events for objects their RBAC permissions allow them to see, and MUST support topic-based subscriptions at the register, schema, and individual object level.

**Source**: Gap identified in cross-platform analysis; PocketBase provides SSE-based realtime subscriptions per collection/record with auth-aware filtering, Directus offers WebSocket connectivity with UID-based subscription management and permission-filtered broadcasts, and five platforms total offer real-time capabilities. See also: `event-driven-architecture` (CloudEvents format, event bus transports), `webhook-payload-mapping` (payload transformation via Twig mappings), `notificatie-engine` (notification channels and batching).

## Requirements

### Requirement: The system MUST provide a dedicated SSE endpoint for object change events
A Server-Sent Events endpoint MUST stream object change events (create, update, delete) to connected clients in real time. The endpoint MUST follow the W3C Server-Sent Events specification and use `text/event-stream` content type. The endpoint MUST be separate from the existing GraphQL subscription controller, providing a REST-native channel at `/api/sse/{register}/{schema}`.

#### Scenario: Client connects to SSE endpoint and receives create event
@e2e exclude an HTTP contract (object.created SSE message on GET /api/sse/{register}/{schema}) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to `GET /api/sse/zaken/meldingen` with `Accept: text/event-stream`
- **WHEN** another user creates a new melding object with UUID `melding-new-1`
- **THEN** the connected client MUST receive an SSE message with:
  - `id`: a monotonically increasing event ID (e.g., `evt_000042`)
  - `event`: `object.created`
  - `data`: a JSON object containing `uuid`, `register`, `schema`, `action`, `timestamp` (ISO 8601), and `object` (the full object data including all properties)

#### Scenario: Client receives update event with changed fields
@e2e exclude an HTTP contract (object.updated SSE message with a changed array) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to `GET /api/sse/zaken/meldingen`
- **WHEN** melding `melding-1` is updated (status changed from `nieuw` to `in_behandeling`)
- **THEN** the client MUST receive an SSE message with:
  - `event`: `object.updated`
  - `data`: JSON containing the object UUID, full updated object data, and a `changed` array listing the modified field names (e.g., `["status"]`)

#### Scenario: Client receives delete event
@e2e exclude an HTTP contract (object.deleted SSE message carrying only uuid, register and schema) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to `GET /api/sse/zaken/meldingen`
- **WHEN** object `melding-5` is deleted
- **THEN** the client MUST receive an SSE message with:
  - `event`: `object.deleted`
  - `data`: JSON containing only the deleted object's UUID, register, and schema (no full object data, as the object no longer exists)

#### Scenario: SSE response headers are correctly set
@e2e exclude an HTTP contract (text/event-stream, no-cache, keep-alive and X-Accel-Buffering headers on the SSE response) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client sends `GET /api/sse/zaken/meldingen`
- **WHEN** the server accepts the connection
- **THEN** the response MUST include headers:
  - `Content-Type: text/event-stream`
  - `Cache-Control: no-cache`
  - `Connection: keep-alive`
  - `X-Accel-Buffering: no` (to prevent nginx buffering)

### Requirement: The SSE endpoint MUST support topic-based channel subscriptions
Clients MUST be able to subscribe at three granularity levels: all changes in a register, all changes in a specific schema within a register, or changes to a single object. The URL pattern MUST determine the subscription scope.

#### Scenario: Subscribe to all changes in a register
@e2e exclude an HTTP contract (register-level SSE subscription on GET /api/sse/{register}) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the client connects to `GET /api/sse/zaken`
- **WHEN** objects are created in schemas `meldingen`, `vergunningen`, and `vertrouwelijk` within register `zaken`
- **THEN** the client MUST receive events for all three schemas (subject to RBAC filtering)

#### Scenario: Subscribe to a specific schema
@e2e exclude an HTTP contract (schema-level SSE subscription delivers only that schema) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the client connects to `GET /api/sse/zaken/meldingen`
- **WHEN** objects are created in both `meldingen` and `vergunningen`
- **THEN** the client MUST only receive events for `meldingen`
- **AND** events for `vergunningen` MUST NOT be delivered on this connection

#### Scenario: Subscribe to a specific object
@e2e exclude an HTTP contract (object-level SSE subscription on GET /api/sse/{register}/{schema}/{id}) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the client connects to `GET /api/sse/zaken/meldingen/melding-uuid-123`
- **WHEN** `melding-uuid-123` is updated and `melding-uuid-456` is also updated
- **THEN** the client MUST only receive the update event for `melding-uuid-123`
- **AND** this subscription level MUST be used for detail view real-time updates

#### Scenario: Subscribe to multiple topics via query parameter
@e2e exclude an HTTP contract (multi-topic SSE subscription via ?topics=) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the client connects to `GET /api/sse?topics=zaken/meldingen,zaken/vergunningen`
- **WHEN** events occur in both schemas
- **THEN** the client MUST receive events from both subscribed topics on a single SSE connection
- **AND** each event's data MUST include the source `register` and `schema` for client-side routing

### Requirement: SSE events MUST be authorization-aware via RBAC filtering
Clients MUST only receive events for objects they are authorized to access. The RBAC check MUST be performed server-side before event delivery, using the same `PermissionHandler.hasPermission()` logic used for REST API access control.

#### Scenario: Events filtered by schema-level read permission
@e2e exclude a server-side authorisation rule (SSE events withheld for schemas the user cannot read, nothing leaked) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** user `medewerker-1` has read access to schema `meldingen` but NOT to schema `vertrouwelijk`
- **AND** user `medewerker-1` is connected to `GET /api/sse/zaken` (register-level subscription)
- **WHEN** an object is created in schema `vertrouwelijk`
- **THEN** `medewerker-1` MUST NOT receive the creation event
- **AND** no indication that the event occurred MUST be leaked (no empty event, no event count change)

#### Scenario: Events delivered for all authorized schemas
@e2e exclude a server-side authorisation rule (SSE events delivered for every readable schema) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** user `behandelaar-1` has read access to schemas `meldingen` and `vergunningen`
- **AND** user `behandelaar-1` is connected to `GET /api/sse/zaken`
- **WHEN** objects are created in both schemas simultaneously
- **THEN** `behandelaar-1` MUST receive events for both schemas

#### Scenario: Multi-tenancy filtering on events
@e2e exclude a server-side authorisation rule (SSE events of another organisation withheld under multi-tenancy) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** multi-tenancy is enabled and user `org-a-user` belongs to organization `org-a`
- **AND** user `org-a-user` is connected to `GET /api/sse/zaken/meldingen`
- **WHEN** a melding owned by organization `org-b` is created
- **THEN** `org-a-user` MUST NOT receive the event
- **AND** events for `org-a` meldingen MUST be delivered normally

#### Scenario: Admin user receives all events regardless of RBAC
@e2e exclude a server-side authorisation rule (admin receives SSE events of every schema unfiltered) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** an admin user is connected to `GET /api/sse/zaken`
- **WHEN** objects are created across all schemas including restricted ones
- **THEN** the admin MUST receive events for all schemas without filtering

### Requirement: The SSE endpoint MUST support authentication
SSE connections MUST be authenticated using the same mechanisms as the REST API. The endpoint MUST support Nextcloud session cookies, Bearer token authentication, and Basic authentication for API consumers.

#### Scenario: Authenticate via Nextcloud session cookie
@e2e exclude an HTTP contract (SSE endpoint authenticates an EventSource by the Nextcloud session cookie) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a user is logged into the Nextcloud web interface
- **WHEN** the frontend JavaScript creates an `EventSource` connection to `/api/sse/zaken/meldingen`
- **THEN** the browser MUST send the session cookie automatically
- **AND** the SSE endpoint MUST authenticate the user via the Nextcloud session

#### Scenario: Authenticate via Bearer token
@e2e exclude an HTTP contract (SSE endpoint accepts Authorization: Bearer or ?token=) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** an external client has a valid API token
- **WHEN** the client connects to the SSE endpoint with `Authorization: Bearer <token>`
- **THEN** the connection MUST be authenticated and events delivered according to the token's permissions
- **AND** if the `EventSource` API does not support custom headers, the token MUST be accepted as a query parameter `?token=<token>`

#### Scenario: Reject unauthenticated SSE connections
@e2e exclude an HTTP contract (401 and no stream on an unauthenticated GET /api/sse/{register}/{schema}) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client connects to `GET /api/sse/zaken/meldingen` without any authentication
- **WHEN** the server processes the connection
- **THEN** the server MUST respond with HTTP 401 Unauthorized
- **AND** no SSE stream MUST be opened

### Requirement: SSE connections MUST support automatic reconnection with event replay
The SSE client MUST automatically reconnect after connection drops and the server MUST replay missed events using the `Last-Event-ID` header, as specified by the W3C SSE standard.

#### Scenario: Reconnect and replay after network interruption
@e2e exclude an HTTP contract (Last-Event-ID replay of buffered SSE events on reconnect) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to the SSE endpoint and has received events up to ID `evt_000042`
- **WHEN** the connection drops and the client reconnects
- **THEN** the client's `EventSource` MUST automatically send `Last-Event-ID: evt_000042`
- **AND** the server MUST replay all buffered events after `evt_000042` that match the subscription filter
- **AND** the server MUST then resume live streaming

#### Scenario: Event buffer retention window
@e2e exclude a server-side storage rule (SSE event buffer TTL sse_buffer_ttl and size sse_buffer_max_size, oldest evicted) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the server maintains an event buffer for reconnection support
- **THEN** the buffer MUST retain events for at least 5 minutes (configurable via `app_config` key `sse_buffer_ttl`)
- **AND** the buffer MUST hold at most 1000 events (configurable via `app_config` key `sse_buffer_max_size`)
- **AND** when both limits are reached, the oldest events MUST be evicted first

#### Scenario: Reconnection beyond buffer window triggers full refresh signal
@e2e exclude an HTTP contract (event: refresh with reason buffer_expired on a reconnect past the buffer window) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client reconnects with `Last-Event-ID: evt_000010`
- **AND** `evt_000010` is older than the buffer retention window (no longer in the buffer)
- **WHEN** the server processes the reconnection
- **THEN** the server MUST send a special event with `event: refresh` and `data: {"reason": "buffer_expired"}`
- **AND** the client MUST perform a full data refresh by re-fetching the object list from the REST API

#### Scenario: Monotonically increasing event IDs
@e2e exclude a pure data rule (SSE event IDs monotonic and lexicographically sortable) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** events are published to the buffer
- **THEN** each event ID MUST be monotonically increasing within the buffer lifetime
- **AND** the ID format MUST be a string sortable by lexicographic order (e.g., zero-padded numeric or timestamp-based: `evt_1710849600_000042`)

### Requirement: The system MUST support connection health via heartbeat
The SSE endpoint MUST send periodic heartbeat comments to detect stale connections and prevent intermediary proxies from closing idle connections.

#### Scenario: Regular heartbeat during idle periods
@e2e exclude a timing property (": heartbeat" SSE comment every 15 seconds of idle) not observable in a page; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to the SSE endpoint
- **AND** no object change events have occurred for 15 seconds
- **WHEN** the heartbeat interval elapses
- **THEN** the server MUST send an SSE comment line `: heartbeat\n\n`
- **AND** the heartbeat interval MUST be configurable (default: 15 seconds)

#### Scenario: Server detects client disconnection
- **GIVEN** a client connected to the SSE endpoint disconnects (closes browser tab, network failure)
- **WHEN** the server attempts to write the next heartbeat or event
- **THEN** the server MUST detect the broken connection via `connection_aborted()`
- **AND** the server MUST terminate the SSE loop and release resources (PHP process, memory)
- @e2e exclude a server-side loop property with no screen of its own; the one built SSE loop (GraphQLSubscriptionController::pollForEvents) checks connection_aborted() after each heartbeat and leaves the loop; asserted by phpunit:Notifications\Controller\GraphQLSubscriptionControllerTest::testSubscribeEmitsKeepAliveHeartbeats (with the client gone the stream ends after one poll: exactly two heartbeats)

#### Scenario: Connection duration limit for PHP process management
@e2e exclude a timing property (SSE loop closed after sse_max_duration, EventSource resumes via Last-Event-ID) not observable in a page; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the SSE endpoint runs as a long-lived PHP process
- **WHEN** the connection has been open for 30 seconds (default, configurable via `sse_max_duration`)
- **THEN** the server MUST gracefully close the connection by stopping the event loop
- **AND** the client's `EventSource` MUST automatically reconnect (per W3C SSE spec)
- **AND** the reconnection MUST use `Last-Event-ID` to resume without data loss

### Requirement: The system MUST debounce and batch rapid changes
When multiple mutations happen in rapid succession (e.g., bulk imports, batch updates), the system MUST debounce events to prevent flooding connected clients with hundreds of individual events.

#### Scenario: Debounce rapid updates to the same object
@e2e exclude a timing property (5 updates within the 500ms debounce window coalesce into one object.updated with batchedCount) not observable in a page; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to `GET /api/sse/zaken/meldingen`
- **AND** object `melding-1` is updated 5 times within 500ms (e.g., by a bulk update script)
- **WHEN** the debounce window (500ms, configurable) closes
- **THEN** the client MUST receive a single `object.updated` event containing the final state of the object
- **AND** the event's `data.batchedCount` field MUST indicate `5` to show updates were coalesced

#### Scenario: Batch multiple object creations into a digest event
@e2e exclude a timing property (bulk creations within the batch window delivered as one objects.batch SSE event) not observable in a page; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to `GET /api/sse/zaken/meldingen`
- **AND** 50 meldingen are created in a single bulk import within 2 seconds
- **WHEN** the batch window closes
- **THEN** the client MUST receive a single `objects.batch` event with:
  - `data.action`: `created`
  - `data.count`: `50`
  - `data.objects`: array of UUIDs
- **AND** the client SHOULD refresh its list view by re-fetching from the REST API

#### Scenario: Individual events for low-frequency changes
@e2e exclude a timing property (changes 10 seconds apart delivered as individual object.created SSE events) not observable in a page; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to `GET /api/sse/zaken/meldingen`
- **AND** two meldingen are created 10 seconds apart
- **WHEN** each creation occurs
- **THEN** each MUST be delivered as an individual `object.created` event (no batching)

### Requirement: The event payload format MUST follow CloudEvents conventions
SSE event payloads MUST be structured following the CloudEvents v1.0 conventions established in the `event-driven-architecture` spec, ensuring consistency across SSE, webhooks, and internal event dispatch.

#### Scenario: SSE event payload structure
@e2e exclude an HTTP contract (CloudEvents v1.0 structure of the SSE data field) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client is connected to the SSE endpoint
- **WHEN** an `object.created` event is delivered
- **THEN** the `data` field MUST be a JSON object with:
  - `specversion`: `"1.0"`
  - `type`: `"nl.openregister.object.created"`
  - `source`: `"/registers/{registerId}/schemas/{schemaId}"`
  - `id`: the event's unique ID (same as the SSE `id` field)
  - `time`: ISO 8601 timestamp
  - `subject`: the object UUID
  - `datacontenttype`: `"application/json"`
  - `data`: the object data (properties, metadata)

#### Scenario: Webhook mapping transformation applies to SSE payloads
@e2e exclude a pure data rule (SSE payloads stay raw CloudEvents, webhook Mappings not applied) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a schema has a configured Mapping entity for payload transformation (per `webhook-payload-mapping` spec)
- **WHEN** an SSE event is prepared for delivery
- **THEN** the SSE payload MUST use the raw CloudEvents format (mappings are for webhook delivery only)
- **AND** the SSE `data` field MUST always contain the canonical CloudEvents structure

#### Scenario: Event includes correlation ID for cascade operations
@e2e exclude a pure data rule (cascade-delete SSE events share one correlationId) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** deleting a person triggers CASCADE deletion of 3 related orders (per `event-driven-architecture` spec)
- **WHEN** the 4 events are pushed to the SSE buffer
- **THEN** all 4 events MUST share the same `correlationId` extension attribute
- **AND** the client MUST be able to group related events by correlation ID

### Requirement: The system SHOULD integrate with Nextcloud notify_push for native push delivery

The system MUST publish object change events through Nextcloud's notify_push app to deliver instant notifications to authorised users via WebSocket. The system MUST soft-fail (continue without exception, no WARNING/ERROR logs) when the notify_push app is not installed.

(Implementation note: this change ships the notify_push transport, now realised in `NotifyPushListener`. The requirement title is retained for spec continuity.)

#### Scenario: Push notification via notify_push on object creation
@e2e exclude an outbound delivery (IQueue::push notify_custom to each authorised reader on create) with no screen of its own; asserted by PHPUnit
- **GIVEN** the notify_push app is installed and `IQueue` is resolvable
- **AND** user `behandelaar-1` is authorised to read schema `meldingen`
- **AND** user `behandelaar-1` is connected to Nextcloud via the desktop client or web UI
- **WHEN** a melding is created
- **THEN** `IQueue::push('notify_custom', [...])` MUST be called with `userId = 'behandelaar-1'`
- **AND** the message body MUST contain `{action, register, schema, uuid, version}` only
- **AND** the message body MUST NOT contain the full object body

#### Scenario: Graceful degradation without notify_push
@e2e exclude a background listener rule (NotifyPushListener::handle() soft-fails without notify_push, no WARNING or ERROR log) with no screen of its own; asserted by PHPUnit
- **GIVEN** the notify_push app is NOT installed
- **AND** `IQueue` is not registered in the DI container
- **WHEN** an object is created, updated, or deleted
- **THEN** SSE delivery MUST continue to function normally
- **AND** `NotifyPushListener::handle()` MUST return without throwing
- **AND** no WARNING or ERROR log MUST be emitted
- **AND** OR's normal object-save flow MUST complete successfully

#### Scenario: notify_push installed but `IQueue` not resolvable
@e2e exclude a background listener rule (unresolvable IQueue logs at most one DEBUG and never interrupts the save) with no screen of its own; asserted by PHPUnit
- **GIVEN** notify_push is installed but `IQueue` resolution throws (partial install / config drift)
- **WHEN** an object is saved
- **THEN** at most one DEBUG log entry MUST be emitted (not WARNING, not ERROR)
- **AND** OR's save flow MUST NOT be interrupted

---

### Requirement: The system MUST support fallback to polling when SSE is unavailable
When SSE connections cannot be established (corporate proxies, browser limitations, PHP configuration), the client MUST gracefully fall back to periodic polling of the REST API.

#### Scenario: Automatic fallback after SSE connection failure
@e2e exclude a client transport rule (switch to 30s polling after 3 SSE failures, console warning) with nothing rendered; no SSE client exists yet in src
- **GIVEN** the client attempts to connect to the SSE endpoint
- **AND** the connection fails 3 consecutive times (timeout, HTTP error, or `EventSource.onerror`)
- **WHEN** the third failure occurs
- **THEN** the client MUST switch to polling mode
- **AND** the polling interval MUST be 30 seconds (configurable)
- **AND** a console warning MUST be logged: `"SSE unavailable, falling back to polling"`

#### Scenario: Polling detects changes via ETag or Last-Modified
@e2e exclude an HTTP contract (304 on If-None-Match to GET /api/objects/{register}/{schema}) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the client is in polling fallback mode
- **WHEN** the client polls `GET /api/objects/{register}/{schema}` with `If-None-Match: "<previous-etag>"`
- **THEN** the server MUST respond with HTTP 304 Not Modified if no changes occurred
- **AND** the server MUST respond with HTTP 200 and the updated object list if changes occurred

#### Scenario: Automatic SSE reconnection attempt after polling period
@e2e exclude a timing property (SSE reconnect attempted 5 minutes after the last failure) not observable in a page; no SSE client exists yet in src
- **GIVEN** the client is in polling fallback mode
- **WHEN** 5 minutes have elapsed since the last SSE failure
- **THEN** the client MUST attempt to re-establish the SSE connection
- **AND** if successful, polling MUST stop and SSE MUST resume

### Requirement: The frontend MUST auto-refresh views when realtime events arrive
List views, detail views, and dashboard widgets MUST automatically update their displayed data when relevant SSE events are received, without requiring a manual page refresh.

#### Scenario: Auto-refresh list view on object creation
- **GIVEN** the user is viewing the meldingen list showing 10 objects
- **AND** the list view is connected to the SSE endpoint for schema `meldingen`
- **WHEN** another user creates a new melding
- **THEN** the list MUST add the new melding to the displayed results without manual refresh
- **AND** a subtle highlight animation SHOULD indicate the newly added entry
- **AND** the list's total count MUST update accordingly

#### Scenario: Auto-refresh detail view on object update
- **GIVEN** the user is viewing the detail of `melding-1`
- **AND** the detail view is connected to the SSE endpoint for object `melding-1`
- **WHEN** another user updates `melding-1`'s status from `nieuw` to `in_behandeling`
- **THEN** the detail view MUST update the status field in place
- **AND** a brief banner SHOULD appear: `"Dit object is bijgewerkt door [user]"` (translated)
- **AND** if the user has unsaved local edits, a conflict dialog MUST appear instead of silently overwriting
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/object/ObjectDetails.live.golden.spec.js 'writes a refreshed copy of the open object into the view in place' and 'ignores a refreshed copy once the view follows another object' (the refreshed object is written into the detail view's store item in place; the update banner and unsaved-edit conflict dialog are not built)}

#### Scenario: Handle deleted object in active detail view
- **GIVEN** the user is viewing the detail of `melding-5`
- **WHEN** `melding-5` is deleted by another user
- **THEN** the UI MUST display a notice: `"Dit object is verwijderd"` (translated via i18n)
- **AND** all editing controls MUST be disabled
- **AND** a button MUST offer to navigate back to the list view

#### Scenario: Dashboard widget updates in real time
- **GIVEN** a dashboard widget displays the count of open meldingen (currently 42)
- **WHEN** a new melding is created
- **THEN** the widget MUST update the count to 43 without page refresh

### Requirement: The frontend MUST use a reactive store pattern for realtime state management
The frontend SSE integration MUST be implemented as a composable or store that manages the EventSource connection lifecycle, dispatches events to the correct Vue components, and handles cross-tab coordination.

#### Scenario: Composable manages EventSource lifecycle
@e2e exclude a client lifecycle rule (useRealtimeUpdates opens and closes one shared EventSource) with nothing rendered; no such composable exists yet in src
- **GIVEN** a Vue component mounts and calls `useRealtimeUpdates('zaken', 'meldingen')`
- **WHEN** the component is mounted
- **THEN** the composable MUST open an `EventSource` connection to `/api/sse/zaken/meldingen`
- **AND** when the component is unmounted, the composable MUST close the `EventSource` connection
- **AND** if multiple components subscribe to the same topic, a single `EventSource` connection MUST be shared

#### Scenario: Cross-tab event coordination via BroadcastChannel
- **GIVEN** the user has the OpenRegister app open in 3 browser tabs
- **AND** each tab has an SSE connection to the same endpoint
- **WHEN** a realtime event arrives
- **THEN** only ONE tab MUST maintain the active SSE connection (leader election)
- **AND** the leader tab MUST forward events to other tabs via `BroadcastChannel` API
- **AND** if the leader tab is closed, another tab MUST take over the SSE connection

#### Scenario: Connection shared across components via reference counting
@e2e exclude a client lifecycle rule (shared SSE connection reference-counted across components) with nothing rendered; no such composable exists yet in src
- **GIVEN** component A subscribes to `zaken/meldingen` and component B also subscribes to `zaken/meldingen`
- **WHEN** component A unmounts
- **THEN** the SSE connection MUST remain open (component B still needs it)
- **AND** when component B also unmounts, the SSE connection MUST be closed

### Requirement: The system MUST perform acceptably under concurrent connection load
The SSE implementation MUST handle a reasonable number of concurrent connections without degrading server performance. Given PHP's process-per-request model, specific limits and mitigations MUST be defined.

#### Scenario: Concurrent connection limit per server
@e2e exclude a server-side capacity rule (SSE connections capped at a share of the PHP-FPM worker pool) not observable in a page; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the server is configured with Apache/PHP-FPM with 50 worker processes
- **WHEN** 20 users each have an active SSE connection (20 long-lived PHP processes)
- **THEN** the remaining 30 worker processes MUST be available for regular API requests
- **AND** the system MUST enforce a configurable maximum SSE connection limit (default: 50% of worker pool)

#### Scenario: Event buffer uses Redis when available for cross-process consistency
@e2e exclude a server-side storage rule (Redis-backed SSE event buffer shared across PHP-FPM workers, APCu fallback) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** the Nextcloud instance runs with multiple PHP-FPM worker processes
- **AND** Redis is configured as the Nextcloud cache backend (`OCP\ICache`)
- **WHEN** an object mutation occurs in worker process A
- **THEN** the event MUST be written to the Redis-backed event buffer
- **AND** worker process B serving an SSE connection MUST see the new event on its next poll cycle
- **AND** if Redis is not available, the system MUST fall back to APCu (current behavior, with the known limitation that events may be missed across processes)

#### Scenario: APCu fallback with documented limitations
- **GIVEN** Redis is NOT configured and APCu is used for the event buffer
- **WHEN** the SSE endpoint documentation is rendered
- **THEN** the admin settings page MUST display a warning: `"APCu event buffer is per-process; consider configuring Redis for reliable cross-process SSE delivery"`

### Requirement: The SSE event payload MUST support subscription filtering via query parameters
Beyond URL-path-based topic selection, clients MUST be able to filter events by event type, property conditions, or object attributes using query parameters on the SSE endpoint.

#### Scenario: Filter by event type
@e2e exclude an HTTP contract (?events= filter on the SSE endpoint) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client connects to `GET /api/sse/zaken/meldingen?events=object.created,object.updated`
- **WHEN** a delete event occurs for a melding
- **THEN** the client MUST NOT receive the delete event
- **AND** create and update events MUST be delivered normally

#### Scenario: Filter by object property value
@e2e exclude an HTTP contract (?filter[status]= property filter on the SSE endpoint) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client connects to `GET /api/sse/zaken/meldingen?filter[status]=in_behandeling`
- **WHEN** a melding with `status=nieuw` is created
- **THEN** the client MUST NOT receive the event
- **AND** when a melding with `status=in_behandeling` is created, the client MUST receive the event

#### Scenario: No filters delivers all events
@e2e exclude an HTTP contract (unfiltered SSE connection delivers every event) with no screen of its own; the /api/sse endpoint is not built yet (see Current Implementation Status)
- **GIVEN** a client connects to `GET /api/sse/zaken/meldingen` without any query parameters
- **WHEN** create, update, and delete events occur
- **THEN** all events MUST be delivered (no filtering applied)

### Requirement: The system MUST manage NotifyPushListener static state and resolve slugs at system level

`NotifyPushListener` carries request-scoped static state (batch mode, batched-collection accumulator, per-request dedup set, queue-unavailable latch). The system MUST provide a reset entry point for test isolation, MUST soft-fail at most once per request when `IQueue` cannot be resolved, and MUST resolve register/schema slugs at the system level (bypassing RBAC and multitenancy) so push payloads carry correct slug fields even for cross-tenant lifecycle events.

#### Scenario: Static-state reset for test isolation
@e2e exclude a PHP service call (NotifyPushListener::resetStaticState() clears batch mode, accumulator, dedup set and latch) with no screen of its own; asserted by PHPUnit
- **GIVEN** `NotifyPushListener` static state has been mutated (batch mode on, accumulated collections, seen dedup keys, queue-unavailable latched)
- **WHEN** `NotifyPushListener::resetStaticState()` is called
- **THEN** `$batchMode` MUST be reset to `false`
- **AND** `$batchedCollections` MUST be cleared to an empty array
- **AND** `$seen` (dedup set) MUST be cleared
- **AND** `$queueUnavailable` MUST be reset to `false`
- **AND** the method MUST be `@internal` (intended for unit-test isolation only)

#### Scenario: IQueue unavailable logs at most one DEBUG per request
@e2e exclude a PHP service call (resolveQueue() returns null and logs one DEBUG per request when IQueue is unresolvable) with no screen of its own; asserted by PHPUnit
- **GIVEN** the `OCA\NotifyPush\Queue\IQueue` service cannot be resolved from the container (notify_push not installed or config drift)
- **WHEN** `resolveQueue()` is called for the first time in a request
- **THEN** it MUST return null
- **AND** it MUST emit exactly one DEBUG log entry (never WARNING or ERROR)
- **AND** it MUST set the `$queueUnavailable` latch
- **WHEN** `resolveQueue()` is called again within the same request
- **THEN** it MUST return null immediately without emitting a further log entry

#### Scenario: Register slug resolved at system level, bypassing RBAC + multitenancy
@e2e exclude a PHP service call (resolveRegisterSlug() looks up with _rbac and _multitenancy false) with no screen of its own; asserted by PHPUnit
- **GIVEN** a lifecycle event for an object whose register is owned by a tenant other than the request user's tenant
- **WHEN** `resolveRegisterSlug($registerUuid)` is called
- **THEN** it MUST call `RegisterMapper::find($registerUuid, _rbac: false, _multitenancy: false)`
- **AND** it MUST return the register's slug
- **AND** a null/empty UUID or a lookup failure MUST yield null (the listener degrades gracefully, leaving the slug field null)

#### Scenario: Schema slug resolved at system level, bypassing RBAC + multitenancy
@e2e exclude a PHP service call (resolveSchemaSlug() looks up with _rbac and _multitenancy false) with no screen of its own; asserted by PHPUnit
- **GIVEN** a lifecycle event for an object whose schema is owned by another tenant
- **WHEN** `resolveSchemaSlug($schemaUuid)` is called
- **THEN** it MUST call `SchemaMapper::find($schemaUuid, _rbac: false, _multitenancy: false)`
- **AND** it MUST return the schema's slug
- **AND** a null/empty UUID or a lookup failure MUST yield null

#### Notes
- The RBAC + multitenancy bypass in the two slug resolvers is attributed in-code to issue #1454: without it, cross-tenant lifecycle events leave the push payload's `register` / `schema` slug fields null whenever the request user's tenant does not own the register/schema. This is a deliberate system-level-listener design choice but a multitenancy-boundary concern flagged for follow-up review — it is described here as observed behaviour, not changed in this retrofit.

### Requirement: The system MUST emit per-object push events on every lifecycle event

On every `ObjectCreatedEvent`, `ObjectUpdatedEvent`, and `ObjectDeletedEvent`, the system MUST emit a `notify_custom` push with event string `or-object-{uuid}` to every user authorised to read the object.

#### Scenario: Object update emits per-object event to authorised users
@e2e exclude an outbound delivery (IQueue::push or-object-{uuid} to each authorised reader on update) with no screen of its own; asserted by PHPUnit
- **GIVEN** users `behandelaar-1` and `behandelaar-2` both have read access to object `melding-uuid-123` in schema `meldingen` (register `zaken`)
- **WHEN** `melding-uuid-123` is updated
- **THEN** `IQueue::push('notify_custom', ['userId' => 'behandelaar-1', 'data' => $payload])` MUST be called
- **AND** `IQueue::push('notify_custom', ['userId' => 'behandelaar-2', 'data' => $payload])` MUST be called
- **AND** `$payload` JSON MUST contain `action='updated'`, `register='zaken'`, `schema='meldingen'`, `uuid='melding-uuid-123'`, `version`

#### Scenario: Unauthorised users do not receive push events
@e2e exclude a server-side authorisation rule (no IQueue::push to a user without read access) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `external-1` does NOT have read access to object `melding-uuid-123`
- **WHEN** `melding-uuid-123` is updated
- **THEN** `IQueue::push()` MUST NOT be called with `userId = 'external-1'`

#### Scenario: Push payload contains no full object body
@e2e exclude a pure data rule (push payload carries no full object body) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object with 50 fields is updated
- **WHEN** the push event is emitted
- **THEN** the `data` JSON MUST contain only: `action`, `register`, `schema`, `uuid`, `version`
- **AND** NO other object fields MUST be included in the payload

---

### Requirement: The system MUST emit per-collection push events on create and delete only

On `ObjectCreatedEvent` and `ObjectDeletedEvent`, the system MUST additionally emit a `notify_custom` push with event string `or-collection-{register-slug}-{schema-slug}` to every user authorised to read the collection. On `ObjectUpdatedEvent` (field edits), the collection event MUST NOT be emitted — frontends with a list re-render the changed item from the per-object event, avoiding list-refetch storms.

#### Scenario: Object creation emits both object and collection events
@e2e exclude an outbound delivery (or-object-{uuid} and or-collection-{register}-{schema} pushed on create) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `behandelaar-1` has read access to schema `meldingen` in register `zaken`
- **WHEN** a new melding is created with UUID `melding-new-1`
- **THEN** `IQueue::push()` MUST be called with event string `or-object-melding-new-1` for `behandelaar-1`
- **AND** `IQueue::push()` MUST be called with event string `or-collection-zaken-meldingen` for `behandelaar-1`

#### Scenario: Object field edit does NOT emit collection event
@e2e exclude an outbound delivery (no or-collection push on a field edit) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `behandelaar-1` is authorised to read schema `meldingen`
- **WHEN** an existing melding's `status` field is changed from `nieuw` to `in_behandeling`
- **THEN** `IQueue::push()` MUST be called with `or-object-{uuid}` only
- **AND** `IQueue::push()` MUST NOT be called with `or-collection-zaken-meldingen`

#### Scenario: Object deletion emits both object and collection events
@e2e exclude an outbound delivery (or-object-{uuid} and or-collection-{register}-{schema} pushed on delete) with no screen of its own; asserted by PHPUnit
- **GIVEN** melding `melding-5` is deleted
- **WHEN** the delete event fires
- **THEN** `IQueue::push()` MUST be called with `or-object-melding-5` for each authorised user
- **AND** `IQueue::push()` MUST be called with `or-collection-zaken-meldingen` for each authorised user

#### Scenario: Collection event uses register and schema slugs, not numeric IDs
@e2e exclude a pure data rule (collection event string uses register and schema slugs, not numeric IDs) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` with database id 7 contains schema `meldingen` with database id 42
- **WHEN** a new object in that schema is created
- **THEN** the emitted event string MUST be `or-collection-zaken-meldingen`
- **AND** MUST NOT be `or-collection-7-42`

---

### Requirement: The system MUST deduplicate pushes within a single HTTP request

When the same `(uuid, action)` pair would be pushed multiple times within one PHP request (e.g., save logic calls `saveObject()` more than once), only one push per authorised user MUST be emitted.

#### Scenario: Double-save dedup
@e2e exclude a server-side rule (one IQueue::push per user per (uuid, action) within one request) with no screen of its own; asserted by PHPUnit
- **GIVEN** an HTTP request calls `ObjectService::saveObject()` twice for the same object with the same action
- **WHEN** the request completes
- **THEN** `IQueue::push()` MUST have been called exactly once per authorised user for that `(uuid, action)` pair

---

### Requirement: The system MUST support a batch-mode flag to suppress per-object pushes during bulk import

Callers running bulk import operations MUST suppress per-object push delivery by
setting batch mode. On import completion — including the failure path, since
partial saves may already have happened — the import caller MUST flush the
accumulated collection events: a single `or-collection-{register-slug}-{schema-slug}`
event per affected `(register, schema)` pair, deduplicated across all saved objects.

The batch flush is a collection hint: its payload contains only the register
slug, the schema slug, and the action `batch`, never object data. notify_push
refuses a custom message without a `user`, so the hint is sent once to each
recently active user (a session token used within the last day, at most 2000
users), each message carrying that user's id. Authorization is enforced at
refetch time: clients receiving the event re-query the RBAC-filtered REST API,
so subscribers without access simply get an empty page.

The flush MUST soft-fail when notify_push is not installed: no events are
accumulated in that case (the listener never reaches its accumulator), so the
flush is a silent no-op without touching the container; a queue-resolution
failure with pending events logs at most one DEBUG entry and MUST NOT interrupt
the import.

#### Scenario: Bulk import with batch mode
@e2e exclude an outbound delivery (batch mode suppresses per-object pushes, flushBatch() sends one or-collection hint per active user) with no screen of its own; asserted by PHPUnit

- **GIVEN** batch mode is enabled via `NotifyPushListener::setBatchMode(true)`
- **WHEN** 500 objects in schema `meldingen` (register `zaken`) are saved in a loop
- **THEN** `IQueue::push()` MUST NOT be called during the loop
- **WHEN** `NotifyPushListener::flushBatch($queue)` is called
- **AND** users `alice` and `bob` used a session within the last day
- **THEN** `IQueue::push('notify_custom', ...)` MUST be called once for `alice`
  and once for `bob` with message `or-collection-zaken-meldingen`
- **AND** each push payload MUST carry that user's id as `user`
- **AND** the payload body MUST be exactly `{action: "batch", register: "zaken", schema: "meldingen"}`
- **AND** per-object `or-object-{uuid}` events MUST NOT be emitted for any of the 500 objects

#### Scenario: Import service flushes on completion
@e2e exclude a background import rule (ImportService flushes collection events in finally before setBatchMode(false)) with no screen of its own; asserted by PHPUnit

- **GIVEN** `ImportService` runs a bulk save (`processSpreadsheetBatch` or `processCsvSheet`)
- **WHEN** the save completes (normally or by throwing)
- **THEN** the `finally` block MUST call the flush BEFORE `setBatchMode(false)`
  (disabling batch mode clears the accumulator)
- **AND** one collection event per affected `(register, schema)` pair MUST be pushed
- **AND** subsequent single-object saves in the same request MUST emit per-object
  events again (batch mode is off)

#### Scenario: Collection hint derived from the save result, not from lifecycle events

- **GIVEN** a default import (`events=false` throughout the import call chain,
  as sent by the UI and `RegistersController`), so `NotifyPushListener::handle()`
  never fires during the bulk save
- **WHEN** the bulk save returns with a non-empty `saved` or `updated` set
- **THEN** the import MUST queue the `(register-slug, schema-slug)` pair
  directly from its own register/schema entities
  (`NotifyPushListener::addBatchedCollection()`), independent of event dispatch
- **AND** when the bulk save throws (partial saves may have landed), the pair
  MUST be queued conservatively
- **AND** when every row is `unchanged` (smart dedup skipped all writes), NO
  collection event MUST be emitted
- **AND** when lifecycle events ARE enabled, listener accumulation and the
  result-derived hint MUST collapse onto the same accumulator key (no double
  emit)
- @e2e exclude {a push side effect with no screen of its own; asserted by phpunit:Service\ImportServiceNotifyPushBatchTest::testDefaultImportFlushesCollectionEventDerivedFromSaveResult (events off: one collection event from the save result, none during the save), testImportFailurePathStillFlushesCollectionEvent (a throwing save still queues the pair), testAllUnchangedImportEmitsNoCollectionEvent (all unchanged emits none) and testEventsEnabledImportDoesNotDoubleEmit (events on: one event, no double emit)}

#### Scenario: Flush soft-fails without notify_push
@e2e exclude a background import rule (flushBatch() is a silent no-op without notify_push, at most one DEBUG) with no screen of its own; asserted by PHPUnit

- **GIVEN** notify_push is not installed (`IQueue` not resolvable)
- **WHEN** a bulk import completes
- **THEN** the flush MUST be a silent no-op (nothing was accumulated, so the
  container is not even queried)
- **AND** a queue-resolution failure with pending events MUST log at most one
  DEBUG entry (never WARNING or ERROR)
- **AND** the import result MUST be unaffected

#### Scenario: Import without batch mode causes write amplification (anti-pattern)
@e2e exclude an outbound delivery (up to 500 x N_readers pushes without batch mode) with no screen of its own; asserted by PHPUnit

- **GIVEN** batch mode is NOT enabled
- **WHEN** 500 objects in schema `meldingen` are saved in a loop
- **THEN** `IQueue::push()` MUST be called up to `500 × N_readers` times
- **AND** this MUST be documented as the rationale for batch mode

### Requirement: The system MUST resolve authorised users via `PermissionHandler`

Per-user fan-out MUST use `OCA\OpenRegister\Service\PermissionHandler` to determine which users can read each object. If `PermissionHandler` does not yet expose a "list readers of this object" method, this change MUST add one (`getReadableByUsers(ObjectEntity $object): array<string>`).

#### Scenario: Reader resolution uses PermissionHandler
@e2e exclude a PHP service call (fan-out readers from PermissionHandler::getReadableByUsers()) with no screen of its own; asserted by PHPUnit
- **GIVEN** an object update fires
- **WHEN** the listener determines fan-out targets
- **THEN** the user list MUST be obtained from `PermissionHandler::getReadableByUsers($object)` (or equivalent authoritative method)
- **AND** the listener MUST NOT iterate over all Nextcloud users and per-user check (slow at scale)

---

### Requirement: Push event strings MUST be defined in a constants class

All `notify_custom` event strings used by OR MUST be composed using constants from `OCA\OpenRegister\Push\PushEvents`, not inline string literals. This mirrors the Deck app pattern (`OCA\Deck\NotifyPushEvents`) and prevents drift between PHP emitters and JS consumers.

#### Scenario: Constants define canonical event prefixes
@e2e exclude a pure data rule (PushEvents::OR_OBJECT and OR_COLLECTION constants) with no screen of its own; asserted by PHPUnit
- **GIVEN** `lib/Push/PushEvents.php` exists
- **THEN** `PushEvents::OR_OBJECT` MUST equal `'or-object'`
- **AND** `PushEvents::OR_COLLECTION` MUST equal `'or-collection'`
- **AND** the per-object event string MUST be: `PushEvents::OR_OBJECT . '-' . $uuid`
- **AND** the collection event string MUST be: `PushEvents::OR_COLLECTION . '-' . $registerSlug . '-' . $schemaSlug`

---

### Requirement: OpenRegister's own UI MUST subscribe to live update events for the views it renders

The OpenRegister frontend MUST consume the live-update events the backend
emits, using the shared `@conduction/nextcloud-vue` live-updates layer
(`liveUpdatesPlugin` on the app's package object store). Events MUST be
treated as refetch hints only — the UI MUST re-fetch through the existing
store fetch actions and MUST NOT apply event payloads as data.

- The object LIST view MUST hold a subscription to the collection event
  (`or-collection-{register-slug}-{schema-slug}`) for the currently scoped
  register+schema, re-scope it when the user switches register/schema, and
  release it on unmount.
- The object DETAIL view MUST hold a subscription to the object event
  (`or-object-{uuid}`) for the opened object, re-scope it when another object
  is opened, and release it on unmount.
- Transport selection (notify_push websocket vs visibility-gated polling
  fallback) is owned by the shared library; the app MUST NOT implement its own
  transport.
- A failed subscription attempt MUST NOT break the view — it degrades to the
  pre-existing manual-refresh behaviour.

#### Scenario: Object list refreshes when another session changes the collection
- **WHEN** the object list for register `zaken` / schema `meldingen` is open and another session creates, updates, or deletes a `meldingen` object
- **THEN** the client receives the `or-collection-zaken-meldingen` event and re-runs `fetchCollection` with the last-used params, so the rendered list reflects the change without a manual refresh
- @e2e exclude {a component contract below the screen; asserted by jest:src/composables/liveCollectionSubscription.spec.js 'subscribes once to the collection in scope and keeps its handle' and 'releases the old collection before following a new one' (the list holds one subscription to its register-schema collection; the refetch on the event is the nextcloud-vue store's)}

#### Scenario: Object detail refreshes when the open object changes
- **WHEN** the detail view for object `uuid-123` is open and another session updates that object
- **THEN** the client receives the `or-object-uuid-123` event, re-runs `fetchObject`, and the detail view re-renders with the fresh object data
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/object/ObjectDetails.live.golden.spec.js 'subscribes: selfUuid' (the detail view subscribes to the open object's uuid and writes the store's refreshed object into the view via setObjectItem)}

#### Scenario: Subscriptions are released on scope change
@e2e exclude a client lifecycle rule (old or-collection or or-object subscription released on a schema or object switch) with nothing rendered; asserted by Jest
- **WHEN** the user switches from schema `meldingen` to schema `vergunningen`, or opens a different object in the detail view
- **THEN** the previous subscription is unsubscribed before (or immediately after) the new one is established, so no stale subscription keeps refetching the old scope

#### Scenario: Subscription failure degrades gracefully
@e2e exclude a client failure path (subscribe rejects, view falls back to manual refresh with a console warning) that a page cannot provoke; asserted by Jest
- **WHEN** a subscribe attempt fails (e.g. slugs cannot be resolved)
- **THEN** the view renders and behaves exactly as before this change (manual refresh only) and logs a console warning


### Requirement: A closing tab can say it left

A client whose tab is closing can only send a beacon, which is always a POST.
OpenRegister SHALL accept `POST /api/objects/{register}/{schema}/{id}/presence`
carrying `_method=DELETE` as a departure, with the same effect and answer as
`DELETE` on that url. A POST without that marker SHALL be refused with 400 and
SHALL depart nobody. The route SHALL keep Nextcloud's CSRF check.

#### Scenario: a beacon departs
@e2e exclude an HTTP contract (POST /api/objects/{register}/{schema}/{id}/presence with _method=DELETE departs the user) with no screen of its own; asserted by PHPUnit

- GIVEN alice has the object open
- WHEN her closing tab sends `POST .../presence?_method=DELETE` with her request token
- THEN she is departed and the answer lists who is left

#### Scenario: a stray POST changes nothing
@e2e exclude an HTTP contract (400 on POST /api/objects/{register}/{schema}/{id}/presence without _method=DELETE) with no screen of its own; asserted by PHPUnit

- GIVEN alice has the object open
- WHEN a POST reaches `.../presence` without `_method=DELETE`
- THEN the answer is 400 and alice is still present

### Requirement: An object knows who has it open

The system SHALL record a presence row (user, object, last seen) on a
heartbeat from a client viewing an object's detail, SHALL expire a row 90
seconds after its last heartbeat, and SHALL list the other present users to
any caller who may read the object. Presence SHALL write nothing to the
object, its audit trail or its versions.

#### Scenario: two handlers see each other
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema}/{id}/presence lists the other present readers); no screen exists yet for object presence

- **GIVEN** two users with read on one object, both with its detail open
- **WHEN** either lists the object's presence
- **THEN** the other user is returned with the time they arrived

#### Scenario: a closed tab disappears within two beats

- **GIVEN** a user whose client stopped sending heartbeats
- **WHEN** 90 seconds pass
- **THEN** the user is no longer listed and a departure is pushed
- @e2e exclude {expiry, covered by PresenceService unit tests with a clock}

### Requirement: Presence changes are pushed, not polled

The system SHALL push an event of kind `presence` on the per-object channel
on arrival, departure and expiry, and SHALL NOT push on a renewal that
changes nothing. The push SHALL reach only the users authorised to read the
object.

#### Scenario: a renewal is silent

- **GIVEN** a present user
- **WHEN** their client sends the next heartbeat inside the window
- **THEN** no push is emitted
- @e2e exclude {push dedup, covered by NotifyPushListener unit tests}

### Requirement: The live-updates client offers presence

The shared live-updates client plugin SHALL expose `presence(objectUuid)`
returning a reactive list of other present users and managing the heartbeat
and the departure call for the component's lifetime.

#### Scenario: a detail page mounts one component

- **GIVEN** a manifest that places the presence component in a detail header
- **WHEN** a user opens the detail
- **THEN** the component shows the other readers and stops the heartbeat when the page unmounts

### Requirement: The dashboard MUST consume live update events for its sidebar-scoped register+schema

The dashboard page MUST, while scoped to a register+schema via the sidebar
filter, hold a live collection subscription
(`or-collection-{register-slug}-{schema-slug}`) through the shared
`@conduction/nextcloud-vue` live-updates layer, and MUST treat received
events as refetch hints for its object-CRUD-derived widgets — refetching
through the existing dashboard store actions and NEVER applying event
payloads as data.

- The subscription MUST re-scope when the sidebar filter changes and MUST be
  released on unmount; an in-flight subscribe MUST be deduplicated per scope
  and a resolution landing after a release MUST be unsubscribed instead of
  leaked (same guard set as the object list view).
- Refetches MUST be coalesced with a trailing debounce so a bulk-import event
  burst results in a single refetch after the burst settles.
- Widgets whose data is NOT signalled by the push event dialect
  (register/schema CRUD counts, search-trail activity) and the unscoped
  ("all registers") dashboard MUST keep their existing manual/one-shot
  refresh behaviour — no wildcard or register-level event key exists.
- A failed subscription attempt MUST NOT break the dashboard — it degrades to
  the pre-existing manual-refresh behaviour with a console warning.

#### Scenario: Scoped dashboard refreshes when another session changes the collection
- **WHEN** the dashboard is scoped to register `zaken` / schema `meldingen` and another session creates or deletes a `meldingen` object
- **THEN** the client receives the `or-collection-zaken-meldingen` event and, after the trailing debounce, refetches the register totals, the objects-by-* chart data, and the audit-trail statistics, so the Objects KPI, Events KPI, charts, and sidebar totals reflect the change without a manual refresh
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/dashboard/DashboardIndex.methods.spec.js 'schedules a refetch on a live event only while subscribed', 'coalesces a burst of live events into one refetch after the debounce' and 'refetches the live widgets, and only warns when that fails' (a collection event while subscribed schedules one trailing refetch of the totals and every panel)}

#### Scenario: Bulk import burst coalesces into one refetch
@e2e exclude a timing property (a bulk-import event burst coalesces into one dashboard refetch after the trailing debounce) not observable in a page; asserted by Jest
- **WHEN** a bulk import flushes a burst of collection events for the subscribed scope
- **THEN** the dashboard performs a single refetch of its widget data after the burst settles instead of one refetch per event

#### Scenario: Subscription follows the sidebar scope
- **WHEN** the user switches the sidebar filter to a different register/schema, clears it, or leaves the dashboard
- **THEN** the previous subscription is released (and any pending debounced refetch cancelled) before a new one is established for the new scope, and no subscription is held while the dashboard is unscoped
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/dashboard/DashboardIndex.live.golden.spec.js 'cancels a pending refetch and releases the old scope before following a new one' (the old handle is unsubscribed and the debounced refetch cancelled before the new scope is subscribed) and 'subscribes: unscoped' (no subscription is held once the scope is cleared)}

#### Scenario: Unscoped dashboard keeps one-shot behaviour
- **WHEN** the dashboard shows the default "all registers" view (no register+schema selected)
- **THEN** no live subscription is held and the widgets refresh only via mount fetches or the manual refresh action
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/dashboard/DashboardIndex.live.golden.spec.js 'subscribes: unscoped' (without a register+schema scope the held handle is released and nothing is subscribed)}


### Requirement: A collection hint without reader groups MUST reach the users who can be connected

An object whose schema names no reader groups (no read rule, or a read set that
admits every user) resolves an empty reader list. On a create or a delete of
such an object the system MUST send the `or-collection-{register-slug}-{schema-slug}`
hint to each recently active user (a session token used within the last day, at
most 2000 users), one `notify_custom` message per user, because notify_push
refuses a message without a `user`. The hint body MUST be exactly
`{action, register, schema}`: it names the collection, never the object, so a
client that may not read the object learns nothing it could not list itself. The
per-object channel MUST NOT be sent for such an object. An empty reader list
that is not open (the schema cannot be found, or its authorization cannot be
resolved) MUST stay silent (fail-closed).

#### Scenario: An open schema's create reaches the active users as a hint
@e2e exclude an outbound delivery (or-collection hint to each recently active user for a schema without reader groups, no or-object push) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` in register `zaken` has no read rule
- **AND** users `alice` and `bob` used a session within the last day
- **WHEN** another session creates a melding
- **THEN** `alice` and `bob` each receive `or-collection-zaken-meldingen` with body `{action: "create", register: "zaken", schema: "meldingen"}`
- **AND** no `or-object-{uuid}` message is sent

#### Scenario: An unresolvable authorization stays silent
@e2e exclude a server-side authorisation rule (no push when the schema authorisation cannot be resolved) with no screen of its own; asserted by PHPUnit
- **GIVEN** the schema's authorization cannot be resolved
- **WHEN** an object is created
- **THEN** no push is sent

### Requirement: A soft delete MUST push as a delete

A soft delete is stored as an update that sets `deleted`. The system MUST push it
as a `delete` on the object and the collection channel, and a restore (an update
that clears `deleted`) as a `create`, so a list or a scoped dashboard follows the
default delete.

#### Scenario: A soft delete leaves the collection
- @e2e exclude {a component contract below the screen; asserted by jest:src/views/dashboard/DashboardIndex.live.golden.spec.js 'refetches the totals and panels once after a live collection event, so a soft delete shows without a reload' (a collection hint, whatever its action, schedules one debounced refetch of the totals the Objects card reads; the delete hint itself is the broker's)}
- **GIVEN** a scoped dashboard holds the `or-collection-zaken-meldingen` subscription
- **WHEN** another session deletes a melding (soft delete)
- **THEN** the subscribers receive the collection hint with action `delete`
- **AND** the dashboard's Objects card drops by one without a reload

## Current Implementation Status

**Partially implemented via GraphQL Subscriptions:**
- `lib/Controller/GraphQLSubscriptionController.php` -- SSE-based subscription controller with 30-second polling loop, heartbeat comments, `Last-Event-ID` reconnection support, schema/register query parameter filtering
- `lib/Service/GraphQL/SubscriptionService.php` -- Event buffer in APCu with 5-minute TTL, 1000-event max buffer, RBAC filtering via `PermissionHandler.hasPermission()`, `filterEventStream()` for schema/register filtering, `formatAsSSE()` for SSE message formatting
- `lib/Listener/GraphQLSubscriptionListener.php` -- Listens to `ObjectCreatedEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent` and pushes to APCu buffer via `SubscriptionService.pushEvent()`
- Registered in `lib/AppInfo/Application.php` lines 744-745 for ObjectCreated and ObjectUpdated events

**What IS implemented:**
- SSE streaming endpoint with `text/event-stream` content type and correct headers
- APCu-based event buffer with TTL (300s) and max size (1000) eviction
- RBAC filtering: `verifyEventRBAC()` checks `PermissionHandler.hasPermission()` per event
- Schema and register filtering via query parameters
- `Last-Event-ID` reconnection with event replay from buffer
- Heartbeat comments every poll cycle (1 second)
- Connection abort detection via `connection_aborted()`
- 30-second max connection duration to manage PHP process lifecycle
- Event payload includes object UUID, register, schema, owner, and full object data (for create/update)

**What is NOT implemented:**
- Dedicated `/api/sse/{register}/{schema}` REST endpoints (current endpoint is GraphQL-specific at a different route)
- Monotonically increasing event IDs (current uses `uniqid('gql_', true)` which is not monotonic)
- Topic-based URL pattern subscriptions (register-level, schema-level, object-level)
- Multi-topic subscription via query parameters (`?topics=...`)
- Event type filtering via query parameters (`?events=...`)
- Property-based subscription filtering (`?filter[status]=...`)
- Debouncing/batching of rapid changes
- CloudEvents payload format (current payload is custom, not CloudEvents v1.0)
- Correlation IDs for cascade operations
- Redis-backed event buffer for cross-process consistency (APCu only)
- Nextcloud notify_push integration
- Frontend composable/store for EventSource lifecycle management
- Cross-tab coordination via BroadcastChannel
- Polling fallback logic in the frontend
- Auto-refresh of list views, detail views, and dashboard widgets
- Conflict detection for concurrent edits in detail view
- `objects.batch` digest events for bulk operations
- Configurable heartbeat interval (hardcoded at 1 second)
- Admin settings page warning for APCu vs Redis
- Bearer token authentication support for SSE (query parameter token)
- Connection limit enforcement

## Standards & References
- **W3C Server-Sent Events specification** -- https://html.spec.whatwg.org/multipage/server-sent-events.html
- **EventSource Web API** -- https://developer.mozilla.org/en-US/docs/Web/API/EventSource
- **CloudEvents v1.0 (CNCF)** -- https://cloudevents.io/ (payload format, per `event-driven-architecture` spec)
- **BroadcastChannel API** -- https://developer.mozilla.org/en-US/docs/Web/API/BroadcastChannel (cross-tab coordination)
- **Nextcloud notify_push** -- https://github.com/nextcloud/notify_push (WebSocket push for NC clients)
- **Nextcloud INotificationManager** -- `OCP\Notification\IManager` (in-app notification integration)
- **PocketBase Realtime** -- SSE subscriptions per collection/record with auth-aware filtering, 5-min idle timeout, client chunking (competitor reference)
- **Directus WebSockets** -- UID-based subscription management, permission-filtered broadcasts, heartbeat configuration (competitor reference)
- **GraphQL Subscriptions over SSE** -- Current partial implementation pattern in OpenRegister

## Specificity Assessment
- **Specific enough to implement?** Yes -- all 14 requirements have concrete scenarios with GIVEN/WHEN/THEN, specific URL patterns, payload structures, and configuration keys.
- **Builds on existing code:** The GraphQL subscription infrastructure (`SubscriptionService`, `GraphQLSubscriptionListener`, `GraphQLSubscriptionController`) provides a working foundation. The primary work is: (1) extract the SSE logic from the GraphQL-specific controller into a dedicated REST endpoint, (2) switch from `uniqid()` to monotonic IDs, (3) add Redis backend option alongside APCu, (4) implement frontend composable with cross-tab coordination.
- **Dependencies:** Requires `event-driven-architecture` spec for CloudEvents format and correlation IDs. References `webhook-payload-mapping` for payload transformation distinction (SSE always uses raw CloudEvents, mappings are webhook-only).
- **Open questions resolved:**
  - GraphQL subscription infrastructure SHOULD be extended (not replaced) -- the dedicated REST SSE endpoint reuses `SubscriptionService` internally
  - WebSocket support is deferred to notify_push integration rather than a custom implementation (PHP is not suited for persistent WebSocket connections)
  - ExApp sidecar deployment: SSE endpoints run in the PHP process; ExApp Python sidecars can proxy SSE via reverse proxy or consume the SSE endpoint as a client

## Nextcloud Integration Analysis

**Status**: Partially Implemented

**Existing Implementation**: `GraphQLSubscriptionController` provides a functional SSE endpoint with APCu-buffered events, RBAC filtering via `PermissionHandler`, and `Last-Event-ID` reconnection support. `SubscriptionService` manages the event buffer with 5-minute TTL and 1000-event cap. `GraphQLSubscriptionListener` captures `ObjectCreatedEvent`, `ObjectUpdatedEvent`, and `ObjectDeletedEvent` via Nextcloud's `IEventDispatcher` and pushes them to the APCu buffer. The `NotificationService` already integrates with Nextcloud's `INotificationManager` for in-app notifications, providing a foundation for notify_push integration.

**Nextcloud Core Integration**: The SSE implementation works within Nextcloud's PHP request model, though long-lived PHP processes are resource-intensive. The 30-second connection limit is a pragmatic mitigation. For production deployments, the event buffer SHOULD use Nextcloud's `OCP\ICacheFactory` with a Redis backend (`\OC\Memcache\Redis`) for cross-process event sharing, replacing the per-process APCu buffer. The `INotificationManager` integration in `NotificationService` can be extended to fire push notifications alongside SSE events, giving Nextcloud desktop and mobile clients native realtime awareness via the notify_push app. Authentication SHOULD use Nextcloud's `IRequest` session validation (already in place via the controller's `@NoAdminRequired` annotation) and extend to support API token validation for headless clients.

**Recommendation**: Extract the SSE streaming logic from `GraphQLSubscriptionController` into a new `SseController` that registers dedicated REST routes (`/api/sse/{register}`, `/api/sse/{register}/{schema}`, `/api/sse/{register}/{schema}/{objectId}`). Reuse `SubscriptionService` as the event buffer backend, adding a `ICache`-based implementation alongside APCu. Add a frontend composable (`useRealtimeUpdates`) that manages `EventSource` lifecycle with BroadcastChannel-based cross-tab leader election. Implement debouncing in `SubscriptionService.pushEvent()` by coalescing same-object events within a configurable window. For CloudEvents payload format, reuse `CloudEventFormatter` from the webhook system to format SSE `data` fields consistently.
