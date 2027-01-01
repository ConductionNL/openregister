# Runtime schema API: the spec says what a schema write does

## Why

Four scenarios of `runtime-schema-api` ask for `reloadForSchema()` calls on the lifecycle, aggregation and other engines, and for a 204 on a forced delete. No class declares or calls `reloadForSchema`: a schema write invalidates the schema cache through `SchemaCacheHandler::invalidate()` and the engines read the declarative blocks from the schema when they are used. A forced delete answers 200, as `SchemasDestroySafetyTest` asserts. A scenario that describes behaviour the code does not have cannot be linked to a test.

## What changes

- The create, PATCH and PUT scenarios say what a write does: the response, the cache invalidation, and that the next read in the same worker sees the new block. No engine reloads.
- The forced delete answers 200 and invalidates the cache; its WARNING names the actor's user id next to the schema and the orphan count (`SchemasController::logForcedDelete` now adds `actor`).

## Out of scope

Linking each remaining scenario to its tests, which the story continues with.

Spec: `openspec/specs/runtime-schema-api/spec.md`
