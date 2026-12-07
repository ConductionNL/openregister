# Tasks

- [x] 1.1 `shareInFlight` / `readInFlight` keyed read sharing, forgotten on settle and by `forgetReadsInFlight()`
- [x] 1.2 `getRegister()` and `getSchema()` (per setItem) shared while in flight; `registerRead()` / `schemaRead()`
- [x] 1.3 `loadTranslationFacts()` takes the in-flight read before asking the server
- [x] 1.4 Jest: sharing, forgetting on write and failure; the Translate action waits for the reads in flight
- [x] 2.1 Live: deep-linked object page before/after on the reference stack (PR body)
