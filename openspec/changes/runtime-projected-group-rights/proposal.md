---
kind: code
---

# Proposal: runtime-projected-group-rights

## Why

`GroupRightsReconciler` (REQ-RAH-003) restores a product-owned group's rights to
what its app's configuration declares and removes every other rule of that
group. It runs at the end of every app's configuration import and hourly in
`GroupReconcilerJob`.

Some apps write rules for their own groups after import. dossiq's
`CaseTeamAccessProjector` gives each handling team read and update on the case
schema over the case types it handles (`{group: behandelaars, match: {caseType:
{$in: [...]}}}`). Those rules are not in the import-time declaration, so the
reconciler removes them: live, a handling-team member lists their cases, then
none right after any other app is enabled, and on every instance within the
hour.

Decided (FINISH-ORDER.md DECISIONS, 28 Nov 2026, help-dossiq 20:04Z option a):
OpenRegister gives apps a contract to declare their runtime-projected rules; the
app keeps declaring everything it owns, and no app writes an OpenRegister
internal key.

## What changes

- New Kernel contract `RuntimeGroupRightsInterface` (bound to
  `Service/Authorization/RuntimeGroupRights`): `declare(appId, kind, slug,
  authorization)` replaces the runtime-declared rules of one schema or register
  the app ships; an empty block withdraws it. `forApp(appId)` reads them back.
  Stored under `runtime_group_rights_<app>` in the shape the import stores.
- `GroupRightsReconciler` reconciles against the configuration's declared rights
  plus the runtime-declared ones, for the app's own declared groups only and on
  the app's own registers and schemas only. A runtime rule for any other group is
  ignored, so the contract can never make the reconciler grant another group
  anything.

## Consumer

dossiq `CaseTeamAccessProjector` calls `declare('dossiq', 'schema', 'case',
$desired)` before it writes the merged block, resolved from the container by the
interface name (optional, like the other OpenRegister services it reads).
