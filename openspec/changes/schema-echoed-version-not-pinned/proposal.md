---
kind: code
depends_on: []
---

# Proposal: schema-echoed-version-not-pinned

## Summary

A schema update whose body sends back the version that is already stored does not pin that version. The version is computed from the classified change as usual, so an acknowledged breaking change raises the major version.

## Why

openregister#17060: an API client updated a schema with `acknowledgeBreaking=true` and the major version did not go up. A client that PUTs the whole schema it fetched also sends its `version`. `SchemasController::versioned()` treated any `version` in the body as pinned and skipped the computed next version, so a breaking change kept the old version.

## What changes

- `SchemasController::versioned()` treats a body `version` as pinned only when it differs from the stored version. A body that echoes the stored version gets the computed next version: major for breaking, minor for an added optional property, patch for the rest.
- A body with a different `version` still pins it, as before.

## Story

ConductionNL/openregister#17402 (refined from openregister#17060).
