# Redaction residual-leak measurement

Not part of any test suite. This measures whether the redaction pipeline catches every spelling of a person or organisation across a document set, and whether `RedactionIrreversibilityVerifier` notices the spellings it missed.

- `generate.py`: writes `dossier/` deterministically. It holds 10 Dutch letters (`.txt`, plus `.pdf` with a text layer when reportlab is installed) and `ground-truth.json`.
- The fictional persons and organisations, with every spelling, are listed under `entities` in `ground-truth.json`.
  - Person spellings: full name, initials, surname with a capitalised tussenvoegsel at sentence start, surname only, possessive, a name split by a line break, and an e-mail address.
  - Organisation spellings: full name, abbreviation, and the e-mail domain.
- `occurrences` lists each top-level occurrence with its letter, start and end offset, text, entity and variant. A name nested inside another occurrence is not listed again. Examples: the organisation domain inside a person's e-mail address, or `Berg` inside `Van der Berg`.

- `pattern-layer.php` (step 2a): a standalone run that needs no Nextcloud. It runs `EntityRecognitionHandler::REGEX_PATTERNS` over each letter and matches the detections against the ground truth. On main this pattern layer is all that `hybrid`, the default method, runs, and its patterns cover only EMAIL, PHONE and IBAN. The jurisdiction pattern sets (BSN, plates) that run after every method are not included here; they do not target names.

- `redact-and-verify.php` (step 2b): a standalone run that needs no Nextcloud either. It takes the pattern-layer detections and redacts each letter as `DocumentProcessingHandler` does on main. For text that is longest needle first, then `str_ireplace` (the private method's two lines, repeated). For PDF it calls `PdfTextReplacer::replaceInPdf()` with a strict plan. It then runs `RedactionIrreversibilityVerifier::verify()` and `withResiduals()` on the written bytes, and looks up every ground-truth occurrence in the output text (the PDF's text layer re-extracted with smalot), with whitespace normalised and case ignored. Its output is in `results-step-2b.json`.

Status (14 Dec 2026, steps 2a and 2b):
- pattern layer: 7/7 person e-mail addresses detected, and 1/4 organisation domains (the one inside an e-mail address)
- pattern layer: 0 of the 49 other occurrences (full names, initials, sentence starts, surnames, possessives, line-break splits, organisation names and abbreviations)

- after redaction: 52 of 60 occurrences still readable, in the text output and in the PDF text layer alike (persons 37 of 44, organisations 15 of 16); only the 7 person e-mail addresses and the 1 domain inside an e-mail address are gone
- verifier: 7 of 10 letters `clean` although each still holds 3 to 8 readable occurrences (text and PDF alike); the other 3 letters had nothing detected, so the verifier got an empty value list and answered `unverifiable` (not publishable), with 5 to 6 readable occurrences each
- the verifier searches only the values that were redacted, so a spelling the detector never found cannot make a letter `leaking`

Not measured: presidio, openanonymiser and an LLM provider (no endpoint in the measuring sandbox); the jurisdiction pattern sets (BSN, plates), which do not target names; the full server path (`DocumentProcessingHandler` through Nextcloud storage), which this run reproduces from the same classes instead.
