# A scan's OCR text layer places its findings on the page image

## Why

A scanned PDF that already carries an OCR text layer (Tesseract, OCRmyPDF and most scanner software write one) is read as a PDF with text. Its findings are found in that text, and the anonymise call replaces them there. But no OCR words are stored for it, so no finding gets a page and box, so no region is decided and the page image is never burned.

Found live on 7 Dec 2026 (live-8, filinq `image-redaction` 3.4): a scanned A4 page with a Tesseract text layer, "BSN 123456782" and an e-mail address decided redact and checked. With openregister#13627 the text layer is replaced and the verification answers `clean` with `mayBePublished: true`, while the page image still shows both values (OCR of the output reads them back). filinq reports `imageRedactionPending: true`, `burnedRegionCount: 0`. A copy that looks clean to every check and still shows a BSN is the worst outcome a redaction can have.

## What changes

- New `PdfTextLayerWords`: reads the words of every page that is a scan (exactly one image XObject, drawn over the whole page by one `cm`) from the PDF's text layer, each with a box as a fraction of the page. On such a page a place on the page is a place on the image the burn replaces. A word's width runs to the next word on its line; the last word of a line is estimated from the line, on the wide side. A run that holds a whole line is split at its spaces. Every other page is left out, so a born-digital page never gets a box.
- `ImageRedactionService::locateTextFindings()` falls back to those words for a PDF without stored OCR words.
- `DocumentProcessingHandler::burnEmbeddedImages()` locates a PDF's text findings before it reads the decided regions, so the text path of such a scan burns the same values into the page image in the same call.

## Out of scope

- A scan page whose image is placed with several nested matrices, or rotated: it is not recognised as a scan and stays as it was (the text layer is still replaced).
- Detector-only regions (faces, signatures): unchanged, they need a detector.
