# F3-auth-import-nov6

Family F3-auth-import-nov6, 22 stable2.1 commits, checked against main at `8cf75fd98`.

Counts: present 12, ported 7, obsolete 3, undecided 0.

Forward-port PR: https://github.com/ConductionNL/openregister/pull/13974 (`port/s21-F3-hs-web-token`)

## Ledger

e390fbdf5bd76fabd2abb376879f9fb8fb6b9457 | present | WOO-582 ownership repair already removed on main: no `ownFile()` / `setFileOwnership()` left in `lib/`; `lib/Service/FileService.php:896` records the removal; `openspec/changes/remove-file-ownership-storage-rename/`; pinned by `tests/Unit/Service/File/FileValidationHandlerTest.php:580` testOwnershipRepairMechanicsAreGone (OK, 143 tests)
37e23ab6e195b66a941494864a9b06f2c46afb86 | present | `jest.config.js:9`: the babel preset goes to every `/node_modules/.+\.[cm]?js$` file, the same hunk as #5815 (jest not run: no node_modules in this checkout)
0c70067ec3d13766e6643cbd884e01fe2397b713 | present | cherry-pick of 37e23ab6e; `jest.config.js:9`
48908a98e928223f0d8f69402969e58ca0db081d | ported | #13974: `lib/Service/Consumer/HmacJwsVerifier.php` (takes main's `JwsKey`), `JwtValidator::verifySignature()` delegates HS*; `tests/Unit/Service/Consumer/HmacJwsVerifierTest.php`; the stable `tasks.md` lines are dropped because `authorization-service-public-hardened` is archived on main
1016b6c8254765c1a4f0ffb05253a9e385563eec | present | main's `composer.lock` is already past the stable versions: symfony/config, filesystem and yaml at v7.4.24 (`composer.lock:12988`, `:13414`, `:4339`), http-foundation at v7.4.23 (`:13552`); stable moved them to v7.4.23; `composer audit --locked` on main lists no symfony advisory
044a18d80d65dbc89dc0bcb9266cd32d73929090 | ported | #13974: `HmacJwsVerifier::sharedSecret()` builds the `oct` JWK directly, without the static JWKFactory
57934aef081d5e98f220d2078e7d62553c83f87c | present | `src/tests/connections-page.spec.js:24`: the `@nextcloud/auth` mock has getRequestToken / onRequestTokenUpdate
48f5275680bf23554a1d7891a384a7bb7e1a12d3 | present | cherry-pick of 57934aef0; `src/tests/connections-page.spec.js:24`
e732a328e4fdc5c54003221efcc8c4cdf4f6a962 | obsolete | the `row_no` variant, reverted on stable2.1 itself by afe626ea4 and never on main; main went with the development fix `source_row` (#5879): `lib/Migration/Version1Date20260915050000.php:109`
fcf8bf8ba64f4e54fb374d507aa35555f4b41c9a | ported | #13974: the requirement heading and SHALL in `openspec/specs/auth-system/spec.md` (the living spec; the change is archived on main) cover HS
db901500486e1a8cfb2a02d0ae3d3fdcb598bd21 | ported | #13974: testAnHmacTokenSignedWithAnotherSecretIsRefused asserts the reason "does not match the public key"
f8035db22825d38ab2d754704c2875f29bce71a8 | ported | #13974: three HS scenarios in the spec, and testAnHmacTokenOfAnotherHmacAlgorithmIsRefused in `tests/Unit/Service/AuthorizationServiceHardeningTest.php`
3735870e71f9fd045098e26acf6166a904d12e03 | ported | #13974: testANonCanonicalSignatureEncodingIsRefused in `HmacJwsVerifierTest`
69244e6dfb3b91ec82375b0e3d2a62882814f68e | ported | #13974: the `algorithms()` data provider runs the refusal tests for HS256, HS384 and HS512
afe626ea48a12be3413037719e5d1481a3acb174 | obsolete | revert of e732a328e (`row_no`), which was never on main
6fe66facf171fd332f6c676ad46205ffa4885608 | present | `lib/Migration/Version1Date20260915050000.php:109` creates `source_row`; `lib/Migration/Version1Date20261106120000.php:79` renames an existing `row_number` with a quoted RENAME COLUMN (main's step for the stable Version1Date20261106080000); pinned by `tests/Unit/Migration/Version1Date20261106120000Test.php` (OK, 4)
9b782c9dd2a21d2c7a6c04e5f232711975af8b17 | present | `tests/Unit/Db/ImportPreviewRowMapperMigratedTest.php:77` testTheTableHasSourceRowAndNotRowNumber (OK, 4)
1f079e7ccaae84bb46d3cec455e6efb75388baf7 | present | `tests/Unit/Migration/ReservedColumnNamesTest.php:62` has the same wording ("`groups` is reserved on MySQL 8 only, `offset` on MariaDB only")
427cbc1da8a68646f332463ae005d2a6fdf8d691 | present | main uses a marker interface instead of a class list: `lib/Middleware/MaintenanceModeMiddleware.php:77`, and `OperationsMaintenanceController` (`lib/Controller/OperationsMaintenanceController.php:47`) and `OperationsConsistencyController` (`:52`) implement `MaintenanceReachableInterface`; pinned by `tests/Unit/Middleware/MaintenanceModeMiddlewareTest.php` testEveryOperationsRouteStaysReachable / testExactlyTheThreeOperationsControllersStayReachable (OK, 9)
b392b337dd4ebf02d63e1bcd6229521ba482331c | present | security: `lib/Controller/DeletedController.php` restore (:616), restoreMultiple (:876), destroy (:969) and destroyMultiple (:1274) carry no @NoCSRFRequired, so CSRF covers all four write paths the stable fix covered; only the reads keep the exemption; pinned by `tests/Unit/Controller/DeletedControllerCsrfTest.php:69` testOnlyTheReadsSkipTheCsrfCheck and testTheWritingRoutesAreAllCovered (OK, 11)
b18438767a80046d973b0b7afe040ff7594db29d | present | backport of main's #9991: `tests/Support/ReservedWordSource.php:41`, `tests/Unit/Migration/ReservedColumnNamesTest.php` and `tests/Unit/Migration/fixtures/reserved-words-*.txt` (10 series + `update-reserved-words.php`) (OK, 5 tests / 93 assertions)
9fd391e9bdd629c7c177f5ca2b8b249e6885cc8b | obsolete | a stable2.1-only sentence ("needs a Nextcloud server"); on main `tests/Support/MigratedSqliteDatabase.php:259` falls back to `Tests\Support\Schema\DoctrineTable` in a bare clone, and the test runs there (OK above)

## Notes

- The modularity check (`modularity_check.py --check`) is red on main itself (`8cf75fd98`), and #13974 does not change its output: `newly exposed to another area: lib/Db/Register/RegisterSchemaIds.php` and `new in Kernel: lib/Db/Schema/PropertySourceConfigShape.php`. Main is not fixed here.
- `ComponentDependencyRulesTest` only agrees with the script once new files are tracked by git; on an untracked `HmacJwsVerifier.php` it reports a spurious mismatch.
