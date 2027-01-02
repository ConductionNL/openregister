---
status: done
---

# integration-photos Specification

## Purpose
Surfaces an object's linked image files as a dedicated Photos integration that shares the Files link table and filters by MIME type. Extracts and caches EXIF metadata lazily on first view, optionally strips GPS coordinates at link time (opt-in, leaving the original file untouched), and renders thumbnail chips for `photos` reference properties. File permissions govern visibility.
## Requirements
### Requirement: Photos Provider Registration

The system SHALL register `PhotosProvider` with id='photos', group='docs', requiredApp='photos', storage='link-table'.

#### Scenario: Provider registered

- **WHEN** the integration registry is built
- **THEN** the system MUST register `PhotosProvider` with id='photos', group='docs', requiredApp='photos', storage='link-table'
- @e2e exclude a provider method's return value with no screen of its own; asserted by LeafProvidersMetadataTest::testGreenfieldProviderContract (photos row)

### Requirement: Photos is Filtered Files View

Photos SHALL share the `openregister_file_links` table with Files; filtering is by MIME type at query time.

#### Scenario: Photo visible in both tabs

- **GIVEN** an object with a linked JPEG file
- **WHEN** user opens both Files tab and Photos tab
- **THEN** the same file MUST appear in both

### Requirement: Lazy EXIF

EXIF SHALL be extracted on first photo view per file and cached in the link row.

#### Scenario: EXIF extracted on first view

- **WHEN** a photo is viewed for the first time
- **THEN** the system MUST extract its EXIF and cache it in the link row
- @e2e exclude a cache rule with no screen of its own; covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php::testExifIsExtractedOnFirstView (phpunit)

### Requirement: Optional GPS Stripping

Admin setting SHALL allow stripping GPS data from EXIF at link time. Default OFF (opt-in).

#### Scenario: GPS strip setting removes GPS data

- **GIVEN** GPS-strip setting enabled
- **WHEN** a photo is linked to an object
- **THEN** the stored `exif_metadata` MUST NOT contain GPS coordinates
- **AND** the original file MUST NOT be modified
- @e2e exclude a storage rule with no screen of its own; covered by tests/Unit/Service/Photos/PhotoExifCacheTest.php::testTheGpsSettingKeepsGpsOutOfTheStoredExif (phpunit)

#### Scenario: Turning stripping on clears the coordinates of rows nobody views again

- **GIVEN** cached EXIF rows that hold GPS tags
- **WHEN** an administrator turns `photos.stripGps` on
- **THEN** a background job MUST remove the GPS tags from every stored row, without reading the photo files
- @e2e exclude background job over database rows, covered by PhotoGpsSweepTest, PhotoGpsSweepJobTest and ConfigurationSettingsHandlerPhotosTest

#### Scenario: An empty value does not change the switch

- **GIVEN** `photos.stripGps` is on
- **WHEN** the settings are saved with `stripGps` as an empty string
- **THEN** the switch MUST stay on
- @e2e exclude settings-handler rule, covered by ConfigurationSettingsHandlerPhotosTest

### Requirement: Widget Surfaces

The system SHALL render the standard four surfaces with grid/strip appropriate to each.

#### Scenario: Surfaces rendered

- **WHEN** the Photos integration renders
- **THEN** the system MUST provide the standard four surfaces with grid/strip appropriate to each
- @e2e tests/e2e/ci/integration-photos-tab.spec.ts

### Requirement: Reference-Property Auto-Rendering

`referenceType: 'photos'` SHALL render thumbnail chip.

#### Scenario: Reference property renders thumbnail chip

- **WHEN** a property with `referenceType: 'photos'` is rendered
- **THEN** the system MUST render the thumbnail chip

### Requirement: Permission Inheritance

The system SHALL expose `requiresPermission() === null`; file permissions apply.

#### Scenario: Permission inherited from files

- **WHEN** `requiresPermission()` is evaluated for the Photos provider
- **THEN** it MUST return `null` so that file permissions apply
- @e2e exclude a provider method's return value with no screen of its own; asserted by LeafProvidersMetadataTest::testGreenfieldProviderContract (requiresPermission is null for every leaf, photos included)

