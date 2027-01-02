---
status: done
---

# integration-contacts Specification

## Purpose
Links Nextcloud Contacts to OpenRegister objects with per-link roles, grouping linked contacts by role in the sidebar tab and offering reverse lookup of every object a contact is linked to. It provides the canonical person chip (avatar, name, hover details) used to render person-reference properties across Conduction apps. Access inherits from object RBAC plus Contacts address-book permissions.
## Requirements
### Requirement: Contacts Provider Registration

The system SHALL register `ContactsProvider` with id='contacts', group='core', requiredApp='contacts', storage='link-table'.

#### Scenario: Present when Contacts installed

- **GIVEN** Contacts app installed
- **WHEN** `IntegrationRegistry::getEnabled()` is called
- **THEN** the provider MUST be included

---

### Requirement: Role-Grouped Tab Display

The tab SHALL group linked contacts by role with section headers.

#### Scenario: Tab groups by role

- **GIVEN** an object with 3 contacts: Jan (role=applicant), Piet (role=handler), Klaas (no role)
- **WHEN** `CnContactsTab` renders
- **THEN** three sections MUST appear: "Applicants" (Jan), "Handlers" (Piet), "Other" (Klaas)

#### Scenario: Link-with-role workflow

- **WHEN** the user links an existing contact and selects role "advisor"
- **THEN** the link record MUST store `role='advisor'`
- **AND** the contact MUST appear under the "Advisors" section

---

### Requirement: Reverse Lookup

Clicking a contact SHALL open a flyout listing all OR objects (across all schemas the user can read) that have this contact linked.

#### Scenario: Reverse lookup returns cross-schema results

- **GIVEN** Jan is linked to object `case-1` (schema `case`) as applicant AND object `permit-7` (schema `permit`) as holder
- **WHEN** the user clicks Jan in the tab and opens reverse lookup
- **THEN** both objects MUST be listed with their schema + role annotations

---

### Requirement: Canonical Person Chip on Single-Entity Surface

`CnContactCard` at `surface='single-entity'` SHALL be the preferred rendering for schema properties of type person reference across all Conduction apps.

#### Scenario: Single-entity chip shows avatar + name + hover details

- **GIVEN** `entityId` pointing to a vCard
- **WHEN** `CnContactCard` renders with `surface='single-entity'`
- **THEN** the chip MUST include avatar (or initials fallback), display name, and hover-expanded details (email, phone)

---

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'contacts'` SHALL render the canonical person chip.

#### Scenario: Person-reference property renders via widget

- **GIVEN** schema `{assignedHandler: { type: 'string', referenceType: 'contacts' }}` and object `{assignedHandler: 'vcard-uuid-jan'}`
- **WHEN** `CnDetailGrid` renders the object
- **THEN** the row MUST contain `CnContactCard` with `entityId='vcard-uuid-jan'` and `surface='single-entity'`

---

### Requirement: Permission Inheritance

`ContactsProvider::requiresPermission()` SHALL return `null`. Access inherits from object RBAC + Contacts address book permissions.

#### Scenario: Provider declares no extra permission

- **WHEN** `ContactsProvider::requiresPermission()` is called
- **THEN** the system MUST return `null` so access inherits from object RBAC and Contacts address book permissions
- @e2e exclude a provider method's return value with no screen of its own; asserted by LeafProvidersMetadataTest::testContactsProviderMetadata

### Requirement: The contacts leaf offers a detail surface with a cases panel

The contacts leaf SHALL expose a `detail` surface for one contact that lists
every register object the contact is linked to, grouped by schema, showing
the link role, the object's title and its status when the schema declares
one. The list SHALL contain only objects the current user may read.

#### Scenario: a contact linked to two cases shows both

- **GIVEN** a contact linked to two objects of schema `case` with role `requester`
- **WHEN** the user opens the contact's detail surface
- **THEN** the cases panel lists both objects under the heading of schema `case`, each with role `requester` and its status
- @e2e tests/e2e/ci/contacts-leaf-cases-panel.spec.ts

#### Scenario: an object the user may not read stays out of the panel

- **GIVEN** a contact linked to an object in a register the user has no read scope on
- **WHEN** the user opens the contact's detail surface
- **THEN** that object is absent and the panel does not reveal its count
- @e2e exclude covered by ContactCasesPanelTest::testAnObjectTheReaderMayNotSeeLeavesNoTraceInThePanel (phpunit)

### Requirement: The contacts leaf offers a name search

The contacts leaf SHALL expose an `index` surface that finds contacts by part
of a name, an e-mail address or an organisation, querying only the address
books the current user may read, and SHALL open the detail surface from a
result.

#### Scenario: a partial name finds the contact

- **GIVEN** a readable address book holding a contact named "Jansen, Piet"
- **WHEN** the user types "jans" in the name search
- **THEN** the result list shows that contact and opening it shows the detail surface
- @e2e tests/e2e/ci/contacts-leaf-cases-panel.spec.ts
