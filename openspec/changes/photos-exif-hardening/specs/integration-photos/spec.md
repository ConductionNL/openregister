## MODIFIED Requirements

### Requirement: Optional GPS Stripping

Admin setting SHALL allow stripping GPS data from EXIF at link time. Default OFF (opt-in). The setting SHALL be read as a boolean, and a submitted value that is not one SHALL NOT change it. While the setting is on, a cached row that still holds GPS tags SHALL be stripped in storage when it is read.

#### Scenario: GPS strip setting removes GPS data

- **GIVEN** GPS-strip setting enabled
- **WHEN** a photo is linked to an object
- **THEN** the stored `exif_metadata` MUST NOT contain GPS coordinates
- **AND** the original file MUST NOT be modified

#### Scenario: an earlier cached row is stripped in storage
@e2e exclude covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php (testARowCachedBeforeTheSettingIsStrippedInStorage): the stored row is database state that no page shows


- **GIVEN** `photos.stripGps` is on and a row cached earlier still holds GPS tags
- **WHEN** the photo's EXIF is read
- **THEN** the stored `exif_metadata` no longer contains GPS tags

#### Scenario: the text "false" switches stripping off
@e2e exclude covered by tests/Unit/Service/Settings/ConfigurationSettingsHandlerPhotosTest.php (testTheSwitchIsReadAsABoolean): the settings page sends a JSON boolean, so only a hand-made request can send the text


- **GIVEN** the settings form submits `stripGps` as the text "false"
- **WHEN** the settings are saved
- **THEN** GPS stripping is off, and a value that is not a boolean leaves the setting unchanged

### Requirement: Lazy EXIF

EXIF SHALL be extracted on first photo view per file and cached in the link row. Two first views of one photo at the same moment SHALL both succeed and store one row.

#### Scenario: EXIF extracted on first view

- **WHEN** a photo is viewed for the first time
- **THEN** the system MUST extract its EXIF and cache it in the link row

#### Scenario: two first views at once
@e2e exclude covered by tests/Unit/Service/Photos/PhotoExifStoreTest.php (testALostInsertRaceIsNotAnError): two requests cannot be made to hit the insert at the same moment from a browser test


- **GIVEN** no cached row for a photo
- **WHEN** two requests read its EXIF at the same moment
- **THEN** both answer 200 and one row is stored
