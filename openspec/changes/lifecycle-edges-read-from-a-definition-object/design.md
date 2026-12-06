# Design: lifecycle edges read from a definition object

## The block

```json
"x-openregister-lifecycle": {
  "field": "status",
  "edges": {
    "schema": "workflowTemplate",
    "match": { "caseType": "caseType", "variant": "variant" },
    "where": { "lifecycleStatus": "published", "isActive": true },
    "list": "transitions",
    "keys": {
      "id": "id",
      "from": "fromStatus",
      "to": "toStatus",
      "label": "label",
      "authorization": "allowedGroups",
      "requires": "guard",
      "actions": "actions"
    }
  }
}
```

- `schema` (required): slug of the definition schema, resolved in the object's
  own register first, then by slug, like `graph.schema`.
- `match` (required, non-empty): definition property to object property. A
  definition matches when every pair is equal. An object property that is empty
  matches a definition property that is empty or absent, so dossiq's
  "absent variant means the route `standaard`" is the app's normalisation to keep
  in its data, not a rule here.
- `where` (optional): definition property to a constant scalar.
- `list` (required): the definition property holding the edges, an array or a
  JSON-encoded array (dossiq stores a string).
- `keys` (optional): the key names inside one edge. Defaults are the static map's
  own names: `id`, `from`, `to`, `label`, `authorization`, `requires`, `actions`.

## One resolver, one shape

`LifecycleEdgeResolver::transitionsFor(ObjectEntity, Schema, edgesBlock)` returns
the map the static path already reads, `array<string, {from, to, label?,
authorization?, requires?, actions?}>`, keyed by the edge id. `from` may be a
string or a list, exactly as in the static map. Every consumer that today reads
`annotation['transitions']` asks `LifecycleTransitionResolver` for the
transitions of the object instead, and that resolver answers the static map, or
the edge resolver's map when `edges` is declared. So the authorization gate,
the guard, the actions, the write boundary and the audit row are the static
path's own code, reached with data-sourced transitions. There is no second
engine to drift.

Why not reuse `graph`: graph moves have no per-edge object, which is why
`LifecycleGraphValidator::unsupported()` refuses `condition` and `autoWhen`.
Edges have one, so they get everything a static transition gets.

Why not keep `provider`: a provider performs the write, so OpenRegister cannot
promise the save path enforces what the definition says. With edges it can.

## Fail closed

- No definition matches: no actions offered; a direct write of the field is
  refused with `lifecycle-edges-no-definition`.
- More than one matches: same, `lifecycle-edges-ambiguous-definition`. Picking
  the newest would silently run a route nobody chose.
- The list does not decode to an array of objects, or an edge lacks `from` or
  `to`: that edge is skipped and logged at warning level; the rest stay. A list
  that yields no edge at all behaves as "no definition" (refused), never as
  "anything goes".
- An edge without an id gets `edge-<n>` (its position), stable while the
  definition is unchanged. Published definitions are immutable in dossiq, so this
  is enough; an app that edits a live list should give edges ids.

## Initial state

Unchanged: `initial` (string or object form) still seeds the field on create.
`edges` only governs moves.

## Cost

One definition lookup per object per request, memoised on (schema id, match
values, where values). `availableActions()` for a list page of 50 cases of the
same case type is one lookup.

## Validation at schema save

`LifecycleAnnotationValidator` accepts `edges` and refuses: a missing or empty
`schema`, `match` or `list` (`lifecycle-edges-missing-key`); a `match` or `where`
that is not an object of strings or scalars (`lifecycle-edges-malformed`); `keys`
with a non-string value (`lifecycle-edges-malformed`); `edges` beside a non-empty
`transitions`, `graph` or `provider` (`lifecycle-edges-mode-conflict`, worded
like the existing `lifecycle-provider-mode-conflict`). The definition schema's existence is a runtime concern, as for `graph`.
