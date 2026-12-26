# Tasks: api-client-libraries

## 1. Open Register side

- [x] 1.1 Migration adding `client` (string 48, not null, default `''`) to `openregister_api_calls` and rebuilding `idx_or_apicall_unique` over principal, route, method, api_version and client; `ApiCallRecord` and `ApiCallRecordMapper::count()` take `client`. Verify: `tests/Unit/Db/ApiCallRecordMapperTest.php` counts two clients on one route as two rows; `occ migrations:status openregister` shows the migration applied on a copy of development data.
- [x] 1.2 `ApiCallerMiddleware` parses `client` from `User-Agent` with the anchored pattern in design D-4 and passes it to the recorder; `GET /api/callers` returns it. Verify: `tests/Unit/Middleware/ApiCallerMiddlewareTest.php` records `openregister-client-ts/1.4.0` and records `''` for a browser user agent.
- [ ] 1.3 Add the contract-suite step to `.github/workflows/api-test-coverage.yml` that installs the latest published release of each library per served contract major and runs `contract-test` against the booted instance. Verify: the step is skipped with a named reason until the first release exists, then passes on development.

Built: `Version1Date20261121170000` adds `client` and rebuilds `idx_or_apicall_unique` over the five keys; `ApiCallKey`, `ApiCallKeys::of()`, `ApiCallRecord` and the mapper's increment and insert carry `client`. `ApiClientName::fromUserAgent()` applies the anchored pattern (each version part capped at six digits, so a value never exceeds the 48-character column); the middleware passes its result and the recorder applies it again before the value reaches the mapper. `GET /api/callers` returns `client` through the record's JSON. Not run here: `occ migrations:status` on a copy of development data (needs a live instance).
4.1 is drafted in `docs/api/client-libraries.md` (version rule, identification, `openapi-generator` recipe, credentials) and stays open: the install and typed-generation sections wait on the first library release, and the Java recipe check runs in the TypeScript repository's CI.

## 2. TypeScript library

- [ ] 2.1 Create the TypeScript client under `clients/ts` with the client over the surface in design D-2, the version handling in D-3 and credential handling in D-7. Verify: `npm test` runs unit tests for the `API-Version` header, the one-time deprecation warning and `ContractWithdrawn` on a 410.
      Decided 26 Dec 2026 (openregister#16992, option b): both libraries live in this repository under `clients/ts` and `clients/python` and publish from here; the npm and PyPI accounts are Ruben's step. Started 26 Dec (jc-7): `clients/ts/src/index.ts` covers the D-2 surface, the D-3 version handling and the D-7 credential handling; `npm test` in `clients/ts` runs eight unit tests (the header, one deprecation warning, `ContractWithdrawn` on a 410, an unserved contract refused, no credential in an error). `npm run build` writes ESM and CommonJS builds, and `.github/workflows/client-ts.yml` runs the type check, the tests and the build on every pull request touching `clients/ts`. Open: the first publish (npm account, Ruben's step).
      Was blocked (5 Dec, or-11): sections 2 and 3 need two new organisation repositories and the npm and PyPI publishing accounts with provenance and trusted publishing (D-6). Creating repositories and package accounts is Ruben's call; queued in COORDINATOR-QUEUE.md. 1.3 and the install half of 4.1 wait on the first release.
- [x] 2.2 Add the `generate` command writing register types with `openapi-typescript`. Verify: a test generates types for a fixture document and `tsc --noEmit` compiles a typed `objects.get<Zaak>()` call.
      Started 26 Dec (jc-7): `openregister-client generate --url --register --out` (`src/cli.ts`, `src/generate.ts`) reads `GET /api/versions/1/oas?register=<slug>` and writes the types plus one alias per schema; openapi-typescript is an optional peer dependency, so the client keeps no runtime dependency. `test/generate.test.ts` generates the types for a fixture document and compiles a typed `objects.get<Zaak>()` call with the TypeScript compiler: `zaak.omschrijving` compiles, `zaak.omschrijvingg` is the one error.
- [ ] 2.3 Add the `contract-test` command, the daily run against Open Register `development`, and the tagged publish to npm with provenance. Verify: the contract suite passes against a local instance; a dry-run publish prints the provenance statement.

## 3. Python library

- [ ] 3.1 Create the Python client under `clients/python` with the same surface, version and credential handling. Verify: `pytest` covers the same three behaviours as 2.1; `ruff` and `mypy --strict` pass.
- [ ] 3.2 Add `generate` writing pydantic models with `datamodel-code-generator`, `contract-test`, the daily run and trusted publishing to PyPI. Verify: the contract suite passes against a local instance; a TestPyPI release installs and imports.

## 4. Docs and end-to-end test

- [ ] 4.1 Add `docs/api/client-libraries.md`: install, authenticate, the version rule in design D-3, typed generation, and the `openapi-generator` recipe for Java, C# and PHP. Verify: `npm run build` in `docs/` succeeds; the Java recipe is run in the TypeScript repository's CI and compiles.
      Page written (openregister#12384, or-x1). Checked 5 Dec (or-03, overflow) on Nextcloud 34.0.6 + OpenRegister main 04caf769: `GET /api/versions` lists version 1 as supported; `GET /index.php/apps/openregister/api/versions/1/oas?register=zaken` answers 200 with an OpenAPI 3.1.0 document holding only that register's paths, so the page's curl step works as written; `npm run build` in `docs/` exits 0 and renders the page (`/docs/api/client-libraries`, nl and en); a call with `User-Agent: openregister-client-python/0.3.1` is recorded with that client and a browser `User-Agent` with an empty client in `GET /api/callers`. Stays open: the install, authenticate and typed-generation sections wait on the first release (2.1, blocked above), and the Java recipe check belongs in the TypeScript repository's CI (design D-1); running the generator jar in this sandbox was refused.
- [x] 4.2 Add `tests/e2e/ci/api-client-libraries.spec.ts`: a call with the TypeScript client's `User-Agent` shows its client name and version in the caller record read by an administrator, and a deprecated contract answers with `Deprecation`. Verify: the spec runs green in the Playwright CI project.
      Done 5 Dec (or-x1): on Nextcloud 34.0.6 with PostgreSQL 16.16, OpenRegister main 573e6f67, 4 passed with `--repeat-each 2`. The call carries the library's User-Agent (design D-4, `openregister-client-ts/<version> node/...`) and `API-Version: 1`; the caller record row names principal, route, method, version and client. With version 1 declared deprecated the call answers 200 with `Deprecation`, `Sunset` and a `successor-version` link; the declaration is restored in a `finally`. The library itself is not installed (no release yet, 2.1).

## Acceptance

- A developer can install either library, point it at an instance, and list objects of a schema in under ten lines.
- An administrator can read which client version each principal uses.
