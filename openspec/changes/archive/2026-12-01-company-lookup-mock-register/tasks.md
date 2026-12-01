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
- [x] 3.1 The kvk-demo smoke test: Pipelinq's KVK search for 90733105 finds Groenwerk Van Dijk B.V. without a connector.
  Verified live 1 Dec 2026 (Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main c33b0ee6, pipelinq and dossiq
  development, kvk example set installed after dossiq's three handelsregister packages, no OpenConnector): as
  KCC employee esmee.vos `GET /apps/pipelinq/api/kvk/search?q=90733105` answers 200 with one row, Groenwerk Van Dijk
  B.V., Veenbloemweg 5, Amersfoort; `q=Groenwerk` answers both Groenwerk companies (90587214, 90733105).
