# Tasks

- [x] 1.1 `shareInFlight` / `readInFlight` keyed read sharing, forgotten on settle and by `forgetReadsInFlight()`
- [x] 1.2 `getRegister()` and `getSchema()` (per setItem) shared while in flight; `registerRead()` / `schemaRead()`
- [x] 1.3 `loadTranslationFacts()` takes the in-flight read before asking the server
- [x] 1.4 Jest: sharing, forgetting on write and failure; the Translate action waits for the reads in flight
- [x] 1.5 The object list and the live collection register their type with the register and schema slugs the stores hold, so nextcloud-vue's live subscription does not read the register and schema again to learn them
- [x] 1.6 Jest: refreshObjectList hands the slugs; golden snapshots carry the new argument
- [x] 2.1 Live: deep-linked object page before/after on the reference stack (PR body)
