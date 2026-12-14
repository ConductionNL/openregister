# main-green-larpinq

## 2026-12-14T18:00:21Z cc-8
Read main push run 49326566176 (aea93ad6, after the format merge #1328). Green now: eslint, stylelint, format, phpcs, phpstan, psalm, phpmd, Security (composer, guzzle via #1327), Frontend Tests. Red:
- PHPUnit (all 8 legs): one failure, SettingsIndexGoldenTest (findAll recorded _rbac=true). Fixed in larpinq#1330 (test double follows OpenRegister's findAll(?array $filters, bool $_multitenancy); test-only; passes locally).
- check:schema-l10n: 127 uncovered vs baseline 84 = 43 new schema titles/descriptions (admin-staff-roles-and-invites, forms-registration-is-checked-at-binding, characters-plot-threads-and-writing, communication-mail-participants, event-checkin-roster, portal-identity, larpinq_register). Fix as buildiq#2437: en.json identity + nl.json translated + npm run l10n:build; list with node scripts/check-schema-l10n.js --list. Not done.
- Hydra Gates, Newman: not read yet.
- larpinq#1329: quality job was skipped on PRs (COMMON §6); until it lands #1330 gets no quality run.
