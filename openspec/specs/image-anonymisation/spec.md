# image-anonymisation Specification

## Purpose

The seam that finds and burns regions in page images, standalone images and images inside office files, so a scan is redacted like text and an image nobody could look at is never reported clean.

## Requirements

### Requirement: Images and image content are detected through one seam (REQ-AIS-001)

`ImageRedactionService::detectImage()` SHALL return regions for standalone images (PNG, JPEG, TIFF, WebP), image XObjects in PDF pages and images in DOCX and ODT media. A region SHALL carry `page` (null for a standalone image), `box` (`x`, `y`, `w`, `h`, each between 0 and 1 relative to the image), `entityType`, `confidence` and `source` (`ocr-text` or the detector name and version). Text entities SHALL be located through OCR word boxes passed to `TextExtractionService::extractFromProvidedText()` as `words: [{text, page, box}]`, or over HTTP through `PUT /api/files/{fileId}/text` with the body `{text, words?, entityTypes?}`, which SHALL require the right to change the file (an object's file: the object's read and addFiles rules; any other file: writable in the caller's own tree), SHALL refuse a box outside the image with 400 before anything is stored, and SHALL answer the stored text as `GET` does. Each region SHALL be stored as an `EntityRelation` with `page` and `box`.

#### Scenario: a name on a scanned page gets a box

- **GIVEN** an image-only PDF page whose OCR words, with boxes, contain "Jan Jansen"
- **WHEN** detection runs on the file
- **THEN** an `EntityRelation` of type PERSON is stored with page 1 and the box that covers both words

#### Scenario: an OCR engine gives a scan its words over HTTP
<!-- @e2e tests/e2e/ci/image-redaction.spec.ts -->

- **GIVEN** a JPEG of a letter and the text an OCR engine read from it, with the box of every word
- **WHEN** a caller who may change the file sends them with `PUT /api/files/{fileId}/text`, an officer marks "Jan Jansen" as a PERSON and the file is anonymised
- **THEN** the `_anonymized` copy has the name's region filled and the rest of the page unchanged, and a box outside the image was refused with 400

#### Scenario: an image with no OCR input cannot be called clean
<!-- @e2e exclude Server-side refusal; covered by PHPUnit ImageRedactionServiceTest::testAnImageWithoutOcrIsNotDetectable. -->

- **GIVEN** a PNG for which no OCR words were provided
- **WHEN** detection runs
- **THEN** the result says the file was not detected and names the missing OCR step, and no "no findings" result is recorded

### Requirement: Region detectors plug into the seam and an absent one is never read as run (REQ-AIS-002)

A detector SHALL implement `IImageRegionDetector::detect(string $imageBytes, ?int $page): array{regions: list<array>, detector: array{name: string, version: string}}` and be registered with the seam. The anonymiq ExApp SHALL be reached through an adapter that calls its route `POST /api/v1/image/regions` with `{image: <base64>, page}` and expects the same return keys. When the file settings choose the external OpenAnonymiser endpoint, or the ExApp is not enabled and an endpoint is set, the adapter SHALL call the same route on that endpoint with the configured HTTP Basic credentials; a non-2xx answer SHALL be a failed run. Every detection run SHALL record per registered detector `ran`, `not-installed` or `failed` with the reason. When no detector ran, the run SHALL record `objectDetection: not-run`. A detector MAY name the classes it looked for (`detector.classes`, anonymiq offers a class only when its model reaches the recall floor); the run SHALL record them per detector, intersected over the pages, and expose `checkedClasses`, which SHALL be null (unknown) when a detector that ran did not name its classes, so a class nobody looked for is never read as checked.

#### Scenario: anonymiq finds a signature

- **GIVEN** the anonymiq ExApp installed and returning one SIGNATURE region for page 2
- **WHEN** detection runs on the PDF
- **THEN** an `EntityRelation` of type SIGNATURE is stored for page 2 with the returned box and `source` naming anonymiq and its version

#### Scenario: a class anonymiq does not offer is not read as checked

- **GIVEN** anonymiq answering `detector.classes: [SIGNATURE]` (FACE has no model past its recall floor)
- **WHEN** detection runs on a scanned PDF and finds nothing
- **THEN** the run records `checkedClasses: [SIGNATURE]`, so the absence of faces is not read as a page without faces
- @e2e exclude a detection record with no screen of its own; asserted by phpunit:Service\File\ImageRedactionServiceTest::testARunRecordsOnlyTheClassesTheDetectorChecked

#### Scenario: no detector installed

- **GIVEN** anonymiq not installed
- **WHEN** detection runs on an image
- **THEN** the run records `objectDetection: not-run` with the reason `not-installed`
- @e2e exclude the recorded detection outcome, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\ImageSeamValuesTest::testNoDetectorThatRanMeansObjectDetectionNotRun

### Requirement: Decided regions are burned into the pixels (REQ-AIS-003)

`ImageRedactionService::redactImage()` SHALL paint every region whose `EntityRelation` is not marked `skipAnonymization` as an opaque fill into the pixel data, re-encode the image, and strip EXIF, XMP, IPTC and embedded thumbnails. It SHALL NOT draw an overlay, annotation or separate layer. For a PDF it SHALL replace each affected image XObject with the burned raster; a region whose box covers the whole page SHALL instead replace that page by a uniform fill, whatever the page holds (text, vectors, several images), keeping its size and position, so that no content of the original page survives in the output. For DOCX and ODT it SHALL replace the affected media file. The output SHALL be the `_anonymized` sibling the text path writes. After burning, every burned region SHALL be uniform fill when read back, and an OCR re-read supplied by the caller, when present, SHALL NOT contain any redacted value.

#### Scenario: a photographed form is redacted
- **GIVEN** a JPEG with a decided PERSON region
- **WHEN** the officer anonymises the file
- **THEN** an `_anonymized` JPEG is written whose region pixels are one fill colour, with no EXIF or XMP

#### Scenario: an image-only PDF page is redacted

- **GIVEN** a scanned PDF with a decided region on page 1
- **WHEN** it is anonymised
- **THEN** the page's image XObject is replaced by a burned raster, the original image stream is absent from the output, and no annotation is added
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\ImageRedactionServiceTest::testAnImageOnlyPdfPageIsBurnedNotOverlaid

### Requirement: Every redaction path reaches the seam (REQ-AIS-004)

`FileService::anonymizeDocument()` SHALL send image files and the image content of PDF and office files through `redactImage()` in the same call that handles their text. A path that calls `FileService::anonymizeDocument()` directly, as opencatalogi's `DocumentRedactor` does, SHALL get the same result as `POST /api/files/{id}/anonymize`.

#### Scenario: opencatalogi's path burns images too

- **GIVEN** a PDF with a decided text entity and a decided image region
- **WHEN** `FileService::anonymizeDocument()` is called the way `DocumentRedactor` calls it
- **THEN** the text is replaced and the region is burned in one output file
- @e2e exclude covered by tests/Unit/Service/FileServiceImageRouteTest.php::testADirectServiceCallBurnsImageRegions and tests/Unit/Service/FileServiceImageRouteTest.php::testTheReleasesPositionalEntityListBurnsTheRegionsToo (phpunit)

### Requirement: A born-digital PDF's embedded images reach the detectors (REQ-AIS-005)

Detection SHALL hand every installed detector the image of each PDF page that holds exactly one readable image XObject, as PNG with its 1-based page, with or without OCR words. A region found in it SHALL be stored on that page, its box relative to that image, which is the image the burn replaces. A PDF without OCR words SHALL be detected only when it has such a page image and a chunk to store regions on, and `detectsPdfPageImages()` SHALL answer true so a consuming app can tell.

#### Scenario: a signature in a born-digital PDF is found

- **GIVEN** a PDF exported from a word processor, with text chunks, no OCR words, and one embedded image on page 1
- **WHEN** detection runs and the detector answers one SIGNATURE region for that image
- **THEN** an `EntityRelation` of type SIGNATURE is stored for page 1 with the returned box, on the file's first chunk
- @e2e exclude PDF processing on the server, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\ImageRedactionServiceTest::testABornDigitalPdfHandsItsPageImageToTheDetectorAndStoresTheRegionOnThatPage

#### Scenario: a born-digital PDF without an image is not called clean
<!-- @e2e exclude Server-side refusal; covered by PHPUnit ImageRedactionServiceTest::testABornDigitalPdfWithoutAnImageIsStillNotDetected. -->

- **GIVEN** a PDF with text only and no OCR words
- **WHEN** detection runs
- **THEN** no detector is called and the result says the file was not detected and names the missing OCR step

#### Scenario: an image whose colour space is an indirect reference is read

- **GIVEN** a PDF page image written as `/ColorSpace 7 0 R`, object 7 holding `[/ICCBased 6 0 R]` (as PyMuPDF and many other producers write it)
- **WHEN** its page images are read and a region on it is burned
- **THEN** the colour space is read through object 7, the page image reaches the detectors and the region is burned; a reference to a missing object is still refused
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\File\PdfImageBurnerTest::testAnIndirectIccColourSpaceIsReadThroughItsObject

#### Scenario: a JPEG wrapped in ASCII85 is read

- **GIVEN** a PDF page image whose filters are `[/ASCII85Decode /DCTDecode]` (reportlab's default for a JPEG)
- **WHEN** its page images are read and a region on it is burned
- **THEN** the ASCII85 text is decoded before the JPEG, the page image reaches the detectors and the region is burned; ASCII85 that does not decode is refused with that reason
- @e2e exclude PDF processing on the server, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PdfImageBurnerTest::testAnAscii85WrappedJpegIsReadAndBurned and phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PdfImageBurnerTest::testAscii85DecodesTheReferenceForms

#### Scenario: a page with several images is skipped with its reason

- **GIVEN** a PDF page holding no image or more than one
- **WHEN** its page images are read
- **THEN** the page is listed as skipped with the number of images it holds, and no image of it is handed to a detector
- @e2e exclude PDF processing on the server, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PdfImageBurnerTest::testAPageWithTwoImagesIsSkippedWithItsCount and phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PdfImageBurnerTest::testAPageWithoutAnImageIsSkippedWithItsReason

### Requirement: A scan's OCR text layer places its findings on the page image (REQ-AIS-006)

For a PDF without stored OCR words, locating the text findings SHALL read the text-layer words of every scanned page (one image XObject drawn over the whole page) with boxes as fractions of that page, and the anonymise call SHALL locate a PDF's findings before reading the decided regions. So a decided value of such a scan SHALL be replaced in the text layer and burned into the page image in one call. A page that is not a scan SHALL give no words.

#### Scenario: a scanned page with an OCR text layer is burned

- **GIVEN** a PDF page that is one scanned image with an invisible OCR text layer, holding a BSN decided redact
- **WHEN** the document is anonymised
- **THEN** the BSN is replaced in the text layer and the region it covers is burned into the page image

#### Scenario: a word's first glyph outside the layer's box is still burned

- **GIVEN** a scan whose OCR layer places a BSN one glyph to the right of where its first digit is drawn (Tesseract does this)
- **WHEN** the BSN is burned
- **THEN** the word's box reaches one character width left of the layer's start, so no digit stays readable
- @e2e exclude covered by tests/Unit/Service/File/PdfTextLayerWordsTest.php::testAWordsBoxReachesOneCharacterBeforeWhereTheLayerPutsIt (phpunit)

#### Scenario: a born-digital page gets no box

- **GIVEN** a PDF page with text and no image, or with an image that does not cover the page
- **WHEN** its text-layer words are read
- **THEN** it gives no words, and its findings are only replaced as text
- @e2e exclude PDF processing on the server, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PdfScanPageDirectTest::testNoOrSeveralImagesIsNoScan and phpunit:OCA\OpenRegister\Tests\Unit\Service\File\PdfScanPageDirectTest::testAnImageNotCoveringThePageIsNoScan
