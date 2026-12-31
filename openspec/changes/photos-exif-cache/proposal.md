# Proposal: per-photo EXIF cache with server-side GPS stripping

## Why

The spec promises that a photo's EXIF is extracted on first view and cached, and that an admin setting strips GPS
coordinates before the metadata is stored. Neither exists. The shipped design links albums, not files, so an album
link row cannot hold one photo's EXIF, and the lightbox in `@conduction/nextcloud-vue` reads EXIF in the browser and
hides GPS in the view layer, so the coordinates still reach the browser. Ruben decided on 28 Dec 2026 (#17992) to build a
server-side per-photo cache.

## What changes

- A table `openregister_photo_exif`, one row per file id and etag, holding the extracted EXIF as JSON.
- `GET /api/objects/{register}/{schema}/{id}/photos/{albumId}/files/{fileId}/exif` reads the cache, or extracts and stores it on first view.
- The admin setting `photos.stripGps` (default off). When on, GPS tags are dropped before the EXIF is stored, so the
  coordinates never leave the server. The original file is never modified.
- The lightbox switches to that endpoint (nextcloud-vue, a follow-up story).

## Out of scope

Re-reading EXIF of a file whose etag did not change; stripping GPS from the file itself.
