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

- The object list (`refreshObjectList`) and the live collection subscription
  register their object type with the register and schema slugs the stores
  already hold (`registerObjectType`'s documented fourth argument), so
  nextcloud-vue's live subscription no longer reads the register and schema
  again just to learn their slugs: two requests fewer on every object list and
  deep-linked object page.

- Whichever view registers a register/schema type first, the type ends up with
  the slugs the stores hold: the record page registered it without them for its
  object subscription before the list context had loaded, so the list's live
  collection subscription still read the register and schema again on a deep
  link. The Follow toggle takes the page's schema read in flight instead of
  reading the schema a second time. Three requests fewer on a deep-linked
  record page.

## Impact
Client only: src/services/listPage.js, src/store/modules/register.js,
src/store/modules/schema.js, src/store/modules/object.js,
src/composables/liveCollectionSubscription.js, src/store/objectTypeSlugs.js,
src/views/object/ObjectDetails.vue. No API change.
