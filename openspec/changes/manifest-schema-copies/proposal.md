# The manifest spec allows the runtime copy of the schema

## Why

The scenario "Schema is referenced, not duplicated" allows a vendored copy of the v2 manifest schema only under `tests/schemas/`. Since form-body validation, `FormBodyValidator` reads a second, identical copy at `lib/Settings/schemas/app-manifest-v2.schema.json` at runtime, because PHP cannot load the schema from the npm package. The scenario could not be proven without changing the spec or moving the runtime read. Story #22855, found while working #22277.

## What changes

- The scenario names both allowed locations: `tests/schemas/` (CI fallback) and `lib/Settings/schemas/` (runtime).
- A unit test fails when `$schema` in `src/manifest.json` is not the canonical URL, when a third copy appears, or when the two copies differ.
