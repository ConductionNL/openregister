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

## 2026-12-14 cc-1 (Hydra Gates + Newman read from dispatch run 49342961347, before #1330)
- PHPUnit: fixed by #1330 (merged). Next main run 49358994631 was still queued at 18:50Z.
- Hydra gate-7 no-admin-idor, 8 methods, reproduced locally with `python3 <hydra-gates>/scripts/lib/check_no_admin_idor.py lib/Controller/*.php` (vendor/conduction/hydra-gates after composer install): PreferencesController getPreference, setPreference; RegistrationChangesController changes, cancel, addParticipant, offerTransfer, acceptTransfer, withdrawTransfer. Rule `no-auth-guard-in-body`. The ownership checks sit in the services (actingUid is passed in) or the per-user config slot, not in the controller body, so the fix is a decision (add a per-object predicate in the controller, or an accepted exclusion with that reason). Not changed.
- Hydra gate-22 manifest-validation (1) and gate-53 effective-manifest-crossref (2): "vendored schema behind" (app-manifest-v2 2.171.0 vs nextcloud-vue 2.249.0). Shared cause in the hydra-gates package (workflow hydra-gates-schema-sync), not larpinq code; likely the same on other apps.
- Newman: only [budget] assertions failed (COMMON §3), no functional failure.
- check:schema-l10n: still the 43 strings x 35 locales item above.
