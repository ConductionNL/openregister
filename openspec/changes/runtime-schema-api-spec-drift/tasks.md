# Tasks

- [x] Rewrite the three engine-reload scenarios to what a write does (the response, `SchemaCacheHandler::invalidate()`, the next read in the same worker)
- [x] Force delete: the spec says 200, as `SchemasDestroySafetyTest` asserts; the WARNING context carries the actor's user id, with the unit test asserting it
- [x] Update `openspec/specs/runtime-schema-api/spec.md`
- [ ] Link each remaining scenario to its tests
