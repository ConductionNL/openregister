## ADDED Requirements

### Requirement: OpenRegister object URLs keep resolving as today

The generic `ObjectReferenceProvider` SHALL keep resolving the four OpenRegister object URL shapes listed in `lib/Service/Reference/object-url-shapes.json` (hash route, `api/objects`, `api/v1/objects`, direct route), with or without `/index.php`, to the object card built by `ObjectPreviewFormatter`. This change SHALL NOT alter which of those URLs match or the fields of the card they produce for a reader who may read the object.

#### Scenario: An OpenRegister object URL still resolves
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an object in register `dossiq`, schema `case`, that the user may read
- **WHEN** the user's client resolves `https://cloud.example.nl/apps/openregister/api/v1/objects/5/12/<uuid>`
- **THEN** the reference carries the rich object type `openregister-object` with the title, description, schema, register, url, icon_url, updated and properties it carries before this change

### Requirement: A declared app route resolves to the object's card

For every enabled app that declares `openregister` as a dependency in `src/manifest.json`, OpenRegister SHALL treat as a reference shape: each `deepLinks[].urlTemplate`, and each `pages[]` entry of type `detail` whose `route` carries an object identifier and whose `config.register` and `config.schema` name the object's register and schema. A `detail` route SHALL be recognised under `/apps/<app id>` in history form and in hash form (`/apps/<app id>/#<route>`), and every shape SHALL be recognised with or without `/index.php` after the instance's base URL.

A URL that matches SHALL resolve to the same card the OpenRegister object URL of that object produces, except that the card's `url` SHALL be the link as given. The app SHALL NOT need any PHP class for this.

A route whose register or schema is a path parameter SHALL take them from the matched path. A template whose identifier placeholder is missing SHALL NOT become a reference shape. Placeholders other than the identifier SHALL match one path segment or query value and SHALL NOT take part in the lookup.

#### Scenario: A dossiq case link resolves through its deep link
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit and by a Newman call to /ocs/v2.php/references/resolve
- **GIVEN** dossiq's manifest declares `{"registerSlug": "dossiq", "schemaSlug": "case", "urlTemplate": "/apps/dossiq/cases/{uuid}"}`
- **AND** a case the user may read
- **WHEN** the user's client resolves `https://cloud.example.nl/apps/dossiq/cases/<uuid>`
- **THEN** the reference has the case's card title and summary, rich object type `openregister-object`
- **AND** the card's url is `https://cloud.example.nl/apps/dossiq/cases/<uuid>`

#### Scenario: A hash-routed deep link resolves
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** decidiq declares `/apps/decidiq/#/meetings/{uuid}` for schema `meeting`
- **WHEN** a client resolves `https://cloud.example.nl/index.php/apps/decidiq/#/meetings/<uuid>`
- **THEN** the meeting's card is returned

#### Scenario: A detail page route resolves without a deep link
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** hermiq declares no `deepLinks` and a `detail` page with route `/agents/:id`, register `hermiq`, schema `agent`
- **WHEN** a client resolves `https://cloud.example.nl/apps/hermiq/agents/<uuid>`
- **THEN** the agent's card is returned

#### Scenario: Register and schema taken from the path
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** opencatalogi declares the detail route `/publications/:catalogSlug/:register/:schema/:id`
- **WHEN** a client resolves `https://cloud.example.nl/apps/opencatalogi/publications/main/publication/publication/<uuid>`
- **THEN** the object is read from the register and schema named in the path

#### Scenario: A template without an identifier is not a shape
@e2e exclude an index-build rule with no screen of its own; asserted by PHPUnit
- **GIVEN** planninq declares `{"schemaSlug": "label", "urlTemplate": "/apps/planninq/projects"}`
- **WHEN** the route index is built
- **THEN** no shape is added for it and one debug line names the entry
- **AND** `/apps/planninq/projects/{uuid}` declared for `project` still resolves

#### Scenario: Extra placeholders do not take part in the lookup
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** planninq declares `/apps/planninq/projects/{project}?task={uuid}` for schema `task`
- **WHEN** a client resolves `https://cloud.example.nl/apps/planninq/projects/p-1?task=<uuid>`
- **THEN** the task `<uuid>` is read and `p-1` is not used for the lookup

#### Scenario: Two declarations of the same pattern
@e2e exclude an index-build rule with no screen of its own; asserted by PHPUnit
- **GIVEN** an app declares `/apps/pipelinq/leads/{uuid}` as a deep link and `/leads/:id` as a detail page for the same schema
- **WHEN** the route index is built
- **THEN** one shape exists for the pattern, bound from the deep link, and the duplicate is logged once

### Requirement: A manifest page without an object resolves to a page card

A `pages[]` entry with a `route` that carries no object identifier SHALL resolve to a page card: title the page's translated title (falling back to its menu label), description the app's name, image the page's icon when declared and otherwise the app icon, url the link as given. The page card SHALL be returned only when the app is enabled for the user and the page's own visibility rules (admin-only, group-limited, feature-flagged) admit the user; otherwise the "No access" card SHALL be returned. A page card SHALL read no object data.

An app MAY exclude pages from page cards with `references.pages: false` or a list of page ids under `references.excludePages`.

#### Scenario: A list page shows a page card
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** pipelinq's manifest has a page `Leads` with route `/leads`
- **WHEN** a user for whom pipelinq is enabled resolves `https://cloud.example.nl/apps/pipelinq/leads`
- **THEN** the card's title is "Leads", its description "Pipelinq" and its image pipelinq's icon

#### Scenario: A page the user may not open
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** an admin-only page `/settings/wms-layers` in dossiq
- **WHEN** a user who is not an admin resolves its link
- **THEN** the "No access" card is returned

### Requirement: A viewer who cannot read the target gets the "No access" card

When a matched link names an object the viewer may not read, an object that does not exist, or a page the viewer may not open, resolution SHALL return a reference with title the translated text "No access", no description, no image, no properties, url the link as given, and rich object type `conduction-no-access` with the rich object `{"app": "<app id>"}`. The card for a hidden target and for a missing target SHALL be identical. No title, summary, property, count, owner, date or existence signal of the target SHALL appear in the reference, the rich object, the log at a level above debug, or the response timing beyond one read.

A caller SHALL be able to tell this card from a resolved card by its rich object type alone.

#### Scenario: An outsider gets "No access"
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit and by a Newman call as an outsider
- **GIVEN** a dossiq case readable only by the Finance group
- **WHEN** a user outside Finance resolves the case's dossiq link
- **THEN** the reference's rich object type is `conduction-no-access` and its title is "No access"
- **AND** the reference carries no field of the case

#### Scenario: Hidden and missing look the same
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** one link to a case the user may not read and one link to a uuid that does not exist
- **WHEN** both are resolved
- **THEN** the two references are equal apart from their url

#### Scenario: decidiq renders "No access" with its own label
@e2e exclude rendered by CnPlaceLinks in decidiq, covered by decidiq's Playwright test for REQ-AIL-005-S1
- **GIVEN** an agenda item links to a Finance-only dashboard with the label "Finance dashboard"
- **WHEN** a member outside Finance opens the agenda
- **THEN** the link shows "Finance dashboard" marked "No access" and no preview

### Requirement: Public pages resolve only what an anonymous reader may read

`resolveReferencePublic()` SHALL resolve as the anonymous user. An object card SHALL be returned only when the schema's RBAC grants the public read; a page card only for a page the app serves publicly. Every other matched link SHALL get the "No access" card. The cache key SHALL be the sharing token.

#### Scenario: A link in a public share
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a public Text share containing a link to a dossiq case whose schema has no public read
- **WHEN** an anonymous visitor opens the share
- **THEN** the link resolves to the "No access" card

### Requirement: An app can ask for its own Smart Picker entry

An app SHALL be able to declare `references.picker` in `src/manifest.json`, optionally with `schemas` (a list of schema slugs; default every schema the app declares a deep link for). For each such app OpenRegister SHALL list one Smart Picker entry with id `openregister-ref-app-<appId>`, title the app's name and icon the app's icon, backed by a unified search provider `openregister_objects_app_<appId>`. The search SHALL cover only those schemas, in one query, with RBAC and multitenancy equal to the generic `openregister_objects` provider, at most the page size the picker asks for, and SHALL return each hit's app route as its link. The app SHALL NOT need any PHP class for this. The generic "Register objects" entry SHALL stay.

#### Scenario: Picking a lead from the pipelinq entry
@e2e exclude the picker dialog is Nextcloud's own; the search answer is asserted by Newman on the unified search endpoint
- **GIVEN** pipelinq declares `"references": {"picker": {"schemas": ["lead", "client"]}}`
- **WHEN** a user opens the Smart Picker in Text, chooses "Pipelinq" and searches "Acme"
- **THEN** the results are leads and clients named Acme that the user may read
- **AND** choosing one inserts `https://cloud.example.nl/apps/pipelinq/leads/<uuid>`, which renders as the lead's card

#### Scenario: No entry without the declaration
@e2e exclude a registration rule with no screen of its own; asserted by PHPUnit
- **GIVEN** larpinq declares no `references.picker`
- **WHEN** the Smart Picker lists its providers
- **THEN** there is no "Larpinq" entry, and larpinq's object links still resolve

### Requirement: Resolution is cached, invalidated on change, and free of N+1 reads

The route index SHALL be built from the manifests once and cached under the app id, app version and the manifest file's modification time and size; it SHALL be rebuilt when an app is enabled, disabled or upgraded and SHALL NOT be read from disk per reference. A URL whose `/apps/<id>` segment names no indexed app SHALL be rejected without a regular expression match.

Resolving one link SHALL cost at most one object read. Schema, register, card declaration and slug lookups SHALL be memoised per request. Every URL of an object (the OpenRegister shapes and every app route) SHALL share the cache prefix `{registerId}/{schemaId}/{uuid}`, and the cache key SHALL be the user id, so saving or deleting the object SHALL invalidate every cached card of it with one `invalidateCache()` call.

#### Scenario: Saving an object refreshes its app-route card
@e2e exclude a cache rule with no screen of its own; asserted by PHPUnit
- **GIVEN** a user resolved the dossiq link of a case titled "Permit Oak Street"
- **WHEN** the case is renamed "Permit Oak Street 12" and the link is resolved again
- **THEN** the card shows "Permit Oak Street 12"

#### Scenario: Ten links cost ten reads
@e2e exclude a performance rule with no screen of its own; asserted by a PHPUnit query-count test
- **GIVEN** a Text document with ten links to ten cases of one schema
- **WHEN** the references are resolved with a cold cache
- **THEN** the object store is read ten times, the schema once and the register once

#### Scenario: Foreign URLs cost no manifest read
@e2e exclude a performance rule with no screen of its own; asserted by PHPUnit
- **GIVEN** a link to `https://cloud.example.nl/apps/deck/board/4`
- **WHEN** OpenRegister's provider is asked whether it matches
- **THEN** it answers no without reading a manifest or running a pattern

### Requirement: Apps adopt by declaration

An app on OpenRegister SHALL adopt reference cards by declaration only: its existing `deepLinks` and `detail` pages, an optional `references` block in `src/manifest.json` (validated by the manifest schema in `@conduction/nextcloud-vue`), and `x-openregister-card` on the schemas whose card it wants to steer. An invalid `references` block SHALL fail the app's manifest check and SHALL degrade at runtime to no picker entry and no page cards, never to a boot failure.

#### Scenario: An invalid block degrades
@e2e exclude a boot-time rule with no screen of its own; asserted by PHPUnit
- **GIVEN** an app's manifest declares `"references": {"picker": "yes"}`
- **WHEN** OpenRegister builds the route index
- **THEN** the app gets no picker entry, its object routes still resolve, and no exception leaves the build

### Requirement: Standalone fleet apps follow the same reference contract

A fleet app that does not build on OpenRegister SHALL implement its own `IReferenceProvider` in its own repository, with no dependency on OpenRegister, and SHALL follow this contract: a card with title, one description line and an icon; the `conduction-no-access` card, identical for hidden and missing targets, for everything the viewer may not open; the user id as cache key (the sharing token for public resolution) and one cache prefix per entity, invalidated when the entity changes; at most one entity read per link; a Smart Picker entry backed by its unified search provider where it has one; public resolution only for what the app serves publicly.

#### Scenario: A Launchpad dashboard link shows a card
@e2e exclude implemented and tested in ConductionNL/launchpad
- **GIVEN** a Launchpad dashboard "Incidents" shared with the user
- **WHEN** the user pastes `https://cloud.example.nl/apps/launchpad/#dashboard/<uuid>` in Talk
- **THEN** Talk shows a card titled "Incidents" with Launchpad's icon

#### Scenario: A Launchpad dashboard the user may not see
@e2e exclude implemented and tested in ConductionNL/launchpad
- **GIVEN** a dashboard shared only with the Finance group
- **WHEN** a user outside Finance resolves its link
- **THEN** the reference is the `conduction-no-access` card
