# Tasks

## 1. The fix

- [x] 1.1 `MockImportTarget::resolve()`: for a `type: mock` configuration whose
      registers all exist, their schemas by slug and the slugs they lack; null
      otherwise.
- [x] 1.2 `ImportHandler::importSchemasAndRegisters()` uses it: the import maps
      point at the installed register and schemas, no schema or register write.
- [x] 1.3 `MockImportTarget::withoutObjectsOf()`: objects of a lacking slug are
      left out and counted as skipped.

## 2. Verification

- [x] 2.1 `ImportHandlerMockImportTargetTest`: the app's import, then its demo
      import, creates no schema and does not rewrite the register (fails on main
      with 4 schemas for 2 slugs); a lacking slug is skipped; a mock for a new
      register still creates its own.
- [x] 2.2 `MockImportTargetTest` for `resolve()` and `withoutObjectsOf()`.
- [x] 2.3 Live: load filinq's demo data on an instance with filinq installed;
      the learniq templates are objects of filinq's own `template` schema.
      Done 29 Nov 2026 on a sandbox NC 34 + PostgreSQL 16, OpenRegister from this
      branch, filinq development, `DemoDataService::install()` as admin: 123
      schemas before and after, the filinq register's 82 links and type
      `application` unchanged, the 15 demo templates (proof-of-enrolment,
      results-overview, permission-answer among them) in filinq's own
      `template` schema. Control with main's ImportHandler on the same instance:
      24 schemas created under `filinq.demo` (`template` twice) and the filinq
      register's type rewritten to `mock`.
