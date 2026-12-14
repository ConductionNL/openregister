# Redaction residual leak: does every spelling get caught, and does the check notice the misses?

Lane measure-redaction-residual-leak, 14 Dec 2026. Branch `measure/redaction-residual-leak` on ConductionNL/openregister, head `373e1133`, files in `tests/measurement/redaction-residual-leak/` (not part of any test suite).

## Method
1. `generate.py` writes 10 Dutch letters (.txt, and .pdf with a real text layer) with 4 fictional persons and 2 fictional organisations, plus `ground-truth.json` with 60 occurrences: letter, offset, variant, entity.
2. Detection: `EntityRecognitionHandler::REGEX_PATTERNS`, the pattern layer, which is all that `hybrid` (the default method) runs on main.
3. Redaction as `DocumentProcessingHandler` does it on main. Text: longest needle first, then `str_ireplace`. PDF: `PdfTextReplacer::replaceInPdf()` with a strict plan.
4. `RedactionIrreversibilityVerifier::verify()` and `withResiduals()` on the written bytes, with the redacted values, as `verifyWrittenCopy()` does.
5. Each ground-truth occurrence is looked up in the output text (the PDF's text layer re-extracted with smalot), with whitespace normalised and case ignored. Standalone scripts (`pattern-layer.php`, `redact-and-verify.php`) on the app's own autoload; production code unchanged.

## Results (text output and PDF text layer give the same numbers)

| Entity type / variant | Occurrences | Detected | Still readable after redaction |
|---|---|---|---|
| person / full name | 7 | 0 | 7 |
| person / initials | 6 | 0 | 6 |
| person / sentence start ("Van der Berg") | 7 | 0 | 7 |
| person / surname only | 5 | 0 | 5 |
| person / possessive | 8 | 0 | 8 |
| person / split by a line break | 4 | 0 | 4 |
| person / e-mail address | 7 | 7 | 0 |
| organisation / full name | 6 | 0 | 6 |
| organisation / abbreviation | 6 | 0 | 6 |
| organisation / e-mail domain | 4 | 1 (inside an e-mail address) | 3 |
| **total** | **60** | **8** | **52** |

Recall per entity type: persons 7 of 44, organisations 1 of 16.

Verifier verdict per letter:
- 7 letters: `clean`, while each still holds 3 to 8 readable occurrences.
- 3 letters: nothing was detected, so the verifier got an empty value list and answered `unverifiable` (not publishable). They hold 5 to 6 readable occurrences each.
- No letter was `leaking`.

## Summary numbers
- Recall: 8 of 60 occurrences (persons 7 of 44, organisations 1 of 16). Only e-mail addresses are caught.
- Residual occurrences after redaction: 52 of 60, in the text output and in the PDF text layer alike.
- Letters judged `clean` that still contain a residual occurrence: 7 of 10, the same for text and PDF. The verifier searches only the values that were redacted, so a spelling the detector never found cannot make a letter `leaking`.

## Not measured, and why
- presidio, openanonymiser and an LLM provider: there was no endpoint in the measuring sandbox.
- The jurisdiction pattern sets (BSN, licence plates) that run after every method: they do not target names.
- The full server path through Nextcloud storage (`DocumentProcessingHandler` with a File node). The run reproduces it from the same classes; the text replacement is the private method's two lines, repeated in the script.
- Entity consolidation across letters (`findOrCreateEntity`, filinq's `EntityConsolidationService`): with only e-mail addresses detected, there was nothing to consolidate.
