---
status: implemented
retrofit: true
---

# Saved Search Views

## Purpose

Lets OpenRegister users save the configuration of an object search — selected registers and schemas, free-text search terms, facet filters, and enabled facets — as a reusable, named **view** backed by `/api/views`. Views can be marked public or default, favorited per user, and re-applied to the live search from the search sidebar. This capability describes the observed frontend contract of `src/sidebars/search/SearchSideBar.vue` and the `viewsStore` it drives. It was retrofitted under ADR-003 on 2026-05-25 (cluster `fe-sidebars`); requirements capture observed behavior rather than original intent.

## Requirements

### Requirement: REQ-001 — Saved view lifecycle through the views store and /api/views

The search sidebar (`SearchSideBar.vue`) MUST expose a saved-view surface backed by `viewsStore` and the `/api/views` endpoints. A "view" persists a reusable query configuration — `registers`, `schemas`, `searchTerms`, `facetFilters`, and `enabledFacets` — under a user-supplied `name` and optional `description`, with `isPublic` and `isDefault` flags. The sidebar MUST support: listing available views (`viewOptions` / `selectedViewValue` computeds drawn from `viewsStore.getAllViews`), creating a view (`saveView` → `viewsStore.createView`), updating the active view (`updateActiveView` → `viewsStore.updateView`), activating a view (`handleViewChange` / `loadView` → `viewsStore.fetchView` then `applyViewConfiguration`), and deleting a view (`confirmDeleteView` / `confirmDeleteActiveView` stage `viewToDelete`; `handleDeleteClose` refreshes the list and clears the active view if it was deleted). Applying a view (`applyViewConfiguration`) MUST read the stored config (supporting both the new `query` and legacy `configuration` key), repopulate the sidebar's selection state, set it as the active view via `viewsStore.setActiveView`, and re-run the search when `canSearch` is satisfied. Only query parameters MUST be persisted — never transient UI state such as pagination, sorting, or visible columns.

#### Scenario: Saving the current search as a new view persists only query parameters
<!-- @e2e exclude Covered by jest src/sidebars/search/SearchSideBar.savedViews.spec.js ('creates the view with the trimmed name, reloads and resets the form'). -->
- **GIVEN** the user has selected registers, schemas, search terms, and facet filters and entered a view name
- **WHEN** `saveView()` runs
- **THEN** `viewsStore.createView` MUST be called with `{ name, description, isPublic, isDefault, configuration: { registers, schemas, searchTerms, facetFilters, enabledFacets } }`
- **AND** the new view MUST become the active view and the save form MUST be reset
- **AND** pagination, sorting, and visible-column state MUST NOT be included in the persisted configuration

#### Scenario: Activating a view re-applies its configuration to the live search
<!-- @e2e exclude Covered by jest src/sidebars/search/SearchSideBar.methods.spec.js ('loads and applies a chosen view') and SearchSideBar.savedViews.spec.js ('applies the scope, terms and facets of a view and searches'). -->
- **GIVEN** a saved view with a stored `query` (or legacy `configuration`) block
- **WHEN** the user selects it and `handleViewChange(option)` resolves `viewsStore.fetchView`
- **THEN** `applyViewConfiguration(view)` MUST repopulate `selectedRegisters`, `selectedSchemas`, `searchTerms`, `facetFilters`, and `enabledFacets` from the stored config
- **AND** the view MUST be set active via `viewsStore.setActiveView`
- **AND** when `canSearch` is true the search MUST be re-run via `performSearchWithFacets()`

#### Scenario: Deleting the active view clears the active selection
- **GIVEN** the active view is staged for deletion via `confirmDeleteActiveView`
- **WHEN** the delete dialog closes through `handleDeleteClose()`
- **THEN** `viewsStore.fetchViews` MUST refresh the list
- **AND** because the deleted view was active, `viewsStore.activeView` MUST be cleared and `activeViewName` reset to an empty string
- @e2e exclude {a component contract below the screen; asserted by jest:src/sidebars/search/SearchSideBar.savedViews.spec.js 'clears the active view after deleting it, and keeps it after deleting another' (fetchViews refreshes, activeView null, activeViewName '')}

### Requirement: REQ-002 — View favoriting, default-view auto-apply, and list filtering

The search sidebar MUST let a signed-in user favorite a view, automatically apply the configured default view on mount, and filter/sort the view list. `isFavorited(view)` MUST return true when the current user's uid appears in `view.favoredBy`. `toggleFavorite(view)` MUST add or remove the current user's uid from `favoredBy` via a `PATCH /api/views/{id}` request carrying only the updated `favoredBy` array, then refresh the list; when no user is signed in it MUST surface a notification and make no request. On mount, when `viewsStore.getDefaultView` returns a view, the sidebar MUST apply it via `applyViewConfiguration`. `filteredViews` MUST filter the list by a case-insensitive substring match against name and description, then sort favorited views first and alphabetically by name within each group.

#### Scenario: Toggling favorite patches only the favoredBy array
<!-- @e2e exclude Covered by jest src/sidebars/search/SearchSideBar.savedViews.spec.js ('adds the current user to the favourites with a PATCH'). -->
- **GIVEN** a signed-in user viewing a view they have not favorited
- **WHEN** `toggleFavorite(view)` runs
- **THEN** a `PATCH /api/views/{id}` request MUST be sent with a body containing only `favoredBy` extended by the current user's uid
- **AND** after a successful response `viewsStore.fetchViews` MUST refresh the list and a confirmation notification MUST be shown

#### Scenario: Favoriting requires an authenticated user
- **GIVEN** no current user is available from `OC.getCurrentUser()`
- **WHEN** `toggleFavorite(view)` runs
- **THEN** a "must be logged in" notification MUST be shown
- **AND** no PATCH request MUST be issued
- @e2e exclude a signed-out user cannot reach the sidebar in a browser; asserted by jest:src/sidebars/search/SearchSideBar.savedViews.spec.js 'refuses anonymous users and reports a failed request'

#### Scenario: The default view is applied on mount
- **GIVEN** `viewsStore.getDefaultView` returns a view
- **WHEN** the sidebar's `mounted()` hook runs
- **THEN** `applyViewConfiguration(defaultView)` MUST be invoked

#### Scenario: The view list is filtered and favorite-sorted
<!-- @e2e exclude Covered by jest src/sidebars/search/SearchSideBar.savedViews.spec.js ('lists favourites first, then by name, after the search filter'). -->
- **GIVEN** the user types a query into the view search box and some views are favorited
- **WHEN** `filteredViews` recomputes
- **THEN** only views whose name or description contains the query (case-insensitive) MUST be returned
- **AND** favorited views MUST sort before non-favorited views, alphabetically by name within each group

### Requirement: Views persist a validated presentation config (REQ-VIEW-PRES-01)

A saved view MUST support a nullable `presentation` block declaring a `viewType`
of `table`, `kanban`, or `calendar`, plus type-specific config
(kanban: `groupByField`, optional `cardFields`, optional `columnOrder`;
calendar: `dateField`, optional `endDateField`). When `presentation` is null the
view MUST render as `table` (default), leaving existing views unchanged. On
create/update the service MUST validate that `groupByField`/`dateField` name
real properties on the view's schema and MUST reject a presentation that cannot
render.

#### Scenario: Save a kanban view

- **WHEN** a client saves a view with `presentation.viewType = kanban` and
  `groupByField = status` where `status` exists on the schema
- **THEN** the view persists the presentation and returns it on read.

#### Scenario: Reject an unrenderable presentation

- **WHEN** a client saves a kanban view whose `groupByField` is not a property
  of the view's schema
- **THEN** the save is rejected with a validation error.
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\ViewServiceSaveGoldenTest::testPresentationValidation (data set 'kanban unknown field': refused naming the field, nothing written)

#### Scenario: Legacy view still renders as table

- **GIVEN** a view saved before this change (no `presentation`)
- **WHEN** it is read
- **THEN** its `viewType` is `table` and it renders exactly as before.
- @e2e exclude the stored shape a view is read back in, no screen of its own; asserted by phpunit:Search\Db\ViewLegacyPresentationTest::testAViewWithoutAPresentationReadsAsATable

### Requirement: Kanban columns and cards (REQ-VIEW-KANBAN-02)

A kanban view MUST render one column per distinct value of `groupByField` —
using enum order (or `columnOrder` when supplied) for enum properties, and
distinct observed values otherwise — and MUST populate cards from the objects
returned by the view's existing `query` (filters and sort preserved). Cards MUST
be paginated through the existing object-query pagination rather than loading a
whole column at once.

#### Scenario: Columns from an enum status

- **GIVEN** a `status` enum property with values `todo`, `doing`, `done`
- **WHEN** a kanban view groups by `status`
- **THEN** three columns render in enum (or configured) order, each holding the
  objects with that status, paginated.

### Requirement: Kanban drag changes status via the guarded write path (REQ-VIEW-KANBAN-03)

Moving a card to another column MUST update the object's `groupByField` to the
target column's value through the existing guarded object update API, enforcing
RBAC, validation and `x-openregister-lifecycle`. There MUST NOT be a bespoke
"move card" endpoint. An update that violates a lifecycle transition MUST be
rejected by the write path, and the view MUST reflect the rejection (the card
returns to its origin column with the reason surfaced).

#### Scenario: Legal move persists

- **WHEN** a user drags a card from `todo` to `doing` and the transition is
  permitted
- **THEN** the object's `status` is updated to `doing` through the guarded write
  path and the card stays in the `doing` column.

#### Scenario: Illegal transition snaps back

- **GIVEN** a lifecycle that forbids `done` → `todo`
- **WHEN** a user drags a `done` card to `todo`
- **THEN** the write is rejected and the card returns to `done` with the reason
  shown.

### Requirement: Calendar plots objects by a date field over a range (REQ-VIEW-CAL-04)

A calendar view MUST place objects by their `dateField` value and MUST return
the objects whose `dateField` falls within the visible date range using the
existing object search/filter. When an `endDateField` is configured, an object
MUST span from `dateField` to `endDateField`.

#### Scenario: Objects appear on their date

- **GIVEN** objects with a `dueDate` property
- **WHEN** a calendar view over `dueDate` shows a given month
- **THEN** each object appears on its `dueDate` and only objects within the
  visible range are returned.

### Requirement: Presentation components are shared and wired, not owned by OR (REQ-VIEW-PRES-05)

The kanban and calendar rendering components MUST be shared nextcloud-vue
components (`CnObjectKanban`, `CnObjectCalendar`); OpenRegister MUST consume them
and dispatch its object-list surface on `presentation.viewType`, passing the
objects, the presentation config, and the write callback. OpenRegister MUST NOT
re-implement the rendering locally.

#### Scenario: OR dispatches to the shared component

- **WHEN** a view with `viewType = kanban` is opened in OpenRegister
- **THEN** OpenRegister renders it via the nextcloud-vue `CnObjectKanban`
  component wired to the object store, not a bespoke OR-local kanban.

### Requirement: A view can be shared with groups in read or write mode

A View SHALL carry `sharedWith`, a list of `{group, mode}` with `mode`
`read` or `write`, editable by the owner or an administrator. Listing views
SHALL return the caller's own views, public views and views shared with a
group the caller belongs to, each with `@self.access` of `owner`, `write`
or `read`. Sharing with a group that does not exist SHALL be refused.

#### Scenario: a department sees its view with its columns

- **GIVEN** a view owned by A with `presentation.columns` set and shared `read` with group `handhaving`
- **WHEN** a member of `handhaving` lists views
- **THEN** the view is returned with `@self.access` `read` and its columns
- @e2e exclude covered by tests/Unit/Db/ViewMapperListsOnlyReachableViewsTest.php::testADepartmentSeesItsViewWithItsColumnsAndANonMemberDoesNot (phpunit)

#### Scenario: a non-member does not see it

- **GIVEN** the same view and a user in no shared group
- **WHEN** the user lists views
- **THEN** the view is absent
- @e2e exclude covered by tests/Unit/Db/ViewMapperListsOnlyReachableViewsTest.php::testADepartmentSeesItsViewWithItsColumnsAndANonMemberDoesNot (phpunit)

### Requirement: Write on a share changes the query, never the audience

A member with `write` SHALL be able to update the view's `query`,
`presentation` and `alert`, and SHALL NOT be able to change `sharedWith`,
`owner` or delete the view.

#### Scenario: a writer cannot widen the share

- **GIVEN** a member with `write`
- **WHEN** the member sends `sharedWith` with a second group
- **THEN** the response is 403 and `sharedWith` is unchanged
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAWriteMemberCannotChangeTheAudience

### Requirement: Updating a view is refused on the fields the caller may not change

`ViewsController::update()` SHALL refuse an update that changes a field the
caller does not own, before it saves anything. The refusal SHALL be a 403
naming each refused field.

The caller's access SHALL be resolved through `ViewShareResolver`: an owner and
an administrator may change everything; a `write` member may change only
`query`, `presentation` and `alert`; a `read` member and a stranger may change
nothing.

A view that cannot be read SHALL deny rather than fall through.

#### Scenario: a write member cannot rename someone else's view

- **GIVEN** a view owned by another user, shared to a group the caller is in with mode `write`
- **WHEN** the caller saves it with a different `name`
- **THEN** the save is refused with 403 naming `name`, and the stored view is unchanged
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAWriteMemberIsRefusedOnTheChangedNameOnly

#### Scenario: a write member cannot change who sees the view

- **GIVEN** the same view and caller
- **WHEN** the caller saves it with `isPublic` true, a different `owner`, or a changed `sharedWith`
- **THEN** each is refused with 403 naming that field, and none of them is stored
- @e2e exclude {as above, probing with the least privileged principal that should be refused}

#### Scenario: a read member changes nothing

- **GIVEN** a view shared to the caller's group with mode `read`
- **WHEN** the caller saves any change at all
- **THEN** the save is refused with 403
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAReadMemberIsRefused

#### Scenario: the owner changes everything

- **GIVEN** a view the caller owns
- **WHEN** they change `name`, `isPublic` and `sharedWith` in one save
- **THEN** the save succeeds
- @e2e exclude {unit-tested on the guard; the owner path has no refusal to probe}

### Requirement: Only fields whose value actually changed are judged

The endpoint SHALL compare the submitted body against the stored view and SHALL
judge only the fields whose value differs. A field sent with the value it
already holds SHALL NOT be refused.

The comparison SHALL be by value and SHALL NOT depend on key order or on list
order, so an equal `query` object or an equal `sharedWith` list is not a
change.

Keys the body carries that name no view property SHALL be ignored, so
pagination and routing keys cannot refuse an update the caller is entitled to
make.

#### Scenario: the edit modal's full body does not refuse an ordinary edit

- **GIVEN** a view shared with the caller in mode `write`, and a body carrying `name`, `description`, `isPublic`, `isDefault` and `query` exactly as `EditView.vue` sends them
- **WHEN** only `query` differs from the stored view
- **THEN** the save succeeds and the four unchanged fields are not refused
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAWriteMemberSavesAnOrdinaryEdit

#### Scenario: one changed forbidden field among four unchanged ones is still refused

- **GIVEN** the same caller and body
- **WHEN** `query` differs and `name` also differs
- **THEN** the save is refused with 403 naming `name` only
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAWriteMemberIsRefusedOnTheChangedNameOnly

#### Scenario: a reordered share list is not a change

- **GIVEN** a view whose `sharedWith` holds two shares, and a `write` member
- **WHEN** they save the same two shares in the opposite order
- **THEN** the save is not refused on `sharedWith`
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAReorderedShareListAndAPaginationKeyRefuseNothing

#### Scenario: a pagination key on the body refuses nothing

- **GIVEN** a `write` member saving an unchanged view with `_limit` on the body
- **WHEN** the endpoint judges the change
- **THEN** nothing is refused
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAReorderedShareListAndAPaginationKeyRefuseNothing

### Requirement: REQ-QTYPE-001 A saved view can back a read-only record type

A schema that declares `x-openregister-view: {"view": "<view id or uuid>"}` SHALL return the rows of that view's query as its objects: the view's one source register and schema, its facet filters and its search terms, narrowed by the caller's own filters and never widened by them, with the reader's access to the source rows still applied. Create, update and delete on it SHALL answer 405 with `SCHEMA_READ_ONLY`.

#### Scenario: the type lists what the query finds

- **GIVEN** a view "active permits" over schema `permit` filtering `status=active`, and a schema `active-permit` backed by it
- **WHEN** a client lists objects of `active-permit`
- **THEN** the result holds exactly the active permits
- @e2e exclude covered by tests/Unit/Service/ViewBackedTypeTest.php::testTheTypeListsWhatTheQueryFinds (phpunit)

#### Scenario: the type is read-only

- **GIVEN** the same schema
- **WHEN** a client posts an object to it
- **THEN** the API answers 405
- @e2e exclude covered by tests/Unit/Service/ViewBackedTypeTest.php::testCreatingAnObjectOfTheTypeIsRefusedAs405 (phpunit)

### Requirement: Alert recipients must be able to read the view

Saving a view's alert SHALL refuse a new recipient the caller may not name.
The owner and an administrator MAY name a user the view reaches (owner,
administrator, member of a shared group, or anyone when the view is public)
and a group the view is shared with (or any group when public). A member with
write access MAY name only themselves. Recipients already on the stored alert
SHALL NOT be judged again. A refusal SHALL answer 403 with
`field: alert.recipients` and the refused recipients, and SHALL write nothing.

#### Scenario: the owner names someone who cannot read the view
- GIVEN a private view shared with group finance
- WHEN the owner saves an alert naming `user:reader` (in finance) and `user:stranger` (not)
- THEN the save is refused with 403 naming `user:stranger`
- @e2e exclude {API authorisation refusal with no screen of its own (the alert editor sends what it is given); asserted in tests/Unit/Service/Rbac/AlertRecipientsGoldenTest.php testTheOwnerMayAddEveryoneTheViewReachesAndNobodyElse and the 403 mapping in tests/Unit/Controller/ViewsControllerWriteGoldenTest.php 'recipients refused'; API checks belong in Newman}

#### Scenario: a write member names somebody else
- GIVEN a member with write access through group sales
- WHEN they save an alert naming anyone other than themselves
- THEN the save is refused with 403 naming those recipients
- @e2e exclude {API authorisation refusal with no screen of its own; asserted in tests/Unit/Service/Rbac/AlertRecipientsGoldenTest.php testAWriteMemberMayAddOnlyThemselves and tests/Unit/Controller/ViewsControllerWriteGoldenTest.php 'recipients refused'; API checks belong in Newman}

#### Scenario: a write member changes the owner's threshold
- GIVEN an alert the owner set up for `user:owner` and `finance`
- WHEN a write member saves it with a new threshold and the same recipients
- THEN the save succeeds
- @e2e exclude {alert recipient check with no screen of its own; asserted by phpunit:ViewAlertRecipientsTest::testAWriteMemberMayChangeTheThresholdOfTheOwnersRecipients}

### Requirement: Only the owner or an administrator deletes a view

`DELETE /api/views/{id}` SHALL delete the view only when the caller owns it or
administers the instance, and SHALL check this before anything is deleted. Any
other caller, including one who may read the view because it is public or
shared with their group, SHALL get the 404 of a missing view and the view SHALL
remain.

#### Scenario: a reader of a public view cannot delete it

- **GIVEN** a public view owned by A
- **WHEN** user B sends `DELETE /api/views/{id}`
- **THEN** the response is 404 and the view still exists
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAReaderOfAPublicViewCannotDeleteIt

#### Scenario: a write member cannot delete a shared view

- **GIVEN** a view owned by A shared `write` with group `desk`, and B in `desk`
- **WHEN** B sends `DELETE /api/views/{id}`
- **THEN** the response is 404 and the view still exists
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAWriteMemberCannotDeleteASharedView

#### Scenario: the owner deletes

- **GIVEN** a view owned by A
- **WHEN** A sends `DELETE /api/views/{id}`
- **THEN** the response is 204 and the view is gone
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testTheOwnerDeletes

### Requirement: A view read can be written back unchanged

`PUT` and `PATCH /api/views/{id}` SHALL accept a body that carries the view's
own `id`, as a client sends when it writes back the view it just read, whether
that `id` is the stored integer or a string. The view written SHALL always be
the one the URL names: an `id` in the body SHALL neither refuse the request
before the access checks run nor move the write onto another view.

#### Scenario: the owner writes back the read unchanged

- **GIVEN** a view owned by A
- **WHEN** A sends `GET /api/views/{id}` and then `PUT /api/views/{id}` with that response's view as the body, integer `id` included
- **THEN** the response is 200 and the view is saved
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewsControllerRouteIdTest::testABodyIdOfTheStoredIntegerStillWritesTheRoutedView

#### Scenario: a body naming another view does not move the write

- **GIVEN** views 7 and 9, and a caller who reaches both
- **WHEN** the caller sends `PUT /api/views/7` with `id` 9 in the body
- **THEN** view 7 is the one checked and saved, and view 9 is untouched
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewsControllerRouteIdTest::testABodyNamingAnotherViewStillWritesTheRoutedView

### Requirement: A view can be shared with users in read or write mode

`sharedWith` SHALL accept entries `{user, mode}` beside `{group, mode}`. A user
named in an entry SHALL get that mode's access when listing and reading the
view. An entry naming both `user` and `group`, neither, a user that does not
exist, or a user twice SHALL be refused with 400 naming the entry. Only the
owner or an administrator changes `sharedWith`, as for groups.

#### Scenario: a named user sees the view read-only

- **GIVEN** a view owned by A with `sharedWith: [{ user: "fatma", mode: "read" }]`
- **WHEN** fatma lists views
- **THEN** the view is returned with `@self.access` `read`
- @e2e exclude {list answer, no screen of its own; asserted by phpunit:Db\ViewMapperListsOnlyReachableViewsTest::testANamedUserSeesTheViewReadOnly}

#### Scenario: a user share in write mode may update the query, not the audience

- **GIVEN** the same view shared `{ user: "fatma", mode: "write" }`
- **WHEN** fatma PATCHes `query`, then PATCHes `sharedWith`
- **THEN** the first succeeds and the second is 403
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Controller\ViewUpdateJudgedByChangeTest::testAUserShareInWriteModeMayUpdateTheQueryNotTheAudience

#### Scenario: an unknown user is refused

- **GIVEN** the owner
- **WHEN** the owner PATCHes `sharedWith: [{ user: "nobody", mode: "read" }]`
- **THEN** the response is 400 naming the entry and `sharedWith` is unchanged
- @e2e exclude {share validation, API only; asserted by phpunit:ViewGroupShareWriteTest::testAShareWithAnUnknownUserIsRefusedAndTheSharesStayUnchanged}

### Requirement: Listing views never includes another user's private view (REQ-VIEW-LIST-01)
Listing views SHALL return only the caller's own views, views shared with the caller or a group they belong to, and public views. This SHALL hold for an administrator too. An administrator's access to another user's view by id is not changed by this requirement.

#### Scenario: an administrator's list
- **GIVEN** user A's view with no shares and `isPublic` false
- **WHEN** user B, who is in the admin group, lists views
- **THEN** A's view is absent from the list
- @e2e exclude {list query, covered by tests/Unit/Db/ViewMapperListsOnlyReachableViewsTest.php}

### Requirement: A saved view can present records as a gallery

A saved view SHALL accept `presentation.viewType` `gallery` with `coverField`,
`titleField`, `cardFields` and `cardSize`. The save MUST refuse a `coverField` that is
not a file or image property of the view's schema, and any field that is not a
property of that schema. `coverField` SHALL default to the schema's
`objectImageField`.

#### Scenario: A caseworker saves a gallery of buildings

- **GIVEN** the schema `panden` with an image property `foto` set as its `objectImageField`
- **WHEN** a caseworker saves a view with `viewType` `gallery`, `titleField` `adres` and card fields `bouwjaar` and `gebruiksdoel`
- **THEN** the view reads back with that presentation and `coverField` `foto`
- @e2e exclude covered by tests/Unit/Service/ViewServiceGalleryTest.php::testGallerySave (phpunit)

#### Scenario: A text field cannot be the cover

- **GIVEN** the same schema
- **WHEN** a client saves a gallery view with `coverField` `adres`
- **THEN** the save is refused with a validation error naming `coverField`
- @e2e exclude backend validation and state logic with no screen of its own; asserted by phpunit:Service\ViewServiceGalleryTest::testGallerySave

### Requirement: The search page renders a gallery view as cards

The search page SHALL render a gallery view as a paged grid of cards with the cover,
the title and up to four card fields, SHALL show the schema icon when a record has no
cover or the viewer may not read it, and SHALL open the record when a card is chosen.

#### Scenario: A caseworker browses buildings by photo

- **GIVEN** the gallery view of `panden` and 120 buildings, 100 with a photo
- **WHEN** a caseworker opens the view
- **THEN** the page shows cards with photos for the buildings that have one and the schema icon for the rest
- **AND** choosing a card opens that building's detail page

### Requirement: A view may declare a count alert

A View SHALL accept an optional `alert` block with `operator` (`gte` or
`lte`), `threshold`, `recipients`, `channels` and `every`, validated with the
notification engine's recipient and channel grammar. A recipient is
`user:<uid>` for a person or a bare Nextcloud group id, the same strings the
app's RBAC rules use. The channels delivered are `nc-notification` (the
default) and `email`. Only the view's owner,
or a user with write on a shared view, SHALL set or clear it.

#### Scenario: a malformed alert is refused

- **GIVEN** a view update with `alert: {operator: "above", threshold: 10}`
- **WHEN** it is saved
- **THEN** the response is 422 naming `operator`
- @e2e exclude backend validation and state logic with no screen of its own; asserted by phpunit:Controller\ViewAlertOnSaveTest::testAMalformedAlertIsRefusedNamingTheField

### Requirement: A view alert fires once per crossing and re-arms

A timed sweep SHALL count each due view's query under the owner's RBAC,
SHALL dispatch the alert through the notification engine when the count
crosses the threshold in the declared direction, SHALL then hold state
`fired` until a later count is back across the line, and SHALL expose
`alertState` (state, last count, last evaluated) on the view.

#### Scenario: a standing backlog pages once

- **GIVEN** a view with `gte 20` evaluated every 15 minutes and a count of 23 for two hours
- **WHEN** eight sweeps run
- **THEN** the recipients receive one notification and the view reads `fired` with last count 23
- @e2e exclude backend validation and state logic with no screen of its own; asserted by phpunit:Service\View\ViewAlertTest::testAStandingBacklogPagesOnce

#### Scenario: the crossing reaches each named person once

- **GIVEN** an alert with recipients `user:alice` and `teamleads`, a group holding alice and bob
- **WHEN** the count crosses the threshold
- **THEN** alice and bob each receive one notification naming the view, the count and the threshold
- **AND** a recipient this server does not have, or a channel nothing delivers, is named in the log rather than skipped in silence
- @e2e exclude no screen of its own; asserted by phpunit:Listener\ViewAlertCrossedListenerTest::testEachRecipientIsNotifiedOnceAboutTheView

#### Scenario: the alert re-arms when the backlog clears

- **GIVEN** the same view in state `fired`
- **WHEN** a sweep counts 12
- **THEN** the view reads `armed` and the next count of 21 fires again
- @e2e exclude backend validation and state logic with no screen of its own; asserted by phpunit:Service\View\ViewAlertTest::testItReArmsWhenTheCountComesBack

#### Scenario: the count is the view's own rows

- **GIVEN** a view over register 102 and schema 1683 holding three live records, with facet filters and search terms, alert `gte 4`
- **WHEN** a sweep runs
- **THEN** it counts the rows the view's registers, schemas, filters and search terms name, as the owner, and nothing fires
- **AND** a view that names no register and no schema is not counted, and its state is left as it was
- @e2e exclude no screen of its own; asserted by phpunit:BackgroundJob\ViewAlertCountsTheViewQueryTest::testTheSweepCountsTheViewsFiltersAndSearch

### Requirement: The alert sweep is bounded

The sweep SHALL evaluate only views whose `every` has elapsed, SHALL cap the
number evaluated per pass, SHALL keep a watermark so no view starves, and
SHALL count rather than list.

#### Scenario: a thousand views do not stall the pass

- **GIVEN** 1,000 views with alerts due at once and a cap of 200
- **WHEN** five passes run
- **THEN** every view is evaluated exactly once and no pass exceeds the cap
- @e2e exclude no screen of its own; asserted by phpunit:BackgroundJob\ViewAlertSweepThousandViewsTest::testAThousandViewsDoNotStallThePass

### Requirement: A saved view can present hierarchical records as a tree

A saved view SHALL accept `presentation.viewType` `tree` only on a schema that declares
`x-openregister-hierarchy`, with a label field and optional extra fields. The save MUST
refuse a tree view on a schema without a hierarchy.

#### Scenario: A functional administrator saves a department tree

- **GIVEN** the schema `afdelingen` with `x-openregister-hierarchy` whose parent is `bovenliggendeAfdeling`
- **WHEN** a functional administrator saves a view with `viewType` `tree` and label field `naam`
- **THEN** the view reads back with that presentation
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Service\ViewServiceTreeTest::testTreeSave ('the department tree')

#### Scenario: A flat schema cannot be a tree

- **GIVEN** the schema `meldingen` without a hierarchy
- **WHEN** a client saves a tree view on it
- **THEN** the save is refused with a validation error naming the missing hierarchy
- @e2e exclude API behaviour with no screen of its own; asserted by phpunit:Service\ViewServiceTreeTest::testTreeSave ('a flat schema')

### Requirement: The tree loads one level at a time with child counts

A tree view SHALL show the root records with their child counts, and SHALL load a
node's children only when it is opened, paged and filtered like any list. The objects
list SHALL return `@self.childCount` for a schema with a hierarchy when asked with
`_childCount=true`, computed without a query per object.

#### Scenario: A user opens a branch

- **GIVEN** a department tree with 4 directorates and 23 teams under them
- **WHEN** a user opens the tree view and then the directorate `Ruimte`
- **THEN** the first screen shows 4 directorates with their team counts
- **AND** opening `Ruimte` shows its teams, loaded by that one request

### Requirement: A record under an unreadable parent stays visible

When a readable record's parent is not readable by the viewer, the tree SHALL show the
record at the top level marked as having a hidden parent.

#### Scenario: A team whose directorate is restricted

- **GIVEN** a team the user may read under a directorate the user may not read
- **WHEN** the user opens the tree view
- **THEN** the team appears at the top level with a note that its parent is hidden
- @e2e exclude covered by tests/Unit/Db/MagicMapper/RootScopeTest.php::testTheRootPageHoldsTheRootsAndTheRecordsUnderAHiddenParent and ::testRecordsUnderAHiddenParentAreMarkedAndNoOthers (phpunit; the note is drawn from the `parentHidden` mark)

### Requirement: A user moves through the tree and opens a record from it

A tree view SHALL let a user open and close branches with the mouse and with the keyboard, and choosing a node SHALL open that record's page. Opening a branch SHALL keep the branches already open, and going back from a record SHALL return to the tree as the user left it.

#### Scenario: A user browses to a team and opens it
- **GIVEN** the department tree with the directorate `Ruimte` and its team `Vergunningen`
- **WHEN** a user opens `Ruimte` and chooses `Vergunningen`
- **THEN** the record page of `Vergunningen` opens
- **AND** going back shows the tree with `Ruimte` still open

#### Scenario: A keyboard user browses the same tree
- **GIVEN** the same tree with focus on `Ruimte`
- **WHEN** the user presses the right arrow, the down arrow and Enter
- **THEN** `Ruimte` opens, focus moves to its first team, and that team's record page opens
- **AND** the left arrow on an open branch closes it

### Requirement: The view editor sets a view's presentation (REQ-VIEW-PRES-06)

The save form and the edit modal of a saved view on the Tables page SHALL let the user choose the view type `table`, `kanban` or `calendar` and the fields the view save validates for that type. A field picker SHALL offer only properties of the view's schema that can serve its role. The form SHALL send the chosen `presentation` with the view, and SHALL show a refusal from the save on the field it names without closing.

#### Scenario: each view type offers the fields the save validates

- **GIVEN** the save form or the edit modal of a saved view
- **WHEN** the user picks the view type Board
- **THEN** the form offers `groupByField` with optional `cardFields` and `columnOrder`
- **AND** for the view type Calendar it offers `dateField` with optional `endDateField`

#### Scenario: a caseworker saves a board grouped by status

- **GIVEN** a schema `verzoeken` with an enum property `status` and the Tables page filtered to it
- **WHEN** the caseworker opens the save form, picks the view type Board and the group field `status`, and saves
- **THEN** the saved view reads back with `presentation.viewType` `kanban` and `presentation.kanban.groupByField` `status`
- **AND** the Tables page draws the view as a board with one column per status value

#### Scenario: a schema without a date cannot be a calendar

- **GIVEN** a schema with no property of format `date` or `date-time`
- **WHEN** the user opens the save form
- **THEN** the Calendar choice is disabled and says the schema has no date field

#### Scenario: a refused field stays on screen

- **GIVEN** an edit modal for a calendar view whose `dateField` was removed from the schema since
- **WHEN** the user saves
- **THEN** the modal stays open with the save's message under the date field picker

### Requirement: The Tables page switches the open view's presentation (REQ-VIEW-PRES-07)

The Tables page SHALL show the open view's presentation and SHALL let the user switch among the presentations its schema supports. A switch by a user who may edit the view SHALL save the new presentation on the view. A switch by a user who may not edit it SHALL change only the current page and SHALL offer to save the result as a new view.

#### Scenario: the owner switches a table to a calendar

- **GIVEN** a view owned by the user, presented as a table, on a schema with a date field `ontvangstdatum`
- **WHEN** the user switches it to Calendar and picks `ontvangstdatum`
- **THEN** the page draws the calendar and the view reads back with `presentation.viewType` `calendar`

#### Scenario: a shared view is not changed by a reader

- **GIVEN** a public view the user may read but not edit
- **WHEN** the user switches it to Board
- **THEN** the page draws the board, the view's stored presentation is unchanged, and the page offers "Save as new view"
