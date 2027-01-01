---
status: partial
---

# Notificatie Engine

## Purpose

Extend OpenRegister's existing CloudEvent-based event system with user-facing notification delivery. This is NOT a standalone engine — it builds on the event-driven-architecture spec's events and the webhook-payload-mapping spec's delivery infrastructure, adding Nextcloud INotificationManager integration, user preferences, and delivery channels. The existing WebhookService already handles outbound webhook delivery with HMAC signing, CloudEvents formatting, and Mapping-based payload transformation. The existing Notifier class already implements INotifier for in-app notifications. The existing WebhookEventListener already listens for 55+ object/register/schema/configuration lifecycle events. This spec extends that foundation with configurable notification rules per schema, template-based message formatting, recipient resolution, batching/digest delivery, user preference management, and VNG Notificaties API compliance for Dutch government interoperability.

**Tender demand**: 51% of analyzed government tenders require notification capabilities.

## Relationship to Existing Implementation
This spec is an extension of existing infrastructure, not a greenfield build:

- **Event system (implemented)**: `WebhookEventListener` already captures 55+ lifecycle events across Objects, Registers, Schemas, Configurations, Applications, Agents, Sources, Views, Conversations, and Organisations. The notification engine subscribes to these same events — it does not introduce a new event bus.
- **In-app notifications (partially implemented)**: `NotificationService` and `Notifier` already integrate with Nextcloud's `IManager`/`INotifier`. Currently limited to `configuration_update_available` — this spec extends `Notifier::prepare()` to handle `object_created`, `object_updated`, `object_deleted`, `threshold_alert`, `workflow_completed`, and `digest` subjects.
- **Webhook delivery (implemented)**: `WebhookService` with `CloudEventFormatter`, `WebhookDeliveryJob`, and `WebhookRetryJob` already provides the complete webhook delivery pipeline. Notification rules that target the `webhook` channel delegate to this existing infrastructure.
- **Payload transformation (implemented)**: `MappingService::executeMapping()` with Twig templates already enables format-agnostic payload transformation. VNG Notificaties format is achieved through Mapping configuration, not hardcoded logic.
- **Multi-tenancy (implemented)**: Webhook entities already support organisation scoping via the `organisation` field and `MultiTenancyTrait`. Notification rules inherit this isolation.
- **What this spec adds**: notification rules declared in the schema annotation `x-openregister-notifications` (no rule entity or table), override-only user preferences in Nextcloud user config (no preference table), NotificationHistory, digest/batching mechanism, user opt-in/opt-out, rate limiting, threshold/deadline/workflow triggers, and read/unread tracking.

## Requirements

### Requirement: The system MUST integrate with Nextcloud's INotificationManager for in-app notifications
All notification delivery to Nextcloud users MUST go through Nextcloud's native `OCP\Notification\IManager` interface. The object-lifecycle subjects declared by `x-openregister-notifications` — at minimum `object_created`, `object_updated`, and an assignment/transition subject (`object_transitioned`) — MUST be rendered by a registered `INotifier`. In OpenRegister this rendering lives in `AnnotationNotifier` (registered via `registerNotifierService`), which owns those subjects plus anything carrying a pre-rendered `_text` parameter; `Notifier` (registered via `appinfo/info.xml`) continues to own `configuration_update_available`. The two notifiers are mutually exclusive by subject so Nextcloud's sequential `Manager::prepare()` never double-renders. Each object subject MUST be internationalised in Dutch (nl) and English (en) via `IFactory::get('openregister', <languageCode>)` and MUST carry a primary action link to the object detail view. Push delivery is achieved by `notify_push` auto-intercepting the same `IManager` notification — the `push` channel is declared, not coded.

#### Scenario: Deliver object creation notification via INotificationManager
- GIVEN a notification rule targeting channel `in-app` for schema `meldingen` on event `object.created`
- AND user `behandelaar-1` is a member of the recipient group `kcc-team`
- WHEN a new melding object is created with title `Overlast Binnenstad`
- THEN the system MUST call `IManager::notify()` with an `INotification` where:
  - `app` = `openregister`
  - `user` = `behandelaar-1`
  - `subject` = `object_created` with parameters including register, schema, object UUID, and object title
  - `object` type = `object`, id = the object's uuid
- AND the notification MUST appear in the Nextcloud notification bell within 2 seconds
- AND clicking the notification MUST navigate to OpenRegister's object view `/apps/openregister/objects/{registerId}/{schemaId}/{objectUuid}` (no hash fragment), or the owning app's registered deep link when an app claimed the schema

#### Scenario: Dismiss notifications when object is deleted
- GIVEN user `behandelaar-1` has 3 unread notifications for object `melding-5`
- WHEN `melding-5` is deleted
- THEN the system MUST call `IManager::markProcessed()` for all notifications of app `openregister` with object type `object` and id the uuid of `melding-5`, for every user
- AND those notifications MUST disappear from the user's notification panel
- AND notifications about other objects MUST stay
- AND a soft delete dismisses them as well, and restoring the object does not bring them back
- @e2e exclude a background event listener with no screen of its own; asserted by phpunit:Notifications\Listener\ObjectNotificationDismissListenerTest::testDeletingAnObjectDismissesItsNotificationsForEveryUser and Notifications\Listener\ObjectNotificationDismissListenerTest::testASoftDeleteDismissesToo

#### Scenario: AnnotationNotifier renders object_created with nl i18n and action link
- GIVEN `AnnotationNotifier` receives an `INotification` with subject `object_created` and `languageCode` = `nl`
- WHEN `prepare()` is called
- THEN it MUST use `IFactory::get('openregister', 'nl')` to load Dutch translations
- AND the parsed subject MUST read the schema's custom per-locale subject when declared, otherwise the canonical Dutch object-created string with the object title and register name substituted
- AND it MUST add a primary action labelled `Bekijken` linking to the object: the owning app's registered deep link when an app claimed the schema, else OpenRegister's object view `/apps/openregister/objects/{registerId}/{schemaId}/{objectUuid}` (no hash fragment), action type `WEB` (`IAction::TYPE_WEB`, a plain link the browser opens)
- AND the notification icon MUST be set via `IURLGenerator::imagePath('openregister', ...)`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notification\AnnotationNotifierTest::testRendersObjectCreatedInDutchWithABekijkenToTheObjectView

#### Scenario: AnnotationNotifier renders object_updated with en i18n
- GIVEN `AnnotationNotifier` receives an `INotification` with subject `object_updated` and `languageCode` = `en`
- WHEN `prepare()` is called
- THEN the parsed subject MUST read the English object-updated string with the title and register name substituted
- AND it MUST add a primary action labelled `View` linking to the object detail view
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notification\AnnotationNotifierTest::testRendersObjectUpdatedInEnglishWithAViewToTheObject

#### Scenario: AnnotationNotifier declines subjects it does not own
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- GIVEN `AnnotationNotifier` receives an `INotification` whose subject it does not own (no `_text` and not a canonical object subject — e.g. `configuration_update_available`)
- WHEN `prepare()` is called
- THEN it MUST raise `UnknownNotificationException` so the manager passes the notification on to `Notifier` untouched

### Requirement: The system MUST support configurable notification rules per schema
Administrators MUST be able to define notification rules that specify which events on which schemas trigger notifications, to which recipients, via which channels, using which message template. A rule is an entry in the schema's `x-openregister-notifications` annotation, keyed by its notification key (see "Notification rules MUST be sourced ONLY from the schema annotation"); there is no rule entity, rule table or rule CRUD API. Rules are created, changed, disabled and removed by saving the schema (schema editor, schema API or configuration import), and the save validates the annotation (`NotificationAnnotationCheck`).

#### Scenario: Declare a notification rule for object creation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN schema `meldingen` in register `zaken`
- WHEN the admin saves the schema with an `x-openregister-notifications` entry:
  - key: `newMelding`
  - `trigger`: `{"type": "created"}`
  - `channels`: `["nc-notification", "webhook"]`
  - `recipients`: `[{"kind": "groups", "groups": ["kcc-team"]}, {"kind": "users", "users": ["supervisor-1"]}]`
  - `message`: `{"nl": "Nieuwe melding: {{title}}", "en": "New report: {{title}}"}`
- THEN the rule MUST be stored as part of the schema's configuration, not in a separate table
- AND creating a new melding object MUST trigger notifications on all specified channels to all resolved recipients

#### Scenario: Configure notification on field value change with condition
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN schema `vergunningen` with property `status`
- WHEN the admin declares a rule:
  - `trigger`: `{"type": "updated", "only_if_changed": ["status"]}`
  - `channels`: `["nc-notification"]`
  - `recipients`: `[{"kind": "field", "field": "assignedTo"}]`
- THEN updating a vergunning's status from `nieuw` to `in_behandeling` MUST trigger an in-app notification to the user referenced in `assignedTo`
- AND updating a vergunning's `description` without changing `status` MUST NOT trigger this rule

#### Scenario: Notification rule with multiple conditions (AND logic)
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification rule whose `filter` requires `status` equals `afgehandeld` and `priority` equals `hoog`
- WHEN an object is updated to `status=afgehandeld` and `priority=hoog`
- THEN the notification MUST fire
- AND if only `status=afgehandeld` but `priority=laag`, the notification MUST NOT fire

#### Scenario: Disable and re-enable a notification rule
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN the schema declares rule `newMelding` with `enabled: true`
- WHEN the admin saves the schema with `enabled: false` on `newMelding`
- THEN no notifications MUST be sent for events matching `newMelding`
- AND when the admin saves `enabled: true` again, notifications MUST resume

#### Scenario: Remove a notification rule
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN the schema declares rule `newMelding`
- WHEN the admin saves the schema without the `newMelding` entry
- THEN the next matching event MUST NOT dispatch `newMelding`, because dispatch reads the rules from the schema as it is now
- AND user overrides stored for `(meldingen, newMelding)` MUST simply stop applying (no cleanup step is required)

### Requirement: The system MUST support multiple notification channels
Notifications MUST be deliverable via Nextcloud in-app notifications, push notifications (via notify_push), email (via n8n workflow), and outbound webhooks. Each channel MUST be independently configurable per rule. Outbound webhook delivery MUST enforce an SSRF guard that rejects loopback, RFC-1918, link-local, and equivalent IPv6 private targets by default, UNLESS the target `Webhook` entity has its per-hook `allowPrivateTargets` flag set to `true` by an admin, in which case the IP-range checks MUST be bypassed for that hook at delivery AND redirect time while the http/https scheme restriction remains enforced.

#### Scenario: Deliver in-app notification
- **WHEN** a notification rule with channel `in-app` and recipient user `behandelaar-1` fires
- **THEN** a Nextcloud notification MUST appear in the user's notification panel via `INotificationManager::notify()`
- **AND** clicking the notification MUST navigate to the object detail view

#### Scenario: Deliver push notification via notify_push
@e2e exclude an outbound push to devices via notify_push with no screen of its own
- **WHEN** a notification rule with channel `push` and recipient user `medewerker-1` fires and the `notify_push` app is installed
- **THEN** the system MUST create an `INotification` via `INotificationManager` (which notify_push automatically intercepts)
- **AND** the push notification MUST be delivered to the user's connected devices within 5 seconds
- **AND** if notify_push is not installed, the notification MUST still be delivered as a standard in-app notification

#### Scenario: Deliver email notification via n8n workflow
@e2e exclude an outbound delivery (n8n e-mail workflow) with no screen of its own; asserted by PHPUnit
- **WHEN** a notification rule with channel `email` and recipient `user@example.nl` fires and an n8n workflow `notification-email-sender` is configured
- **THEN** the system MUST trigger the n8n workflow via webhook with payload containing `to`, `subject`, `body` (HTML), and `objectUrl` (deep link)
- **AND** the email MUST include a link back to the object in the OpenRegister UI

#### Scenario: Deliver webhook notification
@e2e exclude an outbound delivery (signed webhook POST) with no screen of its own; asserted by PHPUnit
- **WHEN** a notification rule with channel `webhook` and URL `https://external-system.example.test/hooks/intake` fires
- **THEN** the system MUST delegate to the existing `WebhookService::deliverWebhook()` with a payload containing `event`, `object`, `changed`, `timestamp`, and `register`/`schema` identifiers
- **AND** the webhook MUST include an `X-Webhook-Signature` HMAC-SHA256 header if a secret is configured

#### Scenario: Webhook to a private target is blocked by default
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a notification rule targets a webhook whose URL resolves to a private/loopback address and `allowPrivateTargets` is `false`
- **THEN** the delivery MUST be rejected by the SSRF guard and logged as a delivery failure

#### Scenario: Channel-specific failure isolation
@e2e exclude a background event (webhook 503 retried while other channels still deliver) with no screen of its own; asserted by PHPUnit
- **WHEN** a notification rule with channels `["in-app", "email", "webhook"]` fires and the webhook endpoint returns HTTP 503
- **THEN** the in-app notification MUST still be delivered successfully
- **AND** the email MUST still be delivered successfully
- **AND** the webhook failure MUST be logged and retried independently

### Requirement: Notification templates MUST support variable substitution with Twig
Templates MUST support referencing object properties, user properties, event metadata, register/schema metadata, and computed values using Twig template syntax, consistent with the existing `MappingService` Twig integration.

#### Scenario: Render template with object and user properties
@e2e exclude a PHP service call (Twig template rendering) with no screen of its own; asserted by PHPUnit
- GIVEN a template: `Zaak "{{object.title}}" is gewijzigd door {{user.displayName}}. Nieuwe status: {{object.status}}.`
- AND the object has title `Melding overlast` and status `In behandeling`
- AND the triggering user has displayName `Jan de Vries`
- WHEN the template is rendered via `MappingService` or a dedicated `NotificationTemplateRenderer`
- THEN the output MUST be: `Zaak "Melding overlast" is gewijzigd door Jan de Vries. Nieuwe status: In behandeling.`

#### Scenario: Template with register and schema context
@e2e exclude a server-side rule (Twig template rendering) with no screen of its own; asserted by PHPUnit
- GIVEN a template: `Nieuw object in register "{{register.name}}", schema "{{schema.name}}": {{object.title}}`
- AND the register name is `Zaakregistratie` and schema name is `Meldingen`
- WHEN the template is rendered
- THEN the output MUST be: `Nieuw object in register "Zaakregistratie", schema "Meldingen": Melding overlast`

#### Scenario: Template with missing property falls back gracefully
@e2e exclude a server-side rule (template placeholder fallback and debug log) with no screen of its own; asserted by PHPUnit
- GIVEN a template referencing `{{object.nonExistentField}}`
- WHEN the template is rendered
- THEN the placeholder MUST be replaced with an empty string
- AND the notification MUST still be delivered
- AND a debug-level log entry MUST record the missing variable

#### Scenario: Template with conditional blocks
@e2e exclude a server-side rule (Twig template rendering) with no screen of its own; asserted by PHPUnit
- GIVEN a template: `{% if object.priority == "hoog" %}URGENT: {% endif %}{{object.title}} gewijzigd`
- AND the object has `priority` = `hoog`
- WHEN the template is rendered
- THEN the output MUST be: `URGENT: Melding overlast gewijzigd`

#### Scenario: Template with date formatting
@e2e exclude a server-side rule (Twig template rendering) with no screen of its own; asserted by PHPUnit
- GIVEN a template: `Aangemaakt op {{object.created|date("d-m-Y H:i")}}`
- AND the object has `created` = `2026-03-19T14:30:00+01:00`
- WHEN the template is rendered
- THEN the output MUST be: `Aangemaakt op 19-03-2026 14:30`

### Requirement: Notifications MUST support batching and digest delivery

High-frequency events MUST NOT overwhelm recipients with individual notifications. The system MUST support configurable digest windows and batch summaries. In addition to the rolling digest window below, a rule MAY declare a fixed time-of-day digest schedule via a `digest` block (`schedule: "daily"|"weekly"`, `at: "HH:MM"`, optional `timezone` defaulting to the server timezone, optional `weekday: 0-6` required when `schedule: "weekly"`). A rule MUST NOT declare both a rolling digest period and a `digest` schedule block; schema-save validation MUST reject the combination with HTTP 422.

#### Scenario: Batch notifications for bulk import operations
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification rule on `object.created` for schema `meldingen`
- AND 50 meldingen are created in a single bulk import within 10 seconds
- WHEN the notifications are processed
- THEN the system MUST send a single digest notification: `50 nieuwe meldingen aangemaakt in register "Zaakregistratie"`
- AND the digest MUST include a link to the object list view filtered to the newly created objects

#### Scenario: Throttle notifications per recipient within digest window
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a digest window of 5 minutes is configured for a notification rule
- AND recipient `jan` receives 15 events within the window
- WHEN the digest window expires
- THEN a single digest notification MUST be delivered to `jan` summarizing all 15 events
- AND each individual event MUST NOT have generated a separate notification

#### Scenario: Configurable digest period per rule
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN notification rule A has digest period `0` (immediate) and rule B has digest period `300` (5 minutes)
- WHEN events trigger both rules
- THEN rule A MUST deliver notifications immediately (no batching)
- AND rule B MUST batch notifications within the 5-minute window

#### Scenario: Digest includes per-event summary
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a digest window contains 3 created and 2 updated meldingen
- WHEN the digest is delivered
- THEN the digest message MUST include a breakdown: `3 nieuw, 2 gewijzigd`
- AND the digest MUST list the titles of affected objects (up to 10, then `... en 5 meer`)

#### Scenario: Rule declares a daily fixed-time digest schedule
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a notification rule on schema `gradeEntry` declares `digest: {schedule: "daily", at: "07:00", timezone: "Europe/Amsterdam"}`
- AND 3 grade-published events fire for recipient `ouder-1` at 14:00, 16:30, and 21:00 the previous day
- WHEN `NotificationQueueFlushJob` ticks after 07:00 Europe/Amsterdam the following morning
- THEN a single digest notification summarizing the 3 events MUST be delivered to `ouder-1`
- AND no individual notification MUST have been delivered before the 07:00 flush

#### Scenario: Weekly digest schedule requires a weekday
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification rule declares `digest: {schedule: "weekly", at: "08:00"}` with no `weekday`
- WHEN the schema is saved
- THEN the save MUST fail with HTTP 422 and a structured error identifying the missing `weekday`

#### Scenario: Rolling digest period and fixed digest schedule are mutually exclusive
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification rule declares both a rolling `digest period: 300` and `digest: {schedule: "daily", at: "07:00"}`
- WHEN the schema is saved
- THEN the save MUST fail with HTTP 422

### Requirement: Notification delivery MUST be reliable with retry and dead-letter handling
Failed notification deliveries MUST be retried with configurable backoff strategies. Permanently failed notifications MUST be moved to a dead-letter queue for admin inspection. Retried webhook deliveries MUST apply the same SSRF policy as the initial attempt, including the target hook's `allowPrivateTargets` flag, so a retry of an opted-in hook MUST reach a private target and a retry of a default hook MUST remain blocked.

#### Scenario: Webhook delivery failure and exponential retry
@e2e exclude a background job (webhook retry backoff over minutes) with no screen of its own; asserted by PHPUnit
- **WHEN** a webhook notification to `https://external.example.test/hooks` fails with HTTP 503 and the retry mechanism activates
- **THEN** the system MUST retry using the webhook's configured `retryPolicy` (exponential, linear, or fixed)
- **AND** for exponential policy: retry after 2 minutes, then 4 minutes, then 8 minutes
- **AND** after `maxRetries` failed attempts, the notification MUST be marked as `failed` in the `WebhookLog`

#### Scenario: Retry of an opted-in webhook reaches a private target
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a webhook with `allowPrivateTargets: true` targeting `http://localhost:8000` is retried after a transient failure
- **THEN** the retry MUST apply the same flag and the SSRF guard MUST allow the request to proceed

#### Scenario: Dead-letter queue for permanently failed notifications
@e2e exclude a background job (retry exhaustion over about an hour); no screen exists yet for a dead-letter retry/dismiss list
- **WHEN** a webhook notification has exhausted all retries (e.g., 5 attempts over 62 minutes) and the final retry fails
- **THEN** the notification MUST be moved to a dead-letter queue
- **AND** the admin MUST be able to view failed notifications with event data, target URL, failure count, last error message, and last attempt timestamp
- **AND** the admin MUST be able to manually retry or dismiss individual dead-letter entries

#### Scenario: In-app notification delivery failure logging
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** `INotificationManager::notify()` throws an exception for user `broken-user`
- **THEN** the failure MUST be logged with the user ID, notification subject, and exception message
- **AND** delivery to other recipients MUST continue unaffected

#### Scenario: Retry does not duplicate already-delivered notifications
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a notification rule with channels `["in-app", "webhook"]` has the in-app notification succeed but the webhook fail, and the webhook is retried
- **THEN** the in-app notification MUST NOT be re-sent
- **AND** only the failed webhook delivery MUST be retried

### Requirement: Users MUST be able to manage their notification preferences

Users MUST be able to turn specific schema-declared notifications on or off (and optionally narrow channels) via the user settings dialog, without affecting other users' preferences. Preferences MUST be stored as override-only values in Nextcloud per-user app config under the `openregister` app (NOT in a `NotificationPreference` or `NotificationSubscription` table). When a user has no override for a `(schema, notification-key)` pair, the schema-declared default applies. Independently of the per-`(schema, notification)` override, a user MAY configure a global delivery window (quiet hours) via `NotificationDeliveryWindowService`, exposed through `GET`/`PUT /api/notification-delivery-window`, stored the same override-only way (a distinct per-user app-config key, `notification_delivery_window`) so a user with no configured window keeps today's immediate-delivery behaviour.

#### Scenario: User disables a specific notification
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN schema `meldingen` declares an `object_created` notification (default on) to group `behandelaars`
- AND user `jan` is a member of `behandelaars`
- WHEN `jan` turns off `(meldingen, object_created)` via `PUT /api/notification-preferences`
- THEN `jan` MUST NOT receive that notification
- AND other members of `behandelaars` MUST be unaffected

#### Scenario: User opts out of all notifications for a schema
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN multiple notification rules exist for schema `meldingen`
- WHEN user `jan` opts out of all notifications for schema `meldingen`
- THEN `jan` MUST NOT receive any notifications triggered by events on `meldingen` objects
- AND `jan` MUST still receive notifications for other schemas

#### Scenario: User sets global quiet hours and a suppressed notification is queued, not dropped
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN user `medewerker-1` configures quiet hours from 18:00 to 08:00 (Europe/Amsterdam) via `PUT /api/notification-delivery-window`
- WHEN a non-critical notification event triggers at 22:15 CET
- THEN the notification MUST be persisted as a `QueuedNotification` with reason `quiet-hours` (not dropped)
- AND `NotificationQueueFlushJob` MUST deliver it once 08:00 Europe/Amsterdam is reached (bounded by the job's 60-second tick)
- AND in-app notifications MUST still be stored (but not pushed) during quiet hours

#### Scenario: Admin overrides user preferences for critical notifications
@e2e exclude a server-side rule (critical overrides channel opt-out); no screen exists yet for a critical marker in the notification panel
- GIVEN a notification rule marked as `critical` = `true`
- AND user `jan` has opted out of email notifications
- WHEN the critical rule triggers
- THEN `jan` MUST still receive the notification on all channels including email
- AND the notification MUST be visually marked as critical in the notification panel

#### Scenario: Critical rule bypasses quiet hours
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN user `medewerker-1` has quiet hours configured from 18:00 to 08:00 (Europe/Amsterdam)
- AND a notification rule is declared with `critical: true`
- WHEN the critical rule triggers at 22:15 CET
- THEN the notification MUST be dispatched immediately, NOT queued
- AND the notification MUST still respect the existing preference-off gate (a `critical` rule bypasses quiet-hours queueing only, not the per-`(schema, notification)` on/off override)

#### Scenario: Retrieve effective user notification preferences
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `jan` has customised 2 of the notifications his accessible schemas declare
- WHEN `jan` calls `GET /api/notification-preferences`
- THEN the response MUST list every declared notification for his accessible schemas with its effective on/off (and channel) value
- AND for the 2 customised entries the effective value MUST reflect his overrides, with the remainder showing the schema defaults
- AND each entry MUST indicate whether its value came from the schema default or a user override

#### Scenario: User with no overrides sees all schema defaults
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `piet` has never set any override
- WHEN `piet` calls `GET /api/notification-preferences`
- THEN every entry MUST reflect the schema-declared default
- AND no per-user row or migration MUST be required for the read to succeed

#### Scenario: User with no configured delivery window is never queued for quiet hours
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN user `piet` has never called `PUT /api/notification-delivery-window`
- WHEN a non-critical notification event triggers for `piet` at any hour
- THEN `GET /api/notification-delivery-window` MUST return `{enabled: false}` (no stored value)
- AND the dispatcher MUST dispatch immediately, exactly as it did before this change

#### Scenario: Retrieve and update the delivery-window preference
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `medewerker-1` has no stored delivery-window preference
- WHEN `medewerker-1` calls `PUT /api/notification-delivery-window` with `{enabled: true, start: "18:00", end: "08:00", timezone: "Europe/Amsterdam"}`
- THEN the value MUST be stored as an override-only per-user app-config value (no migration, no table)
- AND a subsequent `GET /api/notification-delivery-window` MUST return the stored window
- AND a request for another user's window (or an unauthenticated request) MUST be rejected

### Requirement: The system MUST support VNG Notificaties API compliance
For Dutch government interoperability, the notification engine MUST support publishing notifications in the VNG Notificaties API format, enabling integration with ZGW-compatible systems via the Notificatierouteringscomponent (NRC) pattern.

#### Scenario: Publish VNG-compliant notification on object creation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a webhook is configured with a Mapping entity that transforms payloads to VNG Notificaties format
- AND the Mapping template produces:
  ```json
  {
    "kanaal": "{{register.slug}}",
    "hoofdObject": "{{baseUrl}}/api/v1/{{register.slug}}/{{object.uuid}}",
    "resource": "{{schema.slug}}",
    "resourceUrl": "{{baseUrl}}/api/v1/{{schema.slug}}/{{object.uuid}}",
    "actie": "{{action}}",
    "aanmaakdatum": "{{timestamp}}",
    "kenmerken": {}
  }
  ```
- WHEN a new object is created in register `zaken`, schema `zaak`
- THEN the webhook MUST deliver a payload conforming to the VNG Notificaties API schema
- AND the `actie` field MUST be `create`
- AND the `aanmaakdatum` MUST be an ISO 8601 timestamp

#### Scenario: Subscribe external system as NRC abonnement
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN an external ZGW system registers an abonnement (subscription) via the OpenRegister API:
  - `callbackUrl`: `https://zgw-system.example.nl/api/v1/notificaties`
  - `auth`: bearer token
  - `kanalen`: `[{"naam": "zaken", "filters": {"zaaktype": "https://catalogi.example.nl/zaaktypen/abc"}}]`
- WHEN an object matching the filter is created
- THEN the system MUST POST a VNG Notificaties-compliant payload to the `callbackUrl`
- AND the request MUST include the `Authorization: Bearer <token>` header

#### Scenario: VNG notification via Mapping (no hardcoded format)
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN OpenRegister has no hardcoded knowledge of the VNG Notificaties format
- WHEN a VNG-compliant notification is needed
- THEN it MUST be achieved entirely through the existing Webhook + Mapping system
- AND the Mapping entity MUST contain the Twig template that transforms the event payload to VNG format
- AND this approach MUST work for any notification format (VNG, FHIR, custom) without code changes

### Requirement: Notifications MUST be scoped to organisations for multi-tenant deployments
In multi-tenant deployments, notifications MUST be scoped to the organisation context. Users MUST only receive notifications for objects belonging to their organisation.

#### Scenario: Organisation-scoped notification delivery
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN user `jan` belongs to organisation `gemeente-amsterdam`
- AND a notification rule exists for schema `meldingen` with no explicit organisation filter
- WHEN a melding is created in organisation `gemeente-amsterdam` and another in `gemeente-utrecht`
- THEN `jan` MUST receive a notification for the Amsterdam melding
- AND `jan` MUST NOT receive a notification for the Utrecht melding

#### Scenario: Cross-organisation admin notifications
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN user `admin` has the `admin` group membership and no organisation restriction
- WHEN objects are created across multiple organisations
- THEN `admin` MUST receive notifications for all organisations (unless explicitly filtered)

#### Scenario: Webhook scoped to organisation
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a webhook entity has `organisation` = `gemeente-amsterdam`
- WHEN an object event fires in organisation `gemeente-utrecht`
- THEN the webhook MUST NOT be triggered
- AND the webhook MUST only fire for events within `gemeente-amsterdam`

### Requirement: Notification history MUST be stored and queryable for audit purposes
All notifications MUST be logged with delivery status, timestamp, recipient, channel, and associated event data. This history MUST be queryable by administrators for audit and compliance.

#### Scenario: Query notification history by date range
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN 500 notifications were sent in the last 7 days
- WHEN the admin queries `GET /api/notification-history?from=2026-03-12&to=2026-03-19`
- THEN all matching notification records MUST be returned with: id, rule, event type, recipient, channel, status (delivered/failed/pending), timestamp, object reference
- AND results MUST be paginated (default 50 per page)

#### Scenario: Query notification history by recipient
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `jan` has received 25 notifications in the last month
- WHEN the admin queries `GET /api/notification-history?recipient=jan`
- THEN all 25 notification records for `jan` MUST be returned

#### Scenario: Notification history retention
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN the system is configured with notification history retention of 90 days
- WHEN the daily cleanup job runs
- THEN notification history records older than 90 days MUST be purged
- AND webhook logs (`WebhookLog`) MUST follow the same retention policy

#### Scenario: Export notification history for compliance
@e2e exclude no screen exists yet for exporting notification history as CSV
- GIVEN 1000 notifications exist for register `zaken` in the last quarter
- WHEN the admin exports notification history as CSV
- THEN the export MUST include: timestamp, event type, object UUID, recipient, channel, delivery status, rule name

### Requirement: Notification messages MUST support i18n in Dutch and English
All notification messages (subjects, bodies, action labels) MUST be translatable via Nextcloud's `IL10N` system. Dutch (nl) and English (en) MUST be supported as minimum languages.

#### Scenario: Dutch user receives notification in Dutch
- GIVEN user `jan` has Nextcloud language set to `nl`
- WHEN a notification is prepared by the `Notifier`
- THEN the subject MUST be in Dutch, e.g., `Object "Melding overlast" aangemaakt in register "Zaakregistratie"`
- AND action labels MUST be in Dutch, e.g., `Bekijken`
- @e2e exclude {notification rendering asserted in unit tests over the shipped catalogue; asserted by phpunit:Notification\AnnotationNotifierTest::testADutchReaderGetsTheSubjectAndActionInDutch (IFactory asked for nl; subject Object "Melding overlast" aangemaakt in register "Zaakregistratie"; label is l10n/nl.json's View, not the English source)}

#### Scenario: English user receives notification in English
- GIVEN user `john` has Nextcloud language set to `en`
- WHEN the same notification is prepared
- THEN the subject MUST be in English, e.g., `Object "Melding overlast" created in register "Zaakregistratie"`
- AND action labels MUST be in English, e.g., `View`
- @e2e exclude {notification rendering asserted in unit tests; asserted by phpunit:Notification\AnnotationNotifierTest::testAnEnglishReaderGetsTheSubjectAndActionInEnglish (IFactory asked for en; subject Object "Melding overlast" created in register "Zaakregistratie"; label View)}

#### Scenario: Custom template messages use user's language
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification rule with templates:
  - `nl`: `Nieuwe melding: {{object.title}} door {{user.displayName}}`
  - `en`: `New report: {{object.title}} by {{user.displayName}}`
- WHEN the notification is rendered for a Dutch-speaking user
- THEN the Dutch template MUST be used
- AND if no template exists for the user's language, the default language (nl) MUST be used

### Requirement: The notification engine MUST support event-driven trigger types beyond CRUD
Notifications MUST be triggerable by workflow events, threshold alerts, scheduled checks, and external triggers in addition to standard object CRUD events.

The `updated` trigger MUST additionally accept an optional non-numeric field-change `condition` block, evaluated against the old-versus-new object data the dispatch already supplies for `calculatedChange`. The block names a single `field` and one `operator`:

- `{"field": "status", "operator": "changed"}` — the rule fires only when the field's value differs between the old and new object data (old ≠ new).
- `{"field": "status", "operator": "equals", "value": "<target>"}` — the rule fires only when the new value equals `value`.
- `{"field": "status", "operator": "equals", "value": "<target>", "from": "<prior>"}` — the optional `from` additionally requires the old value to equal `<prior>`, so the rule fires only on the specific `<prior>` → `<target>` transition.

The evaluator MUST fail closed: when the old-versus-new object data is unavailable in the dispatch context, a `condition`-bearing `updated` rule MUST NOT fire — consistent with the existing `calculatedChange` behaviour. An `updated` rule that declares NO `condition` MUST continue to fire on every update (back-compatible). The non-numeric field-change condition is evaluated by a string-condition evaluator distinct from the existing numeric `calculatedChange` evaluator; numeric `calculatedChange` semantics are unchanged.

The engine MUST additionally be able to dispatch these trigger types for OpenRegister's **own system entities** (`synchronization`, `import`, `schema`, `configuration`, `source`, `agent`, `webhook`, `register`). A system-event bridge MUST route create/update/transition signals from the relevant system entities through the same `AnnotationNotificationListener` → dispatcher path used for stored register objects, populating the old-versus-new object data so the field-change `condition` block is available for system schemas as well. Operational notifications on system schemas MUST reuse the existing channels, recipient resolvers, rate-limiting, coalescing, per-user preference overrides, and bilingual (nl/en) i18n unchanged; only the rule source and event source are extended to cover system schemas.

#### Scenario: Workflow completion triggers notification
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN an n8n workflow `vergunning-beoordeling` completes with output `{"result": "goedgekeurd"}`
- AND a notification rule listens for event `workflow.completed` with condition `{"workflowName": "vergunning-beoordeling"}`
- WHEN the workflow completes
- THEN a notification MUST be sent to the assignee with message: `Vergunning {{object.title}} is goedgekeurd`

#### Scenario: Threshold alert triggers notification
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification rule with trigger type `threshold`:
  - `schema`: `meldingen`
  - `condition`: `{"aggregate": "count", "operator": ">=", "value": 100, "period": "24h"}`
  - `template`: `Waarschuwing: {{count}} meldingen in de afgelopen 24 uur`
- WHEN the 100th melding is created within 24 hours
- THEN a threshold notification MUST be sent to the configured recipients
- AND the notification MUST include the actual count

#### Scenario: SLA deadline approaching triggers notification
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a notification rule with trigger type `deadline`:
  - `schema`: `vergunningen`
  - `condition`: `{"field": "deadline", "operator": "before", "offset": "-48h"}`
  - `template`: `Vergunning "{{object.title}}" nadert deadline ({{object.deadline}})`
- WHEN a background job detects that object `vergunning-1` has a deadline within 48 hours
- THEN a notification MUST be sent to `object.assignedTo` with the deadline warning

#### Scenario: External system triggers notification via API
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN notification rule 15 is configured to accept external triggers
- WHEN an external system calls `POST /api/notification-rules/15/trigger` with payload `{"objectUuid": "abc-123", "message": "Externe update ontvangen"}`
- THEN a notification MUST be sent to the rule's recipients with the provided message

#### Scenario: updated trigger with `changed` condition fires only when the field value differs
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN an `updated` rule whose `trigger` declares `condition` `{"field": "status", "operator": "changed"}`
- AND the dispatch context carries the old object data `{"status": "open"}` and the new object data `{"status": "closed"}`
- WHEN the dispatcher evaluates the rule
- THEN the rule MUST fire because the old value (`open`) differs from the new value (`closed`)

#### Scenario: updated trigger with `equals` condition fires only when the new value matches
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN an `updated` rule whose `trigger` declares `condition` `{"field": "status", "operator": "equals", "value": "closed"}`
- AND the dispatch context carries the old object data `{"status": "open"}` and the new object data `{"status": "closed"}`
- WHEN the dispatcher evaluates the rule
- THEN the rule MUST fire because the new value equals `closed`
- AND GIVEN instead a new object data of `{"status": "pending"}`, the rule MUST NOT fire

#### Scenario: System synchronization failure dispatches an operational notification
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN OpenRegister's `synchronization` system schema declares an `x-openregister-notifications` rule that fires on the synchronization-failed event (via `transition`→`failed` or `updated`+`condition` `{"field":"status","operator":"equals","value":"failed"}`) with recipients `{"kind":"groups","groups":["admin"]}`
- WHEN a synchronization run transitions to `failed`
- THEN the system-event bridge MUST route the failure through the same listener/dispatcher path used for stored register objects
- AND a notification MUST be delivered to the configured admin/integration-ops group on the configured channel
- AND the subject MUST be metadata-only (no synchronization payload contents) and available in both `nl` and `en`

#### Scenario: System schema/configuration change dispatches an operational notification
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN OpenRegister's `configuration` system schema declares an `updated` rule with recipients `{"kind":"groups","groups":["admin"]}`
- WHEN a configuration record is updated
- THEN the system-event bridge MUST dispatch the rule through the existing dispatcher path
- AND a notification MUST be delivered to the admin group, reusing the existing rate-limiting, coalescing and per-user preference-override behaviour unchanged

#### Scenario: System source/agent health threshold dispatches an operational notification
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN OpenRegister's `source` system schema declares a `threshold` rule on consecutive failures (or an `updated`+`condition` rule on a health field)
- WHEN the source becomes unhealthy per the configured threshold/condition
- THEN a notification MUST be delivered to the configured integration-ops group
- AND the dispatch MUST reuse the existing threshold/condition evaluation, numeric `calculatedChange` semantics being unchanged

### Requirement: Notification grouping MUST reduce noise for related events
Multiple notifications about the same object or related objects MUST be grouped to avoid flooding the user's notification panel.

#### Scenario: Group notifications for the same object
- GIVEN user `jan` receives 5 update notifications for object `melding-1` within 2 minutes
- WHEN the notifications are processed
- THEN they MUST be collapsed into a single notification: `Object "Melding overlast" is 5 keer gewijzigd`
- AND only the most recent changes MUST be shown in the notification detail

#### Scenario: Group notifications by schema
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN user `jan` receives 8 creation notifications for schema `meldingen` within the digest window
- WHEN the digest is delivered
- THEN the notifications MUST be grouped: `8 nieuwe meldingen in register "Zaakregistratie"`
- AND a single link to the filtered list view MUST be included

#### Scenario: Urgent notifications bypass grouping
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a notification rule is marked `priority` = `urgent`
- WHEN the event triggers
- THEN the notification MUST be delivered immediately without waiting for the digest window
- AND the notification MUST NOT be merged into any group

### Requirement: Read/unread tracking MUST be maintained per user per notification
The system MUST track whether each notification has been read by each recipient, enabling unread counts and read receipts.

#### Scenario: Track unread notification count
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `jan` has 3 unread and 7 read notifications
- WHEN `jan` queries `GET /api/notifications/unread-count`
- THEN the response MUST return `{"unread": 3}`

#### Scenario: Mark notification as read
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `jan` has an unread notification with ID 42
- WHEN `jan` calls `PUT /api/notifications/42/read`
- THEN the notification MUST be marked as read
- AND the unread count MUST decrease by 1
- AND the Nextcloud notification bell badge MUST update accordingly

#### Scenario: Mark all notifications as read
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- GIVEN user `jan` has 5 unread notifications
- WHEN `jan` calls `PUT /api/notifications/read-all`
- THEN all 5 notifications MUST be marked as read
- AND the unread count MUST become 0

#### Scenario: Nextcloud native read tracking integration
@e2e exclude no screen exists yet for notification history; the dismissal is only recorded server-side
- GIVEN a notification was delivered via `INotificationManager::notify()`
- WHEN the user dismisses the notification in Nextcloud's notification panel
- THEN OpenRegister MUST detect the dismissal (via `INotificationManager::markProcessed()`)
- AND the notification MUST be marked as read in the notification history

### Requirement: Notification rate limiting MUST prevent abuse and system overload
The system MUST enforce rate limits on notification delivery per recipient, per rule, and globally to prevent notification storms from degrading system performance.

#### Scenario: Per-recipient rate limit
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a rate limit of 100 notifications per hour per recipient
- AND user `jan` has received 100 notifications in the current hour
- WHEN the 101st notification triggers for `jan`
- THEN it MUST be queued for delivery in the next hour
- AND a warning MUST be logged: `Rate limit reached for user jan (100/hour)`

#### Scenario: Per-rule rate limit
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN notification rule `newMelding` has a rate limit of 500 notifications per hour
- AND 500 notifications have already been sent for rule `newMelding` in the current hour
- WHEN the 501st event triggers rule `newMelding`
- THEN it MUST be queued for the next delivery window
- AND the admin MUST be notified that rule `newMelding` is being rate-limited

#### Scenario: Global notification rate limit
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a global rate limit of 10,000 notifications per hour
- AND 9,999 notifications have been sent in the current hour
- WHEN the 10,000th notification triggers
- THEN it MUST be delivered
- AND all subsequent notifications in that hour MUST be queued
- AND an admin alert MUST be generated: `Globale notificatielimiet bereikt`

### Requirement: Notification rules MUST be sourced ONLY from the schema annotation, evaluated at dispatch time
The system MUST treat `configuration['x-openregister-notifications']` on the `Schema` as the single, authoritative source of notification rules. Because the schema is ALWAYS loaded whenever anything happens to an object, the dispatcher MUST evaluate the notification rules directly from the already-loaded schema annotation at dispatch time. The system MUST NOT persist notification rules in any separate rule table, and MUST NOT introduce a `NotificationRule` entity or `oc_openregister_notification_rules` table. (ADR-031: `x-openregister-notifications` is the declarative replacement for app-local notification service code.)

OpenRegister's **own system schemas** (`register`, `schema`, `configuration`, `source`, `synchronization`, `import`, `webhook`, `agent`) MUST also be able to declare `x-openregister-notifications` rules for operational events. The dispatcher MUST resolve rules for a system entity through the same annotation-sourced path it uses for stored register objects — either by representing the system entities as schema-backed objects whose schema carries the annotation, or by a system-schema rule source that returns the same rule shape — so that no separate notification-rule table is introduced for system schemas either.

#### Scenario: Dispatcher reads rules from the loaded schema, not a rule table
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** an object lifecycle event fires for an object whose schema declares an `x-openregister-notifications` rule on `object.created`
- **THEN** the dispatcher MUST evaluate that rule from the schema annotation already loaded for the object
- **AND** the system MUST NOT query any notification-rule table (none exists)

#### Scenario: Editing the schema annotation changes dispatch behaviour immediately
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** an administrator updates `x-openregister-notifications` on a schema to add a new `object.updated` rule and saves the schema
- **THEN** the next `object.updated` event on that schema MUST be evaluated against the new rule
- **AND** no rule-table row creation, migration, or rebuild step is required for the change to take effect

#### Scenario: A system schema declares rules sourced through the same annotation path
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** OpenRegister's `synchronization` system schema declares an `x-openregister-notifications` rule for its failure event
- **WHEN** a synchronization run fails
- **THEN** the dispatcher MUST resolve that rule through the annotation-sourced path (schema-backed object or system-schema rule source), NOT from any notification-rule table
- **AND** the system MUST NOT introduce a notification-rule table for system schemas

### Requirement: User notification preferences MUST be override-only values stored in Nextcloud per-user app config
The system MUST store a user's notification preferences as per-user app-config values under the `openregister` app via `OCP\IConfig::setUserValue`. A stored user value MUST act ONLY as an override that flips the schema-declared default (on/off, and optionally channel) for a single `(schema, notification-key)` pair. The system MUST NOT introduce a `NotificationPreference` table or rely on a `NotificationSubscription` table for preference resolution.

#### Scenario: Stored override flips the schema default off
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `meldingen` declares notification key `object_created` with default `enabled: true`
- **AND** user `behandelaar-1` has stored an override for `(meldingen, object_created)` of `enabled: false`
- **WHEN** a melding object is created and `behandelaar-1` is a resolved recipient
- **THEN** the system MUST NOT deliver the in-app/push notification to `behandelaar-1`

#### Scenario: Preferences are isolated per user
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** user `behandelaar-1` has an override turning `(meldingen, object_created)` off
- **WHEN** the override is read for user `behandelaar-2`
- **THEN** the system MUST return the schema default for `behandelaar-2` (no value), unaffected by `behandelaar-1`'s override

### Requirement: Unknown (schema, notification-key) pairs MUST fall through to the schema default with zero migration
The preference-resolution layer MUST be tolerant of unknown keys: adding a NEW schema, or adding a NEW notification to an EXISTING schema, MUST keep working without any migration, data backfill, or rebuild. Any `(schema, notification-key)` pair for which no user override exists MUST resolve to the schema-declared default. The system MUST NOT require a per-user row, table, or migration to exist before a notification can be delivered.

#### Scenario: New schema works immediately with no migration
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a brand-new schema `klachten` is saved with an `x-openregister-notifications` `object_created` default of `enabled: true`
- **AND** no user has any stored override for any `klachten` notification
- **WHEN** a `klachten` object is created
- **THEN** the system MUST deliver the notification to resolved recipients using the schema default
- **AND** no migration or preference-table backfill MUST be required

#### Scenario: New notification added to an existing schema falls through
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** schema `meldingen` already had `object_created` notifications and users had overrides for it
- **WHEN** the schema is updated to ALSO declare an `object_updated` notification with default `enabled: true`
- **AND** users have no override for `(meldingen, object_updated)`
- **THEN** an `object_updated` event MUST deliver to recipients using the new schema default
- **AND** existing `(meldingen, object_created)` overrides MUST remain unaffected

### Requirement: The effective-preferences API MUST expose schema-default-merged-with-override reads and single-pair override writes
The system MUST expose an API for the per-user settings pane: a GET endpoint returning the EFFECTIVE notifications for the current user (every notification the user's accessible schemas declare, merged with that user's stored overrides), and a PUT endpoint that records or clears a single `(schema, notification-key)` override. The API MUST be authenticated as the current Nextcloud user and MUST only read/write that user's own overrides.

#### Scenario: GET returns merged effective preferences
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** schema `meldingen` declares `object_created` (default on) and `object_updated` (default off)
- **AND** the current user has an override turning `object_created` off
- **WHEN** the user calls the effective-preferences GET endpoint
- **THEN** the response MUST list `(meldingen, object_created)` as effectively `off` (from the override) and `(meldingen, object_updated)` as effectively `off` (from the schema default)
- **AND** MUST indicate, per entry, whether the effective value came from the schema default or a user override

#### Scenario: PUT clearing an override restores the schema default
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** the current user has an override for `(meldingen, object_created)`
- **WHEN** the user calls the override PUT endpoint to clear/reset that pair
- **THEN** the stored user-config value MUST be removed
- **AND** a subsequent effective-preferences GET MUST show the schema default for that pair

#### Scenario: A user cannot read or write another user's overrides
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an authenticated user calls the effective-preferences GET or override PUT endpoint
- **THEN** the system MUST scope all reads and writes to the authenticated user's own app-config values

### Requirement: The dispatcher MUST consult the merged preference before delivering the in-app/push channel
Before delivering the in-app (`nc-notification`) or `push` channel to a given recipient, the dispatcher MUST resolve the effective preference for that recipient as `schema-default ⊕ user-override` and MUST skip the recipient when the effective preference is off. The dispatcher MUST evaluate this per recipient so that one recipient's override never affects another's delivery.

#### Scenario: Recipient with an off override is skipped
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema rule resolves recipients `jan` and `piet` for an `object.created` in-app notification
- **AND** `jan` has an override turning that notification off
- **WHEN** the dispatcher fans out the in-app channel
- **THEN** `jan` MUST NOT receive the notification
- **AND** `piet` MUST receive it (no override → schema default applies)

#### Scenario: Channel override narrows delivery when supported
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema rule declares both `nc-notification` and `push` channels for a recipient
- **AND** the recipient's override specifies the notification is on but only for the in-app channel
- **WHEN** the dispatcher fans out
- **THEN** the in-app notification MUST be delivered and the push channel MUST be suppressed for that recipient
- **AND** if the override specifies on/off only (no channel), both declared channels MUST follow the on/off value

### Requirement: Schemas MAY declare notifications via `x-openregister-notifications` with a normative channel block format

A schema MUST be allowed to include a top-level `x-openregister-notifications` block, which the system MUST treat as a map of notification name → spec.
Each spec declares
`trigger` (type + parameters), `filter` (Mongo-style operators
against the triggering object), `recipients` (one or more
recipient blocks), `channels` (one or more channel blocks),
optional `throttle`, optional `audit: bool`, optional `critical: bool`
(default `false` — bypasses quiet-hours queuing only; see "Users MUST be
able to manage their notification preferences"), optional `digest`
(fixed time-of-day schedule; see "Notifications MUST support batching and
digest delivery"). Schema-save validation MUST verify every reference and reject malformed
annotations with HTTP 422.

#### Channel block format (normative)

Every entry in `channels[]` MUST be an object with exactly one
mandatory field — `kind` — whose value is one of
`nc-notification`, `email`, `webhook`, `talk`, `activity`. The
remaining fields are kind-dependent:

| `kind` | Required fields | Optional fields | Notes |
|---|---|---|---|
| `nc-notification` | (none) | `subjectKey`, `messageKey`, `iconUrl`, `link`, `priority` (low/normal/high) | i18n keys resolve via the existing `Notifier` template registry. |
| `email` | (none) | `subjectKey`, `bodyTemplateKey`, `replyTo`, `senderKey` | SMTP config comes from NC; templates are i18n keys. The annotation MUST NOT inline raw email bodies. |
| `webhook` | `webhookId` (UUID of an existing `Webhook` entity registered by an admin) | `mappingKey` (template override) | The target URL MUST come from the existing Webhook entity registry — non-admin schema authors MUST NOT be able to set arbitrary URLs in the annotation, to prevent SSRF. Schema-save validation MUST reject `url:` directly inline in a channel block with `{ code: "notification-channel-webhook-inline-url-forbidden" }`. |
| `talk` | `room` (NC Talk conversation id or token) | `messageKey` | Resolves via `OCA\Talk\Manager`. Validation MUST verify the room exists at install time (best effort — re-checks at delivery). |
| `activity` | (none) | `subjectKey`, `objectType`, `objectName` | Routes through `OCP\Activity\IManager`; the existing `activity-provider` integration consumes it. |

A schema MAY declare more than one channel block per notification
(e.g. send both email and an `nc-notification`). Validation MUST
reject unknown keys, missing mandatory fields, or unsupported
`kind` values with HTTP 422.

#### Scenario: Webhook channel with inline URL is rejected
@e2e exclude a server-side rule (schema-save validation of webhook channels) with no screen of its own; asserted by PHPUnit
- GIVEN a notification declares `channels: [{ kind: "webhook", url: "https://attacker.example.com/x" }]`
- WHEN the schema is saved
- THEN the save MUST fail with HTTP 422
- AND the response body MUST include `{ code: "notification-channel-webhook-inline-url-forbidden" }`

#### Scenario: Webhook channel referencing a registered entity is accepted
@e2e exclude a server-side rule (schema-save validation of webhook channels) with no screen of its own; asserted by PHPUnit
- GIVEN an admin has registered a `Webhook` entity with UUID `abc-123` and target URL `https://allowed.example.com/hook`
- AND a notification declares `channels: [{ kind: "webhook", webhookId: "abc-123" }]`
- WHEN the schema is saved
- THEN the save MUST succeed
- AND delivery MUST POST to the URL stored on the registered Webhook entity, NOT to a URL supplied by the schema author

#### Scenario: `critical` key is accepted and defaults to false
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification declares no `critical` key
- WHEN the schema is saved
- THEN the save MUST succeed
- AND the rule MUST behave as `critical: false` (subject to quiet-hours queuing, unchanged from pre-existing behaviour)

#### Scenario: `critical` key must be boolean
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification declares `critical: "yes"`
- WHEN the schema is saved
- THEN the save MUST fail with HTTP 422

### Requirement: Throttle window grammar (normative)

A notification's optional `throttle` block MAY declare `perRecipient`, `perObject`, and / or `global` windows, and the system MUST validate every declared window.
Each throttle value MUST match the regex
`^([1-9][0-9]*) per (second|minute|hour|day|week)$`
(count + literal `per` + unit). Whitespace between tokens is
exactly one ASCII space. Schema-save validation MUST reject any
other format with HTTP 422 and
`{ code: "notification-throttle-invalid-window", value: "<input>", expected: "{N} per {second|minute|hour|day|week}" }`.
ISO-8601 durations (`PT24H` etc.) are NOT accepted in v1 —
implementations MAY add ISO-8601 in v2 but MUST keep the v1
grammar working unchanged.

#### Scenario: Valid throttle window is accepted
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification with `throttle: { perRecipient: "1 per day" }`
- WHEN the schema is saved
- THEN validation MUST accept it

#### Scenario: ISO-8601 duration is rejected in v1
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN a notification with `throttle: { perRecipient: "PT24H" }`
- WHEN the schema is saved
- THEN the save MUST fail with HTTP 422
- AND the response body MUST include `{ code: "notification-throttle-invalid-window", value: "PT24H", expected: "{N} per {second|minute|hour|day|week}" }`

### Requirement: Trigger types `created` and `updated` MUST be supported

The trigger registry MUST recognise `created` and `updated`
trigger types (in addition to `transition`, `scheduled`, and
`threshold` documented elsewhere).

#### Scenario: `created` trigger fires on object creation; filters see the new state only
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a notification with `trigger: { type: "created" }` and `filter: { taskStatus: "open" }`
- AND a new action item is created with `taskStatus: "open"`
- WHEN `ObjectCreatedEvent` fires
- THEN the installer-mapped listener MUST evaluate the filter against the created object's payload (there is no "before" state)
- AND `$before.*` placeholder MUST resolve to `null` and validation MUST reject filters that require a non-null `$before`
- AND the notification MUST dispatch to all resolved recipients

#### Scenario: `updated` trigger MAY filter on a field-diff (`only_if_changed`)
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a notification with `trigger: { type: "updated", only_if_changed: ["assignee"] }`
- AND an existing action item is updated, changing `assignee` from `alice` to `bob`
- WHEN `ObjectUpdatedEvent` fires
- THEN the listener MUST compare the listed fields between before/after state
- AND fire the notification (because `assignee` changed)
- WHEN the same item is later updated, changing only `description`
- THEN the listener MUST NOT fire (no listed field changed)
- AND when `only_if_changed` is omitted, the trigger fires on every update

### Requirement: Scheduled trigger filters MUST support relative-date and inequality operators

A `scheduled` trigger's `filter` MUST be supported as a flat map of object-data field names to conditions, ANDed together.
Each condition MUST be accepted in four forms:

- **Scalar (v1):** `{"status": "open"}` — equality against the object's
  field value, with the comparison below.
- **Bare list (v1.2):** `{"status": ["open","pending"]}` — shorthand,
  exactly equivalent to `{"status": {"operator": "in", "values":
  ["open","pending"]}}`.
- **Operator object (v1.1, extended in v1.2):** `{"<field>": {"operator":
  "<op>", "value": <value>}}` — or `"values": [<value>, …]` for the
  membership operators — with the operators:
  - `equals` — field value equals `value` (same comparison semantics as
    the scalar form).
  - `notEquals` — field value does not equal `value`. A missing/null
    field value satisfies `notEquals` for any non-empty `value`.
  - `withinNext` — the field value, parsed as a date or date-time, lies
    in the half-open window `(now, now + value]`, where `value` is an
    ISO-8601 duration (e.g. `PT24H`, `P7D`) and `now` is the evaluating
    scan's clock.
  - `olderThan` — the field value, parsed as a date or date-time, lies
    before `now - value`, `value` an ISO-8601 duration.
  - `in` — the field value is a member of the `values` list.
  - `notIn` — the field value is not a member of the `values` list. A
    missing/null field value satisfies `notIn` for any non-empty list.
  - `before` — the field value, parsed as a date or date-time, is
    strictly earlier than the condition's reference instant.
  - `after` — the field value, parsed as a date or date-time, is
    strictly later than the condition's reference instant.
- **Combinator (v1.2):** the reserved top-level keys `all` and `any`,
  each taking a non-empty list of clause objects of the shape
  `{"field": "<name>", "operator": "<op>", "value"|"values": …}`. `all`
  matches when every clause matches; `any` matches when at least one
  clause matches. A clause MAY itself be `{"all": […]}` or `{"any":
  […]}`; nesting MUST be bounded and a filter nested deeper than the
  bound MUST be reported as invalid rather than evaluated.

Comparison semantics for `equals`, `notEquals`, `in` and `notIn` MUST be
the type-aware comparison `created`-trigger filters use (#12241): both
sides are read as the field's declared JSON Schema type on the rule's
schema, else as the filter value's own type. A string reads a missing,
null or empty value as one empty value, a number compares numerically,
a boolean as a boolean (`true`, `"true"`, `"1"`), and a value that cannot
be read as the type is compared as text. A list on either side of
`equals`/`notEquals` is compared strictly.

Membership over an array-valued field MUST be defined: when the object's
field value is itself a list, `in` matches when the intersection with
`values` is non-empty, and `notIn` matches when it is empty.

The reference instant for `before` and `after` MUST be accepted in three
spellings, resolved against the scan's `now`:

- the literal string `now`;
- an ISO-8601 date or date-time (e.g. `2026-01-01`,
  `2026-01-01T00:00:00Z`), taken absolutely;
- a signed ISO-8601 duration relative to `now` — `P7D` means `now + 7
  days`, `-P7D` means `now - 7 days`.

Relative-date operators MUST fail closed: when the field value is
missing, null, or not parseable as a date/date-time, the condition does
NOT match (and the engine logs at debug level, not warning — unfilled
date fields are normal data). A reference instant that cannot be
resolved MUST likewise fail closed. An unknown operator MUST fail
closed. All top-level filter entries MUST hold for the object to match
(AND semantics, unchanged); an empty filter map MUST match.

An empty `all` list MUST match (vacuously true, consistent with the
empty filter map). An empty `any` list MUST NOT match.

`all` and `any` are RESERVED top-level keys. A schema field named `all`
or `any` MUST be filtered through a combinator clause
(`{"all":[{"field":"all", …}]}`) rather than a top-level entry.

#### Scenario: Deadline window matched with `withinNext`
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "withinNext", "value": "PT24H"}}`
- AND an object whose `dueDate` is 6 hours after the scan's `now`
- WHEN the scheduled job evaluates the filter
- THEN the object matches and the rule dispatches for it

#### Scenario: Object outside the `withinNext` window does not match
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN the same rule
- AND an object whose `dueDate` is 3 days after `now`, and another whose `dueDate` is 1 hour before `now`
- WHEN the scheduled job evaluates the filter
- THEN neither object matches (the window is future-only and bounded by the duration)

#### Scenario: `olderThan` selects stale objects
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"lastSyncedAt": {"operator": "olderThan", "value": "P7D"}}`
- AND an object whose `lastSyncedAt` is 10 days before `now`
- WHEN the scheduled job evaluates the filter
- THEN the object matches

#### Scenario: `notEquals` excludes terminal states and combines with AND semantics
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "withinNext", "value": "PT24H"}, "status": {"operator": "notEquals", "value": "done"}}`
- AND object A with `dueDate` in 6 hours and `status: "open"`, and object B with `dueDate` in 6 hours and `status: "done"`
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

#### Scenario: Unparsable date fails closed
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with a `withinNext` condition on `dueDate`
- AND an object whose `dueDate` value is the string `"soon"`
- WHEN the scheduled job evaluates the filter
- THEN the object does NOT match
- AND no warning-level log entry is produced for it

#### Scenario: Scalar filters keep v1 equality semantics
- GIVEN a `scheduled` rule with filter `{"status": "open"}` (scalar form)
- WHEN the scheduled job evaluates the filter
- THEN no operator parsing is applied and the value is compared with the type-aware comparison
- AND an object whose `status` is `"open"` matches, one whose `status` is `"done"` does not
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Notifications\Service\Notification\ScheduledFilterEvaluatorTest::testScalarEqualityMatches and Notifications\Service\Notification\ScheduledFilterEvaluatorTest::testScalarEqualityFailsOnMismatch

#### Scenario: A scheduled equality reads the declared type
- GIVEN a `scheduled` rule on a schema declaring `agendaItem` as a string, with filter `{"agendaItem": {"operator": "equals", "value": null}}`
- AND object A without `agendaItem`, object B with `agendaItem: ""`, object C with `agendaItem: "ai-1"`
- WHEN the scheduled job evaluates the filter
- THEN A and B match and C does not
- @e2e exclude {comparison semantics have no screen; covered by ScheduledFilterEvaluatorTest}

#### Scenario: Bare list means set membership
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"lifecycle": ["open","in-uitvoering"]}`
- AND object A with `lifecycle: "open"`, object B with `lifecycle: "afgerond"`, and object C with no `lifecycle` value
- WHEN the scheduled job evaluates the filter
- THEN object A matches and objects B and C do not

#### Scenario: `notIn` excludes a terminal set and admits missing values
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"state": {"operator": "notIn", "values": ["paid","written-off","voided"]}}`
- AND object A with `state: "received"`, object B with `state: "paid"`, and object C with no `state` value
- WHEN the scheduled job evaluates the filter
- THEN objects A and C match and object B does not

#### Scenario: Membership over an array-valued field uses intersection
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"tags": ["urgent","escalated"]}`
- AND object A with `tags: ["routine","urgent"]` and object B with `tags: ["routine"]`
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

#### Scenario: `before "now"` selects past-due objects
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "before", "value": "now"}}`
- AND object A whose `dueDate` is 2 days before the scan's `now` and object B whose `dueDate` is 2 days after it
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

#### Scenario: `after` with a signed duration reference instant
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"reviewDate": {"operator": "after", "value": "-P30D"}}`
- AND object A whose `reviewDate` is 10 days before `now` and object B whose `reviewDate` is 60 days before `now`
- WHEN the scheduled job evaluates the filter
- THEN object A matches (it is later than `now - 30 days`) and object B does not

#### Scenario: Unresolvable reference instant fails closed
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"dueDate": {"operator": "before", "value": "soon"}}`
- WHEN the scheduled job evaluates the filter against any object
- THEN no object matches
- AND the rule dispatches for nobody

#### Scenario: `all` combinator ANDs its clauses
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"all": [{"field": "state", "operator": "notIn", "values": ["paid","voided"]}, {"field": "dueDate", "operator": "before", "value": "now"}]}`
- AND object A with `state: "received"` and a past `dueDate`, object B with `state: "paid"` and a past `dueDate`, and object C with `state: "received"` and a future `dueDate`
- WHEN the scheduled job evaluates the filter
- THEN only object A matches

#### Scenario: `any` combinator ORs its clauses
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"any": [{"field": "status", "operator": "equals", "value": "escalated"}, {"field": "dueDate", "operator": "before", "value": "now"}]}`
- AND object A with `status: "escalated"` and a future `dueDate`, object B with `status: "open"` and a past `dueDate`, and object C with `status: "open"` and a future `dueDate`
- WHEN the scheduled job evaluates the filter
- THEN objects A and B match and object C does not

#### Scenario: Empty combinator lists resolve in opposite directions
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"all": []}` and another with filter `{"any": []}`
- WHEN the scheduled job evaluates each filter against any object
- THEN every object matches the `all` rule
- AND no object matches the `any` rule

#### Scenario: A combinator entry ANDs with its sibling top-level entries
@e2e exclude a background job (scheduled filter evaluation) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule with filter `{"register": "contracts", "any": [{"field": "status", "operator": "equals", "value": "expired"}, {"field": "renewalDecisionDate", "operator": "before", "value": "now"}]}`
- AND object A with `register: "contracts"` and `status: "expired"`, and object B with `register: "invoices"` and `status: "expired"`
- WHEN the scheduled job evaluates the filter
- THEN object A matches and object B does not

### Requirement: Scheduled filter operator grammar MUST be validated when the schema is saved

The notification-annotation validator MUST report a structured error for
any `scheduled` trigger filter entry whose shape the evaluator cannot
execute. Specifically it MUST report:

- an operator object with an unknown `operator`;
- an operator object with a missing `value` (or missing `values` for the
  membership operators);
- a `value` that is not a valid ISO-8601 duration when the operator is
  `withinNext` or `olderThan`;
- a `value` that is not a resolvable reference instant when the operator
  is `before` or `after`;
- a `values` key that is not a non-empty list for `in` / `notIn`;
- a combinator whose clause list is not a list, or whose clause is not an
  object carrying a `field` key (or a nested combinator), or which nests
  deeper than the supported bound;
- **any other non-scalar entry that is neither a bare list, nor a
  recognised operator object, nor a recognised combinator.**

The final bullet is the load-bearing one: an entry MUST NOT be accepted
merely because it lacks an `operator` key. Scalar entries, bare lists,
well-formed operator objects and well-formed combinators MUST be
accepted, and nothing else MUST be.

An operator object that carries the key `op` instead of `operator` MUST
produce an error whose message names `operator` as the expected key, so
the author is told what to write rather than being left with an accepted
rule that never fires.

Every structured error MUST identify the rule key, the field (or clause
path), and the offending value, consistent with the existing
throttle-window-grammar requirement.

The validator's findings MUST be reported by the schema-save path. The
save path MAY continue to treat a malformed OPTIONAL notification
annotation as non-fatal for the schema itself, so that one bad rule
cannot abort a register import; where it does so, the findings MUST
still be surfaced to the operator rather than only written to a log that
nothing reads.

The set of recognised operators, entry forms and combinators defined by
the preceding requirement is the single source of truth for this
validation. Any external checker that judges the same filters MUST be
derived from it.

#### Scenario: Unknown operator rejected at save time
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema whose `scheduled` rule filter contains `{"dueDate": {"operator": "near", "value": "PT24H"}}`
- WHEN the schema is saved
- THEN the validator MUST produce a structured error naming the rule key, the field `dueDate`, and the unknown operator `near`

#### Scenario: Invalid duration rejected at save time
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema whose `scheduled` rule filter contains `{"dueDate": {"operator": "withinNext", "value": "24h"}}`
- WHEN the schema is saved
- THEN the validator MUST produce a structured error stating that `withinNext` requires an ISO-8601 duration (e.g. `PT24H`)

#### Scenario: Well-formed operator filter accepted
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema whose `scheduled` rule filter combines a scalar entry and `withinNext`/`notEquals` operator objects with valid values
- WHEN the schema is saved
- THEN the validator MUST produce no errors for that filter

#### Scenario: An unrecognised array entry is no longer silently accepted
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema whose `scheduled` rule filter contains `{"isEnabled": {"op": "equals", "value": true}}`
- WHEN the schema is saved
- THEN the validator MUST produce a structured error for that entry
- AND the error message MUST name `operator` as the expected key

#### Scenario: An unknown operator inside a combinator clause is reported
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema whose `scheduled` rule filter contains `{"all": [{"field": "nextRun", "operator": "lt", "value": "now"}]}`
- WHEN the schema is saved
- THEN the validator MUST produce a structured error identifying the clause and the unknown operator `lt`

#### Scenario: Bare list and combinator forms are accepted
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema with one `scheduled` rule filtered by `{"lifecycle": ["open","in-uitvoering"]}` and another filtered by `{"all": [{"field": "state", "operator": "notIn", "values": ["paid"]}, {"field": "dueDate", "operator": "before", "value": "now"}]}`
- WHEN the schema is saved
- THEN the validator MUST produce no errors for either filter

#### Scenario: A membership operator without a values list is reported
@e2e exclude a server-side rule (schema-save filter grammar validation) with no screen of its own; asserted by PHPUnit
- GIVEN a schema whose `scheduled` rule filter contains `{"status": {"operator": "in", "value": "open"}}`
- WHEN the schema is saved
- THEN the validator MUST produce a structured error stating that `in` requires a non-empty `values` list

### Requirement: Scheduled rules MUST deduplicate dispatch per object and re-arm on watched-field change

A `scheduled` rule MUST dispatch at most once per (schema, rule key,
object, dedup fingerprint). The dedup fingerprint is derived from the
object's current values of the rule's **watched fields**:

- By default, the watched fields are the filter fields that use a
  relative-date operator (`withinNext` / `olderThan`).
- A rule MAY override the watched-field set with
  `trigger.dedupeFields` (a non-empty array of field names, validated
  at save time against the same 422 contract).
- When a rule has neither relative-date operators nor `dedupeFields`,
  the fingerprint is constant — the rule dispatches at most once per
  object until its dedup state is pruned.

When an object matches the filter on a scan: if no dedup state exists
for (schema, rule, object), or the stored fingerprint differs from the
current one, the engine dispatches and stores the current fingerprint;
if the stored fingerprint equals the current one, the engine MUST NOT
dispatch again. The per-rule `intervalSec` throttle is unchanged and
independent: it bounds scan frequency, not delivery count.

#### Scenario: No re-notification on subsequent scans
@e2e exclude a background job (scheduled-rule dedup state) with no screen of its own; asserted by PHPUnit
- GIVEN an hourly (`intervalSec: 3600`) rule with `withinNext PT24H` on `dueDate`
- AND an object that entered the due window and was notified on the previous scan
- WHEN the next 23 hourly scans evaluate the same object with an unchanged `dueDate`
- THEN no further notification is dispatched for that object

#### Scenario: Changed due date re-arms the reminder
@e2e exclude a background job (scheduled-rule dedup state) with no screen of its own; asserted by PHPUnit
- GIVEN the same rule and an object already notified for `dueDate = 2026-06-12T09:00`
- WHEN the object's `dueDate` is moved to `2026-06-20T09:00` and a later scan finds it inside the window again
- THEN exactly one new notification is dispatched for the new due date

#### Scenario: Unrelated field churn does not re-arm
@e2e exclude a background job (scheduled-rule dedup state) with no screen of its own; asserted by PHPUnit
- GIVEN the same rule (watched field defaults to `dueDate`) and an already-notified object
- WHEN the object's `description` and `status` change while `dueDate` stays the same and the object still matches the filter
- THEN no new notification is dispatched

#### Scenario: `dedupeFields` overrides the watched-field set
@e2e exclude a background job (scheduled-rule dedup state) with no screen of its own; asserted by PHPUnit
- GIVEN a rule with `trigger.dedupeFields: ["assignee"]`
- AND an already-notified object
- WHEN the object's `assignee` changes and a later scan matches it again
- THEN exactly one new notification is dispatched

#### Scenario: Distinct objects are deduplicated independently
@e2e exclude a background job (scheduled-rule dedup state) with no screen of its own; asserted by PHPUnit
- GIVEN two objects A and B that both enter the due window between two scans
- WHEN the next scan runs
- THEN one notification is dispatched for A and one for B, each tracked by its own dedup state

### Requirement: Scheduled dedup state MUST be durable and pruned with its object and rule

Per-object dedup state MUST be persisted in the database (NOT in a
memory/distributed cache), so that cache eviction, restarts, and
backend swaps can neither replay nor suppress notifications. The state
MUST be pruned when: the object is deleted (or purged after soft
delete); the rule is removed from the schema's
`x-openregister-notifications` annotation; or the state row exceeds a
retention horizon (default 90 days since last evaluation match) — a
background sweep reclaims expired rows. Pruned state simply re-arms the
object; it never causes retroactive dispatch.

#### Scenario: Dedup survives cache eviction and restart
@e2e exclude a background job (scheduled-rule dedup state) with no screen of its own; asserted by PHPUnit
- GIVEN an object already notified by a scheduled rule
- WHEN the distributed cache is flushed and the background-job worker restarts
- AND the next scan matches the object with an unchanged fingerprint
- THEN no duplicate notification is dispatched

#### Scenario: Rule removal prunes its state
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN dedup state rows exist for rule `taskDueSoon` on a schema
- WHEN `taskDueSoon` is removed from the schema's notification annotation and the prune runs
- THEN the rule's dedup rows are deleted
- AND re-adding the rule later treats all objects as not-yet-notified

#### Scenario: Object deletion prunes its state
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- GIVEN dedup state exists for an object
- WHEN the object is deleted and purged
- THEN its dedup rows are removed by the prune path

### Requirement: Scheduled notifications fire for every eligible object

The scheduled-notification job SHALL process eligible objects using a filtered,
paged query with a persisted offset cursor, so that every eligible object
eventually fires. It SHALL NOT repeatedly process only the same first N objects
and silently drop the remainder.

#### Scenario: Object beyond the batch cap still fires
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** a schema has more eligible objects than one run's batch cap
- **AND** the job runs across multiple ticks
- **THEN** every eligible object eventually triggers its notification
- **AND** an object beyond the first batch is not permanently skipped

#### Scenario: No object fires twice per due window
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** the offset cursor completes a full pass
- **THEN** each eligible object fired exactly once for that due window

### Requirement: Periodic sweeps are bounded and watermarked

Periodic object-sweep jobs SHALL bound per-run work with a batch cap and a
watermark/cursor, and SHALL NOT load a full object/case set into memory on every
tick. This covers temporal calculation, DPIA detection, and name warmup.

#### Scenario: Temporal sweep processes only due objects
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** the temporal sweep runs on a large schema
- **THEN** it processes only objects whose next tier-crossing time has arrived
- **AND** it does so in bounded batches, not a full-table load

### Requirement: The dispatcher MUST queue, not drop, non-critical notifications suppressed by an active delivery window or a not-yet-due digest schedule

Before delivering a non-broadcast channel (`nc-notification`, `email`, `activity`) to a recipient, the dispatcher MUST evaluate, in addition to the existing preference-off gate, whether the recipient has an active delivery window (quiet hours) covering the current moment, and whether the rule declares a `digest` schedule that has not yet reached its next fire time. When either applies AND the rule is not `critical: true`, the dispatcher MUST persist a `QueuedNotification` row (with the pre-resolved subject/message/channels/context so the eventual flush does not need to re-run recipient/template resolution) and record notification history with status `queued-quiet-hours` or `queued-digest` instead of `dispatched`. Broadcast channels (`webhook`, `talk`) are unaffected by this gate — they continue to fire once per dispatch, unchanged. `NotificationQueueFlushJob`, a 60-second `TimedJob`, re-evaluates each queued row's window/schedule live at each tick (against the current wall clock in the window's or schedule's declared IANA timezone, never a precomputed instant) and flushes rows whose condition has cleared, grouping same-`(rule, recipient)` rows into one summary message.

#### Scenario: Non-critical notification during quiet hours is queued and later flushed
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN recipient `jan` has quiet hours 18:00-08:00 (Europe/Amsterdam) configured
- AND a non-critical rule fires for `jan` at 20:00 CET
- WHEN the dispatcher evaluates the delivery-window gate
- THEN a `QueuedNotification` row MUST be created with `reason: "quiet-hours"`
- AND notification history MUST record status `queued-quiet-hours`
- AND WHEN `NotificationQueueFlushJob` next ticks after 08:00 Europe/Amsterdam, the notification MUST be delivered and history updated to `dispatched`

#### Scenario: Broadcast channels are unaffected by the delivery-window gate
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a rule declares both `nc-notification` and `webhook` channels
- AND the recipient is inside their configured quiet hours
- WHEN the rule fires
- THEN the `nc-notification` channel MUST be queued per the delivery-window gate
- AND the `webhook` channel MUST fire immediately, unaffected (broadcast channels are not per-recipient and are out of scope for this gate)

#### Scenario: Window overlap — delivery waits for the later of quiet-hours-end and digest-due-time
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN recipient `ouder-1` has quiet hours until 08:00 Europe/Amsterdam
- AND the triggering rule also declares `digest: {schedule: "daily", at: "07:00", timezone: "Europe/Amsterdam"}`
- WHEN events fire for `ouder-1` overnight
- THEN the queued notifications MUST NOT flush at 07:00 (digest-due but still inside quiet hours)
- AND MUST flush at the next `NotificationQueueFlushJob` tick at or after 08:00 (quiet hours cleared)

#### Scenario: Live re-evaluation avoids stale precomputed delivery times across a DST transition
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a `QueuedNotification` row was created with an advisory `due_at_hint` computed before a DST transition
- WHEN `NotificationQueueFlushJob` ticks after the DST transition
- THEN the flush decision MUST be based on a fresh evaluation of the recipient's window against the current wall clock in the window's declared timezone, NOT the stored `due_at_hint`

#### Scenario: No delivery window and no digest schedule — behaviour is unchanged from before this change
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- GIVEN a recipient has no configured delivery window
- AND the triggering rule declares no `digest` schedule
- WHEN a non-critical notification fires
- THEN the dispatcher MUST dispatch immediately through the unchanged preference-off / rate-limit / coalesce gates
- AND no `QueuedNotification` row MUST be created

### Requirement: An administrator MUST be able to force a channel and to mark a kind internal

Preferences answer what a person wants. Two decisions are not preferences and MUST be stateable on the notification declaration: a kind that always goes out on a named channel because the law or the process requires it (`forcedChannels`, carrying the reason), and a kind that MUST never reach a recipient outside the organisation (`internalOnly`).

A forced channel MUST be resolved as a layer ABOVE the user's own value in the existing preference resolution, and MUST NOT be implemented as a second dispatcher: the existing sender remains the only thing that sends, so there is one reading of the canonical dialect rather than two.

Forcing MUST ADD to the channels the preference resolved rather than replacing them. A declaration carrying forced channels and no reason MUST be refused at schema save. A notification marked `internalOnly` MUST NOT be saved with a forced channel that can leave the organisation, and MUST NOT be saved when every channel it declares can leave the organisation.

#### Scenario: A forced channel survives a user who switched the kind off
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a notification declaring `forcedChannels` with a reason
- **AND** a user whose stored override disables that kind
- **WHEN** the effective decision is resolved for that user
- **THEN** the kind MUST be enabled on the forced channel
- **AND** the decision MUST report the administrator as the deciding layer and carry the reason

#### Scenario: Forcing does not take away a channel the user chose
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a user whose preference resolved to `email`
- **AND** a notification forcing `nc-notification`
- **WHEN** the effective decision is resolved
- **THEN** both channels MUST be present

#### Scenario: An internal kind aimed outside returns a named refusal
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a notification declaring `internalOnly`
- **WHEN** the recipient is outside the organisation
- **THEN** the decision MUST carry a named refusal
- **AND** the outcome MUST NOT be distinguishable only by an empty channel list, because a kind nobody configured produces the same empty list

#### Scenario: A force with no reason is refused at save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** a schema declares `forcedChannels` without a reason
- **THEN** the save MUST be refused naming the missing reason

### Requirement: A scheduled message MUST be claimed once, cancellable, and bounded in its retries

A message scheduled with a send-at MUST be claimed by a sweep through a compare-and-set on BOTH its state and its attempt count, so that two sweeps reading one due row cannot both send it.

A cancelled message MUST NOT be sent, including when it is due and including when a worker has already claimed it. A claim that has outlived its window MUST be takeable by another worker. A message whose attempts are spent MUST be parked with its last error rather than dropped or retried indefinitely. A send-at in the past MUST still send, and a send-at that cannot be parsed MUST NOT be treated as now.

#### Scenario: Two sweeps cannot both send one message
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a due message in state pending with two attempts recorded
- **WHEN** two sweeps read it and both attempt to claim it
- **THEN** the claim MUST compare the state and the attempt count
- **AND** only one sweep MUST proceed to send

#### Scenario: Cancellation wins over being due
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a message that is due and has been cancelled
- **WHEN** a sweep runs
- **THEN** the message MUST NOT be claimed or sent

#### Scenario: A spent message is parked with its error
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a message that has used its last attempt and failed
- **THEN** its state MUST become parked
- **AND** its last error MUST be retained

### Requirement: A reply MUST be threaded by its headers, and MUST NOT be threaded by a guess

A reply MUST be threaded onto an object by matching `In-Reply-To` and then `References` against `Message-ID` values this instance recorded when it sent or linked a mail. `References` MUST be read from its last entry first, that being the nearest ancestor.

Matching MUST be exact. The system MUST NOT thread a reply by a subject tag, a prefix match or any other inexact comparison, because a wrong match files one citizen's reply onto another citizen's object where that object's handler reads it.

When the headers name more than one object the reply MUST NOT be threaded onto any of them and the candidates MUST be reported for a person to decide. When no reference resolves, the outcome MUST be a named unthreaded state rather than an empty result, and only a threaded outcome may be filed without a person.

#### Scenario: A reply with an edited subject still threads
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a reply whose subject no longer carries the object's tag
- **AND** whose `In-Reply-To` names a recorded `Message-ID`
- **THEN** the reply MUST thread onto that object

#### Scenario: A chain naming two objects threads onto neither
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a reply whose `References` resolve to two different objects
- **THEN** the outcome MUST be ambiguous
- **AND** both candidates MUST be named
- **AND** the reply MUST NOT be filed on either

#### Scenario: A reply matching nothing is named rather than dropped
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **GIVEN** a reply whose headers match no recorded `Message-ID`
- **THEN** the outcome MUST be a named unthreaded state
- **AND** the reply MUST NOT be filed automatically

### Requirement: A notification is cleared by opening what it was about (REQ-ORS-003)

When a user opens an object, the system SHALL mark read every
notification for that user whose subject is that object. When a user opens
a sub-resource, the system SHALL mark read every notification whose
subject is that sub-resource. A notification whose subject no longer
exists SHALL be archived rather than left unread.

#### Scenario: doing the work empties the bell

- **GIVEN** a user with three unread notifications about one object
- **WHEN** the user opens that object
- **THEN** those three notifications read as read
- **AND** the user's unread count drops by three

#### Scenario: a deleted subject does not leave a dead alert
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an unread notification about an object that is then deleted
- **WHEN** the notification list is read
- **THEN** that notification is archived and absent from the unread count

### Requirement: A notification may be snoozed or archived, and the list has an axis (REQ-ORS-004)

A notification SHALL support `snoozedUntil` and `archivedAt` beside its
read state. A snoozed notification SHALL be absent from the unread list
until that moment and SHALL return unread afterwards. An archived
notification SHALL leave the list without being marked read. The
notification list SHALL filter by subject type and by object, and a thread
SHALL be markable read as a whole.

#### Scenario: a snoozed notification comes back

- **GIVEN** an unread notification snoozed until tomorrow
- **WHEN** the unread list is read today and again after that moment
- **THEN** it is absent today and present afterwards, still unread
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

#### Scenario: archiving is not reading

- **GIVEN** an unread notification
- **WHEN** the user archives it
- **THEN** it leaves the list, its read state stays unread
- **AND** the archive is visible on the notification
- @e2e exclude covered by tests/Unit/Notifications/Service/Notification/NotificationClearingServiceTest.php::testArchivingIsNotReading (phpunit)

#### Scenario: the bell is filtered by what a notice is about
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** 400 notifications across four subject types
- **WHEN** the list is requested for one subject type
- **THEN** only that type's notifications are returned, with their own count

### Requirement: A notification rule may address the object's watchers

A `recipients` block in `x-openregister-notifications` SHALL accept
`{"watchers": true}`. The dispatcher SHALL resolve it at dispatch time to
the users following the triggering object with notifications on, merged and
deduplicated with the other recipient blocks, subject to each user's
preferences and to a read check on the object. A follower with notifications
off SHALL receive nothing through this block. A watcher who may no longer
read the object SHALL receive nothing and SHALL be removed from the watcher
list.

#### Scenario: a watcher is told about a status change

- **GIVEN** a schema whose `status-changed` rule declares `recipients: [{"watchers": true}]` and a user watching one object
- **WHEN** the object's status changes
- **THEN** the watcher receives the notification once, whether or not they are also the assignee
- @e2e exclude {delivery runs through the queue and a background job, so an e2e assertion would be a timing race; asserted by NotificationRecipientResolverWatchersTest::testWatchersAreResolvedToUids and ::testAWatcherWhoIsAlsoTheAssigneeIsToldOnce}

#### Scenario: a quiet follower hears nothing

- **GIVEN** a user following an object with notifications off
- **WHEN** a rule addressed to watchers fires
- **THEN** the user receives nothing and still follows the object
- @e2e exclude {same timing race; asserted by WatcherServiceTest::testWatcherUidsLeaveOutQuietFollowers}

#### Scenario: a watcher who lost access hears nothing
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a watcher whose group membership no longer grants read on the object
- **WHEN** a rule addressed to watchers fires
- **THEN** the user receives nothing and is no longer listed as a watcher

#### Scenario: the block is validated at schema save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a rule with `recipients: [{"watchers": "yes"}]`
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422
- `@e2e tests/e2e/ci/object-watchers.spec.ts` and NotificationAnnotationValidatorWatchersTest

### Requirement: Notification title is the subject and the body is the optional message

The engine MUST render the notification TITLE from a rule's `subject` and the notification BODY from a rule's optional `message`. The `message` MUST accept the same shape, locale-resolution, and `{{prop}}` interpolation as `subject` (a single template string OR a per-locale map with an optional `defaultLocale`). A malformed `message` MUST be rejected at schema-save with a `notification-bad-message` error. The resolved body MUST be threaded into the in-app notification (set via `setParsedMessage`) and into the web-push payload body, while the title remains the resolved `subject`.

#### Scenario: Explicit per-locale message becomes the localised body

- GIVEN a rule with `subject: { "nl": "Titel {{title}}", "en": "Title {{title}}" }` and `message: { "nl": "Body voor {{title}}", "en": "Body for {{title}}" }`
- AND a recipient whose locale is `nl` and an object with `title` = `demo`
- WHEN the engine dispatches the `nc-notification`
- THEN the notification title MUST be `Titel demo` and the notification body (`_message`, set via `setParsedMessage`) MUST be `Body voor demo`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notifications\Service\Notification\AnnotationNotificationDispatcherTest::testExplicitMessageRendersAsLocalisedBody

#### Scenario: Malformed message is rejected at schema-save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a rule whose `message` is neither a non-empty string nor a per-locale map with at least one non-empty locale
- WHEN the schema is validated on save
- THEN validation MUST return a `notification-bad-message` error

#### Scenario: Web-push title and body are distinct
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a rule with a `subject` and a distinct `message` delivered over the `web-push` channel
- WHEN the engine enqueues the web-push dispatch job
- THEN the job argument MUST carry `title` = the resolved subject and `body` = the resolved message, and the Service-Worker payload body MUST be the message

### Requirement: The body is auto-derived for actions-bearing rules and empty otherwise

When a rule declares NO `message` but DOES declare `actions[]`, the engine MUST compose a default body `"Open in {AppName}."`, where `{AppName}` is the `originApp`'s human display name resolved via `IAppManager` (falling back to the capitalised app id when the app manager or app info is unavailable). When a rule declares neither `message` nor `actions`, the engine MUST leave the body empty and MUST NOT call `setParsedMessage` — preserving the behaviour before this change.

#### Scenario: Actions but no message yields the auto-derived body
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a rule with `originApp: "opentalk"` (display name `OpenTalk`), a declared resolvable `actions[]`, and no `message`
- WHEN the engine dispatches the notification
- THEN the notification body (`_message`) MUST be `Open in OpenTalk.`

#### Scenario: Neither message nor actions leaves the body empty (back-compat)
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a rule with neither `message` nor `actions`
- WHEN the engine dispatches the notification
- THEN the body (`_message`) MUST be the empty string and the notifier MUST NOT call `setParsedMessage`

### Requirement: A language the rule's text lacks reads its English through the app catalogue

When a recipient's language is not a key of a rule's per-locale `subject` or `message` map and the map carries `en`, the engine MUST first ask OpenRegister's l10n catalogue for that English text in the recipient's language, and MUST use the answer only when it is a real translation (it differs from the English text). Otherwise the map's own fallback chain (the declared `defaultLocale`, then `nl`, then `en`, then the first declared locale) MUST decide as before. A text holding a `%` MUST NOT be looked up. The auto-derived body `Open in {AppName}.` MUST be rendered through the catalogue in the recipient's language, and an action `label` map without the recipient's language MUST show its `en` label through the catalogue. A recipient's own language in the map MUST always win over the catalogue, and a channel without a recipient language (a broadcast) keeps the map chain. (openregister#4300)

#### Scenario: A Russian recipient of an en/nl rule reads the catalogue's Russian
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a rule with `subject: { "nl": "Nieuwe zaak", "en": "New case" }` and a catalogue that translates `New case` into Russian
- AND a recipient whose language is `ru`
- WHEN the engine renders the subject
- THEN the subject MUST be the catalogue's Russian text

#### Scenario: Without a catalogue translation the declared chain still decides
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN the same rule and a catalogue without `New case`
- WHEN the engine renders the subject for a `ru` recipient
- THEN the subject MUST be `Nieuwe zaak`

#### Scenario: An English-only action label is translated
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN an action with `label: { "en": "Approve" }` and a catalogue that translates `Approve` into the recipient's language
- WHEN the notifier prepares the notification for that recipient
- THEN the action's label MUST be the translation, and MUST be `Approve` when the catalogue has none

### Requirement: Relation placeholders resolve to display names

The notification `{{prop}}` interpolation SHALL resolve a UUID-shaped field value to the related object's display name (via OpenRegister `ObjectService`, RBAC-scoped) before substitution, and SHALL fall back to the raw value when the value is not a UUID, the object cannot be resolved, or the object has no name.

#### Scenario: Relation UUID renders as a name
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a notification subject/message contains `{{client}}` and the object's `client` field holds the UUID of a Client named "Acme Gemeente BV"
- **THEN** the rendered text reads "… Acme Gemeente BV …" rather than the UUID

#### Scenario: Non-relation placeholder is unchanged
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a placeholder resolves to a non-UUID scalar (e.g. `{{channel}}` = "telefoon")
- **THEN** the value is substituted verbatim (no resolution attempted)

#### Scenario: Unresolvable relation keeps the raw value
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a `{{prop}}` UUID cannot be resolved (no access, missing object, or nameless)
- **THEN** the raw UUID value is substituted and no error is raised

### Requirement: Validator accepts actions, originApp, and the web-push channel

`NotificationAnnotationValidator` SHALL accept the dialect additions from the foundation contract: `web-push` added to the channel enum (`VALID_CHANNELS`), an optional `actions[]` array with a hard cap of 2, and an optional `originApp` string. Each action SHALL declare an i18n `label`, an optional `primary` boolean, and a `target`. A third action SHALL be rejected with `notification-too-many-actions`; a bad label with `notification-action-bad-label`; an unrecognised target kind with `notification-action-bad-target`; a non-string/empty `originApp` with `notification-bad-origin-app`.

#### Scenario: web-push accepted as a channel
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a rule declares `channels: ["web-push"]`
- **THEN** schema-save validation accepts `web-push` (now in `VALID_CHANNELS`)

#### Scenario: Two actions accepted, three rejected
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a rule declares two actions, then another rule declares three
- **THEN** the two-action rule validates and the three-action rule is rejected with `notification-too-many-actions` referencing the Web Notification API limit of 2

#### Scenario: Bad action label rejected
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** an action's `label` is not a per-locale map with at least one non-empty locale
- **THEN** validation rejects the rule with `notification-action-bad-label`

#### Scenario: Unrecognised target kind rejected
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** an action declares a `target.kind` outside `[object-detail, route, url]`
- **THEN** validation rejects the rule with `notification-action-bad-target`

#### Scenario: Bad originApp rejected
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a rule declares `originApp` as a non-string or empty string
- **THEN** validation rejects the rule with `notification-bad-origin-app`

### Requirement: Dispatcher stamps originApp and routes web-push

`AnnotationNotificationDispatcher::emitNotification` SHALL stamp the resolved `originApp` (declared value, or default = the app owning the schema's register) onto the emitted notification, and SHALL route a rule carrying the `web-push` channel through the Web Push send path (the `web-push-delivery` capability) in addition to any other declared channels.

#### Scenario: originApp stamped from declaration
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** a rule declares `originApp: "pipelinq"`
- **THEN** the dispatched notification carries the `pipelinq` origin (driving icon and deeplink base) instead of `openregister`

#### Scenario: originApp defaults to register owner
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** a rule omits `originApp`
- **THEN** the dispatcher resolves the owning app from the schema's register and uses that as the origin

#### Scenario: web-push channel routed to the send path
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** a rule declares `channels: ["nc-notification", "web-push"]`
- **THEN** the dispatcher emits the nc-notification AND hands the payload to the web-push send path (background job)

### Requirement: Dispatcher resolves action targets to deeplinks

For each declared action, `AnnotationNotificationDispatcher` SHALL resolve the `target` to a concrete deeplink server-side at dispatch time: `object-detail` → the triggering object's detail route; `object-detail` with `{ object: { kind: "relation", field } }` → the related object's register/schema/uuid resolved on the triggering object (the "Open client" mechanism), through OR RBAC so the deeplink is only built for objects the recipient may read; `route` → the originApp frontend route with `{{prop}}` interpolation (URL-encoded) from object fields; `url` → the absolute `http`, `https` or `mailto` URL verbatim.

#### Scenario: object-detail deeplinks to the triggering object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an action declares `target: { "kind": "object-detail" }`
- **THEN** the dispatcher builds the deeplink from the triggering object's registerId + schemaId + objectUuid against the originApp route base

#### Scenario: relation target deeplinks to the related object
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an action declares `target: { "kind": "object-detail", "object": { "kind": "relation", "field": "client" } }` and the triggering Contactmoment holds a relation in `client`
- **THEN** the dispatcher resolves the related Client's register/schema/uuid server-side and builds the deeplink to that Client (the "Open client" case), only if the recipient may read it

#### Scenario: route target interpolates fields
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an action declares `target: { "kind": "route", "app": "pipelinq", "route": "/clients/{{clientId}}" }`
- **THEN** the dispatcher interpolates `{{clientId}}` from the object's fields (URL-encoded) and builds the named app route link

#### Scenario: url target passthrough
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an action declares `target: { "kind": "url", "href": "https://EXAMPLE_HOST/path" }`
- **THEN** the dispatcher uses the absolute URL verbatim

#### Scenario: url target outside the linkable schemes
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** an action declares a `url` target whose `href` is not an absolute `http`, `https` or `mailto` URL
- **THEN** the schema save is refused with `notification-action-bad-href`, naming the rule and the action
- **AND** a rule stored before this check keeps firing, and the dispatcher drops that one action

#### Scenario: url target outside the linkable schemes in a configuration import
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a configuration import writes a schema with such a `url` target
- **THEN** the import stores the schema and logs a warning naming the rule and the action, as it does for every other notification fault
- **AND** a later save of that schema by hand is refused with `notification-action-bad-href`

#### Scenario: a save that keeps a stored unlinkable url action
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** a schema already stores such a `url` target and a save leaves its `x-openregister-notifications` block exactly as stored (for example an authorization change or the revocation of an account's grants)
- **THEN** the save goes through and logs a warning naming the rule and the action
- **AND** a save that changes the block is refused with `notification-action-bad-href` while the block still holds such a target

### Requirement: Notifier renders declared actions with the originApp icon

`AnnotationNotifier` SHALL render the declared `actions[]` via `addAction()` (keeping the implicit "View" action as the default only when no actions are declared, for back-compat), labelling each in the recipient's locale (nl/en per ADR-007) and marking the `primary` one. It SHALL set the notification icon to the originApp hex composite (served by the hex-icon endpoint) instead of the static openregister image path.

#### Scenario: Declared actions replace the implicit View

- **WHEN** a rule declares one primary action
- **THEN** the notifier renders that action button (localised, primary) and does not add the implicit "View" action
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notification\AnnotationNotifierWebPushTest::testRendersDeclaredActionsViaAddAction

#### Scenario: No actions keeps the implicit View

- **WHEN** a rule declares no `actions`
- **THEN** the notifier keeps adding the implicit "View" action deeplinking to the triggering object, exactly as before
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Notification\AnnotationNotifierWebPushTest::testKeepsImplicitViewWhenNoActionsDeclared

#### Scenario: Icon uses the originApp hex composite
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **WHEN** a notification is dispatched with `originApp: "pipelinq"`
- **THEN** the notifier sets the icon to the pipelinq hex-composite raster URL rather than `IURLGenerator::imagePath('openregister', ...)`

### Requirement: A system entity update notifies only on a real change

When a register, schema, configuration, source or agent is updated, the
notification bridge SHALL send no notice unless the entity's content changed.
The comparison SHALL ignore `updated`, `created`, `version`, `lastChecked`,
`lastSyncDate`, `syncStatus`, `localVersion` and `remoteVersion`, SHALL treat
`null`, `''` and `[]` as equal, and SHALL ignore the order of map keys and of
lists of plain values.

#### Scenario: An app re-imports an identical configuration
@e2e exclude a server-side rule (system-entity change detection) with no screen of its own; asserted by PHPUnit

- GIVEN a configuration "pipelinq example data" at version 0.5.7-unstable.20261005210000
- WHEN a newer build re-imports it with the same content and a new version
- THEN no administrator receives a notice

#### Scenario: A schema only reorders its required list
@e2e exclude a server-side rule (system-entity change detection) with no screen of its own; asserted by PHPUnit

- GIVEN a schema with `required: ["title", "anonymity"]`
- WHEN it is saved with `required: ["anonymity", "title"]` and `authorization: []` for `null`
- THEN no notice is sent

#### Scenario: A schema gains a property
@e2e exclude a server-side rule (system-entity change detection) with no screen of its own; asserted by PHPUnit

- GIVEN a schema with the property `title`
- WHEN it is saved with the properties `title` and `source`
- THEN the administrators receive the "updated" notice

### Requirement: An admin MAY opt a webhook into private/loopback targets via a per-hook flag

The webhook delivery pipeline MUST enforce its SSRF guard by default, rejecting
targets that resolve to loopback, RFC-1918, link-local (incl. cloud-metadata
169.254.169.254), or the IPv6 equivalents. An admin MAY opt an individual
`Webhook` entity out of the IP-range portion of this guard via a per-hook
boolean flag `allowPrivateTargets` (default `false`).

- The flag MUST default to `false`; existing webhooks MUST keep the current
  blocking behaviour with no migration of behaviour.
- The flag is per-hook; enabling it on one webhook MUST NOT affect any other
  webhook.
- When the flag is `true`, the SSRF guard MUST bypass the private/loopback
  IP-range checks for that hook at BOTH delivery time AND HTTP-redirect time, so
  a hook opted into private targets also follows private redirects.
- The http/https scheme restriction MUST remain enforced regardless of the flag.
- Setting the flag MUST be available only through the existing admin-gated
  webhook create/update endpoints; no additional instance-wide flag is
  introduced.

#### Scenario: Default webhook still blocks a private target
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a webhook with `allowPrivateTargets` absent or `false` is delivered to `http://localhost:8000`
- **THEN** the delivery MUST be rejected by the SSRF guard with a blocked-IP-range error

#### Scenario: Opted-in webhook delivers to a private IPv4 target
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a webhook with `allowPrivateTargets: true` is delivered to `http://localhost:8000`
- **THEN** the SSRF guard MUST allow the request to proceed

#### Scenario: Opted-in webhook delivers to a private IPv6 target
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a webhook with `allowPrivateTargets: true` targets an IPv6 loopback literal (`http://[::1]:8000`)
- **THEN** the SSRF guard MUST allow the request to proceed

#### Scenario: Opted-in webhook follows a private redirect
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a webhook with `allowPrivateTargets: true` receives a redirect whose `Location` resolves to a private/loopback address
- **THEN** the redirect re-validation MUST allow the redirect to be followed

#### Scenario: Non-http scheme is rejected even when opted in
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **WHEN** a webhook with `allowPrivateTargets: true` targets a non-http(s) scheme
- **THEN** the SSRF guard MUST still reject the request on the scheme check

#### Scenario: Admin sets the flag via the webhook endpoint
- **WHEN** an admin creates or updates a webhook with `allowPrivateTargets: true` via the admin-gated endpoint
- **THEN** the value MUST persist on the `Webhook` entity and be returned in its serialized form
- @e2e exclude {an admin API contract with no screen of its own; asserted by phpunit:Controller\WebhooksControllerTest::testAnAdministratorsAllowPrivateTargetsIsStoredAndSerialized (create and update hand configuration.allowPrivateTargets through to a real Webhook, whose serialized configuration carries it)}

### Requirement: An object notification MUST link to the object

`AnnotationNotifier` SHALL set the notification link of every object
notification that carries a register, a schema and an object uuid. The link
SHALL be the owning app's detail page from the deep link registry when an app
claimed the schema, else OpenRegister's object view
(`openregister.dashboard.page` + `objects/{registerId}/{schemaId}/{objectUuid}`).
The dispatcher's `object-detail` action target SHALL fall back to the same
object view, never to a hash route on the origin app. The link SHALL be
absolute. The implicit View action SHALL use the same link.
Declared actions keep their own targets; one whose resolved url is a path
SHALL be made absolute, because Nextcloud refuses a relative action link.
Actions SHALL be added as parsed actions (`setParsedLabel()` +
`addParsedAction()`), because Nextcloud's notification API returns parsed
actions only: an action added with `addAction()` never reached the client.

#### Scenario: a pipelinq client notification links to pipelinq

- **GIVEN** pipelinq registered `/apps/pipelinq/clients/{uuid}` for its client schema
- **WHEN** the notifier prepares a "Client changed" notification for client `c-1`
- **THEN** the notification link is the absolute URL of `/apps/pipelinq/clients/c-1`
- **AND** the View action links there too and is returned by the notifications API
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: an unclaimed schema links to OpenRegister

- **GIVEN** no app registered a deep link for the object's schema
- **WHEN** the notifier prepares an object notification, or the dispatcher resolves an `object-detail` action
- **THEN** the link is `/index.php/apps/openregister/objects/{registerId}/{schemaId}/{objectUuid}`
- **AND** it is not the dashboard hash `#/registers/...`
- @e2e exclude {notifier rendering; covered by tests/Unit/Notification/AnnotationNotifierLinkTest.php and tests/Unit/Service/Notification/DispatcherObjectDetailFallbackTest.php}

### Requirement: The preference list names each rule once

The effective notification preferences of a user SHALL list each rule of an owning app's schema slug once, read from
the schema row with the highest version (then the highest id), whatever other rows share that app and slug.

#### Scenario: An older schema row left behind
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** dossiq's `workDigest` as version 1.0.0 (id 1515) and 1.0.1 (id 1532)
- **THEN** `workDigestReady` is listed once, as 1.0.1 declares it

### Requirement: A rule can declare a channel that is off until someone switches it on

A notification rule MAY declare `optInChannels`, a list of per-recipient channels. Such a channel SHALL NOT be delivered to a recipient unless that recipient's effective preference (their own value, else their group's default) includes it. The effective channels SHALL default to the rule's `channels` (or `["nc-notification"]` when absent), and a preference layer SHALL be able to choose any channel in `channels` plus `optInChannels`, never another. The preferences list SHALL answer each entry's `availableChannels` (default channels, then opt-in ones) and `optInChannels`.

#### Scenario: E-mail is off by default
@e2e exclude an outbound e-mail delivery (opt-in channel) with no screen of its own; asserted by PHPUnit
- GIVEN a rule with `channels: ["nc-notification"]` and `optInChannels: ["email"]`
- WHEN it fires for jan and piet, neither of whom set a preference
- THEN both get a Nextcloud notification and neither gets an e-mail

#### Scenario: A person switches e-mail on
@e2e exclude an outbound e-mail delivery (opt-in channel) with no screen of its own; asserted by PHPUnit
- GIVEN jan set `channels: ["nc-notification", "email"]` for that rule
- WHEN it fires for jan and piet
- THEN jan gets a notification and an e-mail, piet only the notification

#### Scenario: A broadcast channel cannot be opt-in
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- WHEN a rule declares `optInChannels: ["talk"]`
- THEN the validator reports `notification-bad-opt-in-channel`

### Requirement: A group or a declared role is a recipient (REQ-NRG-001)

A notification rule MAY address a Nextcloud group or a role declared on
the object, in addition to a named user. The members SHALL be resolved at
dispatch time, and each member's own effective preference SHALL still
apply. A group that cannot be resolved SHALL be reported as a failed
dispatch rather than delivered to nobody silently.

#### Scenario: an unassigned case warns the team
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a rule addressing the group that owns a register, and an object with no assignee
- **WHEN** the rule fires
- **THEN** every member of the group who has not switched the notification off receives it

#### Scenario: a new colleague gets the warning
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the same rule, and a user added to the group after the rule was written
- **WHEN** the rule fires
- **THEN** that user receives it

#### Scenario: an unresolvable group is reported
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a rule addressing a group that no longer exists
- **WHEN** it fires
- **THEN** the dispatch is recorded as failed, naming the group

### Requirement: A declared role assignment is writable through the schema (REQ-NRG-007)

The role-to-groups assignment a rule addresses SHALL be writable on the
schema, through the same import and save path every other schema field
takes. A schema that declares it SHALL be accepted, and a malformed
assignment SHALL be refused when it is written rather than at dispatch.

#### Scenario: a schema declares who holds a role
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a schema whose authorization assigns `behandelaar` a group
- **WHEN** the schema is saved
- **THEN** the assignment is stored intact
- **AND** a rule addressing that role reaches the group's members

#### Scenario: a malformed assignment is refused when it is written
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a schema whose authorization assigns a role no group
- **WHEN** the schema is saved
- **THEN** the save is refused, naming the role

### Requirement: The effective preference merges schema, group and user, and names the layer (REQ-NRG-002)

The effective preference SHALL be the schema default, overridden by a
group default, overridden by the user's own value. A group default SHALL
be settable by an administrator of that group. The effective-preferences
API SHALL name which layer decided each value.

#### Scenario: a team default overrides the schema default
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a schema default of e-mail and a group default of in-app for one notification kind
- **WHEN** a member of that group reads their effective preferences
- **THEN** the value is in-app and the layer is named as the group

#### Scenario: the user still wins
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the same group default and a user override of e-mail
- **WHEN** the same read happens
- **THEN** the value is e-mail and the layer is named as the user

### Requirement: A preference may be scoped to a register, a schema or a declared domain (REQ-NRG-003)

A user or a group MAY set a preference for one register, one schema or one
domain a leaf app declares, which SHALL override their own global value for
that scope only. A scope with no preference SHALL fall through to the
global value with no migration.

#### Scenario: loud for vergunningen, quiet for meldingen
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a user whose global preference is off and who sets e-mail for one schema
- **WHEN** an event fires on that schema and on another
- **THEN** they are notified for the first and not for the second

### Requirement: One rule reaches a person and an integration, recorded once (REQ-NRG-004)

A rule SHALL declare its transports, and one firing SHALL run all of them.
The system SHALL record one outcome per transport under one event
identifier, so a user notification and an outbound integration call that
came from the same event can be read together.

#### Scenario: one event, two transports, one record
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a rule declaring the in-app transport and an outbound call
- **WHEN** it fires
- **THEN** both run, and the record holds one event with two transport outcomes

#### Scenario: one transport failing does not stop the other
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** the same rule with an outbound endpoint that is down
- **WHEN** it fires
- **THEN** the in-app notification is delivered and the outbound outcome is recorded as failed

#### Scenario: an outbound transport without a handler is refused at save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a rule declaring `transports: [{"kind": "outbound"}]` with no `handler`
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the transport, because a transport naming no handler is an integration that silently never runs
- **AND** a configuration import logs it as a warning instead, so one rule does not abort the import
- `@e2e tests/e2e/ci/notification-routing.spec.ts` and NotificationDeclarationRefusalTest

### Requirement: A broadcast reaches every user once, recorded (REQ-NRG-005)

An administrator SHALL be able to send one message to every user, with a
subject, a body and a period it is shown for. Each user SHALL receive it
once. The broadcast SHALL be recorded with its sender, its content and its
period.

#### Scenario: a storingsmelding reaches the desk

- **GIVEN** an administrator sending a broadcast for today
- **WHEN** users open the application
- **THEN** each sees it once, and the record names the sender

### Requirement: Every platform event ships an editable template (REQ-NRG-006)

Each event the platform raises SHALL ship a named, editable message
template with its variables documented. The system SHALL be able to list
the events that have no template, and SHALL NOT substitute a generic body
silently for a missing one.

#### Scenario: the gaps are listable
@e2e exclude an HTTP contract (template gap list); no screen exists yet for notification templates

- **GIVEN** an instance where one event has no template
- **WHEN** the template list is read
- **THEN** that event is named as having none

#### Scenario: an administrator edits the shipped text
@e2e exclude no screen exists yet for editing notification templates

- **GIVEN** a shipped template
- **WHEN** an administrator edits it and the event fires
- **THEN** the edited text is used

### Requirement: A notification kind may declare a channel the recipient cannot switch off (REQ-NKF-001)

A notification declared in `x-openregister-notifications` MAY carry
`forcedChannels`, a list of channel kinds with a reason. The dispatcher
SHALL deliver on every forced channel regardless of the merged effective
preference for that recipient and kind. The effective-preferences read SHALL
report the kind as forced on those channels, naming the reason, rather than
offering a choice that has no effect. A forced channel that the notification
does not declare in its `channels` block SHALL be refused at schema save
with HTTP 422.

#### Scenario: a decision goes by letter whatever the handler prefers
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a notification declaring `forcedChannels: [{kind: "email", reason: "statutory notice"}]` and a recipient whose preference for that kind is off
- **WHEN** the notification fires
- **THEN** it is delivered on the e-mail channel

#### Scenario: the preference screen says it is forced
@e2e exclude an HTTP contract (effective-preferences read); no screen exists yet for a forced-channel marker in the preferences pane

- **GIVEN** the same notification
- **WHEN** the recipient reads their effective preferences
- **THEN** the kind is reported as forced on that channel with the reason

#### Scenario: forcing a channel the rule does not have is refused
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a notification whose `channels` block holds only `nc-notification` and whose `forcedChannels` names `email`
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the channel

### Requirement: A notification kind may declare that it never leaves the organisation (REQ-NKF-002)

A notification MAY carry `internalOnly: true`. The dispatcher SHALL refuse
to deliver such a notification to a recipient that is not internal to the
organisation, SHALL record the refusal in the notification history with the
kind and the recipient, and SHALL deliver to the internal recipients of the
same rule. A notification declaring `internalOnly` together with a channel
that can only reach an external party SHALL be refused at schema save with
HTTP 422 naming the channel.

#### Scenario: an internal note does not reach the applicant
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an `internalOnly` notification whose resolved recipients are one colleague and one external party
- **WHEN** it fires
- **THEN** the colleague receives it
- **AND** the external party does not

#### Scenario: the refusal is recorded, not swallowed
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** the same dispatch
- **WHEN** the notification history is read
- **THEN** it holds an entry naming the kind, the external recipient and the refusal

#### Scenario: an impossible pairing is refused at save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** an `internalOnly` notification declaring only a channel that reaches external parties
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the channel

### Requirement: An administrator can read what one recipient will get for one kind (REQ-NKF-003)

The system SHALL answer, for a named recipient and a named notification
kind, which channels will be used, which layer decided each (schema default,
group default, user override, forced) and whether the kind is internal only.
The answer SHALL require the permission that reads other people's
preferences.

#### Scenario: why did this person not get the message
@e2e exclude no screen exists yet for the per-recipient preference explanation; asserted by PHPUnit

- **GIVEN** a recipient whose group default switched a kind to in-app only
- **WHEN** an administrator reads the answer for that recipient and kind
- **THEN** it names the in-app channel and the group as the deciding layer

#### Scenario: an ordinary user cannot read somebody else's answer
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a caller without the permission
- **WHEN** they request the answer for another user
- **THEN** the request is refused

### Requirement: A webhook rule may take its URL from the object (REQ-NRG-020)

A non-persistent `webhook` channel MAY name `urlField` instead of a fixed `url`.
When the rule fires, the system SHALL post to the URL held in that property of the
object that fired, under the same checks as a fixed URL. When that property is
absent, empty, not a string or not a valid http or https URL, the system SHALL send
nothing, SHALL log the reason and SHALL record the delivery as failed. The
validator SHALL accept `urlField` when it is a property name and SHALL refuse it on
a persistent webhook.

#### Scenario: The outcome goes to the subscriber's own callback
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a rule with `webhook.urlField: outcomeCallbackUrl`
- **WHEN** it fires on an object whose `outcomeCallbackUrl` is `https://example.org/cb/1`
- **THEN** the POST SHALL go to `https://example.org/cb/1`

#### Scenario: An object without a callback gets no call
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the same rule
- **WHEN** it fires on an object whose `outcomeCallbackUrl` is empty or malformed
- **THEN** nothing SHALL be sent
- **AND** the reason SHALL be logged

### Requirement: A rule can fire when a note is added

`x-openregister-notifications` SHALL accept the trigger `noteAdded`, which
fires when a note is added to an object of the schema, optionally restricted
to `public` or `internal` notes. A delivery for this trigger SHALL NOT reach the
note's author and SHALL NOT reach anyone who cannot read the object. Templates
SHALL be able to use the note's author and a plain-text excerpt of at most 140
characters.

#### Scenario: a watcher hears about a new comment
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a task schema with a `noteAdded` rule addressing `watchers` on the nc-notification channel
- **AND** a colleague who watches task "Replace boiler" and can read it
- **WHEN** a planner posts `POST /api/objects/{register}/{schema}/{id}/notes` with a message on that task
- **THEN** the colleague receives a notification naming the planner and the task, linking to the task
- **AND** the planner receives no notification for their own note

#### Scenario: a watcher who lost access is not told
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the same rule and a watcher whose read access to the task was removed
- **WHEN** a note is added to the task
- **THEN** that watcher receives nothing

### Requirement: A rule can address the people behind referring objects

`x-openregister-notifications` SHALL accept a recipient kind `referrers` that
names a register, a schema and a property. It SHALL find the objects of that
schema whose property refers to the triggering object, or to the objects the
triggering object points at through an optional `of` property, and SHALL
resolve a nested recipient block of any other kind against each of them. It
SHALL read at most 200 referring objects and SHALL record when it stopped at
that cap. A person it reaches SHALL be told only when they can read the
triggering object.

#### Scenario: organisations using an application hear about a new version
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a `moduleVersion` rule `module-version-published` with a `referrers` recipient of `of: module`, schema `usage`, property `module`, and nested `object-acl` with `read`
- **AND** two `usage` objects pointing at module "Zaaksysteem X", readable by the members of two municipalities
- **WHEN** a supplier creates a new `moduleVersion` for "Zaaksysteem X"
- **THEN** the members of both municipalities receive the new version notification

#### Scenario: a nested referrers block is refused
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a functional administrator importing a schema
- **WHEN** a rule's `referrers` recipient nests another `referrers` block
- **THEN** the import reports the rule invalid, naming `recipients`

### Requirement: Every dispatch of a declared notification leaves a readable record

A notification declaration MAY carry a `key`. Each evaluation of a declared notification for one object event SHALL write one automation record with kind `notification`, the key, the notification slug, the schema, the object uuid, the event id, the time, counts per channel and an outcome `sent`, `partial`, `failed` or `skipped`, with the reason when skipped. The record SHALL NOT name recipients.

#### Scenario: an app's automation shows its sends

- **GIVEN** a schema with a notification declared with `key` `aut-7f3a`
- **WHEN** an object event triggers it and two of three recipients are reached by mail
- **THEN** `GET /api/automation-records?kind=notification&key=aut-` returns one record for that object with outcome `partial` and mail counts 2 sent, 1 failed
- @e2e exclude {backend; task 3.1 adds a Newman case}

#### Scenario: a duplicate is recorded as skipped

- **GIVEN** the same notification with an idempotency key
- **WHEN** the same event fires twice within the dedup window
- **THEN** the second record has outcome `skipped` with reason `duplicate`
- @e2e exclude {backend; covered by a unit test on the dispatcher}

### Requirement: Automation records are read by key prefix under the object's read access

`GET /api/automation-records` SHALL return automation records filtered by kind, key prefix, schema, object and time range, and SHALL return only records of objects the caller may read.

#### Scenario: a reader sees only what they may read
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** records for objects of a schema the caller may not read
- **WHEN** the caller reads `GET /api/automation-records?key=aut-`
- **THEN** those records are not returned

### Requirement: A reminder is anchored to a named date property, with an offset (REQ-SHR-003)

A reminder rule SHALL declare the date property it counts from and an offset
before or after it, expressed in the same `{value, unit}` shape the timers
use, including business units resolved against the working calendar. Any
date property the schema declares SHALL be usable as the anchor. A rule
naming a property the schema does not declare, or a property that is not a
date, SHALL be refused at schema save with HTTP 422 naming the property. A
change to the anchor property SHALL re-arm the reminder from the new date.

#### Scenario: a reminder counts from the hearing date
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a reminder anchored to `hearingDate` with an offset of 3 business days before
- **WHEN** an object is saved with a hearing date
- **THEN** the reminder is due three business days before it

#### Scenario: moving the date moves the reminder
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** the same object with the reminder armed
- **WHEN** the hearing date is moved two weeks later
- **THEN** the reminder is re-armed from the new date

#### Scenario: an anchor that is not a date is refused at save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a reminder anchored to a string property
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the property

### Requirement: A reminder repeats a bounded number of times (REQ-SHR-004)

A reminder MAY declare a repeat interval and a maximum number of repeats.
After each dispatch the reminder SHALL re-arm at the interval until the
maximum is reached, and SHALL then stop. A repeat interval without a maximum
SHALL be refused at schema save, because a reminder that cannot end is a
mailing list nobody can leave. Each repeat SHALL be recorded in the
notification history with its sequence number.

#### Scenario: a chase runs three times and stops
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a reminder with a repeat interval of 7 days and a maximum of 3
- **WHEN** the condition stays unmet for a month
- **THEN** three reminders are dispatched, seven days apart
- **AND** no fourth is dispatched

#### Scenario: an unbounded repeat is refused at save
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a reminder declaring a repeat interval and no maximum
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422

### Requirement: A reminder stops itself when the thing it chases is done (REQ-SHR-005)

A reminder MAY declare a stop condition over the object's own data, in the
same filter grammar the scheduled trigger uses. The condition SHALL be
evaluated immediately before each dispatch. When it holds, the reminder
SHALL NOT dispatch, SHALL stop re-arming, and SHALL record that it stopped
with the condition that ended it.

#### Scenario: the document arrives and the chasing stops
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a reminder chasing a missing attachment, with a stop condition on that property being present
- **WHEN** the attachment is uploaded before the next dispatch
- **THEN** no further reminder is dispatched
- **AND** the reminder records that it stopped, naming the condition

#### Scenario: an unmet condition leaves the reminder running

- **GIVEN** the same reminder with the attachment still missing
- **WHEN** the next dispatch is due
- **THEN** the reminder is dispatched
- @e2e exclude {scheduled sweep, covered by unit tests with a clock fixture}

#### Scenario: a closed object stops its reminders
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a reminder whose stop condition names the closed state
- **WHEN** the object reaches that state
- **THEN** the reminder stops and records the state that ended it

### Requirement: A consuming app reads what a notification and a lifecycle action did

OpenRegister SHALL keep, for 90 days, one record per notification it sends
(`kind: notification`) and one per typed lifecycle action it runs
(`kind: lifecycle`), each with the declared key, the time, the subject object
(register, schema, id), and `outcome` `sent`/`done` or `failed` with a short
reason; a notification record SHALL also carry the number of recipients. It
SHALL answer them through `GET /api/automation-outcomes` filtered by
`keyPrefix` and `since`, newest first, paginated, only for subject objects the
caller may read. A record SHALL hold no message body and no recipient address.

#### Scenario: a maker sees that the reminder went out
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- GIVEN an automation compiled to the notification key `aut-7f3c-reminder`
- AND OpenRegister sent it on Tuesday for case `Z-2026-0042` to two people
- WHEN buildiq asks `GET /api/automation-outcomes?keyPrefix=aut-7f3c`
- THEN the answer holds one `notification` record for `Z-2026-0042` with `outcome: sent` and `recipients: 2`

#### Scenario: a failed lifecycle action says why
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN an automation whose typed lifecycle action `aut-9a1d-close` could not run because the case was locked
- WHEN buildiq asks for its outcomes
- THEN the answer holds one `lifecycle` record with `outcome: failed` and the reason

#### Scenario: another department's case stays out
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- GIVEN outcome records for a case the caller may not read
- WHEN the caller asks for those keys
- THEN those records are not in the answer

### Requirement: A recipient that can never resolve is refused on import (REQ-RRN-01)

A recipient written as an empty `groups` or `users` list MUST be refused
at declaration time as `notification-recipient-names-nobody`.

A recipient naming a group that exists but is empty MUST NOT be refused.
Every declared group ships empty on a fresh install, so refusing it would
fail the import of every correct annotation on every new instance.

#### Scenario: An empty recipient list is refused
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a rule whose recipient declares `groups: []`
- WHEN the annotation is validated
- THEN it is refused as `notification-recipient-names-nobody`

#### Scenario: A declared but unstaffed group is accepted
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN a rule naming a group that exists and has no members
- WHEN the annotation is validated
- THEN it is accepted, because who is in a group is an instance question and not a declaration error

### Requirement: A dispatch that reached nobody is recorded (REQ-RRN-02)

Dispatch MUST report how many recipients it reached, and a dispatch
reaching zero MUST be recorded against the rule. The record MUST be made
once per rule per run, with the count continuing underneath, so a storm
produces one line and not hundreds.

#### Scenario: A rule resolving to nobody is recorded
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- GIVEN a rule whose recipients resolve to no one
- WHEN it is dispatched for an object
- THEN the rule is recorded as having reached nobody

#### Scenario: Four hundred objects produce one line
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- GIVEN the same rule reaching nobody for four hundred objects in one run
- WHEN the run completes
- THEN one line was written for that rule
- AND the occurrence count reflects all four hundred

### Requirement: The record reaches a person, not only a log (REQ-RRN-03)

The aggregate of which rules reached nobody MUST be readable by an
administrator on a surface they already visit, and MUST NOT depend on
knowing which string to search the log for.

The recorder MUST be a shared service, not built privately inside the
dispatcher, or the aggregate is discarded with the dispatcher instance.

> Met by tasks 3.1 and 3.2: the recorder is one shared service, its
> counts persist in `RuleReachLedger`, and the admin settings read them
> through `GET /api/notification-rule-reach`. Task 3.3, a notification to
> somebody who is not looking, stays open as a decision.

#### Scenario: An administrator sees that a rule is unstaffed

- GIVEN a rule that reached nobody during the last run
- WHEN an administrator opens the notification settings
- THEN they are told which rules reached nobody, and how often

#### Scenario: Nothing depends on searching the log

- GIVEN an administrator who has never heard of the log marker
- WHEN they want to know whether their rules reach anybody
- THEN the answer is on a page and not only in a log line

### Requirement: A scheduled filter the evaluator cannot execute MUST be mechanically detectable before merge

Every filter form the evaluator recognises is defined in one place, and
that definition MUST be reachable by a mechanical check that runs on a
change before it merges. The check MUST classify every `scheduled`
trigger filter entry declared in a register annotation as executable or
not executable, and MUST treat "not executable" as a failure rather than
a warning.

The check MUST be capable of judging register annotations that live
outside the OpenRegister repository, because the declarative
notification surface is consumed by every app in the fleet and a rule
authored in a consuming app is exactly the case that has failed in
practice.

Detection MUST NOT rely solely on the schema-save validator, because the
save path deliberately does not fail the save on a malformed optional
annotation and therefore cannot prevent a dead rule from being
installed.

#### Scenario: A newly authored dead filter fails the check
@e2e exclude a CI lint check (scheduled-filter executability) with no screen of its own
- GIVEN a change that adds a `scheduled` rule whose filter is `{"isEnabled": {"op": "equals", "value": true}}`
- WHEN the mechanical check runs on that change
- THEN the check MUST report the rule key, the file, and the reason the entry is not executable
- AND the check MUST fail

#### Scenario: The extended grammar forms pass the check
@e2e exclude a CI lint check (scheduled-filter executability) with no screen of its own
- GIVEN a change that adds a `scheduled` rule filtered by a bare list and another filtered by an `all` combinator over `notIn` and `before` clauses
- WHEN the mechanical check runs on that change
- THEN the check MUST report no findings for those rules

#### Scenario: Absence of register annotations is not reported as a pass
@e2e exclude a CI lint check (empty scope reporting) with no screen of its own
- GIVEN a change in a repository that declares no register annotations at all
- WHEN the mechanical check runs
- THEN the check MUST report that its scope was empty
- AND MUST NOT report a pass over nothing

### Requirement: The scheduled filter MUST be expressible as a filter tree that a query planner can consume

The evaluator MUST derive its decision from a normalised representation
of the filter — a tree of leaf conditions (`field`, operator, operand)
under `all` / `any` nodes — rather than from a direct walk of the raw
annotation. The same normalised representation MUST be the input from
which a future database-side filter is derived, so that in-memory
evaluation and any pushed-down evaluation cannot disagree about what a
rule means.

Every operator in the grammar MUST be expressible as a single-column
predicate over the object's data: equality, negated equality, set
membership, negated set membership, and a date range bound. `all` and
`any` MUST correspond to conjunction and disjunction of those
predicates.

Where a filter, or part of one, cannot be pushed down, the engine MUST
fall back to evaluating that part in memory and MUST produce the same
result as evaluating the whole filter in memory.

#### Scenario: In-memory and pushed-down evaluation agree
@e2e exclude a server-side rule (filter push-down equivalence) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule whose filter is fully expressible as database predicates
- WHEN the same object set is evaluated once entirely in memory and once with the filter applied by the database
- THEN both evaluations MUST select exactly the same objects

#### Scenario: A partially pushable filter still evaluates correctly
@e2e exclude a server-side rule (filter push-down equivalence) with no screen of its own; asserted by PHPUnit
- GIVEN a `scheduled` rule that combines a pushable membership condition with a condition that cannot be pushed down
- WHEN the scheduled scan runs
- THEN the objects selected MUST be identical to those selected by evaluating the whole filter in memory

### Requirement: A rule MAY fire when an object is deleted

`trigger.type: deleted` SHALL be accepted when a schema is saved and SHALL
fire once per delete, soft or permanent, with the object as it was before the
delete. The dispatch SHALL be inline, since the object cannot be read again
afterwards, and its context SHALL carry `soft`. A rule without a `subject`
SHALL render "Object "{title}" deleted".

#### Scenario: a deleted rule notifies on a normal delete
- **GIVEN** a schema with a rule `{ "trigger": { "type": "deleted" }, "recipients": [{ "kind": "users", "users": ["alice"] }] }`
- **WHEN** an object of that schema is deleted through the API
- **THEN** alice SHALL receive one notification about that object
- **AND** the dispatch context SHALL carry `soft: true`
- @e2e exclude {a delete notification with no screen of its own; asserted by phpunit:Service\Notification\AnnotationNotificationDispatcherNoteAddedTest::testADeletedRuleTellsAliceOnceOnANormalDelete (a deleted rule to alice sends one object_deleted notification) and phpunit:Listener\AnnotationNotificationListenerTest::testDeletedEventDispatchesInlineWithTheSoftFlag (a normal delete dispatches deleted with soft true)}

#### Scenario: the trigger type is accepted
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** a schema with a `deleted` rule is saved
- **THEN** the save SHALL succeed without a `notification-bad-trigger` fault

## Current Implementation Status
- **Partially implemented -- in-app notifications**: `NotificationService` (`lib/Service/NotificationService.php`) exists and integrates with Nextcloud's `IManager` (INotificationManager). Currently limited to `configuration_update_available` notifications. `Notifier` (`lib/Notification/Notifier.php`) implements `INotifier` for formatting notifications with translations. Registered as a notifier service in `appinfo/info.xml`.
- **Partially implemented -- webhook notifications**: `WebhookService` (`lib/Service/WebhookService.php`) handles outbound webhook delivery with HMAC signing, event filtering, and payload mapping. `WebhookEventListener` (`lib/Listener/WebhookEventListener.php`) listens for 55+ object/register/schema/configuration lifecycle events and triggers webhooks. Webhook entities stored via `WebhookMapper` with `organisation` field for multi-tenant scoping. Delivery logged in `WebhookLog`/`WebhookLogMapper`.
- **Partially implemented -- webhook retry**: `WebhookRetryJob` (`lib/BackgroundJob/WebhookRetryJob.php`) and `WebhookDeliveryJob` (`lib/BackgroundJob/WebhookDeliveryJob.php`) handle async delivery and retry with configurable policies (exponential, linear, fixed backoff).
- **Partially implemented -- CloudEvent formatting**: `CloudEventFormatter` (`lib/Service/Webhook/CloudEventFormatter.php`) formats webhook payloads as CloudEvents v1.0 with `specversion`, `type`, `source`, `id`, `time`, and `data` fields.
- **Partially implemented -- payload mapping**: `WebhookService` supports Mapping entity references for Twig-based payload transformation, enabling VNG Notificaties format without hardcoded logic (via `MappingService::executeMapping()`).
- **Implemented -- configurable notification rules per schema**: rules live in the schema annotation `x-openregister-notifications` (read from `Schema::getConfiguration()` at dispatch), validated on schema save by `NotificationAnnotationCheck` and wired by `NotificationsAnnotationInstaller`. By design there is no `NotificationRule` entity, `oc_openregister_notification_rules` table or rule CRUD API.
- **Not implemented -- template-based message formatting for notifications**: No template renderer for notification messages with `{{object.property}}` substitution exists (though Twig is available via MappingService for webhooks).
- **Not implemented -- notification batching and throttling**: No digest/batching mechanism exists for high-frequency events.
- **Not implemented -- user notification preferences**: No per-user opt-out or channel preference management exists.
- **Not implemented -- notification history/audit**: No dedicated notification history table beyond `WebhookLog`.
- **Not implemented -- read/unread tracking**: No read status tracking for in-app notifications beyond Nextcloud's native dismiss.
- **Not implemented -- rate limiting for notifications**: No per-recipient, per-rule, or global rate limiting exists.
- **Not implemented -- threshold/deadline/workflow event triggers**: Only CRUD events trigger notifications; no threshold alerting or scheduled deadline checks exist.
- **Not implemented -- push notifications**: notify_push integration relies on Nextcloud's native behavior (automatic for apps using `INotificationManager`); no explicit push integration code exists.
- **Not implemented -- email notifications**: No email sending service; mail is being phased out in favor of n8n workflows for email delivery.
- **Not implemented -- dead-letter queue**: Failed webhook deliveries are logged but no formal dead-letter queue with admin UI exists.

## Standards & References
- **Nextcloud Notifications API**: `OCP\Notification\IManager`, `OCP\Notification\INotifier`, `OCP\Notification\INotification` -- native notification system
- **Nextcloud notify_push**: Push notification delivery for Nextcloud apps using `INotificationManager` -- automatic for properly registered notifiers
- **CloudEvents v1.0 (CNCF)**: https://cloudevents.io/ -- already adopted for webhook payloads
- **VNG Notificaties API**: https://vng-realisatie.github.io/gemma-zaken/standaard/notificaties/ -- Dutch government notification routing standard (NRC pattern)
- **HMAC-SHA256**: Webhook signature verification via `X-Webhook-Signature` header
- **Twig Template Engine**: https://twig.symfony.com/ -- already used by MappingService for payload transformation
- **Nextcloud IL10N / IFactory**: Internationalization support for notification messages
- **RFC 6570**: URI templates for webhook configuration
- **Nextcloud IEventDispatcher**: Internal event system for cross-app event publishing (used by WebhookEventListener, GraphQLSubscriptionListener, HookListener, SolrEventListener, etc.)

## Cross-References
- **event-driven-architecture**: Provides the CloudEvents event bus that the notification engine consumes. Notification rules subscribe to events published by the event bus. The event bus provides the transport layer; the notification engine provides the user-facing delivery layer.
- **webhook-payload-mapping**: The Mapping entity and `MappingService::executeMapping()` provide the template transformation layer for webhook payloads. VNG Notificaties format compliance is achieved entirely through Mappings, not hardcoded logic. Notification templates for in-app/email channels use the same Twig engine.
- **realtime-updates**: SSE-based real-time updates complement notifications. SSE provides instant UI refresh for connected clients; notifications provide persistent alerts for disconnected users. Both are triggered by the same object lifecycle events via shared event listeners.

## Specificity Assessment
- **Highly specific**: The spec covers 15 requirements with 3-5 scenarios each, covering all notification lifecycle stages from trigger to delivery to tracking.
- **Well-grounded in existing code**: Requirements reference concrete existing classes (NotificationService, Notifier, WebhookService, CloudEventFormatter, WebhookEventListener, MappingService) and Nextcloud APIs (IManager, INotifier, INotification, IL10N, IFactory).
- **Clear extension path**: New features (notification rules, templates, preferences, batching) build on top of existing infrastructure rather than replacing it.
- **Open questions**:
  - What is the maximum digest window before notifications are considered lost (proposed: 1 hour)?
  - Should notification history share the `WebhookLog` table or have its own `oc_openregister_notification_history` table?

## Nextcloud Integration Analysis

**Status**: Partially Implemented

**Existing Implementation**: `Notifier` class implements `INotifier` and is registered in `appinfo/info.xml` as a notifier service, handling `configuration_update_available` subjects with i18n via `IFactory`. `NotificationService` uses `IManager` for creating, dispatching, and dismissing notifications with group-based recipient resolution and user deduplication. `WebhookService` provides comprehensive outbound webhook delivery with HMAC signing, CloudEvents formatting, Mapping-based payload transformation, event filtering, and retry policies. `WebhookEventListener` handles 55+ event types across Objects, Registers, Schemas, Configurations, Applications, Agents, Sources, Views, Conversations, and Organisations. Webhook entities support multi-tenant scoping via the `organisation` field.

**Nextcloud Core Integration**: The notification engine is natively integrated with Nextcloud's `INotifier` interface (registered during app bootstrap via `appinfo/info.xml` service declaration). This means OpenRegister notifications appear in the standard Nextcloud notification bell. The `notify_push` app (if installed) automatically intercepts `INotificationManager::notify()` calls and pushes them to connected clients via WebSocket, giving OpenRegister real-time push notifications without any additional code. Email delivery via Nextcloud's built-in notification-to-email feature is available when users configure email delivery in their Nextcloud notification settings. The Notifier handles i18n through Nextcloud's `IL10N` translation system via `IFactory::get()`. Webhook delivery runs asynchronously via Nextcloud's `QueuedJob` background job system, ensuring notification processing does not block the originating request. The `INotificationManager` handles the full notification lifecycle: create, mark processed, and dismiss.

**Recommendation**: The in-app notification integration via `INotifier` is the correct and native approach for Nextcloud. Object-lifecycle subjects (`object_created`, `object_updated`, `object_transitioned`) are rendered by `AnnotationNotifier`, which owns those subjects and anything carrying a pre-rendered `_text`; `Notifier` keeps `configuration_update_available` (the two are mutually exclusive by subject). For email notifications, the recommended path is to delegate to n8n workflows via the existing webhook system rather than implementing direct SMTP, which aligns with the project direction. For push notifications, rely on Nextcloud's `notify_push` automatic interception of `INotificationManager::notify()` calls. **No `NotificationRule` or `NotificationPreference`/`NotificationSubscription` tables are introduced**: notification rules live ONLY in the schema annotation `x-openregister-notifications` (evaluated at dispatch from the always-loaded schema), and per-user preferences are override-only Nextcloud user-config values that flip the schema default for a `(schema, notification-key)` pair (absence falls through to the default — zero migration). `NotificationHistory` remains for the audit trail. The existing `WebhookService` and `WebhookEventListener` provide a solid foundation for the webhook channel; the notification engine builds on top of them rather than replacing them.

### Requirement: A created filter's comparison is pinned by a fleet census

Every `created` `trigger.filter` declared in the fleet's register files SHALL
be kept in a census fixture with the declared type of each filtered field. A
replay test SHALL run the census through today's matcher and through any
comparison proposed to replace it, and SHALL name each rule whose selection
would change. No comparison change SHALL land while a rule it changes is not
named and fixed in its own app.

#### Scenario: a strict comparison is proposed
- **GIVEN** the census of 9 Dec 2026 (20 `created` filters in 8 apps)
- **WHEN** the replay compares today's matcher with a strict (`===`) comparison
- **THEN** it SHALL name dossiq `caseHandoffIntake` and `termResumedAfterPause`, shillinq `handoffReceived` (Contract, ARInvoice) and filinq `signingRequested`
- **AND** each SHALL differ only on an object whose filtered field is missing or null
- @e2e exclude {comparison semantics have no screen; covered by CreatedFilterCensusReplayTest}

#### Scenario: a type-aware comparison is proposed
- **GIVEN** the same census
- **WHEN** each side is read as the field's declared type, else as the filter value's type, and a string field reads a missing or null value as the empty string
- **THEN** the replay SHALL report no rule whose selection changes
- @e2e exclude {comparison semantics have no screen; covered by CreatedFilterCensusReplayTest}

### Requirement: A recipient entry may leave out the user who caused the event

A recipients entry of any kind MAY carry `excludeActor: true`. The user who
caused the event (the session user of the write, which the deferred dispatch
runs under) SHALL then be left out of the uids THAT entry resolves to. Another
entry of the same rule that also reaches that user SHALL still reach them. The
flag SHALL default to false, so a rule without it behaves as before. Without a
known actor (a scheduled sweep, no session) nobody SHALL be left out. A
non-boolean value SHALL be refused when the schema is saved.

#### Scenario: assigning a task to yourself
- **GIVEN** a rule with recipients `[{"kind": "field", "field": "assignee", "excludeActor": true}]`
- **WHEN** anna saves the object with `assignee` anna
- **THEN** the rule SHALL reach nobody
- **AND** when bram saves it with `assignee` anna, the rule SHALL reach anna
- @e2e exclude {recipient resolution has no screen of its own; covered by NotificationRecipientResolverExcludeActorTest}

#### Scenario: the flag is a boolean
- **GIVEN** a schema whose recipients entry carries `excludeActor: "yes"`
- **WHEN** the schema is saved
- **THEN** it SHALL be refused with `notification-recipient-exclude-actor-not-boolean`
- @e2e exclude {save-time validation; covered by NotificationAnnotationValidatorExcludeActorTest}

### Requirement: A translatable value MUST fill its placeholder

`NotificationTemplating::interpolate()` SHALL render a language map
(`{"nl": "Bel klant", "en": "Call client"}`: an object whose keys are all
language codes and whose values are all scalar) as its value in the
recipient's language, then the register's default language and other
languages, then its first non-empty value. The value SHALL be HTML-escaped
like any other. Any other object or list SHALL stay unanswered, so its
placeholder remains visible.

#### Scenario: a task subject in the recipient's language

- **GIVEN** a crmTask whose translatable `subject` is `{"nl": "Bel klant", "en": "Call client"}`
- **WHEN** an English-speaking recipient gets "Task changed: {{subject}}"
- **THEN** the subject reads "Task changed: Call client"
- @e2e exclude covered by tests/Unit/Service/Notification/TranslatablePlaceholderTest.php::testALanguageMapFillsThePlaceholderInTheRecipientsLanguage (phpunit; 'Task changed: {{subject}}' renders 'Task changed: Call client' for an English recipient)

#### Scenario: a recipient language the map lacks

- **GIVEN** a register whose default language is `nl`
- **WHEN** a French-speaking recipient gets a subject naming a translatable field that has `en` and `nl`
- **THEN** the field renders in Dutch
- @e2e exclude covered by tests/Unit/Service/Notification/TranslatablePlaceholderTest.php::testTheDispatcherFallsBackToTheRegistersDefaultLanguage (phpunit; a recipient whose language the map lacks reads the register's default language)
