---
status: in-progress
---

# Event-Driven Architecture

**OpenSpec changes**
- `actor-forwarded-listener-jobs` (active, implemented — not yet archived) — the actor-forwarding deferral contract: `ListenerDeferralService`, `DeferredListenerContext`, `DeferredEntryObjectResolver` and the abstract `ActorForwardedJob` (capture-at-dispatch, re-establish-in-job, guaranteed `finally` restore, chunk-level enqueueing, stale no-op idempotency). Defers `TranslationProjectionListener`, `AnnotationNotificationListener` and `AggregationThresholdListener`.
- `object-event-sync-async-split` (active) — applies the ADR-078 fleet rule to OpenRegister's own 21 listener classes / 51 registrations: post-`*ed` listener work is asynchronous by default, synchronous execution is reserved for pre-`*ing` veto/mutate listeners plus four closed exception categories (`realtime`, `sapi-memory`, `cheap-bounded`, `correctness`), delete-path deferral requires an explicit payload contract, trigger/flow resolution must filter at query time (`OpenRegisterFlowResolver::flowsForTrigger()`), and the classification is mechanically enforced by hydra gate 61.
- `object-text-extraction-in-chunks` (active) — `ObjectChangeListener` defers object text extraction through the Kernel contract `ObjectExtractionDeferralInterface` and `ListenerDeferralService` into `ObjectTextExtractionChunkJob`s of at most `textExtractionChunkSize` objects (default 100) instead of one job per object (openregister#4241).

## Purpose

OpenRegister implements a comprehensive event-driven architecture built on Nextcloud's `IEventDispatcher` (OCP\EventDispatcher\IEventDispatcher) that enables loose coupling between internal components and external systems. Every mutation across all entity types -- Objects, Registers, Schemas, Sources, Configurations, Views, Agents, Applications, Conversations, and Organisations -- dispatches a typed PHP event that can be consumed by any Nextcloud app, delivered to external systems via webhooks in CloudEvents v1.0 format, or pushed to real-time subscribers via GraphQL SSE. The architecture distinguishes between pre-mutation events (ObjectCreatingEvent, ObjectUpdatingEvent, ObjectDeletingEvent) that implement `StoppableEventInterface` to allow hooks to reject or modify operations, and post-mutation events (ObjectCreatedEvent, ObjectUpdatedEvent, ObjectDeletedEvent) that notify downstream systems after persistence is complete.

**Source**: Gap identified in cross-platform analysis; four platforms implement event-driven architectures. Core implementation exists with 39+ typed event classes in `lib/Event/`, 8 event listeners in `lib/Listener/`, and webhook delivery infrastructure.

## Requirements

### Requirement: All entity mutations MUST dispatch typed PHP events via IEventDispatcher
Every create, update, and delete operation across all entity types MUST dispatch a typed event class extending `OCP\EventDispatcher\Event` through Nextcloud's `IEventDispatcher::dispatchTyped()`. This ensures all mutations are observable by any registered listener, whether internal or from another Nextcloud app.

#### Scenario: Object creation dispatches ObjectCreatingEvent then ObjectCreatedEvent
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema `meldingen` in register `zaken`
- **WHEN** a new melding object is created via `MagicMapper::insert()`
- **THEN** `MagicMapper::insertObjectEntity()` MUST dispatch an `ObjectCreatingEvent` (pre-save) via `$this->eventDispatcher->dispatchTyped()`
- **AND** if no listener stops propagation via `StoppableEventInterface::isPropagationStopped()`, the object MUST be persisted to the database
- **AND** after successful persistence, `MagicMapper::insert()` MUST dispatch an `ObjectCreatedEvent` (post-save)
- **AND** both events MUST carry the full `ObjectEntity` instance accessible via `getObject()`

#### Scenario: Object update dispatches ObjectUpdatingEvent then ObjectUpdatedEvent with old and new state
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** melding `melding-1` exists in the database
- **WHEN** `melding-1` is updated via `MagicMapper::update()`
- **THEN** `MagicMapper::updateObjectEntity()` MUST dispatch an `ObjectUpdatingEvent` with both `$newObject` and `$oldObject` parameters
- **AND** after successful persistence, MUST dispatch an `ObjectUpdatedEvent` carrying both the new state (`getNewObject()`) and the previous state (`getOldObject()`)
- **AND** the old object state MUST be a snapshot taken before the update was applied

#### Scenario: Object deletion dispatches ObjectDeletingEvent then ObjectDeletedEvent
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** melding `melding-1` exists in the database
- **WHEN** `melding-1` is deleted via `MagicMapper::delete()`
- **THEN** `MagicMapper::deleteObjectEntity()` MUST dispatch an `ObjectDeletingEvent` before deletion
- **AND** after successful deletion, MUST dispatch an `ObjectDeletedEvent` with the full object snapshot
- **AND** the `ObjectDeletedEvent` MUST contain the complete entity data as it existed before deletion

#### Scenario: Non-object entity mutations dispatch corresponding typed events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a register `zaken` is being updated via `RegisterMapper`
- **WHEN** the update is persisted
- **THEN** a `RegisterUpdatedEvent` MUST be dispatched carrying the updated `Register` entity
- **AND** the same pattern MUST apply to all entity types: Register (Created/Updated/Deleted), Schema (Created/Updated/Deleted), Source (Created/Updated/Deleted), Configuration (Created/Updated/Deleted), View (Created/Updated/Deleted), Agent (Created/Updated/Deleted), Application (Created/Updated/Deleted), Conversation (Created/Updated/Deleted), Organisation (Created/Updated/Deleted)

#### Scenario: Lock and revert operations dispatch specialized events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an object `obj-1` exists and is unlocked
- **WHEN** an administrator locks `obj-1` via `MagicMapper::lockObjectEntity()`
- **THEN** an `ObjectLockedEvent` MUST be dispatched carrying the locked `ObjectEntity`
- **AND** when the object is later reverted to a previous state, an `ObjectRevertedEvent` MUST be dispatched with the object and the revert point (`DateTime` or audit trail ID) accessible via `getRevertPoint()`

### Requirement: Pre-mutation events MUST support rejection and data modification via StoppableEventInterface
Pre-mutation event classes (`ObjectCreatingEvent`, `ObjectUpdatingEvent`, `ObjectDeletingEvent`) MUST implement `Psr\EventDispatcher\StoppableEventInterface` to allow schema hooks and other listeners to reject operations or modify data before persistence.

#### Scenario: Hook rejects object creation via stopPropagation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `vergunningen` has a validation hook configured
- **WHEN** a new vergunning object is created and the `ObjectCreatingEvent` is dispatched
- **AND** the hook listener calls `$event->stopPropagation()` and `$event->setErrors(['validation' => 'BSN is invalid'])`
- **THEN** `MagicMapper::insertObjectEntity()` MUST check `$creatingEvent->isPropagationStopped()` and abort the insert
- **AND** the errors from `$event->getErrors()` MUST be returned to the caller as an exception or error response

#### Scenario: Hook modifies data before persistence
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `contactmomenten` has a data enrichment hook
- **WHEN** the `ObjectCreatingEvent` is dispatched
- **AND** the hook listener calls `$event->setModifiedData(['enriched_field' => 'computed_value'])`
- **THEN** the modified data from `$event->getModifiedData()` MUST be merged into the object before persistence
- **AND** the final persisted object MUST contain the hook's modifications

#### Scenario: Hook rejects object update but allows original to remain unchanged
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** object `zaak-1` is being updated
- **WHEN** the `ObjectUpdatingEvent` is dispatched and a hook stops propagation
- **THEN** the update MUST be aborted and the object in the database MUST remain in its pre-update state
- **AND** the old object state from `$event->getOldObject()` MUST be preserved

### Requirement: Event listeners MUST be registered in Application.php via registerEventListener
All event listener bindings MUST be declared in `ListenerRegistrar::register()` using `IRegistrationContext::registerEventListener()`. This ensures Nextcloud's lazy-loading mechanism defers listener instantiation until the event is actually dispatched.

#### Scenario: SolrEventListener registers for object and schema lifecycle events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the OpenRegister app boots
- **WHEN** `ListenerRegistrar::register()` is called
- **THEN** `SolrEventListener::class` MUST be registered for `ObjectCreatedEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent`, `SchemaCreatedEvent`, `SchemaUpdatedEvent`, and `SchemaDeletedEvent`
- **AND** these registrations MUST use `$context->registerEventListener(EventClass::class, ListenerClass::class)` to enable lazy instantiation

#### Scenario: HookListener registers for both pre and post mutation events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the OpenRegister app boots
- **WHEN** `ListenerRegistrar::register()` is called
- **THEN** `HookListener::class` MUST be registered for all six object lifecycle events: `ObjectCreatingEvent`, `ObjectUpdatingEvent`, `ObjectDeletingEvent`, `ObjectCreatedEvent`, `ObjectUpdatedEvent`, `ObjectDeletedEvent`
- **AND** the HookListener MUST delegate execution to `HookExecutor` which loads hooks from the schema's `getHooks()` configuration

#### Scenario: WebhookEventListener registers for object creation events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the OpenRegister app boots
- **WHEN** `ListenerRegistrar::register()` is called
- **THEN** `WebhookEventListener::class` MUST be registered for `ObjectCreatedEvent`
- **AND** it MUST dispatch events to `WebhookService::dispatchEvent()` with the extracted payload

#### Scenario: Multiple listeners on the same event type
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** `ObjectCreatedEvent` has listeners registered for `SolrEventListener`, `ObjectChangeListener`, `HookListener`, `WebhookEventListener`, and `GraphQLSubscriptionListener`
- **WHEN** an `ObjectCreatedEvent` is dispatched
- **THEN** all five listeners MUST be invoked by Nextcloud's event dispatcher
- **AND** each listener MUST execute independently -- a failure in one MUST NOT prevent others from executing

### Requirement: WebhookEventListener MUST extract structured payloads from all event types
The `WebhookEventListener` MUST handle all 39+ event types by extracting a structured payload containing `objectType`, `action`, and the serialized entity data. This payload is then forwarded to `WebhookService` for delivery to configured webhook endpoints.

#### Scenario: Object event payload includes register and schema context
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook is configured to receive `ObjectCreatedEvent`
- **WHEN** an object is created in register `5` with schema `3`
- **THEN** the `WebhookEventListener::extractPayload()` MUST return a payload containing:
  - `objectType`: `'object'`
  - `action`: `'create'`
  - `object`: the full `jsonSerialize()` output of the ObjectEntity
  - `objectUuid`: the object's UUID
  - `register`: the register ID (`5`)
  - `schema`: the schema ID (`3`)
  - `timestamp`: ISO 8601 timestamp

#### Scenario: Register event payload includes serialized register
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook listens for `RegisterUpdatedEvent`
- **WHEN** a register is updated
- **THEN** the extracted payload MUST contain `objectType: 'register'`, `action: 'updated'`, and the register's `jsonSerialize()` output under the `register` key

#### Scenario: Unknown event type returns null payload
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a new event type is dispatched that WebhookEventListener does not recognize
- **WHEN** `extractPayload()` is called
- **THEN** it MUST return `null`
- **AND** the listener MUST log a warning and skip webhook delivery for that event

### Requirement: Webhook delivery MUST support CloudEvents v1.0 format with configurable payload strategies
The `WebhookService` MUST support three payload strategies in priority order: (1) Mapping transformation via a referenced `Mapping` entity, (2) CloudEvents v1.0 format via `CloudEventFormatter` when `useCloudEvents` is enabled, (3) Standard format with event name, webhook metadata, data, and timestamp.

#### Scenario: Webhook configured with CloudEvents format
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook entity has `configuration.useCloudEvents` set to `true`
- **WHEN** an event is delivered to this webhook
- **THEN** `CloudEventFormatter::formatAsCloudEvent()` MUST produce a payload with:
  - `specversion`: `'1.0'`
  - `type`: the fully qualified event class name
  - `source`: defaults to `'/apps/openregister'` or a custom `cloudEventSource` from webhook configuration
  - `id`: a unique UUID v4 generated via `Symfony\Component\Uid\Uuid::v4()`
  - `time`: ISO 8601 timestamp
  - `datacontenttype`: `'application/json'`
  - `data`: the enriched event payload including webhook metadata and attempt number
  - `openregister.app`: `'openregister'`
  - `openregister.version`: the app version string

#### Scenario: Webhook configured with Mapping transformation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook entity references `mapping` ID `7`
- **AND** Mapping `7` defines a Twig-based transformation template
- **WHEN** an event is delivered
- **THEN** `WebhookService::applyMappingTransformation()` MUST load the Mapping entity via `MappingMapper::find(7)`
- **AND** execute the mapping via `MappingService::executeMapping()` with the event payload merged with `event` (short class name) and `timestamp`
- **AND** if the mapping fails or the Mapping entity does not exist, MUST fall through to CloudEvents or standard format

#### Scenario: Webhook with standard format (no CloudEvents, no Mapping)
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with no mapping reference and `useCloudEvents` set to `false` (or unset)
- **WHEN** an event is delivered
- **THEN** the payload MUST be structured as: `{ event, webhook: { id, name }, data, timestamp, attempt }`

#### Scenario: HMAC signature generation for webhook security
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook has a `secret` configured
- **WHEN** the webhook payload is sent
- **THEN** the HTTP request MUST include an `X-Webhook-Signature` header containing the `sha256` HMAC of the JSON-encoded payload using the webhook's secret
- **AND** the receiving system can verify the signature to ensure payload integrity

### Requirement: Webhook delivery MUST support filtering by event payload attributes
Administrators MUST be able to configure filters on webhook entities using dot-notation keys to match against event payload values. Only events whose payload matches all configured filters SHALL be delivered.

#### Scenario: Filter webhook by register ID
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook has filters `{ "register": "5" }`
- **WHEN** an ObjectCreatedEvent fires for an object in register `5`
- **THEN** the webhook MUST receive the delivery
- **AND** when an ObjectCreatedEvent fires for register `8`, the webhook MUST NOT receive the delivery

#### Scenario: Filter webhook by schema and action
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook has filters `{ "schema": "3", "action": "create" }`
- **WHEN** an ObjectUpdatedEvent fires for schema `3`
- **THEN** the webhook MUST NOT be delivered (action is `'update'`, not `'create'`)

#### Scenario: Filter with array values for multi-match
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook has filters `{ "action": ["create", "update"] }`
- **WHEN** an ObjectCreatedEvent fires
- **THEN** the webhook MUST be delivered because `'create'` is in the filter array `["create", "update"]`
- **AND** when an ObjectDeletedEvent fires (action `'delete'`), the webhook MUST NOT be delivered

#### Scenario: Empty filters match all events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook has no filters configured (empty array or null)
- **WHEN** any event fires that the webhook is subscribed to
- **THEN** the webhook MUST be delivered regardless of payload content

### Requirement: Webhook delivery MUST implement retry with configurable backoff strategies
Failed webhook deliveries MUST be retried up to `maxRetries` times using the configured `retryPolicy` (exponential, linear, or fixed). The `WebhookRetryJob` cron job MUST poll for failed deliveries every 5 minutes and re-attempt delivery for entries whose `next_retry_at` timestamp has passed.

#### Scenario: Exponential backoff retry
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with `retryPolicy: 'exponential'` and `maxRetries: 5`
- **WHEN** the first delivery attempt fails
- **THEN** the retry delay MUST be calculated as `2^attempt * 60` seconds (attempt 1 = 2 min, attempt 2 = 4 min, attempt 3 = 8 min, attempt 4 = 16 min, attempt 5 = 32 min)
- **AND** the `next_retry_at` timestamp MUST be stored in the `WebhookLog` entity
- **AND** the `WebhookRetryJob` (a `TimedJob` running every 300 seconds) MUST pick up the entry and call `WebhookService::deliverWebhook()` with the incremented attempt number

#### Scenario: Linear backoff retry
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with `retryPolicy: 'linear'`
- **WHEN** retry is needed
- **THEN** the delay MUST be calculated as `attempt * 300` seconds (5 min, 10 min, 15 min, etc.)

#### Scenario: Max retries exceeded
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with `maxRetries: 3` has failed 3 times
- **WHEN** the `WebhookRetryJob` evaluates the failed log entry
- **THEN** it MUST skip the entry with a warning log indicating retry limit exceeded
- **AND** the `WebhookLog` entry MUST remain in the database with `success: false` for admin inspection

#### Scenario: Webhook delivery statistics tracking
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook entity tracks `totalDeliveries`, `successfulDeliveries`, `failedDeliveries`, `lastTriggeredAt`, `lastSuccessAt`, `lastFailureAt`
- **WHEN** a delivery succeeds or fails
- **THEN** `WebhookMapper::updateStatistics()` MUST increment the appropriate counter and update the corresponding timestamp

### Requirement: Cross-app event consumption MUST work via standard Nextcloud IEventListener registration
Other Nextcloud apps (opencatalogi, docudesk, zaakafhandelapp, pipelinq, procest) MUST be able to listen for OpenRegister events by registering event listeners in their own `Application::register()` method using `IRegistrationContext::registerEventListener()`.

#### Scenario: OpenCatalogi listens for ObjectCreatedEvent
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the `opencatalogi` app wants to update its catalog when a new listing object is created in OpenRegister
- **WHEN** `opencatalogi` registers `$context->registerEventListener(ObjectCreatedEvent::class, CatalogUpdateListener::class)` in its `Application::register()`
- **THEN** whenever OpenRegister dispatches an `ObjectCreatedEvent`, opencatalogi's `CatalogUpdateListener::handle()` MUST be invoked
- **AND** the listener MUST receive the full `ObjectEntity` via `$event->getObject()`

#### Scenario: Docudesk listens for ObjectUpdatedEvent to regenerate documents
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** docudesk generates PDF documents from register objects
- **WHEN** an `ObjectUpdatedEvent` is dispatched by OpenRegister
- **THEN** docudesk's registered listener MUST receive both the old and new object state via `$event->getOldObject()` and `$event->getNewObject()`
- **AND** can determine whether to regenerate the document based on which fields changed

#### Scenario: External app registration does not affect OpenRegister boot
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** three external apps each register listeners for OpenRegister events
- **WHEN** OpenRegister dispatches an event
- **THEN** Nextcloud's event dispatcher MUST invoke all registered listeners
- **AND** OpenRegister MUST NOT need any configuration or awareness of which external apps are listening
- **AND** listener instantiation MUST be lazy (deferred until event dispatch)

### Requirement: Filtered object-event subscriptions MUST be declared from boot() and MUST honour both slugs and ids
A leaf app narrowing an object-event listener to specific registers/schemas MUST declare the subscription from its `Application::boot()` via `ObjectEventSubscription::subscribe()`, taking the live `IEventDispatcher` from the server container. It MUST NOT declare it from `Application::register()`.

Declaration tokens MUST accept both register/schema slugs and numeric ids. A token consisting only of digits MUST be treated as an id and compared directly against the id the written `ObjectEntity` carries; any other token MUST be resolved as a slug. Neither kind may be silently dropped. An entirely numeric slug is therefore NOT supported.

#### Scenario: An app that boots before OpenRegister still gets a filtered subscription
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** `docudesk` is app 21 of 92 and `openregister` is app 52, and Nextcloud enables each app's autoloader immediately before calling that app's own `register()`
- **WHEN** docudesk declares its subscription from `boot()` rather than `register()`
- **THEN** `class_exists('\OCA\OpenRegister\Event\ObjectEventSubscription')` MUST resolve true, because `boot()` runs only after every app's `register()` has completed
- **AND** the listener MUST appear in `ObjectEventSubscription::subscribedListeners()`
- **AND** it MUST be invoked for a write to a register/schema it declared

#### Scenario: Falling back to an unfiltered registration MUST be loud
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** OpenRegister is absent or its subscription class cannot be autoloaded
- **WHEN** a leaf app's guard falls back to a plain `addServiceListener()` registration
- **THEN** it MUST log a warning naming the app, the listener and the event
- **AND** the fallback MUST NOT be silent, because a silent fallback is indistinguishable from a working narrowing

#### Scenario: A declaration by numeric id matches the written object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a subscription declared as `registers: ['7'], schemas: ['228']`
- **WHEN** an object is written whose register id is `7` and schema id is `228`
- **THEN** the subscription MUST be invoked
- **AND** the numeric token MUST NOT be resolved as a slug, which would match no row and silently disable the listener
- **AND** normalisation MUST NOT coerce the token to `int`, which would make `strtolower()` a fatal `TypeError` under `strict_types`

#### Scenario: A filtered subscription holds for every object event class
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a subscription declared as `schemas: ['62']` on any object event class that carries an object (created, creating, updating, updated, deleting, deleted, locked, unlocked, reverted, transitioned)
- **WHEN** that event is dispatched for an object whose schema id is `99`
- **THEN** the subscription MUST NOT be invoked, whichever accessor the event class carries its object behind (`getObject()` or `getNewObject()`)
- **AND** a new object event class MUST be covered by the same test before it ships, because an unread accessor is how a listener filtered to humaniq's `managerdeputy` schema ran on every update instance-wide and refused every lifecycle transition (live defect H1, 3 Oct 2026)

#### Scenario: A filtered subscription fails closed on an object without a register or schema
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a subscription declared with a schema (or register) filter
- **WHEN** an event carries an object whose schema (or register) is not set
- **THEN** the subscription MUST NOT be invoked, because that object is not in the declared schema
- **AND** an unfiltered subscription MUST still be invoked for it
- **AND** an event that carries no object at all (`ObjectsMergedEvent`) MUST still invoke a filtered subscription, because no filter can be applied to it and skipping would leave the listener silently dead

#### Scenario: The declared subscription count is observable
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an operator needs to tell a working narrowing from an inert one
- **WHEN** they read `ObjectEventSubscription::subscriptionCount()` or the proxy trace line
- **THEN** the number of registered subscriptions MUST be reported
- **AND** a declared-versus-registered mismatch MUST therefore be detectable rather than invisible

### Requirement: GraphQL subscription listeners MUST push events for real-time SSE delivery
The `GraphQLSubscriptionListener` MUST listen for `ObjectCreatedEvent`, `ObjectUpdatedEvent`, and `ObjectDeletedEvent` and push event data to the `SubscriptionService` buffer for Server-Sent Events (SSE) delivery to connected GraphQL subscription clients.

#### Scenario: Object creation pushed to SSE buffer
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a GraphQL client has an active subscription for object mutations
- **WHEN** an `ObjectCreatedEvent` is dispatched
- **THEN** `GraphQLSubscriptionListener::handle()` MUST call `$this->subscriptionService->pushEvent('create', $event->getObject())`
- **AND** the SSE stream MUST deliver the event to connected clients

#### Scenario: Subscription listener failure does not block other listeners
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the `SubscriptionService` throws an exception (e.g., no active subscriptions)
- **WHEN** `GraphQLSubscriptionListener::handle()` catches the exception
- **THEN** it MUST log a warning via `$this->logger->warning()` and return gracefully
- **AND** other listeners (Solr, webhook, hook) MUST still execute normally

#### Scenario: Delete events include full object snapshot for client reconciliation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a client subscribes to delete events
- **WHEN** an `ObjectDeletedEvent` is dispatched
- **THEN** the subscription service MUST receive the full object entity (pre-deletion snapshot) via `pushEvent('delete', $event->getObject())`
- **AND** the client MUST be able to identify which object was deleted and update its local state

### Requirement: Event listener isolation MUST prevent cascading failures
Each event listener MUST handle its own exceptions internally. A failure in one listener (e.g., Solr indexing error, webhook delivery timeout, subscription push failure) MUST NOT prevent other listeners from executing or cause the original database operation to fail.

#### Scenario: Solr indexing failure does not block webhook delivery
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** `SolrEventListener` and `WebhookEventListener` are both registered for `ObjectCreatedEvent`
- **WHEN** Solr is unreachable and `SolrEventListener` throws an exception
- **THEN** `WebhookEventListener` MUST still execute and deliver the webhook
- **AND** the object MUST still be persisted in the database

#### Scenario: WebhookEventListener catches and logs delivery errors
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook URL is unreachable
- **WHEN** `WebhookService::dispatchEvent()` encounters a `RequestException`
- **THEN** the error MUST be logged with full context (webhook ID, event name, error details, attempt number)
- **AND** the listener MUST return normally without throwing

#### Scenario: ObjectCleanupListener failure does not prevent deletion
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** `ObjectCleanupListener` fails to delete associated notes or tasks
- **WHEN** an `ObjectDeletedEvent` is dispatched
- **THEN** the object deletion MUST already be committed (the event is post-mutation)
- **AND** the cleanup failure MUST be logged but MUST NOT cause a rollback

### Requirement: Webhook entities MUST support event subscription configuration with wildcard matching
The `Webhook` entity's `events` field MUST store a JSON array of event class names or wildcard patterns. The `matchesEvent()` method MUST support exact class name matching and `fnmatch()` pattern matching. An empty events array MUST match all events.

#### Scenario: Webhook subscribes to specific event classes
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with events `["OCA\\OpenRegister\\Event\\ObjectCreatedEvent", "OCA\\OpenRegister\\Event\\ObjectUpdatedEvent"]`
- **WHEN** an `ObjectCreatedEvent` fires
- **THEN** `Webhook::matchesEvent()` MUST return `true`
- **AND** when an `ObjectDeletedEvent` fires, it MUST return `false`

#### Scenario: Webhook uses wildcard pattern
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with events `["OCA\\OpenRegister\\Event\\Object*Event"]`
- **WHEN** any object event fires (Created, Updated, Deleted, Locked, Reverted, etc.)
- **THEN** `matchesEvent()` MUST return `true` via `fnmatch()` matching
- **AND** when a `RegisterCreatedEvent` fires, it MUST return `false`

#### Scenario: Webhook with empty events array matches all events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a webhook with events `[]`
- **WHEN** any event type fires
- **THEN** `matchesEvent()` MUST return `true` (empty means "subscribe to all")

### Requirement: Schema hooks MUST be executed via HookListener and HookExecutor on object lifecycle events
The `HookListener` MUST load the schema for the object being mutated, check for configured hooks via `Schema::getHooks()`, and delegate execution to `HookExecutor::executeHooks()`. Hooks MUST run on both pre-mutation events (Creating, Updating, Deleting) and post-mutation events (Created, Updated, Deleted).

#### Scenario: Pre-mutation hook executes before persistence
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `vergunningen` has hooks configured with `engine: 'n8n'` and `workflowId: 'wf-123'`
- **WHEN** an `ObjectCreatingEvent` is dispatched
- **THEN** `HookListener::handle()` MUST extract the object via `$event->getObject()`
- **AND** load the schema via `SchemaMapper::find()` using the object's schema ID
- **AND** call `HookExecutor::executeHooks()` with the event and schema
- **AND** if the hook calls `$event->stopPropagation()`, the object MUST NOT be persisted

#### Scenario: Post-mutation hook executes after persistence
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `meldingen` has a notification hook configured for `after` events
- **WHEN** an `ObjectCreatedEvent` is dispatched
- **THEN** `HookListener::handle()` MUST still execute because HookListener is registered for post-mutation events too
- **AND** the hook can trigger external workflows (e.g., send notification via n8n) without affecting the already-persisted object

#### Scenario: Schema without hooks skips HookListener execution
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `eenvoudig` has no hooks configured (empty `getHooks()` array)
- **WHEN** any object lifecycle event fires for an object with this schema
- **THEN** `HookListener::handle()` MUST return early after checking `empty($hooks)` without calling HookExecutor

### Requirement: HookRetryJob MUST re-execute failed hooks with exponential backoff and CloudEvents payload
When a schema hook fails because the workflow engine is unreachable (engine-down scenario with `onEngineDown: 'queue'`), the `HookRetryJob` MUST re-queue the hook execution as a `QueuedJob` with incrementing attempt numbers up to `MAX_RETRIES` (5).

#### Scenario: Failed hook is re-queued with incremented attempt
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** hook `validate-bsn` for object `obj-1` fails on attempt 1 because n8n is unreachable
- **WHEN** `HookRetryJob::run()` catches the exception
- **THEN** it MUST check `$attempt >= MAX_RETRIES` (5)
- **AND** if not exceeded, MUST call `$this->jobList->add(HookRetryJob::class, ...)` with `attempt: 2`

#### Scenario: Successful hook retry updates object validation status
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** hook retry for `obj-1` succeeds on attempt 3 with `WorkflowResult::isApproved()` returning true
- **WHEN** the hook result is processed
- **THEN** the object's `_validationStatus` MUST be set to `'passed'`
- **AND** `_validationErrors` MUST be removed from the object data
- **AND** the object MUST be updated via `MagicMapper::update()`

#### Scenario: Hook retry payload uses CloudEvents format
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a hook retry is executing
- **WHEN** the payload is built for the workflow engine
- **THEN** `CloudEventFormatter::formatAsCloudEvent()` MUST produce a payload with `type: 'nl.openregister.object.hook-retry'` and `source: '/apps/openregister/schemas/{schemaId}'` and `subject: 'object:{objectUuid}'`

### Requirement: Event dispatch MUST be suppressible for bulk operations
When performing bulk imports or data migrations, the system MUST support suppressing event dispatch to avoid overwhelming listeners and maintain acceptable performance. The `MagicMapper::insertObjectEntity()` and `deleteObjectEntity()` methods MUST accept a `$dispatchEvents` parameter that defaults to `true`.

#### Scenario: Bulk import suppresses events
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an admin imports 10,000 objects via the import API
- **WHEN** `MagicMapper::insertObjectEntity()` is called with `dispatchEvents: false`
- **THEN** no `ObjectCreatingEvent` or `ObjectCreatedEvent` MUST be dispatched
- **AND** the objects MUST still be persisted normally
- **AND** Solr indexing, webhook delivery, and hook execution MUST be skipped

#### Scenario: Individual operations always dispatch events by default
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a user creates a single object via the API
- **WHEN** `MagicMapper::insert()` calls `insertObjectEntity()` with `dispatchEvents: true` (default)
- **THEN** all registered listeners MUST receive the events normally

#### Scenario: Bulk delete suppresses events for performance
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an admin deletes all objects in a register
- **WHEN** `MagicMapper::deleteObjectEntity()` is called with `dispatchEvents: false` for each object
- **THEN** no `ObjectDeletingEvent` or `ObjectDeletedEvent` MUST be dispatched
- **AND** cleanup operations (notes, tasks, Solr removal) MUST be handled separately by the caller

### Requirement: Event payloads for webhook delivery MUST include register and schema context for object events
All object-related event payloads extracted by `WebhookEventListener` MUST include the `register` ID and `schema` ID alongside the serialized object data. This enables webhook consumers to route and filter events by register or schema without needing to parse the object data.

#### Scenario: ObjectCreatedEvent payload structure
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an object is created in register `5`, schema `3`
- **WHEN** `WebhookEventListener::extractPayload()` processes the `ObjectCreatedEvent`
- **THEN** the payload MUST contain `register: 5`, `schema: 3`, `objectUuid: '{uuid}'`, and `timestamp: '{iso8601}'`

#### Scenario: ObjectUpdatingEvent payload includes old and new object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** object `zaak-1` is being updated
- **WHEN** `WebhookEventListener::extractPayload()` processes the `ObjectUpdatingEvent`
- **THEN** the payload MUST contain `newObject` (serialized new state) and `oldObject` (serialized old state, nullable)
- **AND** the `register` and `schema` MUST be extracted from the new object

#### Scenario: Non-object event payloads use their entity's serialization
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a Schema is deleted
- **WHEN** `WebhookEventListener::extractPayload()` processes the `SchemaDeletedEvent`
- **THEN** the payload MUST contain `objectType: 'schema'`, `action: 'deleted'`, and the schema's `jsonSerialize()` output under the `schema` key

### Requirement: Request interception MUST support pre-mutation webhook notifications
The `WebhookService::interceptRequest()` method MUST find webhooks configured with `configuration.interceptRequests: true`, format the incoming HTTP request as a CloudEvents payload using `CloudEventFormatter::formatRequestAsCloudEvent()`, and deliver it to the configured endpoint before the controller processes the request.

#### Scenario: Pre-request webhook intercepts object creation
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a webhook is configured with `interceptRequests: true` and listens for `object.creating`
- **WHEN** a POST request to `/api/objects/{register}/{schema}` is received
- **THEN** `WebhookService::interceptRequest()` MUST find the matching webhook
- **AND** deliver a CloudEvents payload containing the request method, path, query params, headers, and body
- **AND** the `subject` field MUST be extracted from the request path (e.g., `object:5/3/uuid`)

#### Scenario: Multiple interception webhooks are processed independently
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** three webhooks are configured for request interception
- **WHEN** a request is intercepted
- **THEN** each webhook MUST be delivered independently in a loop
- **AND** if one webhook fails, the others MUST still be processed (`continue` on exception)

#### Scenario: No interception webhooks means passthrough
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** no webhooks are configured with `interceptRequests: true`
- **WHEN** `interceptRequest()` is called
- **THEN** it MUST return the original request params immediately without any HTTP calls

### Requirement: State-machine transitions MUST dispatch a typed ObjectTransitionedEvent
When an object's lifecycle field is changed through a declared transition (per `x-openregister-lifecycle`), the system MUST dispatch an `ObjectTransitionedEvent` carrying the post-transition `ObjectEntity` together with the transition metadata. This lets listeners (notifications, cascades, calculation re-materialisation, audit enrichment) react to the specific transition without inferring the action from the generic `ObjectUpdatedEvent`.

#### Scenario: Transition event carries object and transition metadata
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `besluiten` declares a lifecycle transition `publish` from state `concept` to state `vastgesteld`
- **WHEN** the `publish` transition is applied to an object and persisted
- **THEN** an `ObjectTransitionedEvent` MUST be dispatched after the lifecycle-field update
- **AND** `getObject()` MUST return the `ObjectEntity` in its post-transition state
- **AND** `getAction()` MUST return `"publish"`, `getFrom()` MUST return `"concept"`, and `getTo()` MUST return `"vastgesteld"`
- **AND** `getRegister()` and `getSchema()` MUST return the object's register and schema slugs

#### Scenario: System-applied transition reports a null caller
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a transition is applied by a background process rather than an interactive user
- **WHEN** the `ObjectTransitionedEvent` is constructed
- **THEN** `getUserId()` MUST return `null`
- **AND** when the transition was applied by an authenticated user, `getUserId()` MUST return that user's uid

### Requirement: Object unlock MUST dispatch a typed ObjectUnlockedEvent
Symmetric to the lock operation, releasing a lock on an object MUST dispatch an `ObjectUnlockedEvent` carrying the affected `ObjectEntity`. This completes the lock/unlock pair so listeners can observe both halves of the locking lifecycle.

#### Scenario: Unlock dispatches the unlocked object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** object `obj-1` is currently locked
- **WHEN** the lock on `obj-1` is released
- **THEN** an `ObjectUnlockedEvent` MUST be dispatched
- **AND** `getObject()` MUST return the `ObjectEntity` whose lock was released

### Requirement: Schemas MAY declare a state machine via `x-openregister-lifecycle`

A schema MAY include a top-level `x-openregister-lifecycle` block with `field`, `initial`, and a `transitions` map (action → `{from[], to, requires?, description?}`), and when present the schema-save validator MUST verify the annotation against the schema's `properties[field]` enum and reject malformed annotations with HTTP 422.

**Uniqueness constraint.** Within a single schema's `transitions`
map, no two transitions MAY share the same `(from, to)` pair (i.e.
for any pair `(F, T)`, at most one action has both
`F ∈ transitions[action].from` and `transitions[action].to == T`).
Schema-save validation MUST reject duplicates with HTTP 422 and
`{ code: "lifecycle-duplicate-from-to", from: F, to: T, actions: [a, b] }`.
This makes the action name uniquely resolvable when
`ObjectTransitionedEvent` fires from a direct PATCH (where the
client did not supply an action name) — the implementation MUST
resolve `event.action` deterministically by looking up the unique
transition matching `(from, to)`.

#### Scenario: Duplicate (from, to) pair is rejected
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a schema declaring `open: {from: ["draft"], to: "opened"}` and `expedite: {from: ["draft"], to: "opened"}`
- WHEN the schema is saved
- THEN the save MUST fail with HTTP 422
- AND the response body MUST include `{ code: "lifecycle-duplicate-from-to", from: "draft", to: "opened", actions: ["open", "expedite"] }`

### Requirement: The pre-save validator MUST reject invalid transitions via `ObjectUpdatingEvent`

The implementation MUST register an `IEventListener` against
`ObjectUpdatingEvent`. When the event's schema has an
`x-openregister-lifecycle` annotation AND the proposed new value
of `field` is not equal to the existing value, the listener MUST
verify the new value is `transitions[action].to` for some `action`
whose `from` list includes the existing value. If not, the
listener MUST call `Event::stopPropagation()` and attach a
structured rejection reason via the existing
`ObjectUpdatingEvent::setErrors(array $errors)` API.

**Rejection-metadata contract.** The implementation reuses the
existing rejection-metadata API on `ObjectUpdatingEvent`:
`setErrors(array $errors): void` and `getErrors(): array` (already
shipped). After `stopPropagation()` is called,
`ObjectService::saveObject` MUST detect the stopped event, read
`getErrors()`, and translate any non-empty value into HTTP 422
with the array as the response body. The lifecycle listener MUST
NOT introduce a new setter/getter pair — renaming the
publicly-exposed event API would be a breaking change for
third-party listeners that already call `setErrors()`.

#### Scenario: An invalid transition is rejected via setErrors
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN a meeting object with `lifecycle = "draft"` and no transition declares `from: ["draft"], to: "closed"`
- WHEN a client PATCHes `lifecycle = "closed"`
- THEN the lifecycle listener MUST call `event->stopPropagation()`
- AND the listener MUST call `event->setErrors([...])` with `{ code: "invalid-transition", from: "draft", attempted: "closed" }`
- AND `ObjectService::saveObject` MUST translate the stopped event's `getErrors()` into HTTP 422 with that body
- AND the object's stored value MUST remain `draft`

### Requirement: Initial lifecycle state MUST be enforced on object creation

The implementation MUST register an `IEventListener` against
`ObjectCreatingEvent` that, when the schema has an
`x-openregister-lifecycle` annotation, force-sets
`object[field] = initial` regardless of the supplied value. The
override MUST be logged at debug level when the supplied value
differs from `initial`.

#### Scenario: Creation forces the initial state
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a schema with `x-openregister-lifecycle.initial = "draft"`
- **WHEN** a client POSTs a new object with `lifecycle = "published"`
- **THEN** the listener MUST overwrite the field with `"draft"` before persistence
- **AND** the override MUST be logged at debug level with the supplied + initial values

### Requirement: The system MUST expose a sugar transition endpoint

The system MUST expose `POST /apps/openregister/api/objects/{id}/transition?register=<app>&schema=<type>` with body `{action: "<name>"}` as a sugar wrapper that loads the object, looks up `transitions[action]`, patches `field = transitions[action].to`, and saves through `ObjectService::saveObject` (so the existing event chain fires, audit trail records, RBAC applies).

**Auth contract.** The endpoint MUST be annotated
`#[NoAdminRequired]` — accessible to any authenticated Nextcloud
user, NOT admin-only. Authorization MUST be enforced by (a) the
per-object RBAC write check and (b) any registered
`LifecycleGuardInterface`, NOT by admin status. The endpoint MUST
NOT be annotated `#[NoCSRFRequired]` — Nextcloud's standard CSRF
middleware MUST apply. State-mutating POSTs without a valid CSRF
token MUST be rejected by the framework before the controller
runs.

**Response codes:** 401 for unauthenticated requests (no NC
session) — emitted by NC's auth middleware before the controller
runs; 403 for authenticated users lacking write permission on the
object OR for guard denial; 404 for missing object; 422 for
unknown action OR from-state mismatch (caught by the listener
above) OR malformed body.

#### Scenario: Missing CSRF token is rejected by the framework
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN an authenticated user without a valid CSRF token (no `requesttoken` header / cookie)
- WHEN they POST to the transition endpoint
- THEN Nextcloud's CSRF middleware MUST reject before the controller runs
- AND the controller method MUST NOT carry `@NoCSRFRequired` / `#[NoCSRFRequired]`

#### Scenario: Unauthenticated request returns 401
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN no Nextcloud session is established
- WHEN a client POSTs to the transition endpoint
- THEN Nextcloud's auth middleware MUST reject with HTTP 401 before the controller runs

### Requirement: Apps MAY register `LifecycleGuardInterface` implementations for transition-specific authorization

A transition's `requires` field MUST resolve to a Nextcloud DI
service tag implementing
`OCA\OpenRegister\Lifecycle\LifecycleGuardInterface`. The
transition endpoint MUST call the guard before applying the
transition; a `GuardResult::deny(message)` MUST short-circuit
with HTTP 403 and the deny message.

#### Scenario: A registered guard denies a transition
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN a transition whose `requires` resolves to a registered `LifecycleGuardInterface` that returns `GuardResult::deny("not allowed")`
- WHEN an authenticated user POSTs that action to the transition endpoint
- THEN the endpoint MUST call the guard before applying the transition
- AND the request MUST be short-circuited with HTTP 403 and the deny message `not allowed`

### Requirement: Direct-PATCH lifecycle changes MUST resolve `ObjectTransitionedEvent.action` deterministically via the (from, to) lookup

When `ObjectTransitionedEvent` is dispatched from a direct PATCH (not the sugar endpoint, where the client did not supply an action name), `event.action` MUST be resolved by looking up the unique transition matching the observed `(from, to)` pair in the schema's `transitions` map.
Because the uniqueness constraint
above forbids two transitions sharing the same `(from, to)`, this
lookup is deterministic. If no transition matches `(from, to)`
(the field was changed in violation of the lifecycle), the
listener MUST have already rejected the save —
`ObjectTransitionedEvent` MUST NOT fire for invalid transitions.

#### Scenario: A direct lifecycle PATCH dispatches the event with the resolved action
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema with `open: {from: ["draft"], to: "opened"}` (the unique transition matching that pair)
- **AND** a client PATCHes `lifecycle = "opened"` on a draft object
- **WHEN** the save completes
- **THEN** `ObjectTransitionedEvent` MUST fire exactly once
- **AND** `event.action` MUST equal `"open"` (resolved deterministically by the (from, to) lookup)

### Requirement: The system MUST expose `available-actions` for UI rendering

The system MUST expose `GET /apps/openregister/api/objects/{id}/available-actions?register=<app>&schema=<type>`, which MUST return the current state, the list of applicable transitions (those whose `from` includes the current state), and per-transition `allowed: bool` (with optional `denyMessage` when a registered guard pre-emptively denies).

#### Scenario: available-actions lists applicable transitions for the current state
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN an object whose current lifecycle state is `draft` and a schema declaring `open: {from: ["draft"], to: "opened"}`
- WHEN an authenticated user GETs the available-actions endpoint for that object
- THEN the response MUST include the current state `draft`
- AND the response MUST list the `open` transition with `allowed: true`
- AND a transition pre-emptively denied by a registered guard MUST carry `allowed: false` with a `denyMessage`

### Requirement: Initial state MUST be enforced on object creation

The implementation MUST register an `IEventListener` against
`ObjectCreatingEvent` that, when the schema has an
`x-openregister-lifecycle` annotation, force-sets
`object[field] = initial` regardless of the supplied value. The
override MUST be logged at debug level when the supplied value
differs from `initial`.

#### Scenario: Initial state is forced on creation
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN a schema with `x-openregister-lifecycle` declaring `initial: "draft"`
- WHEN a client creates an object supplying `lifecycle = "closed"`
- THEN the listener MUST force-set the stored `lifecycle` value to `draft`
- AND the override MUST be logged at debug level because the supplied value differed from `initial`

### Requirement: The system MUST dispatch `ObjectTransitionedEvent` after a successful transition

After a transition is applied via the endpoint OR via a direct write that flips the lifecycle field, the implementation MUST dispatch `ObjectTransitionedEvent` after the successful transition via
`IEventDispatcher::dispatchTyped()` with payload
`{object, action, from, to, userId, register, schema}`. The event
joins the existing event-driven-architecture catalog and is
automatically routable through the existing
webhook-payload-mapping infrastructure.

**Action resolution for direct PATCH.** When the event is
dispatched from a direct PATCH (not the sugar endpoint, where the
client did not supply an action name), `event.action` MUST be
resolved by looking up the unique transition matching the observed
`(from, to)` pair in the schema's `transitions` map. Because the
uniqueness constraint above forbids two transitions sharing the
same `(from, to)`, this lookup is deterministic. If no transition
matches `(from, to)` (the field was changed in violation of the
lifecycle), the listener MUST have already rejected the save —
`ObjectTransitionedEvent` MUST NOT fire for invalid transitions.

#### Scenario: A direct lifecycle PATCH dispatches the event with the resolved action
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a schema with `open: {from: ["draft"], to: "opened"}` (the unique transition matching that pair)
- AND a client PATCHes `lifecycle = "opened"` on a draft object
- WHEN the save completes
- THEN `ObjectTransitionedEvent` MUST fire exactly once
- AND `event.action` MUST equal `"open"` (resolved deterministically by the (from, to) lookup)

### Requirement: Webhook delivery does not block the object-write response

Webhook delivery triggered by an object lifecycle event SHALL be performed
asynchronously via a background job, including the first delivery attempt. The
latency of an object create/update/delete response SHALL NOT depend on the
availability or response time of any webhook target.

#### Scenario: Slow webhook targets do not slow the write
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an object is created and N webhooks subscribed to the event are slow
  or unreachable
- **THEN** the write response returns promptly after enqueuing delivery
- **AND** its latency does not scale with N or with the webhook timeout

#### Scenario: Delivery still occurs with correct semantics
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** the delivery job runs
- **THEN** the webhook is delivered with the same payload and signature as the
  synchronous path
- **AND** retry/backoff behaviour is unchanged

### Requirement: No webhook work when nothing subscribes

An object write SHALL NOT serialize a webhook payload or query webhook
subscriptions when no webhook matches the app/event. A cheap, cached check SHALL
short-circuit before any payload serialization.

#### Scenario: Zero-webhook instance does no webhook work per write
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an object is written on an instance with no webhooks configured
- **THEN** no payload is serialized for webhook purposes
- **AND** no per-write webhook-subscription query is executed

### Requirement: Deferred listeners MUST forward the acting context to their background jobs

Heavy post-save object-event listeners moved off the write path MUST capture
the acting context at dispatch time (session user id
and active organisation uuid, both nullable) into a serializable
`DeferredListenerContext`, and their background jobs MUST extend
`ActorForwardedJob`, which re-establishes the captured user via
`IUserManager::get()` + `IUserSession::setUser()` before the deferred work
runs and restores the previous session user in a `finally` block — including
when the deferred work throws — so a cron worker never leaks one job's
identity into the next. Organisation context re-derives from the restored
user's persistent configuration; a captured-vs-current drift is logged and
the job proceeds under the user's current authority.

#### Scenario: Job runs the deferred work as the captured user and restores the session
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an object save dispatched by user `alice` deferred listener work into a job
- **WHEN** the job runs in a session-less cron worker
- **THEN** the job resolves `alice` through `IUserManager` and sets her on `IUserSession` before executing
- **AND** the deferred work observes `alice` as the session user (e.g. translator attribution records `alice`)
- **AND** after execution the session user is restored to its pre-job value (null in cron)

#### Scenario: Session user is restored even when the deferred work throws
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a job whose deferred work throws midway
- **WHEN** the job runs
- **THEN** the previous session user is restored in a `finally` block before the exception propagates

#### Scenario: A job for a deleted or unresolvable user never runs under a wrong identity
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a job captured for a user that no longer exists
- **WHEN** the job runs
- **THEN** the deferred work is skipped with a log entry and no impersonation occurs

#### Scenario: A context captured without a session runs without impersonation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an object written from occ/cron with no session user
- **WHEN** the deferral captures a null userId and the job later runs
- **THEN** the deferred work executes without calling `setUser()` — identical to the inline session-less behaviour

### Requirement: Deferred listener jobs MUST be chunk-level, idempotent, and stale-safe

Listeners deferring through `ListenerDeferralService` MUST enqueue chunk-level
jobs (buffered entries flushed per chunk and at request shutdown), never one
job per object of a bulk save. Jobs MUST treat delivery as at-least-once:
re-fetch each entry's object by (uuid, register, schema), skip entries whose
object is gone or soft-deleted, and reconcile against current state so a
re-run converges. Entries MAY declare a dedupe key so writes that share an
evaluation target (e.g. threshold triggers per schema) coalesce into one
entry.

#### Scenario: Bulk save enqueues chunked jobs, not per-object jobs
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a bulk save of 250 objects on a schema with a deferred listener and a chunk size of 100
- **WHEN** the request completes
- **THEN** at most ⌈250/100⌉ = 3 jobs are enqueued for that listener, each carrying an entry array

#### Scenario: A job entry whose object was deleted no-ops
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an enqueued projection entry for object `X`
- **AND** `X` is deleted before cron runs
- **WHEN** the job processes the entry
- **THEN** the entry is skipped (no sidecar rows are resurrected, no notification is dispatched)

#### Scenario: Threshold evaluations coalesce per schema
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** 50 objects of schema `S` saved in one request, where `S` declares a threshold notification
- **WHEN** the deferral buffers the entries with the (register, schema) dedupe key
- **THEN** exactly one threshold evaluation entry for `S` is enqueued

#### Scenario: The kill switch restores inline execution
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** app config `openregister/listenerDeferral` set to `inline`
- **WHEN** an object event fires on a schema using a deferred listener's feature
- **THEN** the listener performs its work synchronously as before this change and enqueues nothing

### Requirement: Translation projection, annotation notifications and threshold evaluation MUST run via actor-forwarded jobs

Three listeners MUST perform their heavy work in actor-forwarded jobs:
`TranslationProjectionListener` (created/updated/transitioned),
`AnnotationNotificationListener` (all triggers) and
`AggregationThresholdListener` (created/updated/transitioned), keeping only a
request-cached schema-config gate inline so schemas without the respective
feature enqueue nothing. Delete-time work stays inline for
`TranslationProjectionListener` (sidecar purge) and
`AggregationThresholdListener` (the entity is not re-fetchable post-delete).
The deferred job MUST produce the same effect the inline listener produced:
projected translation rows record the acting user as translator; update
notifications evaluate field-change and calculatedChange conditions against
the pre-update snapshot captured at dispatch time and the current object
data; threshold crossings dispatch on the rising edge only.

#### Scenario: Deferred projection matches the inline effect including translator attribution
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** user `alice` updates an object with translatable properties
- **WHEN** the enqueued `TranslationProjectionJob` runs in cron
- **THEN** the translations sidecar contains the same rows an inline `project()` would have written, with `alice` recorded as translator

#### Scenario: Deferred update notification keeps old/new condition context
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an update event with a real pre-update state on a schema with notification rules
- **WHEN** the enqueued `AnnotationNotificationDispatchJob` runs
- **THEN** the dispatcher receives trigger `updated` with `_oldData` from the captured snapshot and `_newData` from the re-fetched current object
- **AND** a `calculatedChange` dispatch follows with the same context, mirroring the inline listener

#### Scenario: Deferred threshold evaluation dispatches on the rising edge
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a schema with a threshold notification whose aggregation value crosses the boundary
- **WHEN** the enqueued `AggregationThresholdJob` runs
- **THEN** the notification is dispatched once and the state cache records `above`, exactly as the inline evaluation did

### Requirement: A schema save that changes nothing publishes nothing

The system SHALL dispatch `SchemaUpdatedEvent` from `SchemaMapper::update()` only
when the stored schema differs from the schema before the save, ignoring the
`updated` timestamp. A save that changes nothing SHALL NOT write a
`schema_updated` activity, SHALL NOT send a `schema-changed` notification and
SHALL NOT fire a schema webhook. A real change SHALL still do all three.

#### Scenario: an app re-imports an identical schema

- **GIVEN** the pipelinq `lead` schema is installed and unchanged
- **WHEN** pipelinq imports its register again
- **THEN** no `SchemaUpdatedEvent` is dispatched for `lead`
- @e2e exclude {covered by SchemaMapperUpdateEventTest, which drives the real update() with real Schema and SchemaUpdatedEvent classes}

#### Scenario: an import adds a property
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** the stored `lead` schema
- **WHEN** an import adds the property `stage`
- **THEN** exactly one `SchemaUpdatedEvent` is dispatched, carrying the old and the new schema

### Requirement: An import of an unchanged schema still installs what it declares

The system SHALL run the flow importer and the notification webhook installer
for an imported schema whose saves dispatched no `SchemaUpdatedEvent`, so a
shipped flow or webhook that was deleted, or never installed, arrives on the
next import. When the import's saves dispatched an event, the import SHALL NOT
run them again.

#### Scenario: a deleted shipped flow comes back on re-import

- **GIVEN** a schema declaring the flow `Qualify` in `x-openregister-flows`, and no stored flow by that name
- **WHEN** the app imports the identical schema
- **THEN** the flow `Qualify` is stored, disabled and unowned, as on a first import
- @e2e exclude {covered by ImportHandlerUnchangedSchemaInstallsTest with the real SchemaFlowImportListener}

#### Scenario: a changed import does not install twice
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an import whose save dispatched a `SchemaUpdatedEvent`
- **WHEN** the import finishes
- **THEN** the import itself installs nothing, because the listeners already did

### Requirement: Object CRUD fires object events only

Creating, updating, patching, deleting, bulk-saving or importing objects SHALL
dispatch object events (and the object notification) only. It SHALL NOT write a
schema or a register entity and SHALL NOT dispatch a schema or register event.
No listener of an object event SHALL do so either.

#### Scenario: a user edits a lead

- **GIVEN** a lead in the pipelinq register
- **WHEN** the user PATCHes it
- **THEN** one object update is published and no `SchemaUpdatedEvent` or `RegisterUpdatedEvent` is dispatched
- @e2e exclude {pinned by ObjectCrudFiresOnlyObjectEventsTest over the object path and every object-event listener; checked live on 2026-10-06 with one object_updated activity per PATCH}

### Requirement: A PATCH leaves an untouched translatable property as it is

A PATCH that does not name a translatable property SHALL save that property's
locale map unchanged.

#### Scenario: PATCHing a lead's stage keeps its title
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a lead whose translatable `title` is stored as `{"nl": "[Demo] Webshop"}`
- **WHEN** the client PATCHes only `stage`
- **THEN** the title is still `{"nl": "[Demo] Webshop"}`, not the string `'{"nl":"[Demo] Webshop"}'`

### Requirement: A deferred listener chunk fits the job argument limit

The listener deferral service SHALL enqueue a buffered chunk as one or more background jobs whose JSON-encoded argument each stays within the running Nextcloud's job argument limit (4,000 characters on Nextcloud 32 and 33, 32,000 from 34; read from the server when it names the limit, 4,000 otherwise), keeping every entry once and in order. An entry that alone exceeds the limit SHALL be enqueued without its `oldData` and the reduction logged, naming that conditioned `updated` rules and `calculatedChange` rules are skipped for that object (they fail closed without the previous data); an entry that still exceeds it SHALL be stored aside whole (previous data included) in the app's data folder and enqueued, in its place, as a reference carrying its uuid; the job SHALL put the stored entry back before it runs and remove it from the store, so the entry is delivered once (openregister#4707). Only an entry that cannot be stored aside SHALL be left out and logged with its job class and uuid; a job whose stored entry can no longer be read SHALL skip and log that entry. The other entries of its chunk SHALL still be enqueued and run.

#### Scenario: Twenty-five updates of large cases
- GIVEN a schema that declares update notifications and 25 updates of cases of about 2,000 characters each in one request
- WHEN the buffer is flushed
- THEN every update reaches the job list once, in order, spread over more than one job, and no job argument is longer than the active limit (checked at 4,000 and at 32,000)
- @e2e exclude pinned through `AnnotationNotificationListener` by `DeferredChunksFitTheJobLimitTest::testAChunkOfLargeUpdatesIsSpreadOverJobsTheListTakes`

#### Scenario: An entry too large for the active limit is kept without its previous data
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN an update whose previous data alone makes its entry longer than the active limit
- WHEN the buffer is flushed
- THEN the entry is enqueued without `oldData`, and the log names its uuid and says that conditioned `updated` rules and `calculatedChange` rules are skipped for this object

#### Scenario: One entry too large for any job
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN three updates of which the middle one is larger than a job may carry
- WHEN the buffer is flushed
- THEN all three are enqueued in order, the middle one as a reference to the whole entry stored aside
- AND the job that runs them gets the whole middle entry back, and the store no longer holds it

#### Scenario: An entry that cannot be stored aside
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN three updates of which the middle one is larger than a job may carry, and the app's data folder refuses the write
- WHEN the buffer is flushed
- THEN the other two are enqueued and the log names the uuid of the one left out

### Requirement: Object text extraction in background mode is deferred in chunks

With the extraction mode `background` (the default), the object change
listener MUST NOT queue one background job per created or updated object. It
MUST hand the object id to the listener deferral service, which queues
object-extraction chunk jobs of at most `textExtractionChunkSize` objects (app
config, default 100; a value below 1 MUST be read as 100), so N object events
in one process leave at most ⌈N / chunk size⌉ jobs. An entry MUST carry only
the object id, which is also its dedupe key, so an object saved twice before
its chunk is flushed is queued once. A chunk job MUST extract its objects one by one,
MUST skip an object that no longer exists, MUST continue after a failure on
one object, and MUST extract nothing when `objectManagement.objectExtractionMode`
is `none`. With `openregister/listenerDeferral` set to `inline` the listener
MUST queue one per-object extraction job per object, as before this
requirement. For this listener that overrides the kill-switch scenario of
"Deferred listener jobs MUST be chunk-level, idempotent, and stale-safe",
where an inline listener enqueues nothing: object extraction stays a
background job, one per object.

See: "Deferred listener jobs MUST be chunk-level, idempotent, and stale-safe"
and "A deferred listener chunk fits the job argument limit" in this spec.

#### Scenario: A flow run writing objects item by item leaves chunk jobs
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN extraction mode `background` and no `textExtractionChunkSize` set
- WHEN one process saves 250 objects one by one
- THEN 3 chunk jobs MUST be queued, holding objects 1–100, 101–200 and 201–250
- AND no per-object extraction job MUST be queued

#### Scenario: The chunk size is configurable
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN `textExtractionChunkSize` set to 25
- WHEN one process saves 60 objects
- THEN 3 chunk jobs MUST be queued, holding 25, 25 and 10 objects

#### Scenario: An invalid chunk size falls back to the default
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN `textExtractionChunkSize` set to 0
- WHEN one process saves 150 objects
- THEN 2 chunk jobs MUST be queued, holding 100 and 50 objects

#### Scenario: A chunk of 100 fits the smallest job argument limit
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN 100 objects with seven-digit ids saved in one process
- WHEN the buffer is flushed
- THEN one job MUST be queued
- AND its JSON argument MUST be at most 4,000 characters

#### Scenario: An object saved twice within one chunk is queued once
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN one process that creates object 7 and then updates it
- WHEN the buffer is flushed
- THEN one chunk job MUST be queued, holding object 7 once

#### Scenario: A failure on one object does not stop the chunk
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a chunk job for objects 1, 2 and 3, where extracting object 2 fails
- WHEN the job runs
- THEN objects 1, 2 and 3 MUST each be attempted once, in that order
- AND the failure MUST be logged with the object id

#### Scenario: Object extraction switched off makes a chunk a no-op
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN `objectManagement.objectExtractionMode` set to `none`
- WHEN a chunk job runs
- THEN no object MUST be extracted

#### Scenario: The kill switch restores one job per object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN `openregister/listenerDeferral` set to `inline`
- WHEN one process saves 5 objects
- THEN 5 per-object extraction jobs MUST be queued
- AND no chunk job MUST be queued

### Requirement: Post-event object listeners MUST defer heavy work through the existing deferral contract

A post-event listener MUST NOT perform outbound I/O, a database write, or an
unbounded query inside the request that produced the event — this covers every
listener registered on `ObjectCreatedEvent`, `ObjectUpdatedEvent` or
`ObjectDeletedEvent`. It MUST route the work through `ListenerDeferralService` (or `ListenerDeferralInterface`) into an
`ActorForwardedJob` subclass, keeping only a cheap interest gate and a buffered
entry append on the request path.

Post-events expose no mutation and no veto API — `ObjectCreatedEvent` exposes
only `getObject()`, `ObjectUpdatedEvent` adds `getNewObject()` /
`getOldObject()`, and neither implements `StoppableEventInterface`. Any
`stopPropagation()` or `setModifiedData()` call inside a post-event listener is
therefore dead code and MUST NOT be relied upon.

No new deferral mechanism MAY be introduced. The contract established by
`actor-forwarded-listener-jobs` is the only one, including its
`listenerDeferral` kill switch, which MUST continue to restore full synchronous
behaviour for every listener this requirement covers.

#### Scenario: Cleanup work leaves the delete request
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an object is hard-deleted and `ObjectCleanupListener` is registered
  on `ObjectDeletedEvent`
- **WHEN** the delete request runs
- **THEN** the request-path work SHALL be limited to an interest gate plus an
  enqueue through `ListenerDeferralService`
- **AND** the CalDAV calendar scan, calendar unlink, vCard rewrite and the deck,
  email and comment deletions SHALL be performed by the resulting background job

#### Scenario: Kill switch restores synchronous behaviour
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** `openregister listenerDeferral` is set to `inline`
- **WHEN** any object lifecycle event covered by this requirement is dispatched
- **THEN** the listener SHALL execute its full work inline exactly as before
  this change
- **AND** no background job SHALL be enqueued for it

#### Scenario: A post-event listener cannot veto
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a listener on `ObjectCreatedEvent` calls `stopPropagation()`
- **WHEN** the event completes
- **THEN** the write SHALL already have been persisted and SHALL NOT be affected

### Requirement: Pre-event listeners MUST remain synchronous and MUST NOT be deferred

Pre-event listeners MUST run inline within the write — that is, every listener
registered on `ObjectCreatingEvent`, `ObjectUpdatingEvent` or
`ObjectDeletingEvent`. They mutate the object
via `setObject()` before persistence, or may veto it, and deferral would produce
either a lost mutation or a write that cannot be stopped.

`CalculationOnSaveListener` MUST additionally be invoked exactly once per create,
because it consumes a sequence number; any change that could cause it to run
twice for one create is prohibited.

#### Scenario: Pre-event mutation reaches persistence
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** `LifecycleInitialStateListener` is registered on `ObjectCreatingEvent`
- **WHEN** an object is created
- **THEN** the listener SHALL run inline and its `setObject()` mutation SHALL be
  present in the persisted row

#### Scenario: Sequence number is consumed once per create
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a schema whose create path runs `CalculationOnSaveListener`
- **WHEN** one object is created
- **THEN** exactly one sequence number SHALL be consumed

### Requirement: A post-event listener that stays synchronous MUST declare a named exception category

A post-event listener that is not deferred MUST carry a
`@listener-placement inline <category> — <reason>` annotation naming exactly one
of `realtime`, `sapi-memory`, `cheap-bounded` or `correctness`, with free text
stating the specific blocking fact.

The following OpenRegister listeners are exempted under this requirement, each
for the stated reason:

| Listener | Category | Blocking fact |
|---|---|---|
| `NotifyPushListener` | `realtime` | it is the realtime delivery channel, and it holds per-request static state (`self::$seen`, `$batchMode`, `$batchedCollections`) that assumes one request lifetime |
| `GraphQLSubscriptionListener` | `sapi-memory` | `SubscriptionService::pushEvent` stores via `apcu_store`; APCu is per-SAPI, so a cron worker writes a segment SSE readers never see |
| `AggregationCacheInvalidationListener` | `cheap-bounded` | one cache get plus one set; a later read in the same request would otherwise see stale aggregations |
| `ObjectMetricsListener` | `cheap-bounded` | one fail-soft INSERT; a job row plus a cron round trip costs more, and would blur the metric timestamp |
| `NotificationDedupePruneListener` | `correctness` | a prune landing after a same-UUID re-create would wipe freshly-armed state |
| `FlowTriggerListener` (`runInline` path) | `realtime` | `FlowTriggerService::runInline()` executes `executionMode: sync` flows inside the triggering request as a published read-after-write contract |

#### Scenario: Deferring the APCu-backed listener is prohibited
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** `GraphQLSubscriptionListener` writes subscription state via
  `apcu_store` on the web SAPI
- **WHEN** a change proposes to move it into a background job
- **THEN** the change SHALL be rejected
- **AND** the stated reason SHALL be that a cron worker writes a different
  per-SAPI APCu segment, so SSE readers would silently never observe the event

#### Scenario: An inline post-event listener without a category is a defect
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a post-event listener that performs outbound I/O inline
- **AND** it carries no `@listener-placement inline <category>` annotation
- **WHEN** the mechanical gate evaluates it
- **THEN** the gate SHALL report a failure
- **AND** the run SHALL exit with a non-zero status

### Requirement: Deferred entries MUST carry every value that cannot be re-fetched at job time

A deferred handler that needs deleted-object state or pre-update state MUST
carry that state in the deferred entry payload, because `ObjectDeletedEvent` is
dispatched after a hard delete (`MagicMapper.php:8721`, following
`deleteObjectEntity(hardDelete: true)`) and the row no longer exists when the
job runs.

`SourceRecordChangeListener` MUST resolve the affected master UUIDs **inline**,
while the data still exists, and MUST carry the resolved **new and old** master
UUIDs in the entry — not the source object's uuid. The old master is required so
that a source record re-parented to a different master refreshes both masters.
The entry's dedupe key MUST be the master uuid, so a bulk edit of many source
records collapses to one recompute per master.

Delivery is at-least-once. Every deferred handler MUST re-resolve its target and
MUST no-op when the object is absent or soft-deleted.

#### Scenario: Re-parented source refreshes both masters
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a source record whose master changes from master A to master B in one
  update
- **WHEN** the deferred recompute runs
- **THEN** both A and B SHALL be recomputed
- **AND** the entry SHALL have carried both master UUIDs, resolved inline

#### Scenario: Deferred delete-content no-ops after a same-UUID re-create
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a deferred `ContextChatSubmissionListener` entry to delete content
  for `00000000-0000-0000-0000-000000000000`
- **AND** an object with that same uuid has since been created
- **WHEN** the job runs
- **THEN** it SHALL check existence first and SHALL NOT delete the content of the
  live object

#### Scenario: Bulk source edit collapses to one recompute per master
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** 500 source records belonging to one master are updated in a bulk save
- **WHEN** the deferred entries are flushed
- **THEN** the master SHALL be recomputed once, not 500 times

### Requirement: Trigger, flow and rule resolution MUST filter at query time

Resolution performed in reaction to an object event MUST constrain its query by
trigger, register and schema, MUST apply a bound, and MUST NOT render results it
only intends to filter. Loading every candidate object and filtering in PHP is
prohibited.

Flow triggers MUST resolve through the indexed trigger store, keyed by trigger,
register and schema, and MUST NOT list or render flow objects to find out
whether any flow is wired to the event.

The webhook listener MUST ask whether any webhook listens for the event
(`WebhookService::hasWebhooksFor()`) **before** `extractPayload()` serializes
the entity, so a write on an instance with no webhooks configured pays no
serialization cost.

#### Scenario: Flow resolution does not load every flow
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an instance with many flow objects and one flow matching the write's
  trigger, register and schema
- **WHEN** an object is created
- **THEN** the matching flow SHALL be found through the trigger store
- **AND** no unfiltered or unlimited `findAll()` of flow objects SHALL run

#### Scenario: No webhooks configured means no serialization
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** an instance with zero webhooks configured
- **WHEN** an object is created
- **THEN** the webhook listener SHALL return before `extractPayload()` runs
- **AND** the entity SHALL NOT be `jsonSerialize()`d

### Requirement: OpenRegister MUST provide registration-time filtered event subscription

OpenRegister owns the object event dispatcher and SHALL expose a registration
helper that records, at listener **registration** time, the register and schema
slugs a listener reacts to, so that a listener whose declaration excludes the
dispatched object's register or schema is NOT invoked at all rather than being
invoked and self-filtering inside its handler body.

The declaration SHALL live at the registration site as arguments to the helper,
NOT as a manifest block and NOT as an attribute on the listener class: an
attribute is only readable by reflecting the class, and reflecting it requires
autoloading exactly the file the mechanism exists to avoid touching.

Omitting both declarations SHALL mean "all", so adoption is a strictly opt-in
narrowing and an undeclared subscription behaves as a global registration does.

Slug-to-id resolution SHALL be memoized per request and SHALL NOT be performed
per dispatch. The filter's own cost SHALL be measured and SHALL be lower than
the handler time it removes; a filter that costs more than it saves MUST be
reported as such rather than shipped.

The mechanism SHALL NOT change Nextcloud's dispatch semantics other than
ordering: an exception thrown by a subscribed handler SHALL propagate as it
does today, and a listener that cannot be resolved SHALL be logged and skipped
as `ServiceEventListener` already does. Because subscriptions share one
dispatcher slot, ordering relative to other apps' listeners changes; the helper
SHALL therefore expose no priority parameter, and SHALL be used only for
post-events, which expose neither mutation nor veto.

A runtime kill switch SHALL restore unfiltered invocation instance-wide without
a deploy.

#### Scenario: An uninterested listener is not invoked
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a listener registered through the helper declaring register
  `procest` and schemas `bezwaar`, `objection`
- **WHEN** an object of schema `character` in register `larpingapp` is created
- **THEN** the listener's `handle()` SHALL NOT be invoked

#### Scenario: An interested listener is still invoked
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** the same listener and declaration
- **WHEN** an object of schema `bezwaar` in register `procest` is created
- **THEN** the listener's `handle()` SHALL be invoked

#### Scenario: Slug resolution is memoized rather than repeated
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a request that dispatches several object lifecycle events
- **WHEN** the proxy resolves declared slugs to register and schema ids
- **THEN** it SHALL issue at most one bounded query per table for the whole
  request
- **AND** it SHALL NOT issue a query per dispatch

#### Scenario: The kill switch restores unfiltered invocation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** `objectEventFilter` set to `off`
- **WHEN** an object of an undeclared schema is created
- **THEN** every subscription SHALL be invoked, as a global registration would

### Requirement: The listener placement classification MUST be recorded and mechanically enforced

Every listener registered on an object lifecycle event MUST have its sync/async
verdict recorded in the change's `tasks.md` as an auditable table stating,
per listener: the events it is registered on, whether it is pre- or post-event,
whether it is deferred, and — when it is not — the specific blocking fact and
its exception category.

A mechanical gate MUST fail the build when a listener is registered on a `*ed`
post-event and its handler performs outbound I/O, a write, or an unbounded query
without either routing through `ListenerDeferralService` or carrying a valid
`@listener-placement inline <category> — <reason>` annotation. The gate MUST run
unconditionally and MUST propagate its failure to the process exit code.

#### Scenario: A new undeclared synchronous post-event listener fails the build
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a PR adds a listener on `ObjectCreatedEvent` that posts to an
  external API inline
- **AND** it carries no deferral and no `@listener-placement` annotation
- **WHEN** the gate runs
- **THEN** it SHALL report a failure naming the listener
- **AND** the gate run SHALL exit with a non-zero status

#### Scenario: The classification table covers every registration
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** the change's `tasks.md`
- **WHEN** the recorded classification is compared to the listener registrations
  in `lib/AppInfo/Application.php`
- **THEN** every object lifecycle registration SHALL appear in the table with a
  verdict

## Current Implementation Status
- **Implemented:**
  - 39+ typed event classes in `lib/Event/` covering all entity types with Created/Updated/Deleted patterns, plus specialized events (ObjectCreatingEvent, ObjectUpdatingEvent, ObjectDeletingEvent with StoppableEventInterface; ObjectLockedEvent, ObjectUnlockedEvent, ObjectRevertedEvent; ToolRegistrationEvent, DeepLinkRegistrationEvent, UserProfileUpdatedEvent)
  - 8 event listeners in `lib/Listener/`: WebhookEventListener, HookListener, ObjectChangeListener, ObjectCleanupListener, FileChangeListener, GraphQLSubscriptionListener, CommentsEntityListener, ToolRegistrationListener
  - 3 event listeners in `lib/EventListener/`: SolrEventListener, AbstractNodeFolderEventListener, AbstractNodesFolderEventListener
  - Full event registration in `ListenerRegistrar::register()` with lazy loading via `IRegistrationContext`
  - `CloudEventFormatter` (`lib/Service/Webhook/CloudEventFormatter.php`) producing CloudEvents v1.0 payloads with UUID v4 IDs
  - `WebhookService` with three payload strategies (Mapping, CloudEvents, Standard), HMAC signing, filter matching with dot-notation
  - `Webhook` entity with events, filters, retry policy (exponential/linear/fixed), max retries, timeout, HMAC secret, mapping reference, and delivery statistics
  - `WebhookLog` entity for delivery logging with attempt tracking and `next_retry_at`
  - `WebhookRetryJob` (TimedJob, 5-min interval) for cron-based retry of failed deliveries
  - `WebhookDeliveryJob` (QueuedJob) for async webhook delivery
  - `HookRetryJob` (QueuedJob) for retrying failed schema hooks with CloudEvents payload
  - `HookListener` delegating to `HookExecutor` for schema hook execution
  - Pre-mutation events with `StoppableEventInterface` for rejection and data modification
  - `dispatchEvents` parameter on `insertObjectEntity()` and `deleteObjectEntity()` for bulk operation suppression
  - `GraphQLSubscriptionListener` pushing events to SSE buffer
  - Request interception via `WebhookService::interceptRequest()` with CloudEvents formatting
  - `ObjectCleanupListener` for deleting notes/tasks on object deletion
  - `ObjectChangeListener` for text extraction queueing (immediate, background, cron, manual modes)
- **NOT implemented:**
  - Correlation identifiers for cascade operations (threading a request-scoped UUID through events triggered by the same user action)
  - Dead-letter queue entity with admin inspection UI and manual retry capability
  - Event history storage and query API for replay and debugging (events are delivered but not retained for replay)
  - Configurable event retention period
  - Formal `nl.openregister.object.created` event type naming convention for CloudEvents `type` field (currently uses fully qualified PHP class names)
  - WebhookEventListener only registered for `ObjectCreatedEvent` -- other event types (Updated, Deleted, schema events, etc.) are handled by the listener's `extractPayload()` method but not explicitly registered in `Application.php`

## Standards & References
- **CloudEvents v1.0 (CNCF)** -- https://cloudevents.io/ -- Event format specification
- **CloudEvents HTTP Protocol Binding** -- HTTP delivery with `ce-*` headers
- **Nextcloud IEventDispatcher** -- `OCP\EventDispatcher\IEventDispatcher` for typed event dispatch
- **Nextcloud IEventListener** -- `OCP\EventDispatcher\IEventListener` interface for listener implementation
- **PSR-14 StoppableEventInterface** -- `Psr\EventDispatcher\StoppableEventInterface` for pre-mutation event rejection
- **Nextcloud IBootstrap** -- `IRegistrationContext::registerEventListener()` for lazy listener registration
- **Webhook HMAC Signatures** -- SHA-256 HMAC for payload integrity verification
- **Notificatierouteringscomponent (NRC)** -- VNG standard for notification routing in Dutch government

## Cross-References
- **notificatie-engine** -- Uses the event bus to trigger notification workflows; consumes ObjectCreatedEvent/ObjectUpdatedEvent
- **webhook-payload-mapping** -- The Mapping entity referenced by `Webhook.mapping` enables custom payload transformations via `MappingService::executeMapping()`
- **schema-hooks** -- Schema-level hooks are executed by `HookListener` on object lifecycle events; hook configuration in `Schema::getHooks()` drives `HookExecutor`
- **workflow-integration** -- `WorkflowEngineRegistry`, `N8nAdapter`, `WindmillAdapter` provide the execution backends for hooks; `HookRetryJob` uses these adapters for retry

## Nextcloud Integration Analysis

**Status**: Implemented

**Existing Implementation**: The event-driven architecture is built on 39+ custom typed event classes in `lib/Event/` covering Object, Register, Schema, Source, Configuration, View, Agent, Application, Conversation, and Organisation lifecycle operations. Eleven listeners handle these events across two namespaces (`lib/Listener/` and `lib/EventListener/`) for webhooks, Solr indexing, schema hook execution, text extraction, GraphQL subscriptions, note/task cleanup, file change detection, and tool registration. All event listener bindings are declared in `ListenerRegistrar::register()` using Nextcloud's lazy-loading `IRegistrationContext`. Pre-mutation events (ObjectCreatingEvent, ObjectUpdatingEvent, ObjectDeletingEvent) implement `StoppableEventInterface` to allow hooks to reject or modify operations before persistence. Post-mutation events carry the full entity state for downstream consumption.

**Nextcloud Core Integration**: All custom events extend `OCP\EventDispatcher\Event` and are dispatched via `IEventDispatcher::dispatchTyped()`. Listeners implement `OCP\EventDispatcher\IEventListener`. This makes every OpenRegister event natively consumable by any other Nextcloud app by simply registering a listener in their `Application::register()`. The typed event approach ensures compile-time type safety and IDE discoverability. Webhook delivery uses Nextcloud's `IJobList` with `QueuedJob` (WebhookDeliveryJob) and `TimedJob` (WebhookRetryJob) for async processing. The pre-mutation pattern (Creating/Updating/Deleting events with StoppableEventInterface) follows PSR-14 and integrates cleanly with Nextcloud's event propagation model.

**Recommendation**: The event system is production-ready and well-integrated with Nextcloud's core infrastructure. Key improvements to consider: (1) Register WebhookEventListener for all event types in Application.php, not just ObjectCreatedEvent, to ensure webhook delivery for updates, deletes, and non-object events. (2) Add correlation IDs by generating a request-scoped UUID in middleware and threading it through all events dispatched within the same request. (3) Standardize the CloudEvents `type` field to use `nl.openregister.{entity}.{action}` format instead of PHP class names. (4) Implement a dead-letter queue entity for failed webhook deliveries with an admin-facing UI for inspection and manual retry.
