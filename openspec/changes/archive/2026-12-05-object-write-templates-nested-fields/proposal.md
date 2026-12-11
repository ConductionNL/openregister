---
kind: code
---

# Proposal: object-write-templates-nested-fields

## Summary

An object-write step's `fields` may hold a nested map, for an object property:
`address: {streetName: "{{answers.straat}}", houseNumber: "{{answers.nr}}"}`.
Today only top-level string values are templated; a nested map is written
literally, placeholders and all. A placeholder that resolves to text ("8") also
lands as text in an integer property, which the save refuses. Both made a case
transition that moves an organisation's address fail ("the object was not
written") while the case status moved on.

## What changes

- Placeholders inside a nested map in `fields` are resolved, key by key, under
  the same `onMissing` policy (a failure names the dotted path). A nested map
  whose every key is missing is omitted, never written as `{}`. A list stays a
  literal.
- The built payload is cast to the target schema's declared scalar types:
  text that is exactly a whole number goes to an `integer` property as an int,
  a decimal to a `number`, "true"/"false" to a `boolean`. Anything else is left
  alone, so the save's validation still refuses a genuinely wrong value.

## Why generic

Every app that writes through `openregister.object-write` (flows, dossiq's
`writeObject` transition action, synchronisations) templates from items whose
values are often text: form answers, query strings, CSV rows.
