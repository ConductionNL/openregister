# Photos EXIF cache: strip stored GPS and survive a concurrent first view

## Why

Two findings from the review of the lazy EXIF cache (#21087, story #17992):

- A row cached before an administrator turned on GPS stripping is served without coordinates, but the row in `openregister_photo_exif` still holds them. Backups and direct database reads keep the location the switch is meant to remove.
- Two requests that view the same photo for the first time at the same moment both insert a row for one `file_id`. The unique index refuses the second insert, and that request answers 500.

A third finding came from a later review: the settings form stores `(bool) $photos['stripGps']`, so the text "false" turns stripping on.

## What changes

- On a cache hit while stripping is on, `PhotoExifCache` writes the stripped EXIF back when the stored copy still held GPS tags.
- `PhotoExifStore::save()` treats a unique-constraint violation on its insert as a lost race: the other request stored the same EXIF.
- The photos settings read `stripGps` as a form boolean and refuse a value that is not one.

## Impact

`lib/Service/Photos/PhotoExifCache.php`, `lib/Service/Photos/PhotoExifStore.php`, `lib/Service/Settings/ConfigurationSettingsHandler.php` and their unit tests. No schema change.
