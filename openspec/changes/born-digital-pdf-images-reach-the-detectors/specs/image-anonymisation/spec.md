## ADDED Requirements

### Requirement: A born-digital PDF's embedded images reach the detectors (REQ-AIS-005)

`ImageRedactionService::detectImage()` SHALL hand every installed detector the image of each PDF page that holds exactly one image XObject the burn can read, as PNG, with the 1-based page number, whether or not the file has OCR words. Every region a detector answers for that image SHALL be stored on that page, its box relative to the page's image, which is the image `PdfImageBurner` burns. A PDF without OCR words SHALL be detected only when it has at least one such page image and at least one chunk; its regions SHALL be stored on its first chunk. A PDF with neither SHALL still be reported not detected with the missing OCR step named. `ImageRedactionService::detectsPdfPageImages()` SHALL answer true when this applies, so a consuming app can tell an OpenRegister that looks at a born-digital PDF from one that does not.

#### Scenario: a signature in a born-digital PDF is found
<!-- @e2e exclude Needs a detector ExApp; covered by PHPUnit ImageRedactionServiceTest::testABornDigitalPdfHandsItsPageImageToTheDetectorAndStoresTheRegionOnThatPage. -->

- **GIVEN** a PDF exported from a word processor, with text chunks, no OCR words, and one embedded image on page 1
- **WHEN** detection runs and the detector answers one SIGNATURE region for that image
- **THEN** an `EntityRelation` of type SIGNATURE is stored for page 1 with the returned box, on the file's first chunk

#### Scenario: a born-digital PDF without an image is not called clean
<!-- @e2e exclude Server-side refusal; covered by PHPUnit ImageRedactionServiceTest::testABornDigitalPdfWithoutAnImageIsStillNotDetected. -->

- **GIVEN** a PDF with text only and no OCR words
- **WHEN** detection runs
- **THEN** no detector is called and the result says the file was not detected and names the missing OCR step

#### Scenario: a page with several images is skipped with its reason
<!-- @e2e exclude Library behaviour; covered by PHPUnit PdfImageBurnerTest::testAPageWithoutAnImageIsSkippedWithItsReason. -->

- **GIVEN** a PDF page holding no image or more than one
- **WHEN** its page images are read
- **THEN** the page is listed as skipped with the number of images it holds, and no image of it is handed to a detector
