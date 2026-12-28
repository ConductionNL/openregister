## MODIFIED Requirements

### Requirement: Lazy EXIF

EXIF SHALL be extracted on first photo view per file and cached per file id and etag in `openregister_photo_exif`.

#### Scenario: EXIF extracted on first view

- **WHEN** a photo is viewed for the first time
- **THEN** the system MUST extract its EXIF and cache it, keyed on the file id and etag
- **AND** a second view of the unchanged file MUST be answered from the cache
- @e2e exclude covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php::testExifIsExtractedOnFirstView and tests/Unit/Service/Photos/PhotoExifCacheTest.php::testASecondViewIsAnsweredFromTheCache, the endpoint by tests/Unit/Controller/PhotoLinksControllerExifTest.php (phpunit); the lightbox that shows it lives in nextcloud-vue

### Requirement: Optional GPS Stripping

Admin setting `photos.stripGps` SHALL allow stripping GPS data from the cached EXIF. Default OFF (opt-in).

#### Scenario: GPS strip setting removes GPS data

- **GIVEN** GPS-strip setting enabled
- **WHEN** a photo's EXIF is extracted
- **THEN** the stored `exif_metadata` MUST NOT contain GPS coordinates
- **AND** the original file MUST NOT be modified
- @e2e exclude covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php::testTheGpsSettingKeepsGpsOutOfTheStoredExif and tests/Unit/Service/Photos/ExifGpsStripperTest.php (phpunit); the setting has no screen of its own yet
