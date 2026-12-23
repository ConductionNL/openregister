---
status: done
---

# integration-email Specification

## Purpose
Links existing Nextcloud Mail messages to OpenRegister objects, listing them by date in a sidebar tab and caching subject, sender, and date at link time so dashboards render without live Mail API calls. The integration links and unlinks only — it never composes, sends, or modifies the underlying message. Access inherits from object RBAC plus the user's own Mail account access.

## Requirements

### Requirement: Email Provider Registration

The system SHALL ship `EmailProvider` registered as DI-tagged `IntegrationProvider` with id `email`, group `comms`, requiredApp `mail`, storage `link-table`.

#### Scenario: Provider present when Mail is installed

- **GIVEN** NC Mail app installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the result MUST include provider with `id='email'`, `group='comms'`, `storageStrategy='link-table'`
- @e2e exclude integration provider behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Integration\Providers\EmailProviderTest::testIsEnabledReturnsTrueWhenMailAvailable and phpunit:Service\Integration\Providers\EmailProviderTest::testGetIdReturnsEmail and phpunit:Service\Integration\Providers\EmailProviderTest::testGetGroupReturnsComms and phpunit:Service\Integration\Providers\EmailProviderTest::testGetStorageStrategyReturnsLinkTable and phpunit:Service\Integration\IntegrationRegistryTest::testGetEnabledFiltersDisabledProviders

#### Scenario: Provider hidden when Mail is missing

- **GIVEN** NC Mail app not installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the result MUST NOT include the email provider

---
- @e2e exclude integration provider behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Integration\Providers\EmailProviderTest::testIsEnabledReturnsFalseWhenMailUnavailable and phpunit:Service\Integration\IntegrationRegistryTest::testGetEnabledFiltersDisabledProviders

### Requirement: Sidebar Tab — List and Link

The tab SHALL list linked emails by date descending and SHALL provide a "Link existing email" affordance. The tab SHALL NOT provide compose/send.

#### Scenario: Link an existing email via picker

- **GIVEN** the tab is open and the user has Mail accounts configured
- **WHEN** the user clicks "Link existing email", selects an account and folder, and picks a message
- **THEN** the system MUST POST to `/api/objects/{register}/{schema}/{id}/email` with `{mailAccountId, mailMessageId}`
- **AND** cached subject/sender/date MUST be populated from the Mail API at link time
- **AND** the email MUST appear in the tab list without reload

#### Scenario: Unlink preserves the email

- **WHEN** the user unlinks a message
- **THEN** the link record MUST be deleted
- **AND** the Mail message MUST NOT be touched

---
- @e2e exclude integration provider behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Integration\Providers\EmailProviderTest::testDeleteDelegatesToEmailLinkService

### Requirement: Widget Across Surfaces

`CnEmailCard` SHALL render on all four surfaces. Dashboard surfaces MUST use cached columns (no per-render Mail API call); detail/single-entity surfaces MAY fetch live.

#### Scenario: Dashboard surface uses cached fields

- **GIVEN** 50 linked emails on user dashboard
- **WHEN** `CnEmailCard` renders with `surface='user-dashboard'`
- **THEN** NO Mail API calls MUST be made — only link-table data used

#### Scenario: Single-entity surface renders chip

- **GIVEN** `entityId=<mailMessageId>`
- **WHEN** `CnEmailCard` renders with `surface='single-entity'`
- **THEN** a chip with subject + sender + date MUST be rendered

---

### Requirement: Reference-Property Auto-Rendering

Schema property `referenceType: 'email'` SHALL render `CnEmailCard` at `surface='single-entity'`.

#### Scenario: Detail grid renders email reference inline

- **GIVEN** schema `{originalRequest: { type: 'string', referenceType: 'email' }}` and object with `originalRequest: 'msg-id-42'`
- **WHEN** `CnDetailGrid` renders
- **THEN** the `originalRequest` row MUST contain `CnEmailCard` with `entityId='msg-id-42'`

---

### Requirement: Permission Inheritance

`EmailProvider::requiresPermission()` SHALL return `null`. Access inherits from object RBAC + Mail app access (user sees only emails in accounts they control).

#### Scenario: Provider declares no extra permission

- **WHEN** `EmailProvider::requiresPermission()` is called
- **THEN** the system MUST return `null` so access inherits from object RBAC and Mail app access
- @e2e exclude {a provider descriptor with no screen of its own; asserted by phpunit:Service\Integration\Providers\LeafProvidersMetadataTest::testEmailProviderMetadataAndDelegation (requiresPermission() is null; mutation: a non-null default turns it red)}

### Requirement: Every linked and every sent message records its RFC Message-ID

An email link SHALL carry `rfcMessageId`, read from the message headers at
link time, and `direction` (`inbound` or `outbound`). An e-mail sent by the
dispatch leaf bound to an object SHALL create an outbound link with the
minted `Message-ID`. A one-shot job SHALL backfill `rfcMessageId` on
existing links.

#### Scenario: a sent mail is part of the thread

- **GIVEN** an object and an e-mail sent from it through the dispatch leaf
- **WHEN** the object's e-mails are listed
- **THEN** the list holds the sent message with `direction` `outbound` and its `Message-ID`
- @e2e exclude {a mail link record with no screen of its own; asserted by phpunit:Service\Notification\EmailSenderOutboundLinkTest::testAMailSentFromAnObjectIsLinkedOutboundWithItsMintedMessageId (a mail sent from an object is stored as that object's link with direction outbound and its Message-ID)}

### Requirement: A reply resolves to its object by headers before anything else

`POST /api/emails/resolve` SHALL accept `inReplyTo` and `references`, SHALL
match `inReplyTo` first and then `references` from its last entry against
`rfcMessageId`, and SHALL answer with a `state`: `threaded` with the one object
and the header that matched, `ambiguous` with the candidates when the headers
point at more than one object, or `unthreaded` when nothing matches. Nothing
SHALL be guessed, and the subject SHALL NOT be read. A user SHALL receive only
objects they may read; a link to any other object SHALL read as no link. A
granted system caller SHALL resolve across RBAC and the response SHALL say
`scope: system`.

#### Scenario: an edited subject still threads

- **GIVEN** a link with `Message-ID` `<a1@x>` on case C
- **WHEN** resolve is called with `inReplyTo: "<a1@x>"` and a subject without any tag
- **THEN** the state is `threaded`, the object is C and `matchedOn` is `In-Reply-To`
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: a chain naming two objects resolves neither

- **GIVEN** links `<a1@x>` on case C1 and `<a2@x>` on case C2
- **WHEN** resolve is called with `references: ["<a1@x>", "<a2@x>"]` and no `inReplyTo`
- **THEN** the state is `ambiguous` and C1 and C2 are the candidates
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: an object the caller may not read stays unnamed

- **GIVEN** a link `<a1@x>` on a case the caller may not read
- **WHEN** resolve is called with `inReplyTo: "<a1@x>"`
- **THEN** the state is `unthreaded` and nothing names the case
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: nothing matches, nothing breaks

- **GIVEN** headers that match no link
- **WHEN** resolve is called
- **THEN** the response is 200 with the state `unthreaded`
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

### Requirement: Collected mail files carry their thread headers (REQ-RTH-010)

`EmlParser` SHALL read `Message-ID`, `In-Reply-To` and `References` (header names case-insensitive, angle brackets stripped) into `EmlStructure`. Text extraction of an `.eml` file SHALL store them with the sent date in `openregister_mail_headers`, one row per file, replaced on re-extraction and deleted with the file's chunks.

#### Scenario: a reply's parent is recorded
<!-- @e2e exclude no screen: header extraction into openregister_mail_headers is a background text-extraction step; covered by PHPUnit EmlThreadHeadersTest::testInReplyToAndReferencesAreRead with fixture messages. -->

- **GIVEN** an `.eml` whose `In-Reply-To` is `<a1@gemeente.nl>` and whose `References` is `<a0@gemeente.nl> <a1@gemeente.nl>`
- **WHEN** it is extracted
- **THEN** its header row holds those two ids in that order

### Requirement: A message is read with the messages around it (REQ-RTH-011)

`MailThreadAssembler` SHALL assemble threads over a set of `.eml` files by `In-Reply-To` first and `References` from its last entry, and SHALL never use the subject. A parent outside the set SHALL appear as a gap naming its `Message-ID`. `GET /api/files/{fileId}/thread` SHALL return `{thread: [{fileId?, messageId, parent, sentAt, from, subject, gap}], position}` in date order, assembled over the files of the asked file's object (or its folder when it has no object), including only files the caller may read; an unreadable file SHALL appear only as a gap without its headers. The files sidebar of an `.eml` file SHALL show the thread with the asked message marked, each other message opening on click.

#### Scenario: a reviewer opens a reply and sees the conversation
- **GIVEN** five collected mails on one object forming one conversation, where the third answers the first and the subject of the fourth was edited
- **WHEN** a reviewer opens the fourth mail's sidebar
- **THEN** the "Conversation" section lists all five in date order with the fourth marked, and the fourth sits under the message it answers

#### Scenario: a missing parent is shown, not closed up

- **GIVEN** a reply whose parent was never collected
- **WHEN** its thread is assembled
- **THEN** the thread holds a gap naming the parent's `Message-ID`
- @e2e exclude {a thread assembly with no screen of its own; asserted by phpunit:Service\Mail\MailThreadAssemblerTest::testAParentOutsideTheSetIsAGap (an uncollected parent is a gap naming its Message-ID, without sender, subject or date)}

#### Scenario: an unreadable message does not leak its headers

- **GIVEN** a thread where one message sits on an object the caller may not read
- **WHEN** the caller asks for the thread
- **THEN** that message is a gap without sender, subject or date
- @e2e exclude {a thread API with no screen of its own; asserted by phpunit:Controller\MailThreadEndpointTest::testAnUnreadableMemberIsAGapWithoutHeaders (a member on an unreadable object is a gap with empty from and subject and no date, and its text never appears)}

#### Scenario: the same subject does not join two conversations

- **GIVEN** two unrelated mails titled `Re: uw verzoek` with no shared headers
- **WHEN** threads are assembled
- **THEN** they are in two threads
- @e2e exclude {a thread assembly with no screen of its own; asserted by phpunit:Service\Mail\MailThreadAssemblerTest::testEqualSubjectsWithoutHeadersStayApart (two Re: uw verzoek mails without shared headers stay in two threads)}
