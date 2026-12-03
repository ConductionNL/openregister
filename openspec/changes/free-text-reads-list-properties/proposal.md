---
kind: code
---

# Proposal: free-text-reads-list-properties

## Why

A dossiq case keeps the numbers other applications gave it in `formerReferences`, a list of `{application, reference}` that declares `matchType: exact`. A Woo request taken over from OpenCatalogi must be found by its old number (dossiq `woo-request-takes-over-from-opencatalogi`, REQ-WTO-004). helper-dossiq-2 found both search paths broken on that list (3 Dec 2026, live NC 34 + PostgreSQL 16, OpenRegister main):

- An operator-free term (`_search=WOO-2026-001`) never reads it: the substring path admits `type: string` only, while the parsed path already admits every property that declares a match type (`PropertySearchProfile::participatesInFreeText`).
- A parsed term (`_search=WOO-2026-X*`) reads it and answers 500 on PostgreSQL without accent folding: `COALESCE(t."former_references", '')` is not valid for a json column.
- Even read, `exact` compared the whole JSON text with the bare term, which never matches a list.

## What changes

- The operator-free path reads the same properties as the parsed path (the search profile's `participatesInFreeText`); without a profile it keeps its string-only rule.
- A column that is not text (list, object, number, boolean) is cast to text before the LIKE on that path, and on the parsed path on PostgreSQL (`COALESCE(col::text, '')`), as the UNION path and the folded comparison already do.
- On a list or object property, `exact` looks for the term as one whole quoted string value in the JSON text (`%"term"%`), `prefix` for a string value that starts with it (`%"term%`) (`StructuredValuePattern`). `fulltext` keeps the term's own pattern.

## Out of scope

- A JSON-path match (`jsonb_path_exists`): the LIKE on the JSON text is portable to MySQL/MariaDB and the same on every path. A term that equals a key name (`application`) also matches the key; identifiers are not key names.
- The dossiq side (the Woo takeover e2e 4.4) stays with the dossiq lane.
