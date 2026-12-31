# flow-portability Specification

## Purpose
Giving a flow a stable identity (uuid, slug, configuration) and moving flows between instances through an administrator export and import.

## Requirements

### Requirement: A flow has a slug unique per app

Every flow SHALL carry a `slug` of lowercase letters, digits and single dashes, unique among the flows of its organisation and app. A save that sends a slug SHALL store it normalised and MUST be refused when another flow of the same organisation and app holds it. A save that sends none SHALL keep the flow's slug, or derive one from its name, numbered (`-2`, `-3`) when taken. Two organisations of one instance MAY hold the same slug.

#### Scenario: A slug is derived and numbered

- **GIVEN** organisation A has a flow of app `integriq` with slug `sync-issues`
- **WHEN** a flow named "Sync issues" of app `integriq` is created in organisation A without a slug
- **THEN** it is stored with slug `sync-issues-2`
- @e2e exclude {a save rule with no screen of its own; asserted by phpunit:Service\Flow\FlowIdentityTest::testDerivedSlugIsNumberedWhenTaken}

#### Scenario: A sent slug that is taken is refused

- **GIVEN** organisation A has a flow of app `openregister` with slug `portable-sync`
- **WHEN** another flow of app `openregister` is created there with slug `Portable Sync`
- **THEN** the create answers 400 and names the slug
- @e2e exclude {an API refusal with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceIdentityTest::testATakenSlugIsRefused and Controller\FlowControllerCrudRefusalsTest::testANodeRefusingItsConfigIsA400}

### Requirement: A create may name the flow's uuid

A create SHALL accept a `uuid`. It MUST be refused (400) when it is not a uuid or when any flow on the instance, in any organisation, holds it. Without one, a uuid is minted.

#### Scenario: The exported uuid is kept on a fresh instance

- **GIVEN** no flow holds uuid `0f8fad5b-d9cb-469f-a165-70867728950e`
- **WHEN** a flow is created with that uuid
- **THEN** it is stored under it
- @e2e exclude {an API create with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceIdentityTest::testCreateKeepsARequestedUuid}

### Requirement: A flow names the configuration it belongs to

A flow SHALL carry an optional `configuration`, the identifier of the configuration or package it belongs to. An export by configuration SHALL select the flows by this field, not by what their nodes reference.

#### Scenario: Export by configuration

- **GIVEN** flow A has `configuration: tracker` and flow B has none
- **WHEN** an administrator calls `GET /api/flows/export?configuration=tracker`
- **THEN** the document holds flow A only
- @e2e exclude {an API export with no screen of its own; asserted by phpunit:Service\Flow\FlowPortabilityTest::testExportByConfiguration}

### Requirement: An administrator exports flows through the API

`GET /api/flows/export` SHALL answer a document `{type: "openregister.flows", formatVersion: 1, exportedAt, flows}` for the flows named in `ids` and the flows of `configuration`, read as the caller in their active organisation. Each flow carries uuid, slug, app, configuration, its metadata and its graph, and the source's version for information. It MUST NOT carry id, owner, organisation, shares, pins, run state or webhook address tokens. Only administrators may call it; occ is not a supported path for flows.

#### Scenario: Instance-bound values stay behind

- **WHEN** a flow with a webhook trigger is exported
- **THEN** its webhook node carries no `token`, and the flow has no `owner`, `organisation` or `id`
- @e2e exclude {the export document shape, no screen of its own; asserted by phpunit:Service\Flow\FlowPortabilityTest::testExportCarriesIdentityAndLeavesInstanceValuesOut}

#### Scenario: A non-administrator is refused

- **WHEN** a user who is not an administrator calls the export, preview or import
- **THEN** the answer is 403
- @e2e exclude {route authorization, no screen of its own; asserted by phpunit:Controller\FlowTransferControllerTest::testEveryActionIsAdminOnly}

### Requirement: An import matches a flow by uuid, then by app and slug

An import SHALL match each flow to a flow the caller can see in their active organisation: first by uuid, then by app and slug. A uuid held by a flow the caller cannot see is not a match. A slug held in the organisation by a flow the caller cannot see MUST fail that entry rather than overwrite it. An unmatched flow is created; it keeps the exported uuid when no flow on the instance holds it, otherwise it gets a new one.

#### Scenario: Round trip onto another organisation

- **GIVEN** a flow exported from organisation A of an instance
- **WHEN** an administrator working in organisation B imports it
- **THEN** it is created in organisation B under a new uuid, with the same slug and configuration, owned by that administrator
- @e2e exclude {an API import with no screen of its own; asserted by phpunit:Service\Flow\FlowPortabilityTest::testImportIntoAnotherOrganisationCreatesUnderANewUuid}

#### Scenario: A second import is unchanged

- **GIVEN** the flows of a document were imported
- **WHEN** the same document is previewed again
- **THEN** every flow is `unchanged`, matched by slug or uuid
- @e2e exclude {an API preview with no screen of its own; asserted by phpunit:Service\Flow\FlowPortabilityTest::testASecondPreviewIsUnchanged}

### Requirement: An administrator imports flows after a preview

`POST /api/flows/import/preview` SHALL report, per flow, the action (`create`, `update`, `unchanged` or `failed`), how it was matched, which fields change (`graph` first when the graph changes), the lifecycle status, the draft outcome (`new` or `existing`) with its version number, and whether a publish is needed, and SHALL write nothing. `POST /api/flows/import` SHALL do what the preview reports. New flows are created disabled, as drafts. An existing flow keeps its enabled state, and its webhook nodes keep their address tokens. A flow that fails does not stop the others. The UI offers this as an Import flows action with the preview in a modal, and an Export action on the selected flows.

#### Scenario: Preview writes nothing

- **WHEN** a document with two new flows is previewed
- **THEN** the summary counts two creates and no flow is stored
- @e2e exclude {an API preview with no screen of its own; asserted by phpunit:Service\Flow\FlowPortabilityTest::testPreviewWritesNothing}

### Requirement: An import onto a published flow becomes a new draft version

When an import changes the graph of a flow whose head is published, the import SHALL open a draft version (the next version number) and write the graph there instead of refusing with `FlowLifecycleRefused`. The published version keeps serving until an administrator publishes the draft. When the head is already a draft, the import edits that draft. An import never publishes. A change to metadata only (name, description, slug, configuration and the like) is written without a version change.

#### Scenario: A changed graph on a published flow

- **GIVEN** an imported flow published as version 1
- **WHEN** a document with a changed node config is imported
- **THEN** the answer is 200, the flow's head is draft version 2, and version 1 is still published
- @e2e exclude {an API import with no screen of its own; asserted by phpunit:Service\Flow\FlowPortabilityTest::testChangedGraphOnAPublishedFlowOpensANewDraft}

### Requirement: A flow reference may be a slug

Wherever a flow names another flow, the reference MAY be the other flow's uuid or its slug. A slug SHALL be resolved when it is used, in the organisation of the flow that holds the reference: the flow of the holder's app first, otherwise the only flow of the organisation with that slug; none or several answer nothing. Because a flow keeps its uuid and slug across a re-import and across new draft and published versions, a slug reference keeps naming it. An export SHALL write a uuid reference to a flow of the same organisation as that flow's slug, and the import comparison SHALL treat a uuid and the slug of the same flow as equal. The keys that take a reference are: a sub-flow step's `flowId` or `flow`, a trigger-object step's `ignoreWritesFrom` entries, and any flow reference an app resolves through `FlowReferences::resolve()` (integriq's source `webhook.flow`).

#### Scenario: A sub-flow named by slug

- **GIVEN** flow `jira-sync` in organisation A calls a sub-flow with `flow: jira-issue-upsert`
- **WHEN** the step runs
- **THEN** it calls the flow of organisation A whose slug is `jira-issue-upsert`, never a flow of another organisation with that slug
- @e2e exclude {a flow step at run time, no screen of its own; asserted by phpunit:Service\Flow\FlowReferencesTest::testASlugResolvesInTheCallersOrganisation}

#### Scenario: Exported references are slugs

- **GIVEN** a trigger-object step lists the uuid of flow `github-issue-inbound` in `ignoreWritesFrom`
- **WHEN** the flow is exported
- **THEN** the step lists `github-issue-inbound`
- @e2e exclude {the export document shape, no screen of its own; asserted by phpunit:Service\Flow\FlowReferencesTest::testAsSlugsRewritesFlowReferencesOnly}
