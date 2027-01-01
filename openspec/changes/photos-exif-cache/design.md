# Design: per-photo EXIF cache

## D-1 Keyed on file id and etag

A photo's EXIF is cached per Nextcloud file id. The row also stores the file's etag; a request for a file whose etag
differs extracts again and replaces the row, so an edited photo never serves stale metadata. The album link row is
not touched: an album holds many photos and has no place for one photo's metadata.

## D-2 GPS is dropped before the row is written

`ExifGpsStripper` removes every top-level key starting with `GPS`, the `GPS` section and the `GPS` entry of
`SectionsFound`. It runs on the extracted array before storing when `photos.stripGps` is on. Switching the setting on
later does not rewrite earlier rows on its own: the endpoint strips on read as well, so a cached row extracted while the
setting was off is never served with coordinates.

## D-3 Access

The endpoint answers only for a file the caller can read through the album link of an object the caller can read, the
same check the photo links index uses.
