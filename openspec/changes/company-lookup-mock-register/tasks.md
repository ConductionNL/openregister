# Tasks: company-lookup-mock-register

Kind: code. Size S.

## 1. Reader
- [x] 1.1 `lib/Service/Integration/Providers/KvkMockRegister.php`: `isInstalled()`, `byNumber()`, `search()` per D2/D3.

## 2. Provider
- [x] 2.1 `KvkProvider` takes an optional `KvkMockRegister` and answers `lookupByKvkNumber()`, `searchCompanies()` and
  `list()` from it per D1; `BuiltinIntegrationServices` passes it. Verify:
  `tests/Unit/Service/Integration/Providers/KvkProviderMockRegisterTest.php` (no connector, mock flag, real source,
  no register, upstream outage).

## 3. Live
- [ ] 3.1 The kvk-demo smoke test: Pipelinq's KVK search for 90733105 finds Groenwerk Van Dijk B.V. without a connector.
