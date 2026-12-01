# Tasks: schema-hydrated-once-per-request

- [x] 1.1 `SchemaMapper::hydratedOnce()`: a stored row becomes a resolved schema at most once per id per request and is remembered under its id for unfiltered lookups; `loadAndCache()` and the scoped lookups' `firstStoredResolved()` go through it.
- [x] 1.2 `SchemaMapper::heldUnfiltered()`: a scoped lookup whose probe picks a row already hydrated takes that schema without reading the stored row or building it again.
- [x] 2.1 PHPUnit `SchemaMapperHydratedOncePerRequestTest`: scoped hit then `find(id)` shares one schema with no query; `find(id)` then a scoped lookup probes only; a scoped miss stays a miss; a filtered `find()` still runs its probe and a filtered miss still throws; `clearFindCache()` hydrates again.
- [ ] 3.1 Before/after timing of an object list read on the sandbox reference stack, in the PR body.
