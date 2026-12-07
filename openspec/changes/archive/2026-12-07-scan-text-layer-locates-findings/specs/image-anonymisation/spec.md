## ADDED Requirements

### Requirement: A scan's OCR text layer places its findings on the page image (REQ-AIS-006)

For a PDF without stored OCR words, locating the text findings SHALL read the text-layer words of every scanned page (one image XObject drawn over the whole page) with boxes as fractions of that page, and the anonymise call SHALL locate a PDF's findings before reading the decided regions. So a decided value of such a scan SHALL be replaced in the text layer and burned into the page image in one call. A page that is not a scan SHALL give no words.

#### Scenario: a scanned page with an OCR text layer is burned
<!-- @e2e exclude Needs Tesseract and filinq; checked live by the live lane (tasks 2.2) and covered by PHPUnit PdfTextLayerWordsTest::testTheWordsLocateAFindingTheWayOcrWordsDo. -->

- **GIVEN** a PDF page that is one scanned image with an invisible OCR text layer, holding a BSN decided redact
- **WHEN** the document is anonymised
- **THEN** the BSN is replaced in the text layer and the region it covers is burned into the page image

#### Scenario: a born-digital page gets no box
<!-- @e2e exclude Library behaviour; covered by PHPUnit PdfTextLayerWordsTest::testAPageWithoutAnImageIsNotAScan and ::testAnImageThatDoesNotCoverThePageIsNotAScan. -->

- **GIVEN** a PDF page with text and no image, or with an image that does not cover the page
- **WHEN** its text-layer words are read
- **THEN** it gives no words, and its findings are only replaced as text
