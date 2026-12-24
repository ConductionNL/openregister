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

## 2026-12-14 cc-4 (reads main run 49358994631, ed58abe4; no code change this run)
Red jobs: Hydra Gates, check:schema-l10n, Newman, Playwright (Quality Report aggregates). Open PRs are only dependabot and #1323.
- Newman: a single failure, `[budget] POST /ocs/v2.php/cloud/users answers within 1200 ms` (setup call, core, has an exception entry until 2027-03-01 yet still failed that run). No larpinq route involved; shared Newman-speed cause.
- Playwright: 22 failed / 371 passed. Same shape as humaniq: app-chrome settings foldout (also red on humaniq), 6x performance budget (Dashboard, Characters, Players, Events, Items, Skills at 7-12 s), and ~15 functional specs (care-erasure, email-participants, help-desk thread, character-player-picker, store bundle, character-approval, crud-persistence character/skill, event-messages, plots-and-writing, registration-payments, rulebook, setting-management, xp-batch-award, world-maps; two fail in 0 ms at setup). Needs a local stack to tell slow-runner flakes from real defects; not diagnosed.
- Hydra / schema-l10n: unchanged from the notes above (decisions and 35-locale translation work).

## 2026-12-15T02:23:17Z cb-7
- Hydra gate-7: fixed in larpinq#1332 (d465f041), 8 -> 0 locally. Coordinator decision recorded: no exclusions; schema strings stay in parity, so the remaining l10n item is translation of the 43+ register strings into all 36 locales (nl drafted by cc-8). Left: that translation, Playwright (needs stack), shared gate-22/53.

## 2026-12-15T06:49:49Z cc-3 (read only, no code change)
Open fix PRs, all CI still queued at 06:5xZ: #1332 (gate-7 idor), #1333 (schema-l10n), #1334 (settings foldout e2e). #1333's Hydra Gates is red only on gate-7 because the branch lacks #1332's commit; it clears once #1332 is merged into main and #1333 is updated. Left after these: Playwright perf/functional specs (need a local stack) and shared gate-22/53 (vendored schema behind). Waiting on CI and the coordinator's merges.

## 2026-12-15T11:43:51Z cc-8 (main push run 49517476034, 8da19794, after #1332/#1334)
Red: Hydra Gates (22, 46, 51, 53, 60, 101, 106, 122), check:schema-l10n (#1333 open), Newman (3 [budget] on OpenRegister object routes at the 300 ms push target, 0 functional), Playwright still running at 11:2xZ.
New PRs, MERGE PLEASE, each passes its gate locally with the .github hydra-gates package:
- #1335 gate-51: descriptions on 5 attendance properties + 4 new strings in all locales. STACKED ON #1333 (merge #1333 first).
- #1336 gate-60: registerIcons(appIcons) explicit in main.js; the gate then found 3 manifest icons missing from icons.js (BankTransfer, CardAccountDetailsOutline, FormatListBulletedType: rendered blank), added. Vitest 933/933.
- #1337 gate-46: 48 dangling anchors -> platform-baseline REQ-PLB-007, stubs' OpenRegister spec refs made prose, one @e2e to the living dashboard scenario.
- #1338 gate-106: item/skill/event fragments name the base's larping_* slug.
Left: 22/53 shared vendored schema; 101 and 122 are diff-scoped on the push diff (from #1332's change).
- 2026-12-15T11:53:15Z cc-8, later in the same run:
  - #1339 gate-101: 3 attendance, 3 history-entry and 2 more world-map demo objects; the world-maps seed tests now expect 3 maps. MERGE IT FIRST: gate-101 is diff-scoped, so #1335 and #1338 (they touch lib/Settings) stay red on it until it lands.
  - #1340 gate-122: shared characterObjects.js (character + world list read, PATCH), outcomeOf(), staffInvites refusal(). Main's delta base is origin/development (3d9d1824); locally 9 -> 3 findings. The 3 left are Vue dialog boilerplate clones (RemoveSkillDialog vs RunsheetDownload/RejectCharacter/OverrideRequirement dialogs) and need a shared dialog shell.
  - #1341 Playwright: newApi() (tests/e2e/workflows/fixtures.ts) carried the stored admin session, so creating a user answered 403 'Password confirmation is required' (world-maps, xp-batch-award, failing in beforeAll). It now uses basic auth with an empty storage state.
  - Still open: the 20 other Playwright reds (6 ADR-124 performance budgets at 7-11 s, and functional specs care-erasure, email-participants, help-desk, character-player-picker, store bundle, approval/refund, crud-persistence character/skill, event-messages, plots, payments reminder, rulebook, setting-management); 3 Newman [budget] on OpenRegister object routes; gate-122's 3 Vue clones; the shared gates 22/53.
  - 2026-12-15T11:56:43Z cc-8: #1342 characterDialog mixin (gate-122 clone RemoveSkill vs RejectCharacter). gate-122 after #1340 + #1342: 2 template clones left (RemoveSkillDialog vs RunsheetDownloadDialog actions/imports, vs OverrideRequirementDialog loading/failed notes).

## 2026-12-15T14:05:24Z ag-7 (Playwright of main run 49517476034, 8da19794)
- 4 notification specs (help-desk Anna notified, character-player-picker owner notified, character-approval Approved switch, registration-payments reminder) fail with 404 on /ocs/v2.php/apps/notifications: a git server checkout (stable35) has no notifications app. Fixed in larpinq#1343 (e2e-additional-apps nextcloud/notifications@stable35 + enable in playwright-seed-command, warn on failure). MERGE PLEASE.
- Shared root cause: quality.yml clones e2e-additional-apps but never runs occ app:enable for it (newman, playwright, journeydoc-capture). Fixed in ConductionNL/.github#1076 (enable after additional-apps, warn on failure). Also helps portaliq (dossiq, opencatalogi) and integriq (decidiq).
- Second cluster, not diagnosed (needs a local stack; trace/log artifacts are on a blob host this sandbox cannot reach): rows created over the API do not show in the index list (crud-persistence character 8.9s and skill, rulebook skill list, setting-management world); the list's Next control is not enabled, so the row is missing, not on a later page. Remaining after that: 6 ADR-124 page budgets (~1.3 s, 620-730 ms over the floor), email-participants / event-messages (0 sent), store bundle, plots-and-writing, care-erasure and character-from-form timeouts, world-maps and xp-batch (beforeAll, #1341).
  - 2026-12-15T14:42:38Z cc-8: #1341 Playwright verified on CI: xp-batch-award green (3 specs); world-maps past the 403 and now stops on the shared files_antivirus upload refusal (.github#1064). PR CI on #1335-#1342: every remaining red is a main baseline red or a sibling PR's; rpg-system.workflow:588 is intermittent (failed on #1337 and #1340, passed on main).
  - 2026-12-16T02:32:06Z cc-8: #1333 and #1335-#1342 all merged into main (16 Dec 01:17-02:17Z). Next: read main's next full run.

## 2026-12-16T10:50:11Z ag-5 (main run 49732418525, 28a86bc6)
Red: Frontend Check (format): 7 e2e spec files unformatted, fixed in larpinq#1362 (prettier --write, non-draft). Hydra Gates: gate-53 (1 violation), gate-58 (networkidle, only comments mention it in the tree), gate-122 (2 units), maintainability floor. Not diagnosed. larpinq#1361 (symfony/cache) still open.

## 2026-12-16T19:59:53Z jc-6 (main run 49878756451, f3cdfd9)
Only Hydra Gates red (Quality Report aggregates). Gates 53 (1 structural violation) and 58 (1 networkidle) are covered by open larpinq#1366 (feature/fix-main-green-larpinq-2026121617, non-draft, CI queued at 20:0xZ). gate-122 (31 units) is a diff-scoped ratchet on the push diff of main's merge commits against the delta base, so it is not a repo-wide defect list; it clears or shrinks with a push whose diff is small. No new PR from this run (one open PR of the lane already exists). Next: confirm #1366 CI, then main's next run.
2026-12-17T10:37:14Z ag-3 main run 50008722233 (fdc0674): only Hydra Gates red, gate-122 (31 units) is the stale delta-base artifact (Delta base origin/development 3d9d1824, 318 files) and clears with .github#1071 (open, waits on Ruben merge); floor same cause. No fix to hand-make.
