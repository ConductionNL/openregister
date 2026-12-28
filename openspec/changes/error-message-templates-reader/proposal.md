# The refusal templates are read from ErrorMessageTemplates

## Why

PR #19530 moved the list of refusal templates out of `ErrorMessageTranslationMiddleware::TEMPLATES` into
`ErrorMessageTemplates`, which reads `lib/Middleware/Support/error-message-templates.json` and adds the
templates that exception classes hold as constants. The requirement REQ-I18N-BE-002 and several docblocks
still named the old constant, and the two `SchemaImportException` templates had been copied into the JSON
file instead of referenced, so the thrown sentence and its template could drift apart.

## What changes

- REQ-I18N-BE-002 names `ErrorMessageTemplates::all()` as the list a value-carrying refusal must be in, and
  says a template lives either in the file or in the throwing exception's constant, not both.
- `ErrorMessageTemplates::all()` takes the two `SchemaImportException` templates from their constants; the
  JSON no longer copies them. The matching order of every message is unchanged (no other template matches
  either sentence, or is matched by them).
- A unit test asserts every `*_TEMPLATE` constant under `lib/Exception` is in `all()` exactly once.

No response changes: every message is answered as before.

## Out of scope

The other follow-ups of #19530 (lean boot failure logging, a LeanMinimalStack test per fallback reason) need
no spec change and ship in the same PR.
