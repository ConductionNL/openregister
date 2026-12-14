# Redaction residual-leak measurement

Not part of any test suite. This measures whether the redaction pipeline catches every spelling of a person or organisation across a document set, and whether `RedactionIrreversibilityVerifier` notices the spellings it missed.

- `generate.py`: writes `dossier/` deterministically. It holds 10 Dutch letters (`.txt`, plus `.pdf` with a text layer when reportlab is installed) and `ground-truth.json`.
- The fictional persons and organisations, with every spelling, are listed under `entities` in `ground-truth.json`.
  - Person spellings: full name, initials, surname with a capitalised tussenvoegsel at sentence start, surname only, possessive, a name split by a line break, and an e-mail address.
  - Organisation spellings: full name, abbreviation, and the e-mail domain.
- `occurrences` lists each top-level occurrence with its letter, start and end offset, text, entity and variant. A name nested inside another occurrence is not listed again. Examples: the organisation domain inside a person's e-mail address, or `Berg` inside `Van der Berg`.

Status: the dossier and ground truth exist. The run against the pipeline on main (detection, redaction, verifier) and the results table are still to do.
