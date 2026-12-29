# Tasks

- [x] 1.1 Spec delta: i18n-backend-messages names `l10n/source/en.json` as the English key list and adds REQ-I18N-BE-004
- [x] 2.1 Drop the duplicate keys from the English backend catalogue (own commit)
- [x] 2.2 Move the full key list to `l10n/source/en.json`; `scripts/l10n/backend-en.js` generates `l10n/en.json` without identities
- [x] 2.3 Gate `test:l10n:backend-en` in package.json and code-quality.yml frontend-checks
- [x] 2.4 Unit test of the generator (identity rule, check mode)
- [x] 2.5 Catalogue PHPUnit tests read the English source
- [x] 3.1 Rendered English text unchanged: checked through the gate `test:l10n:backend-en` and the generator spec (no live instance in the sandbox)
