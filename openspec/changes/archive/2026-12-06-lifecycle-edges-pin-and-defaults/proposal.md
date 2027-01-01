# Lifecycle edges: a pinned definition and per-edge defaults

## Why

dossiq is moving a case's status from its own engine onto the `edges` mode
(dossiq change `case-status-on-the-openregister-edges-lifecycle`). Two things it
needs are missing from the mode archived on 6 December 2026:

1. **A pinned definition.** A case names the exact template version it runs on.
   `match` and `where` select by data properties only, so a case on version 3
   would be offered version 4's edges as soon as version 4 is the active one.
2. **Defaults.** `requires` and `actions` are per-edge keys. dossiq's published
   templates carry neither and are immutable, so every edge would need a data
   migration to name the app's one guard and one action.

Both are generic: any app with versioned definitions, or with one guard over all
its edges, has the same need.

## What changes

- `edges.pin` (optional): an object property holding a definition id or uuid.
  When the object carries a value there, the definition of the edges schema with
  that id is the definition; `match` and `where` are not read. A pin that names
  nothing readable refuses every move with `lifecycle-edges-no-definition`. It
  never falls back to `match`.
- `edges.defaults` (optional): values for `label`, `authorization`, `requires`
  and `actions`, used for each edge that does not set that key itself. An edge's
  own value always wins.
- The schema-save validator accepts both and refuses a malformed one with
  `lifecycle-edges-malformed`.

## What does not change

A block without `pin` or `defaults` resolves exactly as before. The static
`transitions` map, `graph` and `provider` modes are untouched.

## Impact

`LifecycleEdgesValidator`, `LifecycleEdgeList`, `LifecycleEdgeResolver`, their
unit tests, and the edges section of `docs/features/workflow-automation.md`.
