# Tasks: born-digital-pdf-images-reach-the-detectors

## 1. Build

- [x] 1.1 `PdfImageBurner::pageImages()`: the one image per page as PNG, the other pages skipped with the reason (`ImageRegionNotBurnableException::$reason` made public).
- [x] 1.2 `ImageRedactionService::detectImage()`: hand PDF page images to the detectors with their page, with or without OCR words; regions on that page; a born-digital PDF's regions on its first chunk.
- [x] 1.3 PHPUnit: `PdfImageBurnerTest` (page image read, page without image skipped), `ImageRedactionServiceTest` (born-digital PDF found and stored on page 1 and the first chunk, no image still not detected, no chunk not detected, scanned PDF hands its page image too); the existing image and PDF anonymise suites stay green.

## 2. Verify

- [x] 2.1 phpcs and phpstan on the changed files; `openspec validate born-digital-pdf-images-reach-the-detectors --strict`.
  - 6 Dec 2026 (dossiq-1): `openspec validate --strict` valid; `php -l` clean on the 5 PHP files. phpcs, phpstan and PHPUnit not run: composer could not install the vendor tree in this sandbox (GitHub dist downloads refused).
  - 6 Dec 2026 (or-x2, main 3dbd4cf2): `tests/Unit/Service/File/` 1519 OK (the eight new born-digital / page-image tests run, none skipped); phpcs clean on the three `lib/` files (phpcs.xml scope is `lib/`); phpstan `[OK] No errors` on them.
- [x] 2.2 filinq `image-redaction` 3.1: the scenario "Born-digital PDF with an embedded image is reached" ticked against this (filinq's `ImageRedactionService::detect()` stops flagging such a PDF `embedded_images_unsupported` once OpenRegister detects it).
  - 6 Dec 2026 (or-x2): filinq#2687 (merged, ffe9021) asks `detectsPdfPageImages()` and sends such a PDF to the seam instead of flagging it; filinq `tests/unit/Service/Review/` 152 OK here (`testABornDigitalPdfWithEmbeddedImagesGoesToASeamThatReadsPdfPageImages`, `testTheSeamSaysWhetherItLooksAtPdfPageImages`). The live run with a detector ExApp stays filinq image-redaction 3.1's own task (no detector ExApp in the sandbox).

## 3. Archive

- [x] 3.1 Sync REQ-AIS-005 into `openspec/specs/image-anonymisation/spec.md` and archive.
