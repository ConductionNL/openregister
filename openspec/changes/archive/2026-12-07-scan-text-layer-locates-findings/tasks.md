# Tasks: scan-text-layer-locates-findings

## 1. Build

- [x] 1.1 `PdfTextLayerWords::words()`: the text-layer words of every scanned page with their boxes; a page without exactly one image drawn over the whole page has none.
- [x] 1.2 `ImageRedactionService::locateTextFindings()` reads them for a PDF without stored OCR words; `DocumentProcessingHandler::burnEmbeddedImages()` locates a PDF's findings before reading the decided regions.
- [x] 1.3 PHPUnit: `PdfTextLayerWordsTest` (words and boxes, locator finds a value, a one-run line is split, no image, two images, an image not covering the page, bytes that are no PDF), `ImageRedactionServiceTest` (a PDF without OCR words is located on its text layer).

## 2. Verify

- [x] 2.1 phpcs and phpstan on the changed files; the File unit suites; `openspec validate scan-text-layer-locates-findings --strict`.
  - 7 Dec 2026 (live-8, main 15c4405e): phpcs 0 errors on the four `lib/` files (the three warnings on `DocumentProcessingHandler` are on lines this change does not touch), phpstan `[OK] No errors`, phpmd clean on the two new classes and unchanged on `ImageRedactionService`. PHPUnit: `PdfTextLayerWordsTest` 7 OK; `tests/Unit/Service/File` 1437 run, the only errors the 7 `FileVersioningHandlerGoldenTest` ones (files_versions class redeclared by the booted server, environment); `tests/Unit/Files` 1674 OK; `tests/Unit/Service/Anonymisation` 217 OK.
- [x] 2.2 Live: filinq anonymise of a scanned page with a Tesseract text layer (BSN and e-mail decided redact, outputFormat pdf): text layer replaced, page image burned (OCR of the output finds neither value), `burnedRegionCount` 2.
  - 7 Dec 2026 (live-8): Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main 15c4405e with this change and ddn/sapp 305d78a1 (openregister#13627), filinq development 75942c6c, Tesseract 5 (nld), regex + `nl` pattern set, no image detector. A scanned A4 page (`tesseract scan.png out -l nld pdf`) with "BSN 123456782" and an e-mail: both found, decided redact, checked, anonymised with `outputFormat: pdf`. Before: page image unburned, `imageRedactionPending: true`, `burnedRegionCount: 0`, while the verdict said clean. After: text layer `BSN [SSN: 1] E-mail: [EMAIL: 2]`, the page image burned black over both values (Tesseract on the output reads neither), `imageRedactionPending: false`, `burnedRegionCount: 2`, verdict clean. Control: an mPDF born-digital PDF with the same values is replaced as text, nothing burned, verdict clean.

## 3. Archive

- [x] 3.1 Sync REQ-AIS-006 into `openspec/specs/image-anonymisation/spec.md` and archive.
