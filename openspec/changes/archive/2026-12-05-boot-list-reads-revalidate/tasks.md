# Tasks

## 1. Revalidated list answers

- [x] 1.1 `RevalidatedJson::response()`: a JSON answer with an ETag over the
      final payload and `Cache-Control: private, no-cache`; an answer that
      cannot be encoded goes out as before, untagged and unstored.
- [x] 1.2 `SchemasController::index()` and `RegistersController::index()`
      answer through it.

## 2. Verification

- [x] 2.1 Unit tests (`RevalidatedJsonTest`); the Schemas and Registers
      controller suites unchanged.
- [x] 2.2 Live on the sandbox reference stack: a warm view revalidates both
      reads (transfer 300 B instead of ~550 KB gzipped), server CPU per view
      and page totals before and after, in the PR body.
