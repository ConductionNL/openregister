# Proposal: user-preferences-in-the-page

## Why
Every OpenRegister list page (Registers, Schemas, and every other CnIndexPage
with personal columns) asks `GET /api/preferences/columns.<list>` in its boot
wave, a whole Nextcloud request (~40-65 ms of php CPU) for a value most readers
never set. nextcloud-vue (user-preferences-from-initial-state) answers
preference reads from a `user_preferences` initial state when the page carries
it.

## What changes
- `ShellBootReads` carries every preference the signed-in reader keeps in
  OpenRegister (`pref_*` user values) as `user_preferences`
  `{ values: { <stored key without pref_>: <stored value> } }`; an empty set is
  `{ values: {} }`, so every key reads as never set without a request.
- Past 32 KB of stored values the key is left out and the app asks for each
  preference as before.

## Impact
One initial-state key on OpenRegister's SPA and dashboard renders. Takes effect
once OpenRegister's nextcloud-vue includes user-preferences-from-initial-state;
before that the key is unused.
