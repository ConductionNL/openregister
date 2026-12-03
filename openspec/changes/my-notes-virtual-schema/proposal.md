# Proposal: my-notes-virtual-schema

## Why

The ministry movie (demo-ministry, 3 Dec 2026): Wouter puts a note on a mail's connected item from the Mail sidebar,
and his start page (launchpad, Vandaag) should list it under "Mijn notities". A note on an object is a Nextcloud comment
with objectType `openregister` and the object's uuid as objectId (NoteService). Nothing lists a person's notes across
objects: there is no Activity for them and no virtual schema, so no start-page widget can show them.

## What changes

- A read-only object-source provider `notes-source` projects the acting user's own notes on OpenRegister objects,
  newest first: `id`, `message`, `objectUuid`, `objectTitle`, `register`, `schema`, `objectUrl` (the owning app's deep
  link, else OpenRegister's object page) and `created`.
- Only the acting user's own comments, and only on objects that user can still read (looked up with RBAC and
  multitenancy on): a note on an object the reader lost is absent, exactly like a note that does not exist.
- It is seeded like `nc-task`: register `notes`, schema `nc-note` (schema:Comment), gated on the core `comments` app.
- `_search` matches the message or the object title; `limit` / `offset` page it.

A start page lists it as any object list over `notes/nc-note`; that board work stays in launchpad.
