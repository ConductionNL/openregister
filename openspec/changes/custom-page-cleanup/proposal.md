# Custom page cleanup

## Why
Every page left in OpenRegister should be a real place. Two custom pages are
duplicates of the object detail page: `integrationsView`, a standalone host for
the integration widget made for a screenshot harness, and `objectDetail`, which
reuses the objects index with a param watch.

## What changes
- `integrationsView` is removed: manifest page, registry entry, component, PHP
  action and route. A link to `/integrations/:register/:schema/:objectId` still
  works: it redirects to the object detail page of the same record, where the
  integrations tab shows the same widget.
- The e2e specs that opened the standalone page open the object detail page.
- `objectDetail` is not changed here: three callers use its route name and the
  declarative detail page that reads register and schema from route params is
  a nextcloud-vue gap. It stays open on the story.

## Impact
No change for users. Nothing links to the removed route any more.
