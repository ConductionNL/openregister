# Tasks: detection-dutch-licence-plates

## 1. Rules in lib/Formats

- [x] 1.1 Add `lib/Formats/LicensePlateNlFormat.php` holding the fourteen sidecodes and letter rules as data, returning the matched sidecode; register it as format `license-plate-nl` in `ValidateObject`. Verify: `tests/Unit/Formats/LicensePlateNlFormatTest.php`, one valid plate per sidecode, C, Q and vowel rejections, sources and check date in the docblock. The sidecode list follows the design's source (read 2026-09-27); it has not been checked against the RDW yet, and the docblock says so.

## 2. Type and pattern set

- [x] 2.1 Add `ENTITY_TYPE_LICENSE_PLATE` and wire it into `getCategoryForType()`, `RiskLevelService::ENTITY_RISK_MAP` (medium) and `DocumentProcessingHandler::LOCALIZABLE_ENTITY_TYPES`; add `LICENSE_PLATE` to `l10n/en.json` and `l10n/nl.json` (`KENTEKEN`). Verify: `RiskLevelServiceTest` asserts medium for a file with only a plate.
- [x] 2.2 Add the `JurisdictionPatternSet` interface and `NlPatternSet` with the plate (via `LicensePlateNlFormat`) and BSN (via `BsnFormat`) and the D-3 guard. Verify: `tests/Unit/Service/TextExtraction/PatternSet/NlPatternSetTest.php`, including a list of at least ten plate-shaped non-plates that yield nothing.
- [x] 2.3 Run enabled sets after every method in `detectEntities()` and merge with the backend-wins overlap rule. Verify: `EntityRecognitionHandlerTest` cases for regex, a stubbed Presidio result overlapping a plate, and a disabled set.

## 3. Setting

- [x] 3.1 Add `entityPatternSets` to `FileSettingsHandler` with the `default_phone_region` default and 400 on an unknown code; add the multi-select to `FileConfiguration.vue`. Verify: `FileSettingsHandlerTest` for NL default, other-region default and unknown code; `PATCH /api/settings/files` with `["xx"]` answers 400. The setting, its default, the 400 naming the code and the tests are in (`EntityPatternSetSetting`, `FileSettingsHandler`, `FileSettingsController`); the multi-select ("Country-specific identifiers") is in `FileConfiguration.vue` with its strings in every locale, covered by `FileConfiguration.patternSets.spec.js`.

## 4. Tests and docs

- [x] 4.1 Add `tests/e2e/ci/licence-plate-detection.spec.ts`: upload a text file with a plate, a BSN and a case number, extract, read `GET /api/entities`, anonymise, and assert the placeholders.
  - Built as the Newman collection `tests/integration/openregister-licence-plate-detection.postman_collection.json`
    (domain `licence-plate-detection` in `tests/newman/run-all.sh`): every step is an API call, and gate-19 puts API
    contracts in Newman. It also asserts the acceptance's control: with recognition on and the regex method but
    `entityPatternSets: []`, the same text yields no `LICENSE_PLATE` and no `SSN`. Each run makes its own valid plate
    and BSN, since extraction is keyed on content and entities are shared by value.
  - It also asserts that saving an unknown set (`["xx"]`) is refused with 400 naming it and changes nothing.
  - 2026-11-25, sandbox Nextcloud 34 on PostgreSQL 16: 25 requests, 41 assertions, 0 failed; the file
    settings read back identical afterwards. The placeholders read `[KENTEKEN: n]` and `[BSN: n]` for a Dutch reader
    (the spec's `[KENTEKEN-1]` writes the label in another form); the collection asserts the label.
  - Seen on the way, not changed here: the generic regex PHONE pattern (`\+?[1-9]\d{1,14}`) takes any number of
    two digits or more, so the anonymised copy also masks the digits of `ZK-12-AB-34` and of a postcode; and a save
    of the file settings replaces them, so a PATCH naming one key resets every other to its default.
  - Also kept: the Playwright API spec `tests/e2e/ci/licence-plate-detection.spec.ts` (2 passed on a sandbox Nextcloud 34 on MariaDB, 2026-11-25) runs the same path on MariaDB beside the PostgreSQL Newman run. The scenario's `[KENTEKEN-1]` is corrected to `[KENTEKEN: 1]`, the shape the code writes and both tests assert.
- [x] 4.2 Update `docs/features/ner-nlp-concepts.md` with the jurisdiction sets, the plate type, the guard and the setting, with a screenshot of the setting.
  - Done (5 Dec, or-11): "Country-specific identifiers" section in `docs/features/ner-nlp-concepts.md` (the `nl` set, the plate type in the entity table, the D-3 guard, the setting and its API), screenshot `docs/images/settings/country-specific-identifiers.png` taken on a sandbox Nextcloud 34 on PostgreSQL 16 with OpenRegister main.

Acceptance:

- A file with `12-GBK-3` and a valid BSN yields one `LICENSE_PLATE` and one `SSN` entity with the regex method.
- An instance with `entityPatternSets: []` yields neither from the same file.
