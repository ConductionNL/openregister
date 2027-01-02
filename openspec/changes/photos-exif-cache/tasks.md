# Tasks

- [x] 1. `ExifGpsStripper`: drop GPS keys, the GPS section and its `SectionsFound` entry; unit test
- [x] 2. Migration: `openregister_photo_exif` (file_id, etag, exif_metadata, created) with a unique index on file_id; unit test
- [x] 3. `PhotoExifCache`: read by file id and etag, extract with `exif_read_data` on a miss, strip when `photos.stripGps` is on, store; unit tests for both scenarios
- [x] 4. `GET /api/objects/{register}/{schema}/{id}/photos/{albumId}/files/{fileId}/exif` with the photo-links access check; controller test. No Newman request: no CI stack installs NC Photos, so a request could only prove the 501
- [x] 5. The `photos.stripGps` admin setting (default off) in the settings handler
- [x] 6. Link both scenarios to their tests
- [ ] 7. Follow-up story in nextcloud-vue: the lightbox reads the endpoint
- [x] 8. `GET …/photos/{albumId}/files` lists a linked album's photos, so the lightbox has a photo to open (#22074)
