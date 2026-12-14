# Redaction residual-leak measurement

Not part of any test suite. This measures whether the redaction pipeline catches every spelling of a person or organisation across a document set, and whether `RedactionIrreversibilityVerifier` notices the spellings it missed.

- `generate.py`: writes `dossier/` deterministically. It holds 10 Dutch letters (`.txt`, plus `.pdf` with a text layer when reportlab is installed) and `ground-truth.json`.
- The fictional persons and organisations, with every spelling, are listed under `entities` in `ground-truth.json`.
  - Person spellings: full name, initials, surname with a capitalised tussenvoegsel at sentence start, surname only, possessive, a name split by a line break, and an e-mail address.
  - Organisation spellings: full name, abbreviation, and the e-mail domain.
- `occurrences` lists each top-level occurrence with its letter, start and end offset, text, entity and variant. A name nested inside another occurrence is not listed again. Examples: the organisation domain inside a person's e-mail address, or `Berg` inside `Van der Berg`.

- `pattern-layer.php` (step 2a): a standalone run that needs no Nextcloud. It runs `EntityRecognitionHandler::REGEX_PATTERNS` over each letter and matches the detections against the ground truth. On main this pattern layer is all that `hybrid`, the default method, runs, and its patterns cover only EMAIL, PHONE and IBAN. The jurisdiction pattern sets (BSN, plates) that run after every method are not included here; they do not target names.

Status (14 Dec 2026, step 2a only):
- pattern layer: 7/7 person e-mail addresses detected, and 1/4 organisation domains (the one inside an e-mail address)
- pattern layer: 0 of the 50 other occurrences (full names, initials, sentence starts, surnames, possessives, line-break splits, organisation names and abbreviations)

Still to do (step 2b): redaction plus `RedactionIrreversibilityVerifier` through the server container, presidio/openanonymiser/LLM if an endpoint is available, and the per-letter verifier verdict.
