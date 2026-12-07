# The object page shares its context reads

## Why
A deep link to an object (`/objects/{register}/{schema}/{id}`) reads the record's
register and schema for the list context. For an administrator the Translate
action then read the same register and schema again whenever it asked before the
list context had stored them: two duplicate requests in the page's second wave,
side by side with nine others (ADR-124, requests per page).

## What changes
- `getRegister()` / `getSchema()` share a read of the same record while it is in
  flight (`shareInFlight` in services/listPage.js, forgotten on settle and on any
  write, like storeRequest's shared GETs), and expose it (`registerRead`,
  `schemaRead`).
- The Translate action's fact read takes the store's item, else the read in
  flight, and only otherwise asks the server.

## Impact
Client only: src/services/listPage.js, src/store/modules/register.js,
src/store/modules/schema.js, src/views/object/ObjectDetails.vue. No API change.
