# Lifecycle edges: a value for an empty match

## Why

In the `edges` mode `match` compares an object property with a definition
property, and an empty object value matches only an empty or absent definition
property. dossiq stores its default route explicitly: every workflow template
carries `variant: "standaard"`, while a case on the default route carries no
variant. Measured on the seeded dossiq demo (6 December 2026, dossiq change
`case-status-on-the-openregister-edges-lifecycle` task 1.2): with `match`
alone 0 of 19 cases resolve to a template; reading an empty variant as
`standaard` resolves all 19 to exactly one.

Backfilling a variant onto every stored case would be a data migration on every
instance. A named value for an empty match is generic: any app that writes its
default explicitly on the definition side has the same need.

## What changes

- `edges.matchIfEmpty` (optional): a map of definition property to a constant.
  When the object's value for that `match` pair is empty, the constant is used
  instead. A non-empty object value is used as it is.
- The schema-save check reports a `matchIfEmpty` that is not a map of scalars
  as `lifecycle-edges-malformed`, advisory like the other `lifecycle-edges-*`
  codes.

## What does not change

A block without `matchIfEmpty` resolves exactly as before, including the
"empty matches empty" rule.

## Impact

`LifecycleEdgeResolver::wantedValues()`, `LifecycleEdgesValidator`, their unit
tests, and the edges table in `docs/features/workflow-automation.md`.
