## Why

An implementer who connects another system to OpenRegister needs a register's ID, UUID and slug. Today the register detail page shows none of them, so they look them up elsewhere (ConductionNL/openregister#16669).

## What changes

- The register detail page shows the register's ID, UUID and slug, each labelled, above the charts.
- Each identifier has a copy button that puts the value on the clipboard and confirms it.
- A register without a slug shows no slug row.

## Impact

Frontend only: `src/views/register/RegisterDetail.vue`. No new translation keys: the labels reuse `ID`, `Slug`, `UUID:` (colon dropped), `Copy {name}` and `Copied`.
