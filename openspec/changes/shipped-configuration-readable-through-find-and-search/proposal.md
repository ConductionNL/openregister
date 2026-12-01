---
kind: code
depends_on: []
---

# Shipped configuration readable through find and search

## Why

Live on OR main 43db8a43 + dossiq development (live-launchpad-1, 30 Nov 2026 08:11Z): a resident files
a Woo request through portaliq; the case is written in organisation Gemeente Zuiddrecht, the shipped
Woo case type lives in the Default Organisation. Every dossiq listener reads the case type through
`CaseTypeStore::findAsReader` = `ObjectService::find(_rbac: false, _multitenancy: true)`, the MagicMapper
organisation filter, which drops the case type as another organisation's row. The case opens with no
assigned group, confidentiality, status time, statutory term, case plan or custody holding.

Decision (FINISH-ORDER DECISIONS, 30 Nov 2026 08:38Z, option a): extend the 07:41Z rule
(references-read-shipped-configuration, `ReferenceTenantGuard` rule 5) to `ObjectService::find/search`:
rows owned by the Default Organisation are app-shipped configuration and readable from any
organisation; every other organisation's rows stay absolute.

## What changes

- `MagicOrganizationHandler::resolveOrganizationScope()` (the READ scope rendered by the list, find,
  related-object and native aggregation filters) adds the configured Default Organisation to a scope
  that names organisations (`in`, `in-or-null`), also inside an organisation context.
- New `resolveWriteScope()`: the caller's own organisations, unwidened. `MagicMapper::callerOrganisationsHold()`
  (update, bulk save/delete and orphan-deletion guards) asks it, so writes do not follow the widening.
- A single delete of a Default Organisation row by a caller outside the Default Organisation is refused
  (`MagicMapper::readsOnlyAsShippedConfiguration()`), since the row is now found where it used to be a 404.
- No Default Organisation configured, or an unreadable configuration (warning logged), widens nothing.
  A scope without organisations (`none`, `null-only`, `all`) is unchanged.

## Impact

- `lib/Db/MagicMapper/MagicOrganizationHandler.php`, `lib/Db/MagicMapper.php`,
  `lib/Db/MagicMapper/MagicAccessPredicateInterface.php`, `lib/Service/ObjectService.php`.
- Users of another organisation now see the Default Organisation's rows wherever RBAC lets them read
  the schema. On an instance where tenant data was kept in the Default Organisation this widens what
  other organisations read; that is the decision's stated trade-off (shipped configuration lives there).
