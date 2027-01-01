---
status: in-progress
---
# Relation Resource URLs

## Purpose


Defines the cross-cutting contract that every related record returned by OpenRegister's relation endpoints carries a `url` deep-link to where the item actually lives in the UI. This covers both the leaf relation groups of `GET /api/objects/{register}/{schema}/{id}/relations` (notes, tasks, emails, events, contacts, deck) and the related objects of `GET /api/objects/{register}/{schema}/{id}/uses`, `/used`, and `/contracts`. Related-object URLs are resolved by reusing the existing `DeepLinkRegistryService` (the same resolver unified search uses), with a fallback to OpenRegister's own object route; leaf URLs are built server-side inside each owning leaf service as the owning Nextcloud app's deep-link to the specific item. The `url` field is the documented consumer contract for the nc-vue `CnRelatedObjectsWidget`.

**Status**: in-progress

**OpenSpec changes**
- `relation-resourceurl-deeplinks` (in-progress) — adds the `url` deep-link field to every related record: reuses `DeepLinkRegistryService::resolveUrl()` (+ `openregister.objects.show` fallback) for `/uses`/`/used`/`/contracts` objects, and builds the owning app's deep-link inside `ContactService`/`CalendarEventService`/`TaskService`/`DeckCardService` for leaves; files reuse `accessUrl`, notes stay unset; documents the `CnRelatedObjectsWidget` consumer contract.

## Requirements

### Requirement: Relation records carry a deep-link URL

Related records returned by OpenRegister's relation endpoints SHALL carry an optional `url` field — the canonical deep-link to open that item in the UI. For related objects (`/uses`, `/used`, `/contracts`) the `url` MUST be produced by reusing `DeepLinkRegistryService::resolveUrl()` with a fallback to the `openregister.objects.show` route, with no duplication of object-URL logic. For leaf records (`/relations` groups contacts, events, tasks, deck) the `url` MUST be the owning Nextcloud app's deep-link to the specific item, built inside the leaf service; files reuse their existing `accessUrl` and notes leave `url` unset. URL resolution SHALL be defensive and never alter which records are returned. The full normative behaviour is defined by the `relation-resourceurl-deeplinks` change delta.

#### Scenario: Related record exposes its UI deep-link
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an object with related items returned by a relation endpoint
- **WHEN** the endpoint serializes each related record
- **THEN** each record carries a `url` deep-link where resolvable (registered app template or `openregister.objects.show` for objects; owning-app deep-link for leaves), and omits `url` where it cannot be resolved

### Requirement: Related objects SHALL carry a deep-link `url` resolved via the shared registry

Every related OpenRegister object returned by the relation-objects endpoints — `GET /api/objects/{register}/{schema}/{id}/uses`, `/used`, and `/contracts` — SHALL include a `url` field holding the canonical URL to open that object in the UI. The `url` MUST be produced by reusing the existing `OCA\OpenRegister\Service\DeepLinkRegistryService::resolveUrl(registerId, schemaId, objectData)` — the same resolver `lib/Search/ObjectsProvider.php` uses for unified search — so consuming apps' registered URL templates (registered via `DeepLinkRegistrationEvent`) are honoured. When `resolveUrl()` returns `null` (no registration matches the object's register/schema), the system SHALL fall back to OpenRegister's own object route `openregister.objects.show` with `register`, `schema`, and the object `id`/`uuid`, mirroring `ObjectsProvider`'s fallback. No new object-URL logic SHALL be introduced; `DeepLinkRegistryService` remains the single source of truth shared with search. The resolve-and-fallback logic SHALL exist at a single site (not duplicated across the three endpoints).

#### Scenario: Related object resolves to a registered consuming-app URL
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a consuming app has registered a URL template for the related object's (register, schema) pair and the `/uses` endpoint returns that object
- **THEN** the object's `url` field is the value returned by `DeepLinkRegistryService::resolveUrl()` for that object (the consuming app's deep-link, e.g. `/apps/shillinq/chart-of-accounts/{uuid}`)

#### Scenario: Related object with no registration falls back to the OpenRegister object route
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** no app has registered a template for the related object's (register, schema) pair and the `/used` or `/contracts` endpoint returns that object
- **THEN** the object's `url` field is the `openregister.objects.show` route URL built from the object's register, schema, and id (e.g. for the nil object `00000000-0000-0000-0000-000000000000`)

#### Scenario: URL resolution never alters which records are returned
@e2e exclude needs a leaf service that throws while resolving a URL (fault injection); not reachable from a page
- **WHEN** URL resolution fails or throws for a related object
- **THEN** the endpoint still returns that object with all its existing fields unchanged, and `url` is omitted for that record rather than the request failing

### Requirement: Leaf relation records SHALL carry the owning app's deep-link `url`

Every leaf record returned by `GET /api/objects/{register}/{schema}/{id}/relations` SHALL include a `url` field — the owning Nextcloud app's deep-link to the specific item — built server-side inside the leaf service that produces the record. The system SHALL resolve URI-based identifiers the records do not expose today and build each URL as follows:

- **Contacts** (`ContactService::getContactsForObject`): `/apps/contacts/All contacts/<base64url(uid~addressbookUri)>` for NC Contacts 8.x, resolving the addressbook URI from the numeric `addressbookId` via the CardDAV backend and combining it with `contactUid`.
- **Calendar events** (`CalendarEventService`): the Calendar app's dav-path event URL, resolving the calendar URI for the event.
- **Tasks** (`TaskService`): `/apps/tasks/#/calendars/{calendarUri}/tasks/{taskUri}`.
- **Deck** (`DeckCardService`): `/apps/deck/board/{boardId}/card/{cardId}` using the board and card ids already present on the record.
- **Files**: SHALL reuse the existing `accessUrl`/permalink the record already carries and SHALL NOT rebuild it.
- **Notes** (NC Comments): SHALL leave `url` unset, because NC Comments has no standalone app page.

Leaf URL construction MUST be defensive: if a required identifier or URI cannot be resolved, the service SHALL omit `url` for that record rather than throw.

#### Scenario: Contact record deep-links into the Contacts app
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** the `/relations` endpoint returns a contact whose link has a numeric `addressbookId`, a `contactUri`, and a `contactUid`
- **THEN** the contact's `url` is `/apps/contacts/All contacts/<base64url(contactUid~addressbookUri)>`, where the addressbook URI was resolved from `addressbookId` via the CardDAV backend

#### Scenario: Deck card deep-links into the Deck app
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** the `/relations` endpoint returns a deck card with a board id and a card id
- **THEN** the card's `url` is `/apps/deck/board/{boardId}/card/{cardId}`

#### Scenario: File record reuses its existing access URL
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** the `/relations` endpoint returns a file record that already carries `accessUrl`
- **THEN** no new URL is computed for the file and its existing `accessUrl`/permalink is used unchanged

#### Scenario: Note record is left non-navigating
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** the `/relations` endpoint returns a note (NC Comment)
- **THEN** the note record has no `url` field set, so the consumer renders it non-navigating

#### Scenario: Unresolvable leaf identifier omits the URL without failing
@e2e exclude needs an addressbook/calendar/task URI that cannot be resolved (fault injection); not reachable from a page
- **WHEN** a leaf service cannot resolve the addressbook/calendar/task URI required to build a record's `url`
- **THEN** the record is returned with its existing fields and `url` omitted, and the relation group does not error

### Requirement: The `url` field SHALL be the documented consumer contract for relation deep-links

The `url` field stamped on relation records SHALL be the contract consumed by the nc-vue `CnRelatedObjectsWidget`, whose `resolveItemHref` already prefers `raw.url || raw.link || raw.accessUrl`. The widget SHALL require no change to deep-link related items once OpenRegister stamps `url`; its prior per-app URL guessing SHALL act only as a fallback for records that omit `url`. This requirement documents the contract only; the widget is NOT modified by this change.

#### Scenario: Widget deep-links from the stamped URL with no frontend change
- **WHEN** OpenRegister returns a related record carrying a `url` field
- **THEN** `CnRelatedObjectsWidget.resolveItemHref` uses that `url` to deep-link the item, without any change to the widget
- @e2e exclude {the deep-link is drawn by nextcloud-vue's CnRelatedObjectsWidget, which is not OpenRegister code; OpenRegister's half, the `url` stamped on each related record, is the subject of the scenarios above, and a test of `resolveItemHref` belongs in nextcloud-vue}

#### Scenario: Widget falls back when `url` is absent
- **WHEN** OpenRegister returns a related record with no `url` field (e.g. a note)
- **THEN** the widget renders the item non-navigating or uses its existing per-app fallback, and no error occurs
- @e2e exclude {the fallback is nextcloud-vue's CnRelatedObjectsWidget behaviour, not OpenRegister code; a test of `resolveItemHref` without a `url` belongs in nextcloud-vue}
