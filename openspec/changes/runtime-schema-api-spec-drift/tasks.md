# Tasks

- [x] Rewrite the three engine-reload scenarios to what a write does (the response, `SchemaCacheHandler::invalidate()`, the next read in the same worker)
- [x] Force delete: the spec says 200, as `SchemasDestroySafetyTest` asserts; the WARNING context carries the actor's user id, with the unit test asserting it
- [x] Update `openspec/specs/runtime-schema-api/spec.md`
- [x] Link the four scenarios this change rewrote to their tests (three new unit tests for the writes, the force-delete test asserts the actor)
- [ ] Link the other scenarios of the spec that carry no @e2e line yet
