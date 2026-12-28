# Tasks

- [x] 1.1 REQ-I18N-BE-002 and the docblocks name `ErrorMessageTemplates::all()` instead of `ErrorMessageTranslationMiddleware::TEMPLATES`
- [x] 1.2 `ErrorMessageTemplates::all()` references the `SchemaImportException` template constants; the JSON copies are removed
- [x] 1.3 A test asserts every exception `*_TEMPLATE` constant is listed in `all()` exactly once
- [x] 2.1 A lean boot failure is logged with display_errors off, so it is never echoed into the response
- [x] 2.2 `LeanMinimalStackTest` has a case per fallback reason the checks can give
