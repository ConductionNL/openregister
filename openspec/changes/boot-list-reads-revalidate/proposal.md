# The boot list reads are revalidated, not resent

## What was wrong

Every OpenRegister page boots with two list reads: `GET /api/schemas` and
`GET /api/registers?_extend[]=schemas&_extend[]=@self.stats`. On an instance
with dossiq installed (27 registers, 297 schemas) they answer 1.16 MB and
1.35 MB of JSON. Both went out with Nextcloud's default
`Cache-Control: no-cache, no-store, must-revalidate`, so the browser could not
keep them: every page view rebuilt, sent and transferred both again, also
when nothing had changed since the previous view (the usual case). On the
OR Dashboard `GET /api/schemas` was the page's last API answer.

## What changes

- Both list answers carry an ETag over the final payload (the answer exactly
  as this caller receives it) and `Cache-Control: private, no-cache`, as the
  manifest endpoint already does.
- Nextcloud's `NotModifiedMiddleware` answers a matching `If-None-Match` with
  a 304 and no body. The browser revalidates on its own and hands the stored
  body to the page, so no client code changes.
- The answer is still computed on every request: a change in a schema, a
  register, a count in `@self.stats`, the caller or the request gives a new
  tag and a full answer. `private` keeps the answers out of shared caches.

## Out of scope

Slimming the registers read (its embedded schemas duplicate the schema list):
the register store's `schemas` objects are read in 33 files, so that needs a
consumer audit first.
