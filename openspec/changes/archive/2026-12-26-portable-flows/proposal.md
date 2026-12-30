---
kind: code
---

# Proposal: portable flows

Work package 10 of `integrations-as-flow-configuration` (integriq). Engine findings 7, 8, 9, 10 and 12.

## Problem

- **A flow has no stable identity across instances (finding 7).** The uuid cannot be set on create, and a flow has no slug and no configuration membership. integriq's configuration export guesses which flows belong to a configuration from what their nodes reference, and matches them on import by app and name.
- **occ cannot export or import flows (finding 8).** FlowService reads and writes as the calling user in their active organisation; occ has no user, so it sees and creates nothing. Ruben's decision (21 Dec 2026): flows move through the UI and the API, not through occ. occ does not get a user.
- **A changed graph cannot be imported onto a published flow (finding 9).** FlowService::save() refuses a graph change on a published head with `FlowLifecycleRefused`, and there is no import path that opens a draft version.
- **Bulk `saveObjects` update semantics are not documented (finding 10).** Measured: the bulk upsert writes the union of the columns of all rows in a chunk and binds NULL where a row lacks one. An update therefore keeps an omitted property when no other row in the chunk carries it, and clears it when another row does. The outcome depends on what else is in the batch.
- **Undeclared properties are dropped without a trace in the response (finding 12).** The single save logs a warning; the bulk save only logs at debug level; neither response says which properties were dropped.

## Proposed change

1. **Identity.** Flows get `slug` (unique per organisation and app; derived from the name when not sent, numbered on a clash) and `configuration` (the configuration or package the flow belongs to). A create may name its `uuid`; it is refused when any flow on the instance holds it. The flow list can be filtered by both.
2. **Export and import through the API.** `GET /api/flows/export` (by ids or configuration), `POST /api/flows/import/preview` and `POST /api/flows/import`. Administrator only. The document carries definition and identity, never owner, organisation, shares, pins, run state or webhook address tokens. An import matches by uuid, then by app and slug, in the caller's organisation. New flows arrive as disabled drafts. A changed graph on a published flow becomes a new draft version next to the published one; a changed graph on a draft edits that draft. Nothing is published by an import.
3. **UI.** The Flows page gets an Import flows header action (a modal with the preview) and an Export bulk action on the selection. Both administrator only.
4. **Bulk save semantics.** A bulk update writes the properties a row carries (an explicit null clears one) and keeps the properties it omits, for every row, whatever else is in the batch. Rows are upserted in groups of the same shape. The result says so in `updateMode: "merge"`. The single save still replaces (PUT) and `patchObject` still merges; both are now documented side by side.
5. **Dropped properties.** The drop behaviour does not change. The single save response lists them in `@self.droppedProperties`; the bulk save logs a warning once per schema and property and lists them per uuid in the result under `droppedProperties`.

## Out of scope

- Giving occ a user. occ config commands stay for the objects they already carry.
- Publishing on import.
- Matching configuration-level flows of OpenRegister's own configuration import (ConfigurationFlowTransfer) by slug; it now carries `slug` and `configuration` but still matches by uuid.
