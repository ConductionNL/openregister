# Tasks: contacts-leaf-cases-panel

## 1. Provider

- [x] 1.1 The reverse lookup, grouped by schema with title and status
      joined, in two classes rather than one method:
      `lib/Service/Integration/ContactCasesPanel.php` groups (pure, no
      address book and no database in sight) and
      `lib/Service/Integration/ContactCasesResolver.php` resolves each link
      into a row.
      **An object the reader may not see is COUNTED, never named, and never
      dropped.** Dropping it makes the panel say a contact is involved in two
      cases when they are involved in five, with nothing on screen to say so.
      The tally is deliberately flat rather than per schema: which register
      somebody appears in is most of what the reader was not allowed to know.
      **The reads are bounded**, because one read per link means an unbounded
      list is an unbounded number of reads to render a sidebar, and the cut is
      declared as `truncated` rather than left to look like the whole answer.
- [x] 1.2 `GET /api/integrations/contacts/search?q=` over
      `IManager::search()`, limited to readable address books.
      `ContactSearchController` + `lib/Service/Integration/ContactSearch.php`:
      name, e-mail and organisation, at least 2 characters, 25 rows, one row
      per contact UID. The manager searches only the address books registered
      for the current user. Tests `ContactSearchTest` (4).

## 2. Surfaces

- [x] 2.1 Detail surface: contact card plus the cases panel.
      The panel's endpoint is `GET /api/integrations/contacts/{contactUid}/cases`
      (`ContactCasesReader`, openregister#11781): links from the caller's own address
      books, groups headed by the schema's title, every object read with the caller's
      rights, a refused read counted and never named (`ContactCasesReaderTest`). The
      surface is nextcloud-vue's `CnContactCasesWidget` as widget type `contact-cases`
      (nextcloud-vue#2845): the record's contact via `content.contactUidPath` or a fixed
      `content.contactUid`. Live on Nextcloud 34 + PostgreSQL 16 (5 Dec): a vCard linked
      to two objects answered both under their schema title with role and deep link.
- [x] 2.2 Index surface: name search with a result list that opens the
      detail surface. Widget type `contact-search` (nextcloud-vue#2845) over
      `/api/integrations/contacts/search`, 2 characters or more, "Back to the results".
- [x] 2.3 Register both as leaf surfaces so a manifest can place them.
      Both keys self-register in the dashboard widget registry and are in
      `libraryWidgetKeys`, so a manifest declares `{ "type": "contact-search" }` or
      `{ "type": "contact-cases" }` and writes no code (`CnContactCasesWidget.spec.js`).

## 3. Tests

- [x] 3.1 Unit tests for the grouping and the bound:
      `ContactCasesPanelTest` (8) and `ContactCasesResolverTest` (7). The
      read bound is asserted by COUNTING the reads rather than by trusting
      the constant. The readable-address-book bound itself is `ContactService`'s
      existing IDOR guard (`currentUserAddressbookIds()`), which these classes
      narrow further and widen never; its own tests cover it.
- [x] 3.2 `tests/e2e/ci/contacts-leaf-cases-panel.spec.ts`: link a contact
      to two objects, open the detail surface, see both under their schema.
  > Open 5 Dec (or-06): OpenRegister places neither widget on a page of its own; the surfaces are placed by dossiq (DqContact, DqOrganisatie). The component is covered by nextcloud-vue `CnContactCasesWidget.spec.js` and the endpoint live; this e2e runs once a page declares `contact-search` or `contact-cases`.
  > 6 Dec 2026 10:15Z (live-4): re-checked, still open. dossiq ContactDetail has a widget with id `contact-cases`, but its type is `object-list` (cases filtered on `requester`), not the `contact-cases` leaf; no page declares `contact-search` or `contact-cases` as a type.
  > Done 6 Dec 2026 (helper-pipelinq-2), on petstore as the coordinator decided (6 Dec 10:12Z): petstore#104 places `contact-search` on a Contacts page. The spec creates a contact on one pet and links the same card to a second pet through the object contacts API, finds it by the partial lower-case name "leaf contact", opens it and sees `Pet (2)` with both rows, each with role and status, and "Back to the results". `1 passed`, three runs, NC 34.0.6 + PostgreSQL 16, OpenRegister main 962a513b, petstore development with #104. Skips on an instance without the placed leaf.
