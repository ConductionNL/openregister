---
status: done
retrofit_extensions:
  - REQ-001
  - REQ-002
  - REQ-003
  - REQ-004
  - REQ-005
---

# Mail Sidebar

## Purpose


Provide a sidebar panel inside the Nextcloud Mail app that displays OpenRegister objects related to the currently viewed email. This enables case handlers to see at a glance which cases, applications, or records are associated with an email -- and to create new associations -- without leaving the Mail app. The integration builds on the `openregister_email_links` table and `EmailService` established by the nextcloud-entity-relations spec.

**Standards**: Nextcloud App Framework (script injection via `OCP\Util::addScript()`), REST API conventions (JSON responses, standard HTTP status codes), WCAG AA accessibility
**Cross-references**: [nextcloud-entity-relations](../../../specs/nextcloud-entity-relations/spec.md), [object-interactions](../../../specs/object-interactions/spec.md), [deep-link-registry](../../../specs/deep-link-registry/spec.md)

---

## Requirements

### Requirement: Reverse-lookup API to find objects by mail message ID

The system SHALL provide a REST endpoint that accepts a Nextcloud Mail account ID and message ID, queries the `openregister_email_links` table, and returns all OpenRegister objects linked to that specific email message. For each linked object, the response MUST include the object's UUID, register ID, schema ID, title (derived from the object's data using the schema's title property), and the link metadata (who linked it and when).

#### Rationale

The existing `EmailsController` provides forward lookups (object -> emails). The sidebar needs the reverse: email -> objects. This endpoint is the primary data source for the sidebar's "Linked Objects" section.

#### Scenario: Find objects linked to a specific email
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** email with account ID 1 and message ID 42 is linked to objects `abc-123` and `def-456` in the `openregister_email_links` table
- **WHEN** a GET request is sent to `/api/emails/by-message/1/42`
- **THEN** the response MUST return HTTP 200 with JSON:
  ```json
  {
    "results": [
      {
        "linkId": 1,
        "objectUuid": "abc-123",
        "registerId": 1,
        "registerTitle": "Vergunningen",
        "schemaId": 3,
        "schemaTitle": "Omgevingsvergunning",
        "objectTitle": "OV-2026-0042",
        "linkedBy": "behandelaar-1",
        "linkedAt": "2026-03-20T14:30:00+00:00"
      },
      {
        "linkId": 2,
        "objectUuid": "def-456",
        "registerId": 1,
        "registerTitle": "Vergunningen",
        "schemaId": 3,
        "schemaTitle": "Omgevingsvergunning",
        "objectTitle": "OV-2026-0043",
        "linkedBy": "admin",
        "linkedAt": "2026-03-21T09:15:00+00:00"
      }
    ],
    "total": 2
  }
  ```
- **AND** each result MUST include `registerTitle` and `schemaTitle` resolved from the Register and Schema entities

#### Scenario: No objects linked to this email
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** email with account ID 1 and message ID 99 has no entries in `openregister_email_links`
- **WHEN** a GET request is sent to `/api/emails/by-message/1/99`
- **THEN** the response MUST return HTTP 200 with `{"results": [], "total": 0}`

#### Scenario: Invalid account ID or message ID
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a GET request with non-numeric account or message ID
- **WHEN** the request is processed
- **THEN** the response MUST return HTTP 400 with `{"error": "Invalid account ID or message ID"}`

#### Scenario: A non-admin reads the links of mail in their own Mail account
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a user who is not an administrator owns Mail account 1, and message `1/42` is linked (`_mail`) to object `abc-123`, which they may read, and to object `def-456`, which they may not read
- **WHEN** they send a GET request to `/api/linked/mail/1/42`
- **THEN** the account's owner MUST be checked against the session user BEFORE anything is looked up
- **AND** every object MUST be resolved under the caller's RBAC and multitenancy before it is returned, so the response lists `abc-123` and leaves out `def-456`
- **AND** register, schema and organisation rows MUST be left out for a non-admin

#### Scenario: A non-admin asks for mail in somebody else's Mail account
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** Mail account 2 belongs to another user
- **WHEN** a non-admin sends a GET request to `/api/linked/mail/2/42`, or names no account (`/api/linked/mail/x`)
- **THEN** the response MUST be HTTP 403 and nothing MUST be looked up

#### Scenario: A non-admin asks for a type other than mail
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a non-admin sends a GET request to `/api/linked/deck/7`
- **THEN** the response MUST be HTTP 403 (admin only, unchanged)

#### Scenario: An administrator's reverse lookup is unchanged
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an administrator sends a GET request to `/api/linked/{type}/{entityId}`
- **THEN** the full reverse lookup MUST be returned as before

---

### Requirement: Sender-based object discovery API

The system SHALL provide a REST endpoint that accepts a sender email address and returns all OpenRegister objects that have ANY linked email from that sender. This enables the sidebar's "Other cases from this sender" discovery section. The results MUST be distinct by object UUID (no duplicates if multiple emails from the same sender are linked to the same object) and MUST include a count of how many emails from that sender are linked to each object.

#### Rationale

Case handlers need context beyond the current email. Knowing that the sender has 3 other open cases helps prioritize and cross-reference. This query leverages the `sender` column in `openregister_email_links`.

#### Scenario: Discover objects by sender email
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** sender `burger@test.local` has emails linked to objects `abc-123` (2 emails), `ghi-789` (1 email)
- **WHEN** a GET request is sent to `/api/emails/by-sender?sender=burger@test.local`
- **THEN** the response MUST return HTTP 200 with:
  ```json
  {
    "results": [
      {
        "objectUuid": "abc-123",
        "registerId": 1,
        "registerTitle": "Vergunningen",
        "schemaId": 3,
        "schemaTitle": "Omgevingsvergunning",
        "objectTitle": "OV-2026-0042",
        "linkedEmailCount": 2
      },
      {
        "objectUuid": "ghi-789",
        "registerId": 2,
        "registerTitle": "Meldingen",
        "schemaId": 5,
        "schemaTitle": "Melding",
        "objectTitle": "ML-2026-0015",
        "linkedEmailCount": 1
      }
    ],
    "total": 2
  }
  ```
- **AND** results MUST be ordered by `linkedEmailCount` descending (most-linked first)

#### Scenario: No objects found for sender
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** sender `unknown@example.com` has no linked emails in any object
- **WHEN** a GET request is sent to `/api/emails/by-sender?sender=unknown@example.com`
- **THEN** the response MUST return HTTP 200 with `{"results": [], "total": 0}`

#### Scenario: Missing sender parameter
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a GET request to `/api/emails/by-sender` without the `sender` query parameter
- **WHEN** the request is processed
- **THEN** the response MUST return HTTP 400 with `{"error": "The sender parameter is required"}`

#### Scenario: Sender discovery excludes current email's linked objects
- **GIVEN** the sidebar makes both a by-message and by-sender call
- **WHEN** the frontend renders the results
- **THEN** objects already shown in the "Linked Objects" section (from by-message) MUST be excluded from the "Other cases from this sender" section
- **AND** this filtering happens client-side to keep the API stateless

---

### Requirement: Quick-link endpoint for sidebar use

The system SHALL provide a POST endpoint that creates an email-object link with minimal input, designed for use from the Mail sidebar where the mail context (account ID, message ID, subject, sender, date) is already known. The endpoint MUST accept all required fields in one call and return the created link with resolved object metadata.

#### Rationale

The existing `POST /api/objects/{register}/{schema}/{id}/emails` endpoint requires knowing the register, schema, and object ID upfront and navigates from the object side. The sidebar needs to link from the email side -- the user sees the email and picks an object to link. The quick-link endpoint inverts the flow.

#### Scenario: Quick-link an email to an object from the sidebar
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an authenticated user viewing email (accountId: 1, messageId: 42, subject: "Aanvraag vergunning", sender: "burger@test.local", date: "2026-03-20T10:00:00Z")
- **WHEN** a POST request is sent to `/api/emails/quick-link` with body:
  ```json
  {
    "mailAccountId": 1,
    "mailMessageId": 42,
    "mailMessageUid": "1234",
    "subject": "Aanvraag vergunning",
    "sender": "burger@test.local",
    "date": "2026-03-20T10:00:00Z",
    "objectUuid": "abc-123",
    "registerId": 1
  }
  ```
- **THEN** a record MUST be created in `openregister_email_links`
- **AND** the `linkedBy` field MUST be set to the current authenticated user
- **AND** the response MUST return HTTP 201 with the created link including resolved `objectTitle`, `registerTitle`, `schemaTitle`

#### Scenario: Quick-link with non-existent object
@e2e exclude the 404 answer of the quick-link API for an unknown uuid; the sidebar only offers existing objects, so no page path sends one
- **GIVEN** a POST with `objectUuid: "nonexistent-uuid"`
- **WHEN** the system validates the object
- **THEN** the response MUST return HTTP 404 with `{"error": "Object not found"}`

#### Scenario: Quick-link duplicate prevention
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** email (accountId: 1, messageId: 42) is already linked to object `abc-123`
- **WHEN** a POST request tries to create the same link
- **THEN** the response MUST return HTTP 409 with `{"error": "Email already linked to this object"}`

---

### Requirement: Mail app script injection via event listener

The system SHALL register a PHP event listener that injects the OpenRegister mail sidebar JavaScript bundle into the Nextcloud Mail app page. The injection MUST only occur when: (1) the Mail app is installed and enabled for the current user, (2) the user has access to at least one OpenRegister register, and (3) the current page is the Mail app. The script MUST be loaded as a separate webpack entry point to avoid bloating the main OpenRegister bundle.

#### Rationale

Nextcloud's `OCP\Util::addScript()` is the standard mechanism for cross-app script injection. By listening to the Mail app's template rendering event, we ensure the script is only loaded when relevant.

#### Scenario: Script is injected when Mail app is active
- **GIVEN** a user with OpenRegister access opens the Nextcloud Mail app
- **WHEN** the Mail app's `BeforeTemplateRenderedEvent` fires
- **THEN** `OCP\Util::addScript('openregister', 'openregister-mail-sidebar')` MUST be called
- **AND** the script MUST create a container element and mount the Vue sidebar component
- **AND** the script MUST NOT interfere with the Mail app's existing functionality

#### Scenario: Script is NOT injected when Mail app is not installed
- **GIVEN** the Nextcloud Mail app is not installed
- **WHEN** the user navigates to any page
- **THEN** no mail sidebar script MUST be registered or loaded
- **AND** no errors MUST appear in the server log related to the mail sidebar
- @e2e exclude the CI stack always has the Mail app, so a browser cannot open an instance without it; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Listener\MailAppScriptListenerTest::testIgnoresWhenMailAppNotEnabled (with Mail not enabled for the user, no register is looked up, nothing is injected and no debug, warning or error line is logged)

#### Scenario: Script is NOT injected for users without OpenRegister access
- **GIVEN** a user who has no access to any OpenRegister registers
- **WHEN** the user opens the Mail app
- **THEN** the mail sidebar script MUST NOT be injected
- **AND** no OpenRegister UI elements MUST appear in the Mail app
- @e2e exclude a listener decision with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Listener\MailAppScriptListenerTest::testIgnoresWhenUserHasNoRegisters (a Mail user who can reach no register gets no injection and no injection log line) and ::testARegisterLookupThatFailsIsAWarningAndInjectsNothing

---

### Requirement: Sidebar panel UI with linked objects display

The system SHALL render a collapsible sidebar panel on the right side of the Mail app's message detail view. The panel MUST display two sections: (1) "Linked Objects" showing objects explicitly linked to the current email, and (2) "Related Cases" showing objects discovered via sender email address. Each object MUST be displayed as a card with the object title, schema name, register name, and a deep link to the object in OpenRegister.

#### Rationale

Case handlers need quick, scannable access to case context while reading emails. A sidebar panel is the least disruptive UI pattern -- it does not obscure the email content and can be collapsed when not needed.

#### Scenario: Sidebar shows linked objects for current email
- **GIVEN** the user is viewing email (accountId: 1, messageId: 42) which is linked to 2 objects
- **WHEN** the sidebar loads
- **THEN** the "Linked Objects" section MUST display 2 object cards
- **AND** each card MUST show: object title, schema name (e.g., "Omgevingsvergunning"), register name (e.g., "Vergunningen")
- **AND** each card MUST have a clickable link that navigates to `/apps/openregister/registers/{registerId}/{schemaId}/{objectUuid}` in a new tab

#### Scenario: Sidebar shows related cases from same sender
- **GIVEN** the current email is from `burger@test.local` who has emails linked to 3 objects (1 of which is already linked to the current email)
- **WHEN** the sidebar loads
- **THEN** the "Related Cases" section MUST display 2 object cards (excluding the one already shown in "Linked Objects")
- **AND** each card MUST show: object title, schema name, register name, and a badge showing "N emails" (how many emails from this sender are linked)

#### Scenario: Sidebar is collapsible
- **GIVEN** the sidebar panel is visible
- **WHEN** the user clicks the collapse toggle button
- **THEN** the panel MUST animate to a narrow tab (40px wide) showing only the OpenRegister icon
- **AND** clicking the tab MUST re-expand the panel
- **AND** the collapsed/expanded state MUST persist in `localStorage` across page reloads

#### Scenario: Sidebar shows empty state when no links exist
- **GIVEN** the current email has no linked objects and the sender has no linked emails anywhere
- **WHEN** the sidebar loads
- **THEN** the "Linked Objects" section MUST show: "No objects linked to this email"
- **AND** the "Related Cases" section MUST show: "No related cases found for this sender"
- **AND** a prominent "Link to Object" button MUST be visible

#### Scenario: Sidebar handles email navigation
- **GIVEN** the sidebar is showing objects for email (messageId: 42)
- **WHEN** the user clicks on a different email (messageId: 43) in the Mail app
- **THEN** the sidebar MUST detect the URL change within 300ms
- **AND** the sidebar MUST show a loading state while fetching new data
- **AND** the sidebar MUST display objects linked to the new email (messageId: 43)
- **AND** the previous results MUST be cached so returning to email 42 is instant

---

### Requirement: Link and unlink actions from the sidebar

> **SUPERSEDED by REQ-001 (Three-tab sidebar layout), below.** The heading and
> its scenarios are kept so existing `@spec` anchors continue to resolve, but the
> modal-dialog design described here is NOT what ships.
>
> REQ-001 states that the Link tab "replaces the inline 'Link to Object' button".
> That replacement happened in the code — the live affordance is the **Connect**
> tab (`ActionsTab.vue`), which searches per schema and links on selection — but
> this requirement was never marked superseded, so both designs read as current.
> The modal it describes (`LinkObjectDialog.vue`) existed, was specced, unit-
> tested and documented, and **was never mounted by anything**: it had zero
> imports in the entire repository. It has now been removed.
>
> The one capability the modal had that the Connect tab does not is search
> across *all* registers and schemas at once (`GET /api/objects?_search=`)
> rather than within one configured schema at a time
> (`GET /api/objects/{register}/{schema}?_search=`). That difference is a
> property of the superseded design, not a feature that was lost in use — no
> user could reach it. If cross-register linking is wanted, it belongs in the
> Connect tab as a new requirement, not in a resurrected modal.

The system SHALL provide UI actions in the sidebar to link and unlink objects from the current email. Linking opens a search dialog where the user can find objects by title, UUID, or schema. Unlinking removes the association after confirmation.

#### Rationale

The sidebar is the natural place to manage email-object associations. Without link/unlink actions, users would need to navigate to OpenRegister to manage links, defeating the purpose of the sidebar integration.

#### Scenario: Link an object to the current email via search
- **GIVEN** the user clicks "Link to Object" in the sidebar
- **WHEN** the link dialog opens
- **THEN** the dialog MUST show a search input with placeholder "Search by title or UUID..."
- **AND** as the user types, results MUST appear after 300ms debounce
- **AND** each result MUST show: object title, schema name, register name
- **AND** objects already linked to this email MUST be marked with a "Already linked" badge and be non-selectable

#### Scenario: Confirm linking an object
- **GIVEN** the user has selected object "OV-2026-0042" in the link dialog
- **WHEN** the user clicks "Link"
- **THEN** a POST request MUST be sent to `/api/emails/quick-link` with the current email's metadata and the selected object's UUID
- **AND** on success, the dialog MUST close and the linked object MUST appear in the "Linked Objects" section
- **AND** a Nextcloud toast notification MUST show "Object linked successfully" / "Object succesvol gekoppeld"

#### Scenario: Unlink an object from the current email
- **GIVEN** object "OV-2026-0042" is linked to the current email (linkId: 7)
- **WHEN** the user clicks the unlink (X) button on the object card
- **THEN** a confirmation dialog MUST appear: "Remove link between this email and OV-2026-0042?" / "Koppeling tussen deze e-mail en OV-2026-0042 verwijderen?"
- **AND** on confirmation, a DELETE request MUST be sent to `/api/objects/{register}/{schema}/{objectUuid}/emails/7`
- **AND** the object card MUST be removed from the "Linked Objects" section
- **AND** if the object has other emails from the same sender linked, it MUST appear in the "Related Cases" section

#### Scenario: Link dialog search returns no results
- **GIVEN** the user types "nonexistent-case-99" in the search input
- **WHEN** the debounced search completes
- **THEN** the dialog MUST show "No objects found" / "Geen objecten gevonden"
- **AND** a hint MUST appear: "Try searching by UUID or with different keywords" / "Probeer te zoeken op UUID of met andere zoektermen"

---

### Requirement: Email URL observation for automatic context switching

The system SHALL implement a URL observer that monitors the Nextcloud Mail app's route changes to detect when the user switches between emails. The observer MUST extract the mail account ID and message ID from the URL hash and trigger sidebar data refresh. The observer MUST handle all Mail app URL patterns including inbox, sent, drafts, and custom folders.

#### Rationale

The Mail app is a single-page application with client-side routing. The sidebar cannot rely on page reloads to detect navigation -- it must observe route changes programmatically. URL observation is more reliable and less invasive than DOM mutation observation or intercepting the Mail app's internal event bus.

#### Scenario: Detect email selection from inbox URL
- **GIVEN** the Mail app URL changes to `#/accounts/1/folders/INBOX/messages/42`
- **WHEN** the URL observer processes the change
- **THEN** it MUST extract `accountId: 1` and `messageId: 42`
- **AND** trigger a sidebar data refresh for that account/message combination
- **AND** the refresh MUST be debounced (300ms) to avoid rapid-fire requests during quick navigation
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/composables/useMailObserver.spec.js 'reads #/accounts/1/folders/INBOX/messages/42 as account 1, message 42 and calls back once, 300 ms after the last change' (nothing at 299 ms, one call back at 300 ms) and src/mail-sidebar/MailSidebar.spec.js 'passes the observed ids to its sections' (the refresh reaches the sections)}

#### Scenario: Detect email selection from custom folder
- **GIVEN** the Mail app URL changes to `#/accounts/2/folders/Archief/messages/108`
- **WHEN** the URL observer processes the change
- **THEN** it MUST extract `accountId: 2` and `messageId: 108`
- **AND** trigger a sidebar data refresh
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/composables/useMailObserver.spec.js 'reads #/accounts/2/folders/Archief/messages/108 as account 2, message 108 and calls back once, 300 ms after the last change'}

#### Scenario: Handle URL without message selection (folder view)
- **GIVEN** the Mail app URL changes to `#/accounts/1/folders/INBOX` (no message selected)
- **WHEN** the URL observer processes the change
- **THEN** the sidebar MUST clear the current results
- **AND** show a placeholder: "Select an email to see linked objects" / "Selecteer een e-mail om gekoppelde objecten te zien"

#### Scenario: Handle compose/settings URLs
- **GIVEN** the Mail app URL changes to `#/compose` or `#/settings`
- **WHEN** the URL observer processes the change
- **THEN** the sidebar MUST collapse or hide (no email context available)
- **AND** no API calls MUST be made

#### Scenario: Cache results for previously viewed emails
- **GIVEN** the user viewed email (messageId: 42) and then navigated to email (messageId: 43)
- **WHEN** the user navigates back to email (messageId: 42)
- **THEN** the sidebar MUST immediately display the cached results for messageId 42
- **AND** a background refresh MUST be triggered to check for updates
- **AND** if the background refresh returns different data, the UI MUST update seamlessly

---

### Requirement: A connected item takes a note, a task or a Deck card from the mail

Each item the open mail is connected to SHALL offer three actions under its status: Add note, Add task and Add card. Each SHALL open a dialog that writes through the object's own endpoints (`notes`, `tasks`, `deck/new`) and SHALL carry the mail it came from: its subject and the absolute address that opens it in Mail. A note SHALL take the text with the subject and address under it; a task SHALL take a title (the mail's subject by default), an optional due date, and the subject and address as its description; a card SHALL take a title, a Deck board and list the person can use (the board and list last used for that kind of item picked), an optional due date, and the mail as a link in its description. A successful write SHALL say "Added to {title}"; a failed one SHALL say "Could not add to {title}" and keep the dialog open.

#### Scenario: a task with a due date from a mail
- **GIVEN** a mail from Koepel Digitale Gemeenten connected to the policy note case MVZ-2026-4021
- **WHEN** the person picks Add task, enters "Hanna Veldkamp antwoorden over de startbijdrage" and 4 December, and confirms
- **THEN** the case has a task with that title and due date whose description names the mail and the address that opens it
- @e2e exclude {a request contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/connectedItemActions.spec.js 'writes a task with its due date and the mail as description' (POST to the object's tasks route with summary, due and the subject plus open-in-Mail address as description) and 'names the mail by subject and address', with phpunit:Controller\TasksControllerTest::testCreateSuccess (the tasks route creates the task, 201)}

#### Scenario: a Deck card from a mail
- **GIVEN** the same mail and a Deck board "Wet digitale toegang overheid" with a list Binnengekomen
- **WHEN** the person picks Add card and confirms with that board and list
- **THEN** the card is on Binnengekomen, linked to the case, with the mail as a link in its description
- @e2e exclude {a request contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/connectedItemActions.spec.js 'creates a card on the chosen board and list, linking the mail' (POST to deck/new with boardId, stackId, title and the mail as a Markdown link in the description), with phpunit:Controller\DeckControllerCharacterisationTest::testCreatePassesTheObjectItsRegisterAndTheBody (the card is created for the routed object)}

### Requirement: The Mail panel reads only the schemas linked to mail

The panel SHALL learn which schemas it offers by asking the schema list for `linkedType=mail` (`GET /api/v1/schemas?linkedType=mail`), which the server SHALL answer with only the schemas whose `configuration.linkedTypes` holds `mail`, the page parameters applying to those. It SHALL then ask the register list for just the registers holding those schemas (`GET /api/v1/registers?schema[]=<id>`), which the server SHALL answer with only the registers whose schema list holds one of the given ids. With no mail-linked schema the panel SHALL read no register. A Mail page SHALL therefore not download every schema and register of the instance.

#### Scenario: an instance with many schemas, two linked to mail
- **GIVEN** 297 schemas, of which Leads (register Sales) and Notes (register Office) list `mail` among their linked types
- **WHEN** a person opens a mail and the panel loads
- **THEN** the schema read answers Leads and Notes only, and the register read asks for those two schemas and answers Sales and Office only
- @e2e exclude {an HTTP and component contract the Mail page has no CI stack for; asserted by phpunit:Controller\SchemasControllerLinkedTypeListTest::testOnlyTheSchemasLinkedToTheTypeAreAnswered (linkedType=mail answers only the schemas whose linkedTypes hold mail) and Controller\RegistersControllerIndexGoldenTest::testIndexMatchesTheRecording case 'only the registers holding a schema' (schema[] answers only the registers holding it), and by jest:src/mail-sidebar/components/ActionsTab.spec.js 'asks the schema list for the mail-linked schemas only' (linkedType mail on the one schema read), 'offers only schemas that link to mail, in one row, and reads no object before a search' (Leads and Notes) and 'reads only the registers that hold the mail-linked schemas' (one register read with schema [5, 6])}

#### Scenario: no schema linked to mail
- **GIVEN** no schema lists `mail` among its linked types
- **WHEN** the panel loads
- **THEN** it reads the (empty) mail-linked schema list and no register, and says there is nothing set up to connect the mail to
- @e2e exclude {a component contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/components/ActionsTab.spec.js 'reads the empty mail-linked list, no register, and says there is nothing to connect to' (one schema read, zero register reads, the nothing-set-up text) and 'reads no register when no schema is linked to mail', with phpunit:Controller\SchemasControllerLinkedTypeListTest::testATypeNoSchemaListsAnswersNothing (the server answers an empty list)}

### Requirement: Webpack entry point for mail sidebar bundle

The system SHALL build the mail sidebar as a separate webpack entry point (`mail-sidebar`) that produces an independent JavaScript bundle. This bundle MUST NOT import or depend on the main OpenRegister application bundle. It MUST only include the Vue components, composables, and API utilities needed for the sidebar panel.

#### Rationale

Loading the entire OpenRegister frontend bundle (with all views, stores, and dependencies) into the Mail app would be wasteful and could cause conflicts. A separate entry point ensures minimal bundle size and isolation.

#### Scenario: Separate webpack entry point
- **GIVEN** the webpack configuration has a `mail-sidebar` entry point at `src/mail-sidebar.js`
- **WHEN** `npm run build` is executed
- **THEN** a separate bundle `js/openregister-mail-sidebar.js` MUST be produced
- **AND** the bundle size MUST be less than 100KB gzipped (excluding Vue runtime shared with Nextcloud)
- **AND** the bundle MUST NOT include any OpenRegister store modules, router configuration, or view components from the main app

#### Scenario: Bundle uses Nextcloud's shared Vue instance
- **GIVEN** the Mail app page already has Vue loaded via Nextcloud's runtime
- **WHEN** the mail sidebar bundle loads
- **THEN** it MUST use the externalized Vue (from webpack externals) rather than bundling its own
- **AND** it MUST use Nextcloud's shared axios instance for API calls (`@nextcloud/axios`)

---

### Requirement: i18n support for Dutch and English

The system SHALL provide all user-facing strings in the sidebar in both Dutch (nl) and English (en), using Nextcloud's standard translation mechanism (`@nextcloud/l10n`). The sidebar MUST follow the user's Nextcloud language preference.

#### Rationale

All Conduction apps require Dutch and English as minimum languages (per i18n requirement in project.md). Government users in the Netherlands primarily use Dutch.

#### Key translatable strings

| English | Dutch |
|---------|-------|
| Linked Objects | Gekoppelde objecten |
| Related Cases | Gerelateerde zaken |
| No objects linked to this email | Geen objecten gekoppeld aan deze e-mail |
| No related cases found for this sender | Geen gerelateerde zaken gevonden voor deze afzender |
| Link to Object | Koppelen aan object |
| Search by title or UUID... | Zoeken op titel of UUID... |
| Already linked | Al gekoppeld |
| Link | Koppelen |
| Cancel | Annuleren |
| Object linked successfully | Object succesvol gekoppeld |
| Remove link? | Koppeling verwijderen? |
| Remove link between this email and {title}? | Koppeling tussen deze e-mail en {title} verwijderen? |
| Remove | Verwijderen |
| Select an email to see linked objects | Selecteer een e-mail om gekoppelde objecten te zien |
| N emails | N e-mails |
| Open in OpenRegister | Openen in OpenRegister |

#### Scenario: Sidebar renders in Dutch for Dutch user
- **GIVEN** a user whose Nextcloud language is set to `nl`
- **WHEN** the sidebar loads
- **THEN** all labels, buttons, placeholders, and messages MUST be displayed in Dutch
- **AND** the `t('openregister', ...)` function MUST be used for all translatable strings

#### Scenario: Sidebar renders in English for English user
- **GIVEN** a user whose Nextcloud language is set to `en`
- **WHEN** the sidebar loads
- **THEN** all labels, buttons, placeholders, and messages MUST be displayed in English

---

### Requirement: Accessibility compliance (WCAG AA)

The sidebar panel MUST meet WCAG AA accessibility standards. All interactive elements MUST be keyboard-navigable, have visible focus indicators, and include appropriate ARIA labels. Color contrast MUST meet 4.5:1 for normal text and 3:1 for large text.

#### Scenario: Keyboard navigation through sidebar
- **GIVEN** the sidebar is visible and has linked objects
- **WHEN** the user presses Tab
- **THEN** focus MUST move through: collapse toggle -> first object card link -> first object unlink button -> second object card link -> ... -> "Link to Object" button
- **AND** each focused element MUST have a visible focus ring (using `--color-primary` outline)

#### Scenario: Screen reader announces sidebar content
- **GIVEN** a screen reader user navigates to the sidebar
- **WHEN** the sidebar region is reached
- **THEN** it MUST be announced as "OpenRegister: Linked Objects sidebar" (via `role="complementary"` and `aria-label`)
- **AND** each object card MUST announce: "{title}, {schema} in {register}. Linked by {user} on {date}"
- **AND** the unlink button MUST announce: "Remove link to {title}"

#### Scenario: Color contrast in light and dark themes
- **GIVEN** the sidebar uses Nextcloud CSS variables for colors
- **WHEN** rendered in light theme or dark theme
- **THEN** all text MUST have at least 4.5:1 contrast ratio against its background
- **AND** the sidebar MUST NOT use hardcoded colors (CSS variables only, per NL Design System requirements)

---

### Requirement: Error handling and resilience

The sidebar MUST handle API errors, network failures, and unexpected states gracefully without breaking the Mail app experience. Errors MUST be displayed inline in the sidebar, not as modal dialogs or browser alerts.

#### Scenario: API returns 500 error
- **GIVEN** the reverse-lookup API returns HTTP 500
- **WHEN** the sidebar processes the response
- **THEN** the sidebar MUST display: "Could not load linked objects. Try again later." / "Gekoppelde objecten konden niet worden geladen. Probeer het later opnieuw."
- **AND** a "Retry" button MUST be shown
- **AND** the error MUST be logged to the browser console with the response details

#### Scenario: Network timeout
- **GIVEN** the API call takes longer than 10 seconds
- **WHEN** the timeout is reached
- **THEN** the sidebar MUST abort the request and show a timeout message
- **AND** a "Retry" button MUST be shown

#### Scenario: Mail app DOM structure changes (version mismatch)
- **GIVEN** the Mail app updates and the expected container element is not found
- **WHEN** the sidebar script attempts to mount
- **THEN** the script MUST log a warning: "Mail sidebar: could not find mount point, skipping injection"
- **AND** the script MUST NOT throw unhandled exceptions
- **AND** the Mail app MUST continue to function normally

#### Scenario: OpenRegister API is unreachable
- **GIVEN** the OpenRegister app is disabled or uninstalled while the Mail app is open
- **WHEN** the sidebar attempts an API call
- **THEN** the sidebar MUST catch the error and hide itself
- **AND** no error dialogs or broken UI elements MUST remain in the Mail app

---

### REQ-001: Three-tab sidebar layout (Objects / Link / Entities)

> **SUPERSEDED by REQ-001a (One panel drawn as the mail boards), below.** The
> tabs, the `NcAppSidebar` shell and the auto-selected tab are gone; the
> scenarios below record what was built before.

The sidebar panel SHALL render its content inside an `NcAppSidebar` with three `NcAppSidebarTab` children, in this order: (1) **Objects** — the linked-objects list previously specified, (2) **Link** — the search-and-link affordance (replaces the inline "Link to Object" button), (3) **Entities** — the entity-extraction view (see REQ-004). The active tab SHALL be controlled via `active.sync` and the Objects tab SHALL be the default on first render.

#### Rationale

The original spec described "Linked Objects" + "Related Cases" sections flowing one above the other inside a single panel. Production replaced this with three orthogonal tabs to keep the panel compact in narrow Mail-app layouts and to host the new entity surface (REQ-004) without doubling the Objects-tab scroll length. The Link tab also lets the sidebar emit a `linked` event back to `MailSidebar.vue` so the Objects tab refreshes on success without prop drilling.

#### Scenario: Default tab on sidebar mount
- **GIVEN** the sidebar mounts on a Mail-app message view
- **WHEN** `NcAppSidebar` renders
- **THEN** `activeTab` MUST be `'objects'`
- **AND** the Objects tab MUST display the `ObjectsTab` component bound to the current `accountId` + `messageId`

#### Scenario: Switching tabs
- **GIVEN** the user is on the Objects tab
- **WHEN** the user clicks the Link tab header
- **THEN** the Link tab content MUST render (`ActionsTab` component) and the Objects tab content MUST be hidden
- **AND** the `accountId` + `messageId` props MUST pass through identically to the Link tab

#### Scenario: Link flow emits refresh to Objects tab
- **GIVEN** the Link tab successfully creates an object link
- **WHEN** the `ActionsTab` emits its `linked` event
- **THEN** `MailSidebar.vue`'s `onLinked()` handler MUST call `this.$refs.objectsTab.loadObjects()`
- **AND** the Objects tab MUST refresh its linked-object list without a full reload
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/MailSidebar.spec.js 'reloads the connections after a link' (ActionsTab's linked event calls the ObjectsTab's loadObjects once)}

#### Scenario: Collapsed state hides all tabs
- **GIVEN** the user has previously collapsed the sidebar (`COLLAPSED_STORAGE_KEY = 'openregister-mail-sidebar-collapsed' = 'true'` in `localStorage`)
- **WHEN** the sidebar mounts
- **THEN** `NcAppSidebar` MUST NOT render
- **AND** a narrow toggle button MUST render in its place
- **AND** clicking the toggle MUST flip `collapsed` to `false` and persist the new value to `localStorage`
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/MailSidebar.spec.js 'starts closed when it was left closed' (with the key 'true' in localStorage no panel renders and the Connections toggle shows unpressed) and 'closes from its head and opens again from the pressed Connections button, and remembers it' (the toggle opens the panel and writes 'false')}

#### Notes
- **Spec consolidation**: this REQ supersedes the "Linked Objects + Related Cases" two-section layout described in the existing "Sidebar panel UI with linked objects display" requirement. The Related-Cases content was not implemented as its own tab — sender-based suggestions remain inside the Objects tab via `useEmailLinks.suggestedObjects`. Future work: rename / split the existing REQ to reflect the tab refactor; flagged as a follow-up.

---

### REQ-001a: One panel drawn as the mail boards

The panel SHALL follow the mail boards WpPanel, MlThreadPanel and MlLinkWorkPackage on identity.conduction.nl/screens: one column, no tabs. From top to bottom: a 48px head with a small uppercase caption ("Connections") and a close button over a hairline; the subject of the open mail; a "Connected to" group with one card per connected item (its kind, its name as a link, a remove button), each card a drop target for Mail attachments; per kind of item a label, a search field ("Number or words") with its matches as rows under it, and a "+ New {name} from this mail" row; and a "Found in this mail" row that folds out the found names, addresses and numbers (REQ-004). The panel docks at the right edge under the header, 400px wide, and Mail's content ends where it starts. There is no panel, and no reopen tab, while no email is open.

#### Scenario: Panel for an open mail with one connection
- **GIVEN** an open mail connected to one case
- **WHEN** the panel renders
- **THEN** it MUST show the caption head, the mail's subject, a "Connected to" card for the case, the search field and "+ New ... from this mail" row per kind, and the folded "Found in this mail" row
- **AND** dropping an attachment on the case card MUST add it to the case

#### Scenario: Panel for a mail without connections
- **GIVEN** an open mail connected to nothing
- **WHEN** the panel renders
- **THEN** the "Connected to" group MUST NOT render, and the search fields MUST follow the subject directly

#### Scenario: No mail open
- **GIVEN** the inbox with no mail open
- **WHEN** the page renders
- **THEN** the panel root MUST carry `or-mail-sidebar-root--idle` and neither the panel nor its reopen tab MUST show

#### Scenario: Subject unavailable
- **GIVEN** Mail does not answer `GET /apps/mail/api/messages/{id}`
- **WHEN** the panel renders
- **THEN** the subject MUST be left out and the rest of the panel MUST render
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/MailSidebar.spec.js 'leaves the subject out when Mail does not answer' (no subject line; caption, Link section, connections and the Found row still render)}

---

### REQ-001b: An app's own create dialog for its schema

An app that owns a schema MAY replace the panel's generic "New … from this mail" form with its own create dialog. It offers the dialog by pushing `{ register, schema, open }` (optionally with `title`, the schema's name in the reader's language, see REQ-001c) onto `window.OCA.OpenRegister.mailCreateDialogs` from a script it loads on Mail's page; `register` and `schema` are slugs or ids, and the order in which the app's script and the panel load does not matter. `open(context)` SHALL show the app's dialog and resolve with the created object, or with null when the person cancels. The context carries `initialData` (the schema's `mailObjectTemplate` filled from the open mail), the `register` and `schema` objects, and `mail` (`{ accountId, messageId }`). The panel then connects the mail to the created object exactly as after its own form. Without an offered dialog for the schema, the panel keeps its generic form.

#### Scenario: An app offers its own dialog
- **GIVEN** an app has pushed a create dialog for register `dossiq` and schema `case`
- **WHEN** the person presses "+ New case from this mail"
- **THEN** the app's `open` MUST be called with the filled template, and the generic dialog MUST NOT open
- **AND** when `open` resolves with an object, the panel MUST connect the mail to it
- @e2e exclude {a component contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/components/ActionsTab.spec.js 'opens the dialog the schema's app offers with the filled template, and connects what it created' (open called once with the filled template, the generic dialog stays shut, the created object is connected)}

#### Scenario: The app's dialog is cancelled or fails
- **GIVEN** an offered dialog whose `open` resolves with null, or rejects
- **WHEN** the person presses "+ New case from this mail"
- **THEN** nothing MUST be connected, and a rejection MUST be reported as a failed create
- @e2e exclude {a component contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/components/ActionsTab.spec.js 'connects nothing when the app's dialog is cancelled, and reports one that fails' (null connects nothing; a rejection shows the failed-create error and connects nothing)}

#### Scenario: No app offers a dialog
- **GIVEN** no entry for the schema
- **WHEN** the person presses "+ New … from this mail"
- **THEN** the panel's generic create dialog MUST open as before
- @e2e exclude {a component contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/components/ActionsTab.spec.js 'prefills the dialog from the template and the email' (without an offered entry the generic CreateConnectedObjectDialog opens, filled)}

---

### REQ-001c: The Link tab names its sections in the reader's language, the offered schemas first

Each section of the Link tab SHALL be titled with the schema's name in the reader's language, first match wins: the `title` an app gave its offered create dialog (REQ-001b; the app translates it), then the schema's `configuration.titles` map (`{ "<language>": "<name>" }`, as a property's `titles` modifier) in the page language and then that language's base (`nl` for `nl_NL`), then the stored `title`. The same name, in sentence case, is used inside the tab's sentences ("New zaak from this mail") unless the schema sets `mailObjectName`. The schemas an app offers a create dialog for SHALL come first, the others after them in their own order.

#### Scenario: A Dutch reader sees the case section first, as "Zaak"
- **GIVEN** a Dutch UI, mail-linked schemas `ActionItem`, `Lead`, `Case` in that order, and dossiq offers a create dialog for `case` with title `Zaak`
- **WHEN** the person opens the Link tab
- **THEN** the first section MUST be titled `Zaak`, followed by the other schemas in their order
- **AND** its create button MUST read "+ New zaak from this mail" in the reader's language ("+ Nieuwe zaak vanuit deze e-mail"), not the stored title

#### Scenario: A schema translates its own title
- **GIVEN** a schema `Lead` with `configuration.titles` `{ "nl": "Verkoopkans" }` and no offered dialog
- **WHEN** a reader with language `nl_NL` opens the Link tab
- **THEN** its section MUST be titled `Verkoopkans`; a reader in a language the map lacks MUST see `Lead`
- @e2e exclude {a component contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar/schemaTitles.spec.js 'reads configuration.titles in the reader language', 'falls back from a regional tag to its base language' (nl_NL reads nl) and 'keeps the stored title without a translation'}

---

### REQ-002: Path-based Mail-app URL routing (Mail 5.x+)

The URL observer SHALL parse both legacy hash-based Mail-app URLs (`#/accounts/{accountId}/folders/{folder}/messages/{messageId}`) and path-based Mail 5.x URLs (`/apps/mail/box/{boxId}/thread/{threadId}` and `/apps/mail/box/{boxId}`). For path-based URLs the `boxId` segment MAY be numeric (mailbox id) or alphabetic (e.g. `priority`, `starred`). The observer SHALL extract `accountId`, `messageId`, and an `isMessageView` flag and SHALL trigger a debounced refresh on change.

#### Rationale

The original "Email URL observation for automatic context switching" REQ covered only hash-based routing. Nextcloud Mail 5.x switched to Vue Router history mode with pushState — neither `hashchange` nor `popstate` fires on pushState navigation, so the observer also runs a 500ms polling interval. The path-based pattern is the only one used by current Mail releases.

#### Scenario: Parse path-based URL with numeric mailbox
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the URL is `/apps/mail/box/2/thread/42`
- **WHEN** `parseMailUrl()` runs
- **THEN** it MUST return `{ accountId: 1, messageId: 42, sender: null }`
- **AND** `isMessageView` MUST be `true`

#### Scenario: Parse path-based URL with priority box
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the URL is `/apps/mail/box/priority/thread/6`
- **WHEN** `parseMailUrl()` runs
- **THEN** it MUST return `{ accountId: 1, messageId: 6, sender: null }`
- **AND** `isMessageView` MUST be `true`

#### Scenario: Parse path-based URL without thread (folder view)
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the URL is `/apps/mail/box/2`
- **WHEN** `parseMailUrl()` runs
- **THEN** it MUST return `{ accountId: 2, messageId: null, sender: null }`
- **AND** `isMessageView` MUST be `false`

#### Scenario: Parse legacy hash URL with message
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the URL hash is `#/accounts/1/folders/INBOX/messages/42`
- **WHEN** `parseMailUrl()` runs
- **THEN** it MUST return `{ accountId: 1, messageId: 42, sender: null }`

#### Scenario: Parse unrecognised URL
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the URL is `/apps/files/`
- **WHEN** `parseMailUrl()` runs
- **THEN** it MUST return `{ accountId: null, messageId: null, sender: null }`

#### Scenario: Detect pushState navigation via polling
- **GIVEN** the Mail app navigates from `/apps/mail/box/2/thread/42` to `/apps/mail/box/2/thread/43` via Vue Router pushState (no `hashchange`, no `popstate`)
- **WHEN** the next 500ms poll tick fires
- **THEN** the observer MUST detect the URL change
- **AND** debounce by 300ms before updating `accountId` / `messageId` refs
- **AND** invoke the `onChange` callback exactly once for the new URL
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/composables/useMailObserver.spec.js 'sees a pushState change on the 500 ms poll and calls back once after the default 300 ms' (no event fired; the poll sees the change, the call back waits 300 ms and comes exactly once, accountId and messageId follow)}

#### Notes
- **Observed bug — `accountId` fallback heuristic**: for path-based URLs the boxId is a mailbox id (or `priority` / `starred`), not an account id. The observer falls back to `accountId: 1` unconditionally. Setups with multiple Mail accounts will mis-attribute thread linkage. Tracked here as observed behavior; the right fix is to resolve mailbox → account via the Mail app's initial-state payload. Out of scope for this retrofit.

---

### REQ-003: Drag-and-drop email attachments onto linked objects

The sidebar SHALL make Mail attachment elements (DOM nodes matching `.attachment`) draggable and SHALL accept attachment drops on linked-object cards. When an attachment is dropped, the file content SHALL be fetched from the Mail download URL and uploaded to the target object via `POST /apps/openregister/api/objects/{register}/{schema}/{id}/filesMultipart`.

#### Rationale

Mail's `MessageAttachment.vue` (Mail 5.7.x and earlier) does not set `draggable=true` on its attachment elements. The sidebar runtime-patches those nodes to enable native HTML5 drag, writing a structured payload into `dataTransfer` under the MIME type `application/x-nc-mail-attachment` and also as `text/uri-list` so non-OR drop targets still work. The drop handler on the Objects-tab card then downloads the attachment with the user's session credentials and re-uploads as a multipart file. Upstream PR nextcloud/mail#10509 is expected to retire the runtime patching once native drag support lands.

#### Scenario: Patch attachment element on mount
- **GIVEN** the sidebar is mounted and the Mail app renders an `.attachment` element with `__vueParentComponent.props = { id: 'a1', fileName: 'aanvraag.pdf', mime: 'application/pdf', size: 1234, url: '...' }`
- **WHEN** `useAttachmentDrag()`'s `MutationObserver` scans the new node
- **THEN** the element MUST receive `draggable="true"` and a `__orAttachmentPatched` flag MUST be set on it
- **AND** the same element MUST NOT be patched twice on subsequent mutations
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/composables/useAttachmentDrag.spec.js 'patches attachment element and writes drag payload' (draggable true and the __orAttachmentPatched flag) and 'does not double-patch already scanned attachment', with src/mail-sidebar/composables/useAttachmentDrag.edges.spec.js 'reads Vue 3 props and defaults mime and size' (the props are read from __vueParentComponent)}

#### Scenario: Drag-start writes attachment payload
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the user starts dragging a patched `.attachment` element and the current URL contains `/apps/mail/box/2/thread/42`
- **WHEN** the `dragstart` listener fires
- **THEN** `event.dataTransfer.effectAllowed` MUST be `'copy'`
- **AND** `event.dataTransfer.setData('application/x-nc-mail-attachment', …)` MUST be called with a JSON payload containing `{ messageId: 42, attachmentId, fileName, mime, size, downloadUrl }`
- **AND** the same payload's `downloadUrl` MUST also be written as `text/uri-list` and the `fileName` as `text/plain`

#### Scenario: Drop attachment on linked-object card uploads file
- **GIVEN** the user drags an attachment payload over an object card on the Objects tab and the card has `register=1`, `schemaId=3`, `uuid='abc-123'`
- **WHEN** the `drop` event fires
- **THEN** the handler MUST fetch the attachment via `attachment.downloadUrl` with `credentials: 'same-origin'`
- **AND** wrap the response blob into a `File` named `attachment.fileName`
- **AND** POST a `multipart/form-data` body to `/apps/openregister/api/objects/1/3/abc-123/filesMultipart` with the file as `files[]`
- **AND** show a success toast `"Attachment added to {name}"` on success
- **AND** show an error toast `"Failed to add attachment to object"` on any thrown error

#### Scenario: Drop is a no-op when payload mime is missing
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a drop event without `application/x-nc-mail-attachment` data
- **WHEN** the handler runs
- **THEN** it MUST early-return without making any HTTP call

#### Scenario: Cleanup on unmount
- **GIVEN** the sidebar component is being torn down
- **WHEN** `onBeforeUnmount` fires
- **THEN** the `MutationObserver` MUST `disconnect()` and the observer reference MUST be cleared
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/composables/useAttachmentDrag.spec.js 'disconnects observer on unmount' and 'drops the observer on unmount, so a second teardown disconnects nothing' (the reference is cleared)}

#### Notes
- **Brittle coupling**: the patch logic targets the `.attachment` CSS class and `__vueParentComponent.props` (Vue 3) / `__vue__.$props` (Vue 2) — both Mail-internal. Any Mail-side refactor of `MessageAttachment.vue` can silently break the drag handle without breaking the sidebar's other features. Tracked upstream as nextcloud/mail#10509.

---

### REQ-004: Email-body entity extraction tab

The Entities tab SHALL fetch entities related to the currently viewed email from `GET /apps/openregister/api/entities?emailId={messageId}&limit=50` and SHALL group them by entity `type`. Supported types SHALL include `PERSON`, `ORGANIZATION`, `EMAIL`, `PHONE`, `LOCATION`, `ADDRESS`, `DATE`, `IBAN`, with all other types collapsing under an `Other` group. Each entity SHALL render its `value` and, if present, a confidence percentage rounded to the nearest integer.

#### Rationale

Case handlers receiving citizen emails frequently need to copy out names, addresses, phone numbers, and bank account numbers (IBAN) to start a new case or annotate an existing one. The Entities tab surfaces those values pre-extracted so the handler does not have to read the email body to find them. The tab is data-only — it does not (yet) provide one-click linking from an entity to a case.

#### Scenario: Load entities on tab mount
- **GIVEN** the Entities tab is the active tab and `messageId=42`
- **WHEN** `EntitiesTab` is created
- **THEN** `axios.get('/apps/openregister/api/entities', { params: { emailId: 42, limit: 50 }, timeout: 10000 })` MUST be called
- **AND** `loading` MUST be `true` for the duration of the call
- **AND** `entities` MUST be populated from `response.data.data` or `response.data.results` (whichever is present)

#### Scenario: Group entities by type
- **GIVEN** `entities = [{ type: 'PERSON', value: 'Jan de Vries', confidence: 0.92 }, { type: 'IBAN', value: 'NL91…', confidence: 0.99 }, { type: 'PERSON', value: 'Sara Bakker', confidence: 0.81 }]`
- **WHEN** `groupedEntities` computes
- **THEN** the result MUST be `{ PERSON: [Jan, Sara], IBAN: [NL91…] }`
- **AND** the rendered group titles MUST be `t('openregister', 'Persons')` and `t('openregister', 'IBANs')` respectively

#### Scenario: Unknown type collapses to Other
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** `entities` contains an item with `type: 'PRODUCT_CODE'` (not in the labels map)
- **WHEN** `formatType('PRODUCT_CODE')` runs
- **THEN** it MUST return the literal `'PRODUCT_CODE'` (fallthrough)
- **AND** an item with `type: null` or missing MUST be grouped under the `'unknown'` key and rendered with the `Other` label

#### Scenario: Refetch on message change
- **GIVEN** the Entities tab is open and `messageId` changes from 42 to 43
- **WHEN** the watcher fires
- **THEN** `loadEntities()` MUST run again with the new id
- **AND** stale entities from message 42 MUST NOT remain visible after the new fetch completes
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/components/EntitiesTab.extract.spec.js 'replaces the values of the previous message with those of the next one' (a second read for message 43, and only its values remain) and src/mail-sidebar/components/mailTabs.dom.golden.spec.js 'renders the found values and reloads when the message changes'}

#### Scenario: API failure shows empty state
- **GIVEN** the entities endpoint returns HTTP 500 or the request times out
- **WHEN** the `catch` block runs
- **THEN** `entities` MUST be reset to `[]`
- **AND** the error MUST be logged to the browser console with a `[EntitiesTab]` prefix
- **AND** the tab MUST render the empty-state message `"No entities detected for this email."`
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/components/EntitiesTab.extract.spec.js 'logs a failed load and shows the empty state' (entities [], '[EntitiesTab] Load failed:' logged, the 'No entities detected for this email.' text)}

#### Scenario: No messageId selected
- **GIVEN** the Entities tab is open but the Mail app has no message selected (`messageId === null`)
- **WHEN** `loadEntities()` runs
- **THEN** it MUST early-return without an HTTP call
- **AND** `entities` MUST be set to `[]`
- @e2e exclude {a component contract below the screen; asserted by jest:src/mail-sidebar/components/EntitiesTab.extract.spec.js 'clears the entities without a request when the message closes' (messageId null: no further read, entities [])}

#### Notes
- **Confidence-rendering rule**: entities without a `confidence` field do not render a percentage badge — observed in code as `v-if="entity.confidence"`. Confidence values are expected to be floats in `[0,1]`; the tab applies `Math.round(confidence * 100)` without bounds-checking. Out-of-range values would render as ">100%" — flagged as a follow-up.
- **Source endpoint contract**: `/api/entities?emailId=…` is not specified in any current spec. This REQ describes only the tab's consumer behavior; the producer endpoint needs its own spec (likely under a future `entity-extraction` capability).

---

### REQ-005: Mail-app page detection and retry-mount bootstrap

The mail-sidebar entry script SHALL detect whether the current page is a Mail-app page by probing for `document.getElementById('initial-state-mail-accounts')`. On a positive detection it SHALL mount the sidebar's Vue root directly to `document.body` with the id `openregister-mail-sidebar`. On a negative detection it SHALL retry the probe at 1-second intervals up to `MOUNT_MAX_RETRIES = 30` times before giving up silently. The script SHALL also bootstrap the Integration Registry singleton (ADR-019) at module-load time to populate `useIntegrationRegistry()` for any sub-component on the bundle.

#### Rationale

The Mail app's Vue root destroys its DOM children during route changes. Mounting the sidebar inside `#content`, `#content-vue`, or `#app-content-vue` causes the sidebar to disappear whenever Mail navigates between message and folder views. Mounting on `document.body` survives Mail re-renders. The retry loop accommodates first-page-load races where the sidebar bundle executes before the Mail app has had a chance to print its initial-state element.

#### Scenario: Mount on Mail-app page detected immediately
- **GIVEN** the bundle loads and `#initial-state-mail-accounts` is already in the DOM
- **WHEN** `mountSidebar()` runs
- **THEN** a `new Vue({ render: h => h(MailSidebar) }).$mount()` MUST execute
- **AND** the resulting `$el` MUST be assigned `id="openregister-mail-sidebar"` and appended to `document.body`
- **AND** a `[OpenRegister] Mail sidebar mounted successfully` info log MUST be emitted
- @e2e exclude {a bootstrap contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar.spec.js 'registers translations and the integration registry, then mounts on a Mail page' (the app mounts into #openregister-mail-sidebar on document.body) and 'says it mounted, on the body, once the Mail page is there' (the info line)}

#### Scenario: Idempotent on re-entry
- **GIVEN** an element with `id="openregister-mail-sidebar"` already exists on the page
- **WHEN** `tryMount()` runs again
- **THEN** the existing mount MUST be left untouched
- **AND** no second Vue instance MUST be created
- **AND** a `[OpenRegister] Sidebar already mounted` debug log MUST be emitted
- @e2e exclude {a bootstrap contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar.spec.js 'leaves an existing sidebar alone and says it is already mounted' (the existing element is untouched, no app is created, the debug line)}

#### Scenario: Retry until initial-state appears
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the bundle loads before the Mail app has rendered its initial-state element
- **WHEN** `tryMount()` checks `isMailAppPage()` and the element is absent
- **THEN** `setTimeout(tryMount, 1000)` MUST schedule a retry
- **AND** the retry counter MUST increment by 1
- **AND** mounting MUST occur on the first tick where the element is present

#### Scenario: Give up after MOUNT_MAX_RETRIES
- **GIVEN** the bundle loads on a non-Mail page (e.g. Files or Settings)
- **WHEN** 30 retries have elapsed without `#initial-state-mail-accounts` appearing
- **THEN** the script MUST stop retrying
- **AND** emit a `[OpenRegister] Not a Mail page, skipping sidebar injection` debug log
- **AND** no Vue instance MUST be created
- @e2e exclude {a bootstrap contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar.spec.js 'stops after 30 attempts on a page that is not Mail and says so' (no timer left, no app, the debug line) and 'gives up after 30 attempts'}

#### Scenario: DOMContentLoaded gating
@e2e exclude script start-up order against document.readyState; a loaded page cannot show which branch ran
- **GIVEN** `document.readyState === 'loading'`
- **WHEN** the module top-level executes
- **THEN** `mountSidebar` MUST be attached to `DOMContentLoaded` instead of being invoked immediately
- **AND** otherwise `mountSidebar()` MUST run synchronously

#### Scenario: Integration registry singleton boot
- **GIVEN** the bundle loads on a Mail-app page where the host page never invoked `ensureIntegrationRegistry()`
- **WHEN** the module top-level executes
- **THEN** `ensureIntegrationRegistry()` MUST be called once
- **AND** `useIntegrationRegistry()` MUST return a populated singleton for any sub-component (ADR-019)
- @e2e exclude {a bootstrap contract the Mail page has no CI stack for; asserted by jest:src/mail-sidebar.spec.js 'registers translations and the integration registry, then mounts on a Mail page' (ensureIntegrationRegistry is called exactly once before the mount)}

#### Notes
- **30-second cap**: the retry budget (30 × 1s = 30s) was sized empirically; a slow Mail app boot on a busy server (cold APCu, hot reload) can exceed 30s and miss the mount. Failure mode is silent — the user sees no sidebar and no console error. Flagged as a possible follow-up: bump to 60s or hook into a Mail-side ready event when one exists.
- **Bootstrap order**: `ensureIntegrationRegistry()` is intentionally invoked at module-load time (before `DOMContentLoaded`) so that `useIntegrationRegistry()` is safe for any sub-component that initialises during `setup()`. This is idempotent — calling it again from another bundle's bootstrap is a no-op.
