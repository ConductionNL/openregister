# main-green-larpinq

## 2026-12-14T18:00:21Z cc-8
Read main push run 49326566176 (aea93ad6, after the format merge #1328). Green now: eslint, stylelint, format, phpcs, phpstan, psalm, phpmd, Security (composer, guzzle via #1327), Frontend Tests. Red:
- PHPUnit (all 8 legs): one failure, SettingsIndexGoldenTest (findAll recorded _rbac=true). Fixed in larpinq#1330 (test double follows OpenRegister's findAll(?array $filters, bool $_multitenancy); test-only; passes locally).
- check:schema-l10n: 127 uncovered vs baseline 84 = 43 new schema titles/descriptions (admin-staff-roles-and-invites, forms-registration-is-checked-at-binding, characters-plot-threads-and-writing, communication-mail-participants, event-checkin-roster, portal-identity, larpinq_register). Fix as buildiq#2437: en.json identity + nl.json translated + npm run l10n:build; list with node scripts/check-schema-l10n.js --list. Not done.
- Hydra Gates, Newman: not read yet.
- larpinq#1329: quality job was skipped on PRs (COMMON §6); until it lands #1330 gets no quality run.

## 2026-12-14T18:01:43Z cc-8, schema-l10n attempt (not pushed)
- Adding en (identity) + nl for the 58 uncovered strings of the register.d files brings check:schema-l10n to 69 (baseline 84), but larpinq's test:l10n parity requires all 36 locales ('36 required locales'), so each new key fails parity in 35 locales until translated there. buildiq's en+nl recipe does not carry over. This is an l10n lane: 43+ strings x 35 locales. The 58 Dutch values are drafted (cc-8 session); conventions: spelleider, uitnodiging, inschrijving, verhaalteam, 'door de server ingevuld' for server-stamped.
- Alternative for the coordinator to decide: whether schema descriptions (help texts) belong in the parity-required set at all.
