# Design

## Where the data lives
Everything is in the Nextcloud comment: actor type/id and creation time in its columns, the rest
in `metaData`:

```json
{
  "externalId": "10023",
  "sourceLink": {"system": "tracker", "externalId": "10023", "url": "https://…", "version": "2026-12-01T10:00:00Z", "metadata": {"originalAuthor": "…"}},
  "actorDisplayName": "Jane Doe (tracker)"
}
```

`externalId` stays at the top level because existing dedupe and existing notes read it there.

## External actor
Nextcloud comments accept any actor type. `external` is used for authors that are not accounts.
The read model resolves the display name from metadata for any non-`users` actor, and sets
`isExternal: true` so a frontend renders a name without an avatar or profile link. Writing one is
limited to the object-note step run by an administrator: the note API builds its author from the
session, so a user cannot choose it.

## Failures per item
The step catches a `RuntimeException` per item and returns `_note: {outcome: failed, reason}`.
The object-rights refusal stays fatal: it is a configuration error, not an item error.
