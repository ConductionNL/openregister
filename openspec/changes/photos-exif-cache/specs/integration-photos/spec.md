## MODIFIED Requirements

### Requirement: Lazy EXIF

EXIF SHALL be extracted on first photo view per file and cached per file id and etag in `openregister_photo_exif`.

#### Scenario: EXIF extracted on first view

- **WHEN** a photo is viewed for the first time
- **THEN** the system MUST extract its EXIF and cache it, keyed on the file id and etag
- **AND** a second view of the unchanged file MUST be answered from the cache
- @e2e exclude covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php::testExifIsExtractedOnFirstView and tests/Unit/Service/Photos/PhotoExifCacheTest.php::testASecondViewIsAnsweredFromTheCache, the endpoint by tests/Unit/Controller/PhotoExifControllerTest.php (phpunit); the lightbox that shows it lives in nextcloud-vue

#### Scenario: The photos of a linked album are listed

- **GIVEN** an object with a linked NC Photos album that holds photos
- **WHEN** a user who can read the object calls `GET /api/objects/{register}/{schema}/{id}/photos/{albumId}/files`
- **THEN** the system MUST answer `{ results: [{ fileId, name, mimetype, previewUrl }] }` in the album's order, so a photo can be opened and its EXIF asked for
- @e2e exclude covered by tests/Unit/Service/Photos/AlbumPhotoFileTest.php::testALinkedAlbumListsItsPhotosInOrder and tests/Unit/Controller/PhotoExifControllerTest.php::testALinkedAlbumListsItsPhotos (phpunit); no CI stack installs NC Photos, and the tab that lists them lives in nextcloud-vue

#### Scenario: Only a linked album of a readable object is listed

- **GIVEN** an album id that is not linked to the object, an object the caller cannot read, or no NC Photos app
- **WHEN** the album's photos are asked for
- **THEN** the system MUST answer 404 (not linked or not readable) or 501 `APP_NOT_AVAILABLE` (no Photos) and list nothing
- @e2e exclude covered by tests/Unit/Controller/PhotoExifControllerTest.php::testAnAlbumNotLinkedToTheObjectIsNotFound, ::testTheAlbumOfAnUnreadableObjectIsNotListed and ::testWithoutPhotosTheListAnswers501, and tests/Unit/Service/Photos/AlbumPhotoFileTest.php::testAnUnlinkedAlbumIsNotListed (phpunit)

### Requirement: Optional GPS Stripping

Admin setting `photos.stripGps` SHALL allow stripping GPS data from the cached EXIF. Default OFF (opt-in).

#### Scenario: GPS strip setting removes GPS data

- **GIVEN** GPS-strip setting enabled
- **WHEN** a photo's EXIF is extracted
- **THEN** the stored `exif_metadata` MUST NOT contain GPS coordinates
- **AND** the original file MUST NOT be modified
- @e2e exclude covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php::testTheGpsSettingKeepsGpsOutOfTheStoredExif and tests/Unit/Service/Photos/ExifGpsStripperTest.php (phpunit); the setting has no screen of its own yet
