---
kind: code
depends_on: []
---

# Proposal: render-remembers-an-unresolved-schema-ref

## Why

The object render resolves schemas through `RenderObject::getSchema()`, which
kept only hits. For every row of a list and every extended property,
`sourceRefTarget()` asks for the schema the property's `$ref` names. A `$ref`
that `SchemaMapper::find()` cannot resolve (a `#/components/schemas/<slug>`
path, which OpenRegister accepts as a reference elsewhere, or a schema that was
removed) threw, was not remembered, and ran up to three identifier queries
again for the next row. A single object render with an unknown schema asked
eight times. On the sandbox reference stack a 20-row list with one extended
property spent ~20 ms of ~115 ms per request in these repeated lookups.

## What changes

- `RenderObject::getSchema()` remembers a miss (null) as it remembers a hit,
  for as long as the render caches live; `clearCache()` forgets both.
- Nothing else: an unresolvable `$ref` still renders as before (no object
  source, the ordinary extend path).

## Out of scope

- Resolving `#/components/schemas/<slug>` paths in `SchemaMapper::find()`.
