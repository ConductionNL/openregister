# A born-digital PDF's embedded images reach the detectors

## Why

REQ-AIS-001 says detection returns regions for image XObjects in PDF pages, but two gaps kept a born-digital PDF (text and an embedded image, no scan) from ever being looked at:

- `ImageRedactionService::detectImage()` answered `NO_OCR` as soon as a file had no OCR words, before any detector ran. A born-digital PDF never has OCR words.
- `runDetector()` handed only standalone images to a detector; for a PDF it recorded `page images of application/pdf files are not handed to detectors yet`.

So a signature pasted into a Word-exported PDF was never found, and filinq's `image-redaction` 3.1 scenario "Born-digital PDF with an embedded image is reached" stayed open (b-filinq NOTE, 5 Dec 2026).

## What changes

- `PdfImageBurner::pageImages()` reads, per page, the one image XObject the burn replaces, as PNG. A page with no image, several images or an image the burner cannot decode is skipped with its reason.
- `detectImage()` hands each page image to every installed detector with its page number, for a scanned PDF (with OCR words) and a born-digital one (without). A region a detector answers is stored on that page, its box relative to the same image the burn replaces, so a decided region burns as it is.
- A born-digital PDF's regions are stored on the file's first chunk, since it has no OCR metadata chunk. A PDF with no chunk at all, or with no page holding a single readable image, is still not detected (`NO_OCR`), never reported clean.

## Out of scope

- Pages with several images: the burn cannot address them either (`PdfImageBurner` refuses them); they are skipped with the reason.
- Mapping boxes to page coordinates: the seam's boxes are relative to the page's image, as the burn reads them.
