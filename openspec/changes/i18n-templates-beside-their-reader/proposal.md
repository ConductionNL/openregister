# The refusal templates live beside their reader

## Why

`ErrorMessageTranslationMiddleware` held its refusal templates as two class constants, 350 lines of code outside any function (story #19399, file-level code kept small). PR #19530 moved them to `lib/Middleware/Support/error-message-templates.json`, read by `ErrorMessageTemplates`. The spec still names `ErrorMessageTranslationMiddleware::TEMPLATES`, which no longer exists, and two templates that `SchemaImportException` builds its messages from were copied into the file instead of referenced, so the thrown sentence and the matched one could drift apart.

## What changes

- REQ-I18N-BE-002 names `ErrorMessageTemplates::all()` as the list a templated refusal must be in, and says a template an exception also builds its message from is listed as that exception's constant, never copied.
- A new scenario pins that every `*_TEMPLATE` constant under `lib/Exception` is matched exactly once.
- `ErrorMessageTemplates::all()` references the two `SchemaImportException` constants; the JSON copies are removed. Matching is unchanged: neither sentence matches any other template's message.

## Out of scope

The matching itself, the catalogues and every translated sentence stay as they are.
