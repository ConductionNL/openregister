# Tasks

- [x] 1.1 `shareInFlight` / `readInFlight` keyed read sharing, forgotten on settle and by `forgetReadsInFlight()`
- [x] 1.2 `getRegister()` and `getSchema()` (per setItem) shared while in flight; `registerRead()` / `schemaRead()`
- [x] 1.3 `loadTranslationFacts()` takes the in-flight read before asking the server
- [x] 1.4 Jest: sharing, forgetting on write and failure; the Translate action waits for the reads in flight
- [x] 1.5 The object list and the live collection register their type with the register and schema slugs the stores hold, so nextcloud-vue's live subscription does not read the register and schema again to learn them
- [x] 1.6 Jest: refreshObjectList hands the slugs; golden snapshots carry the new argument
- [x] 2.1 Live: deep-linked object page before/after on the reference stack (PR body)
- [x] 1.7 A type registered without slugs first (the record page's object subscription, before the list context has loaded) gets the slugs the stores hold when the list registers or subscribes to it (`ensureTypeWithSlugs` in src/store/objectTypeSlugs.js, used by `refreshObjectList`, `ensureLiveObjectType` and the record page's `registerLiveType`), so the deep-linked record page no longer reads `registers/{id}` and `schemas/{id}?register=` again for the live collection subscription
- [x] 1.8 The Follow toggle's `recordSchema()` takes the page's schema read in flight (`schemaRead`) before asking the server: its `getSchema(id)` used another share key than the list context's `getSchema(id, { setItem: true })`, so the schema was read twice
- [x] 1.9 Jest: objectTypeSlugs.spec.js, liveCollectionSubscription.spec.js, the Follow toggle takes the read in flight; golden snapshots carry the slugs argument
- [ ] 2.2 Live: deep-linked object page before/after for 1.7 and 1.8 on the reference stack (PR body)
