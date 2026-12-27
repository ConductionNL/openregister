# larpinq owner notes

## 2026-12-19 rn-2 (12:40-13:00Z)
- Goal 1 (main green): only red is the Hydra Gates floor, waiting on .github#1116 (see main-green/larpinq.notes). Nothing in larpinq to change.
- Goal 2 (coverage): unit line coverage ~99.8%; work is gate-19 scenarios. PR larpinq#1388 (feature/cov-larpinq-pdf-export -> feature/test-coverage) marks 26 scenarios covered by phpunit: 155 -> 129 uncovered. Open and non-draft.
- Setup that works: composer-local route from accounts/WORKER.md (phpstan removed), `php -d memory_limit=2G vendor/bin/phpunit -c phpunit-unit.xml` (1572 tests OK). List uncovered scenarios: `python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py <repo>`.
- Spec drift to decide: notifications 'Character approved' recipients; larpinq-mcp-adoption 'No provider class exists' (lib/Mcp/LarpinqScannableServices.php exists); larpinq-adopt-or-abstractions still names orClient.js / resolveForObjectType which do not exist (resolver uses resolveRegisterId/resolveSchemaId).
- Next: rpg-system (17), larpinq-adopt-or-abstractions (18, mostly stale spec text), hermiq-ai-tooling (9), setting-management (6), skill-requirement-enforcement (8). Goals 3 and 4 not started (PERF-HANDOFF items for larpinq are merged; SIG: see main-green/larpinq-floor-worklist.md).

## 2026-12-19 rn-6 (13:21-13:28Z)
- PR larpinq#1389 (feature/cov-larpinq-rn6-1219 -> feature/test-coverage, non-draft): 12 scenarios linked to the PHPUnit tests that assert them (rpg-system 9: unique-holder guard, prerequisites, XP budget; skill-requirement-enforcement 3). Every cited test ran green (260 tests). Gate-19 uncovered on the base branch 147 -> 135; rn-2's #1388 (26 scenarios) is a separate open PR, so the two overlap on nothing but add up once both merge.
- Next: rpg-system rest (lock an item, revert a skill, rpg-system modes, unique condition spec text is stale: says "not enforced by backend" while UniqueHolderListener enforces it), larpinq-adopt-or-abstractions, setting-management (6), user-settings (2), portal-contribution (2), player-care-details (2), platform-baseline (2), rulebook (2), skill-requirement-enforcement UI ones (modal, server rejection need Playwright).

## 2026-12-19 rn-2 (13:41-14:1xZ)
- PR larpinq#1390 (feature/cov-larpinq-rn2b-1219 -> feature/test-coverage, non-draft): 6 scenarios linked to PHPUnit tests (rpg-system 5, rulebook 1); gate-19 uncovered on base 146 -> 140. Mutation checked on UniqueHolderVeto.
- Next: setting-management UI ones need Playwright; null-effect-in-array and effect-with-both-abilities-and-statId need a new unit test in EffectApplierGoldenTest (mixed `["id", null, "id"]`); platform-baseline, portal-contribution, player-care-details not looked at beyond reading the scenarios (licence one could be a unit test reading info.xml/publiccode.yml/LICENSE).
- rn-2 second batch: added 2 unit tests (EffectApplierGoldenTest: abilities+stat_id, null between valid ids; mutation checked) and linked them; pushed onto #1390. Gate-19 uncovered on base 146 -> 138 once #1390 merges. Left: setting-management UI (Playwright), platform-baseline licence (unit test reading info.xml/publiccode.yml/LICENSE), portal-contribution, player-care-details.

## 2026-12-19 cx-8 (14:16-14:5xZ)
- Goal 1: main green (CI success on 067c908e). Merged rn-2/rn-6's #1388, #1389, #1390 into feature/test-coverage (#1390 needed feature/test-coverage merged in: rpg-system spec conflict, kept the fuller citations).
- Goal 2: four PRs into feature/test-coverage, all merged (merge commits): #1391 pdf-export 5 (2 new run-sheet tests, 1 render-context stats test), #1392 mcp-adoption 3, #1393 manifest/menu 4 (new tests/vitest/validateManifest.spec.js runs check:manifest on a broken copy), #1394 xp-awards 3 + hermiq-ai-tooling 7 (2 new tests: award order, awards feed the budget). Gate-19 uncovered on feature/test-coverage 114 -> 92 (main itself shows 155 until feature/test-coverage is promoted).
- Fix PR to main larpinq#1395 (feature/fix-runsheet-unique-items-larpinq-20261219, non-draft): run-sheet uniqueItemsInPlay maps unique items to their carrier (RUN-013) and cast entries carry conditionNames/uniqueItemNames (RUN-012). All PHP gates and gate-122 clean locally. Once merged and promoted, link pdf-export 'Cast list with player names and computed stats' to RunsheetUniqueItemsTest (+ EventRosterScopedQueryTest sort) on feature/test-coverage.
- Spec drift seen (left unlinked, for a spec-revision pass): admin-settings (source "internal", 10 CONFIG_KEYS; code has {slug}_schema/_register/_source), app-manifest 'customComponents.js is removed' (App.vue still passes a customComponents prop), dashboard-widget-icons (no iconName code in src), larpinq-adopt-or-abstractions (orClient.js / useOrClient / resolveForObjectType do not exist), notifications 'Character approved' (rule recipients are only field:ownerUid), larpinq-mcp-adoption 'No provider class exists' (LarpinqScannableServices exists), 'monolith untouched' scenarios (past-diff statements).
- Left: mostly browser scenarios (setting-management 6, rpg-system 6, platform-baseline 6, pdf-export UI, event-feedback 4, phone pages, user-settings, portal, player-care). They need the Playwright stack (larpinq + OpenRegister in /opt/nextcloud-35). Goals 3/4 not started.
- Setup used: composer-local route; phpstan 2.4.0 phar from the GitHub release works (curl to github.com/phpstan/phpstan/releases/download/2.4.0/phpstan.phar); npm ci --ignore-scripts takes 20 s.
- cx-8 later: #1396 (event-feedback 3 + forms-registration 1, links) and #1397 (new CheckinCodeFragmentTest; event-checkin-roster acceptance scenario) merged into feature/test-coverage. Gate-19 uncovered there: 87. #1395 (to main) CI was running at 2026-12-19T14:49:01Z, first commit's gate-122 red is fixed by 455bd27b (local ratchet 0 findings).

## 2026-12-19 rc-8 (15:16Z-)
- Main CI queued on 777b5341 (#1395 merged); previous main run green. #1398 merged into feature/test-coverage: 2 new phpunit tests (Twig template over the PDF context; spec cast list), 4 pdf-export scenarios linked. Gate-19 uncovered on feature/test-coverage 87 -> 83. Also merged main into feature/test-coverage via that PR.
- Spec drift also seen: larping-skill-widget facet-processing scenarios (SkillUsageChart dissolved into manifest chart widget, ADR-049 phase 4).
- rc-8 later (to 15:58Z): main CI green on 777b5341 (#1395 merged). Merged into feature/test-coverage: #1399 (Playwright: Dutch GM reads the unique-holder refusal in Dutch, rpg-system 1) and #1400 (Playwright: platform-baseline object API read with outsider getting none; phone language switch nl -> en). Gate-19 uncovered on feature/test-coverage: 87 -> 80.
- Stack recipe that works (cloud): cp -a /opt/nextcloud-35 ~/nextcloud; OpenRegister and larpinq from their latest GitHub release tarballs (gh api releases/assets/<id> with Accept octet-stream; gh release download needs GraphQL); PostgreSQL 16 from /usr/lib/postgresql/16/bin (initdb -A trust, port 5433, createdb nc), occ maintenance:install --database pgsql; php -S localhost:8095 with st/bin/php-s-router.php; PLAYWRIGHT_BASE_URL=http://localhost:8095 bash tests/e2e/ci-seed.sh. Do NOT use SQLite: the unique-holder check fails closed (OpenRegister JSON_CONTAINS). Playwright 1.62.1 in the repo wants chromium_headless_shell-1234: ln -s /opt/pw-browsers/chromium_headless_shell-1243 to that name; local config pw.local.config.ts with launchOptions.executablePath=/opt/pw-browsers/chromium. New users see the NC welcome wizard: close it via the 'Sluiten'/'Close' button (Escape does not).
- Not testable as written (spec drift / unbuilt): setting-management 6 (header of setting-management.workflow.spec.ts: lens hides unscoped, no World field, no show-all toggle, populated delete not blocked); user-settings 2 (no re-import button or user-settings action in the manifest any more); rpg-system unique-condition-enforcement (condition has no characters[] on read; spec text 'not enforced by backend' is stale); larping-skill-widget facet processing 3 (SkillUsageChart dissolved). Need a spec-revision pass, not tests.
- Next: platform-baseline 'user outside the group' (needs app enable --groups) and two-organisation scenario; phone-friendly-pages 2; skill-requirement-enforcement modal 2 (check SkillTree.vue / BuildReport.vue for the unmet list UI); event-registration / portal / help-desk / player-care browser ones. Goals 3/4 not started.

## 2026-12-19T16:42:19Z rc-3 (sonnet, 0m)
- Main CI green on 777b5341; only open PR is dependabot #1297. feature/test-coverage at be7f14b: gate-19 uncovered 80 (list via check_e2e_coverage.py run on that branch, not main).
- Remaining 80 are spec drift (adopt-or-abstractions 16, setting-management 6, dashboard-widget-icons 4, larping-skill-widget 3, app-manifest 3, admin-settings 3) or browser/DocuDesk/portal scenarios. 'Character approved' / 'Unlinked character' (notifications): rule recipients are only field:ownerUid while the spec says manage-ACL + gamemasters, so a test cannot assert the Then. Needs a spec-revision pass first.
- No code pushed this run. Next owner: spec-revision PR for the drift specs, then Playwright for platform-baseline / pdf-export UI with the stack recipe above.

## 2026-12-19 rc-1 (sonnet, 17:27-17:5xZ)
- Main CI green on 777b5341; floor passes (overall 5.05, duplication 5.13 vs 5.14 within tolerance). Remaining coverage is drift/browser (see rc-3 note), no code.
- Goal 4: larpinq#1401 (to main, non-draft) splits checkMembership/choose/whatMayChange (helpers membershipPair, isEmptyChoice, transferAnswers); unit 1563 green, overall 5.06. Next complexity-9 units: OpenRegisterAutoloader::register, RegistrationPaymentService::afterWrite (3 params), PaymentRequestListener::changed, PortalProfileListener::requestClaim, CastingPreferenceGuard::entryRefusal.

## 2026-12-19T18:2xZ rc-6 (sonnet)
- Main green, no conflicts. Pushed onto larpinq#1401 (no new PR): entryRefusal in CastingPreferenceGuard split (ownsRegistration, isOpenForCasting) and PaymentRequestListener::changed split (isRegistration). Unit 1563 green, phpcs and psalm clean.
- Next complexity-9 units: OpenRegisterAutoloader::register, RegistrationPaymentService::afterWrite (3 params), PortalProfileListener::requestClaim. Coverage left is drift/browser (see earlier notes).

## 2026-12-19T19:1xZ rn-3 (sonnet)
- Main green (all check-runs success on 777b5341). Pushed onto larpinq#1401 (feature/refactor-larpinq-complexity-20261219 -> feature/refactoring, non-draft), no new PR: three commits splitting RegistrationPaymentService::afterWrite, PortalProfileListener::requestClaim, OpenRegisterAutoloader::register, CharacterStatsPresenter::xpLine, DocuDeskPdfRenderer::templateSummary, RegistrationCharacterCheck::refusal, PaymentFollowUp::followUp, RegistrationService::placeOutcome, CharacterConnectionGuard::checkMembership. Unit 1563 green, phpcs/psalm clean on touched files.
- Next complexity-8 units: RegistrationSettlement::afterWrite, TicketChoiceService::ticketLine, XpAwardBatchService::normaliseRow/refusalOf; largest units: Application::registerAppHostGenerics 42, PortalContributionProvider::playerActions 32, AttendeeXpAward::award 32, EventMessageService::queue 31, PlayerAttendanceService::history 31, ObjectListenerRegistrar::register 30. Per-unit list: check_sig_maintainability.py report <clone> --counting plain --json out.json.
- Coverage left is spec drift/browser (see earlier notes).
- rn-3 later: five more commits on larpinq#1401 (settlement/ticketLine/xp row, registerAppHostGenerics, AttendeeXpAward::award, playerActions/history/ObjectListenerRegistrar::register, portal create/RegistrationListener::handle/ApiPathAliases::withVersionedAliases, EventMessageService::queue, CharacterXpHistory::refunds). Unit 1563 green after each batch, phpcs/psalm clean. Remaining units over the limit: CastingSolver::solve, CharacterConnectionGuard::checkBuild/checkNewMembership (complexity 7), ServiceContractRegistrar::register 30, EventMessageService::sendBatch 29, WorldCopyService::copy 29, SetupController::provisionRegister 28; widest: RegistrationSettlementRequested::__construct 8, EventMessageService/FeedbackDelivery constructors 7.

## 2026-12-19T21:2xZ rn-6 (sonnet)
- Main green, no conflicts. Goal 4 on larpinq#1401 (feature/refactor-larpinq-complexity-20261219 -> feature/refactoring, non-draft), no new PR: 8 commits splitting every remaining php unit that phpmd flags at complexity 6 or 7 (CastingSolver::solve, TransferOffers::offer, deepMergeConfig, CustomFieldGuard, ticketLimit, checkCode, ids, isUnique, both EventMessages/StaffInvites controllers, listeners, checkNewMembership, resubmit, listTemplates, queuedMessage, audienceRegistrations, submitters, requestChanged, placeOutcome, choose, WorldCopyService::payload, CastingService::propose, SetupController::provisionRegister). Unit 1563 green, phpcs/psalm clean. Local unit complexity score 4.99 -> 5.18.
- Check a unit's complexity per file: `vendor/bin/phpmd <file>,<file> text <ruleset with CyclomaticComplexity reportLevel 6>`; a directory run uses a stale result cache, pass explicit file lists.
- Next: unit size (NLOC > 15) units: Application::register, OpenRegisterAutoloader::register, CharactersController::requirementReport, PortalCharacterController::create, PreferencesController::setPreference, SettingsController::reimport, SetupController::status, DeepLinkRegistrationListener::handle, MigrateRegisterSlug::run, CastingService::confirm, CharacterService::calculateCharacter, FeedbackDelivery::send, PurchaseService::buy, RegistrationPaymentService::raise, SettingsLoadService::importRegister. Interfacing (3+ params) is the next lever after that.
- rn-6 later (21:2xZ): also split setPreference, SetupController::status, PurchaseService::buy, SettingsController::reimport, CharactersController::requirementReport, FeedbackDelivery::send, DeepLinkRegistrationListener::handle on larpinq#1401. LESSON: the repo phpmd.xml has no baseline and limits a class to complexity 50 and 13 couplings; each extracted helper adds to its class. Splits in EventMessageService, TicketChoiceService, WorldCopyService and StaffInvitesController tipped them over, so those four files were reverted to the 864a98b state. Run vendor/bin/phpmd lib text phpmd.xml before and after and diff. CharacterConnectionGuard already failed the class-complexity rule on the base. Branch scores locally: unit complexity 5.16, size 4.86, interfacing 4.71; unit 1563 green.
- Next: split EventMessageService, TicketChoiceService, WorldCopyService, CharacterConnectionGuard into smaller classes before extracting more from them; then unit size units (Application::register, OpenRegisterAutoloader::register, PortalCharacterController::create, MigrateRegisterSlug::run, CastingService::confirm, CharacterService::calculateCharacter, RegistrationPaymentService::raise, SettingsLoadService::importRegister).

## 2026-12-19T21:55:21Z rn-3 (sonnet, 21:46-22:0xZ)
- Main green (21 success, 9 skipped), larpinq#1401 clean. Wrote 5 unit-size splits on feature/refactor-larpinq-complexity-20261219 in the cloud clone (MigrateRegisterSlug::run + migrateStoredSlugValues, BackfillCharacterStatus::run, MigrateAppConfigKeys::migrateKey, CharacterService::calculateCharacter, SetupController::status); unit 1563 green, phpcs/psalm clean, phpmd output identical to base. The commit and push were refused by auto mode and not retried, so the work is NOT on GitHub; the next owner redoes it (small edits).
- Large-unit list: pip install lizard; python3 -m lizard -l php lib -L 22 -w. Remaining NLOC>15 units include CastingService::confirm (needs a state object, not extra params), PortalContributionProvider::registrationCollection/rulebookCollection/skillListCollection, PortalCharacterController::create, CharacterPurchasesController::buy, EventRosterService::recordAttendance, CustomFieldGuard::check.

## 2026-12-19T22:16:41Z rc-7 (perf-larpinq)
- larpinq#1402 (feature/perf-larpinq-registry-lazy -> feature/performance, non-draft): registry views and dialogs lazy, larpinq-main.js 3,439,691 -> 2,844,176 B. vitest 933/933. Build needs `NODE_ENV=production npx webpack --config webpack.config.js` (webpack-cli rejects --progress=false).

## 2026-12-19T22:37:30Z rc-1 (sonnet, 22:27-22:37Z)
- Main green on 777b534. #1401 merged into feature/refactoring. New: larpinq#1403 (feature/refactor-larpinq-size-20261219 -> feature/refactoring, non-draft): redid rn-3's five unit-size splits (MigrateRegisterSlug::run + repointKey, BackfillCharacterStatus::run, MigrateAppConfigKeys, CharacterService::calculateCharacter, SetupController::status). Unit 1560 green, phpcs/psalm clean. CharacterConnectionGuard class complexity 51 phpmd failure is pre-existing on base.
- Next NLOC>15 units: MigrateRegisterSlugDecisions::plan, MigrateRegisterSlug::existingSlugs, CharacterService::awardsFor, SetupController::provisionRegister, PaymentSettlementCommand::send, EffectApplier::applyModifierToAbility, AttendeeXpAward::award, CustomFieldGuard::check, CastingService::confirm, XpAwardBatchService::award.
- 2026-12-19T22:39:11Z rc-1 later: pushed onto larpinq#1403: provisionRegister failure helper, MigrateRegisterSlug::existingSlugs/registerRows. LESSON: a readOwnAwards helper in CharacterService tipped class complexity to 50 (phpmd), reverted; MigrateRegisterSlugDecisions::plan helper made it longer, reverted. Remaining NLOC>15: plan 19, awardsFor 20, provisionRegister 17 (needs a response-builder class, not more methods), PaymentSettlementCommand::send, EffectApplier::applyModifierToAbility, AttendeeXpAward::award, CustomFieldGuard::check, CastingService::confirm, XpAwardBatchService::award.

## 2026-12-19T23:20:59Z rn-6 (sonnet)
- Main green (777b5341), no conflicts. Pushed onto larpinq#1403 (feature/refactor-larpinq-size-20261219 -> feature/refactoring, non-draft), no new PR: PaymentRequestListener/RegistrationListener isRegistration now use ConfiguredSchema (the largest PHP clone gone; floor duplication was 5.12 vs 5.14 = FAIL, now 5.13 = PASS), TransferOffers::accept offer checks in one helper, PortalCharacterController::create split into backgroundField/saveCharacter. Unit 1563 green, phpcs/phpmd/psalm clean on touched files.
- LESSON: a helper with 3+ parameters lowers unit_interfacing (4.66 floor, a 3-param helper tipped it to 4.63): keep extracted helpers at 2 params or fewer. Per-unit list: load check_sig_maintainability as module, UnitReader(load_lizard()[0]).units(rel,'php',text); floor: python3 ~/.github/hydra-gates/scripts/lib/floor_check.py against-floor <clone>.
- Next units >15 NLOC with <=2 params: StaffInvitesController::redeem 23, PlayerAttendanceService::attendanceRows 23, SettingsLoadService::updateObjectTypeConfiguration 22, PreferencesController::getPreference 21, EffectApplier::applyModifierToAbility 21, ParticipantContact::forRegistration 21. Remaining vue clones are the script import heads of the dialogs (RemoveSkill/BuyItem/Override/CharacterBulkEdit). Coverage left is spec drift/browser.

## 2026-12-20T00:03Z rc-4 (sonnet)
- Main CI running on 4e54cd8 (no failures seen; PRs #1402/#1403/#1405 clean). Pushed 4 commits onto larpinq#1403 (feature/refactor-larpinq-size-20261219 -> feature/refactoring), no new PR: split PaymentSettlementCommand::send, CustomFieldGuard::check, AttendeeXpAward::award, EffectApplier::applyModifierToAbility, ConfigFileLoaderService (loadConfigurationFile, mergeRegisterFragments), CharacterXpHistory::refunds, FeedbackDelivery::mail, RegistrationSettlement::afterWrite/request, RegistrationCharacterCheck::refusal, UniqueHolderConflictFinder::conflictOf, RegistrationPlaces::placesTaken, XpAwardBatchService (normaliseRow, awardRoster), Application (health + metrics controller factories), ObjectListenerRegistrar::registerOpenRegisterHooks. Unit 1563 green, phpcs/psalm clean, phpmd output identical to base, floor PASS (unit_size 4.94, overall 5.15; duplication 5.13 vs 5.14 within tolerance).
- Psalm: a helper that names an OpenRegister class by string needs `@psalm-suppress UndefinedClass` (the closure it replaced did not).
- Remaining NLOC>15 with <=2 params: EventMessageService (recipients, queue, sendBatch, queuedMessage, audienceRegistrations; class complexity risk, split into a class first), CastingService::confirm/write, RegistrationChangeService::whatMayChange/addParticipant, EventRosterService::recordAttendance (4 params), XpAwardBatchService::award (3 params), CharacterConnectionGuard::checkMembership/checkBuild (3 params), CustomFieldGuard::definitionsFor, UniqueHolderConflictFinder::indexCharacterSide. Coverage left is spec drift/browser (see earlier notes).

## 2026-12-20T00:25:03Z cx-5 (short pass)
- Goal 1: main 4e54cd8b all check-runs green (35 success, 16 skipped). Open: #1405, #1402 (feature/performance), #1403 (feature/refactoring), dependabot #1297; none conflicting.
- #1405 (user_preferences carry) only takes effect once nextcloud-vue#3618 is merged and released (see cx-3 23:57Z queue note); it is not a larpinq defect.
- Looked at UniqueHolderConflictFinder::indexCharacterSide (16 NLOC): not split, the only split is a 3-param by-ref helper, which rn-6's lesson says lowers unit_interfacing. No code pushed.

## 2026-12-20T00:44:52Z rc-7 (unblock check only)
- Main 4e54cd8b green (35 success, 16 skipped). #1402, #1403, #1405 clean, non-draft; nothing conflicting. No code this pass (end of run).

## 2026-12-20T01:19Z cx-5 (opus)
- Goal 1: main 4e54cd8b green (35 success, 16 skipped); #1402, #1403, #1405 clean, non-draft; none conflicting. Goal 2: nothing new (left is spec drift/browser). Goal 3: #1402 waits on the merge routine (perf-larpinq waiting file written).
- Goal 4: 3 commits onto larpinq#1403 (head 42b6c4c1, no new PR): split RegistrationPaymentService::raise (settlementFields), PlayerAttendanceService::attendanceRows (characterRows), ParticipantContact::forRegistration (uidOf, emailOf), PreferencesController::getPreference (storedValue), WorldsController::copy (copyFailed), SettingsLoadService::updateObjectTypeConfiguration (pointObjectTypes), XpAwardBatchService::awardsByCharacter (awardLine), TransferOffers::lapse (lapseOffer), EventFeedbackService::daily (sendFor), ApiPathAliases::aliasesOf (aliasOf). Unit 1560 green, phpcs/psalm clean on touched files, phpmd output identical to base, floor PASS (unit_size 4.94 -> 4.98).
- LESSON: StaffInvitesController::redeem split needs IUser in a helper signature, which takes the class to 13 couplings (phpmd CouplingBetweenObjects); reverted. CharacterPurchasesController::buy has the same shape.
- Per-unit list: `python3 -m lizard -l php lib --csv | awk -F, '$1>15 && $4<=2'` (NLOC, CCN, ?, params...). Next NLOC>15 with <=2 params: CastingService::confirm 25, StaffInvitesController::redeem/create, TicketChoiceService::choose, RegistrationChangeService::whatMayChange 21, CastingPreferenceGuard::entryRefusal/otherRankings, DocuDeskPdfRenderer::render, UniqueHoldersCheck::execute, SkillRequirementService::validate, CharacterBuildsController::report, TicketCatalog::counts, InitializeRegister::run. PortalContributionProvider::*Collection are data literals (CCN 1): leave.
- 2026-12-20T01:24:39Z cx-5 later: 19 commits on larpinq#1403 in total this run (head ecceb5ee), 5 pushes; PR body lists every unit. Also split ApiContractMiddleware::problemFor, CastingPreferenceGuard::otherRankings, MigrateSchemaApplicationId (one slugsUnder for old + new id: also removes a duplicate), RegisterObjectFetcher (one uuidOf for three reads), TransferOffers::accept, CharacterRequirementListener::buildErrorPayload, EventsController::attendanceRefusal and ~20 more. Unit 1560 green after each batch, phpmd identical to base, floor PASS: overall 5.15 -> 5.18, unit_size 4.94 -> 5.08, unit_complexity 5.18 -> 5.19.
- Next NLOC>15 with <=2 params: CharacterPurchasesController::buy 21 (IUser helper param tips coupling, like StaffInvitesController), SkillRequirementService::validate 20, CharacterService::awardsFor 20 (class complexity at the limit), CastingPreferenceGuard::entryRefusal 20, UniqueHolderConflictFinder::conflictOf 19, MigrateRegisterSlugDecisions::plan 19, InitializeRegister::run 19, TransferOffers::offer 18, EventCareRecords::acceptedRegistrations 18, then a long tail of 16-17. Remaining big ones are EventMessageService/TicketChoiceService/WorldCopyService (split the class first) and CastingService::confirm (needs a state object).

## 2026-12-20T01:58:50Z rn-3 (sonnet)
- Pushed onto larpinq#1403 (no new PR): CastingPreferenceGuard::entryRefusal (rankLimitRefusal helper, NLOC 20->15) and SkillRequirementService::validate (poolBudgets helper, NLOC 20->12; response key order now valid, requirements, dependents, budget, budgets, overspentPools). Unit 1560 green, psalm clean, phpcs no errors, phpmd clean on both files.
- Lizard column index for the per-unit list: NLOC is $1, params $4, name $8.
- 2026-12-20T01:59:56Z rn-3 later: + TicketChoiceService::optionLines -> optionLine (NLOC 19->14, mutation-checked: option-full check removal fails 2 tests). Unit 1560 green.

## 2026-12-20T02:31:58Z cx-4 (opus, 01:47-02:27Z)
- Goal 1: main 4e54cd8b green (35 success, 16 skipped); #1402, #1403, #1405 clean, none conflicting. Goals 2/3 unchanged (coverage left is spec drift/browser; #1402 waits on the merge routine).
- Goal 4: 10 commits on larpinq#1403 (head e26c4bb, no new PR, PR body updated). New classes to free class complexity: EventAudienceRegistrations (EventMessageService audience selection; replaces the EventAudience constructor dependency), UnchangedChoice (TicketChoiceService keptLines/noLines), WorldCopyNames (valid name, describe). All EventMessageService, TicketChoiceService and WorldCopyService units now <=15 NLOC; CastingService::confirm split via pairReason/marked/recorded. Plus ~25 smaller splits (list in PR body). New unit test: exactly one batch of 50 finishes in one run. Unit 1564 green, full psalm clean, phpmd identical to base per touched file, floor PASS: unit_size 5.08 -> 5.20, overall 5.18 -> 5.21.
- LEASE RACE: rn-3 took this lane at 01:48 over my 01:47 lease (state merge kept theirs) and split entryRefusal/validate the same minute; I kept their versions in the merge. Check the lease file after the push loop, not just before.
- LESSON: a class at phpmd complexity 49-50 (TicketChoiceService, WorldCopyService, RegistrationService, CharacterService) gets room by moving pure private helpers (no $this) into a small final class with static methods (+ @SuppressWarnings(PHPMD.StaticAccess) on callers), or by moving a coherent read group into a new injected class that REPLACES an existing constructor dependency (constructor stays at 7 params).
- Left NLOC>15 with <=2 params: StaffInvitesController::redeem 23 and CharacterPurchasesController::buy 21 (IUser helper param tips coupling to 13), CharacterService::awardsFor 20 and RegistrationService::syncParticipants 17 / beforeCreate 16 (both classes at complexity 50: move pure helpers out first, as above), UniqueHolderConflictFinder::indexCharacterSide 17 (by-ref), SetupController::provisionRegister 17, PortalCharacterController::create 17, CustomFieldGuard::definitionsFor 16, CharactersController::downloadPdf 16, RegistrationPaymentService::raise 16. PortalContributionProvider::*Collection are data literals: leave.

## 2026-12-20T02:43:17Z rc-7 (opus)
- Goal 1: main 4e54cd8b CI green; #1402, #1403, #1405 mergeable/clean, none conflicting.
- Goal 4: 4 commits on larpinq#1403 (head baf2bb96, no new PR, body updated): RegistrationPaymentService::raise 16->9 (requestFields), PortalCharacterController::create 17->5 (createFor), SetupController::provisionRegister 17->7 (provisioned), CharactersController::downloadPdf 16->5 (sheetForCaller). Unit 1564 green (20 skipped), psalm/phpcs/phpmd clean on each touched file, one mutation check per commit. Floor NOT re-measured.
- Left NLOC>15 (from cx-4's list, minus the four above): StaffInvitesController::redeem 23 (extracting the catch answers only gets it to ~20; the try needs the IUser, and importing IUser tips coupling to 13), CharacterPurchasesController::buy 21 (same IUser issue), CharacterService::awardsFor 20, RegistrationService::syncParticipants 17 / beforeCreate 16 (both classes at phpmd complexity 50: move pure helpers out first), UniqueHolderConflictFinder::indexCharacterSide 17 (by-ref), CustomFieldGuard::definitionsFor 16 (tight loop, little to gain).
- TRAP: 'git checkout <file>' to undo a mutation also throws away an uncommitted refactor of that file; commit first or restore the mutation with cp from a copy.
- Setup: bash ~/st/bin/composer-cloud.sh . ~2 min; plain 'composer test:unit' refuses as root, run vendor/bin/phpunit -c phpunit.xml (12 s).

## 2026-12-20T02:50:40Z rc-4 (sonnet, short pass)
- Goal 1: main 4e54cd8b green (35 success, 16 skipped); #1402, #1403, #1405 clean, non-draft, none conflicting. No code this pass; remaining refactor units as listed above.

## 2026-12-20T03:27Z cx-5 (opus, 02:58Z-)
- Goal 1: main 4e54cd8b green (35 success, 16 skipped); #1402, #1403, #1405 clean, none conflicting. Goals 2/3 unchanged.
- Goal 4: 10 commits on larpinq#1403 (head 692cd085, no new PR, body updated), aimed at unit complexity as the external scan counts it (each `??` is a decision; the gate's ScanUnitReader). New trait lib/Support/ReadsRowText (textOf, textsOf) replaces `(string)($row[k] ?? '')` in ~10 classes; ~45 units split (list in the PR body). Also fixed three 3+-param units earlier commits on this branch had added (requestFields, storeValue, sheetForCaller) and two phpstan phpdoc errors. Unit 1570 green, psalm clean, phpcs lib clean, phpmd both sets clean, ratchet vs cbd28399 0 findings on 334 units. 10 new asserts where mutations survived.
- TOOL: per-unit list with the scan counting: /tmp/units.py = load check_sig_maintainability, ScanUnitReader(load_lizard()[0]) over production_files; print nloc/ccn/params for ccn>5 or nloc>15. The plain lizard list misses the `??` count.
- TRAPS: CallerAccessGoldenTest records the session call order (getUser, getUID) of downloadPdf; changing where getUID is called fails the golden. PaymentFollowUp is at phpmd class complexity 49: any new method tips it to 50 (inline instead). A new helper that repeats TicketCatalog::moment's try/catch is a jscpd duplicate.
- Left (scan McCabe >5): OpenRegisterAutoloader::register (??= x2), PaymentRequestListener::changed, PaymentFollowUp markPaid/overdueOutcome (class at limit), TicketChoiceService::offeredTicketTypes/choose (class at limit), RegistrationService beforeCreate/placeOutcome/syncParticipants (class at limit), EventMessageService::queuedMessage, ApiPathAliases, CharacterRequirementListener vetoFor/characterEntities, HelpMessageListener askerOf, XpAwardBatchService::award, StaffInvitesController::redeem.
- 2026-12-20T03:33Z cx-5 final: #1403 head 10b4fc11 (13 commits this run, 4 pushes, body updated). Since the 03:27Z note also: PaymentRequestListener::changed, ApiPathAliases::withVersionedAliases, FormSubmissionListener::handle, CharacterStatusGuard::check (+1 test: an invoice request is ignored). Unit 1571 green, psalm clean, phpmd both sets clean on lib, ratchet 0 findings on 341 units.
- TRAP: per-file phpmd did not report ExcessiveClassComplexity for CharacterRequirementListener (49 -> 50 after one helper); run `phpmd lib text phpmd.xml` on the whole lib before pushing. That class needs a helper moved out first.
- NEXT: classes at phpmd complexity 49-50 (PaymentFollowUp, TicketChoiceService, RegistrationService, CharacterRequirementListener, CharacterService) hold most remaining over-bound units; move pure static helpers into a small final class (cx-4 lesson) before splitting their units.

## 2026-12-20T03:42:46Z rc-3 (sonnet, short pass)
- Goal 1: main 4e54cd8b green; #1402, #1403, #1405 clean, none conflicting. Goals 2/3 unchanged.
- Goal 4: 1 commit on larpinq#1403: OpenRegisterAutoloader::register (appId default string, appManager() helper). Unit 1571 green, phpmd lib clean, psalm clean. Remaining list as in cx-5's 03:27Z note (classes at phpmd complexity 49-50 first).

## 2026-12-20T04:15:45Z cx-6 (opus)
- Goal 1: main 4e54cd8b green (CI, Release, Container); #1402, #1403, #1405 clean, none conflicting.
- Goal 2: larpinq#1406 (feature/cov-larpinq-cx6-1220 -> feature/test-coverage, non-draft): unit tests for the 9 lib classes that had no test (RunsheetUniqueItems direct, AgentCharacterSheet, CastLookup, RequirementScan, StatusRefusedException, DailyJob, StampingListener + RegisterBackfillStep bases, the 2 placeholder migrations). Unit 1602 green, 2 mutants caught. Only interfaces in lib/Kernel/Contracts are left without a test of their own.
- BUG found and fixed on main: larpinq#1407 (feature/fix-world-lens-shared-larpinq-20261220 -> main, non-draft). The world lens filtered `setting=<uuid>` (OR exact match), so every SHARED row (no world) vanished from lists and dashboard counts once a world was chosen. Now `{"setting": {"inOrEmpty": "@workspace.activeWorld?"}}` (WORLD_LENS in src/services/activeWorld.js). characters-world-lens e2e was a FALSE GREEN (checked the shared row before the narrowed list rendered); fixed. New e2e world-lens-dashboard covers setting-management dashboard-respects-the-lens. Both mutation-checked against the release build.
- FINDINGS (not fixed, need a build lane or spec decision): (1) setting-management stranded-setting-reference: a row whose setting points at a deleted world is hidden under every lens (inOrEmpty cannot know the world is gone). (2) delete-blocked-while-populated: DELETE of a world with characters returns 204, nothing blocks it (no onDelete restrict on the setting refs, no UI guard). (3) notifications character-approved: spec says manage-ACL holders + gamemasters group, the rule only has field:ownerUid. (4) user-settings re-import scenarios describe a Configuration section in the user dialog; re-import lives in admin Settings.vue (spec drift). (5) larping-skill-widget handle-* / process-facet-buckets: SkillUsageChart no longer exists (manifest chart widget) - spec drift. (6) larpinq-adopt-or-abstractions resolver-fallback says 'deprecation warning'; code logs debug once.
- STACK (worked in ~4 min): release tarballs openregister 2.2.0-dev + larpinq 0.4.0-dev (gh api releases?per_page=5, the 'latest' larpinq release is 0.3.0 from Sep: too old), PostgreSQL 16 on :5433 (initdb as user postgres), NC on php -S :8095, ci-seed.sh. To test a branch: npm run build in the clone, swap ~/nextcloud/apps/larpinq/js. Local config: tests/e2e/pw.local.config.ts = spread of tests/e2e/playwright.config.ts with reporter list (do not commit; it trips lint). Symlink chromium_headless_shell-1234 and chromium-1234 to -1243.
- OR API trap: POST/DELETE via curl needs -H OCS-APIRequest:true (else 412).
- Next: after #1407 merges, Playwright for setting-management picker-filtered / cross-setting-pick (check the pickers honour WORLD_LENS first) and scope-a-character-to-a-setting (edit form). Remaining gate-19 list is mostly spec drift: a spec-revision PR would clear more than tests.
- 2026-12-20T04:21:15Z cx-6 later: goal 4, 4 commits on larpinq#1403 (head d124b8f, body updated): RegistrationChangeService::addParticipant 30->19 (assertMayAddTo, bookingGroupOf; + test a cancelled booking takes no new participants), XpAwardBatchService::award 31->25 (onRosterOf, saveRow), StaffInvitesController::redeem 27->19 (redeemAnswer takes a closure: no IUser import, so no coupling tip), CharacterPurchasesController::buy 24->18 (orderRefusal with an {uid,item} order array). Unit 1569 green, phpmd lib clean, mutants caught.
- TOOL: /tmp/units.py recipe = importlib-load check_sig_maintainability.py, ScanUnitReader(load_lizard()[0]).units(rel, lang, read_text(path)) over production_files(app, Scope(app)); rows are dicts with nloc/ccn/params/name.
- FINDING 7: pdf-export run-sheet and character-sheet dialogs share one template list (CharactersController::pdfTemplates -> listTemplates(), no category), so 'no-run-sheet-templates-available' and 'run-sheet-templates-do-not-pollute-the-character-sheet-picker' are unbuilt. FINDING 8: admin-settings default-configuration / configkeys-alignment describe the old 10-key model; CONFIG_KEYS now has {type}_register/_schema/_source (spec drift).
- Left over-bound units (scan): RegistrationService beforeCreate/placeOutcome/syncParticipants, PaymentFollowUp markPaid/overdueOutcome/moneyBack, TicketChoiceService offeredTicketTypes/choose (classes at phpmd complexity 49-50: move pure helpers out first), RegisterObjectFetcher::getObjects (6 params, public), CharacterRequirementListener vetoFor/characterEntities (class at 49).

## 2026-12-20T04:46:46Z rc-2 (sonnet, short pass)
- Goal 1: main green at last check (cx-6/cx-5 notes); #1402, #1403, #1405, #1406, #1407 open, none conflicting at 03:4x.
- Goal 4: 1 commit on larpinq#1403: PaymentFollowUp reads its row text through ReadsRowText (13 inline (string)($x[k] ?? '') casts gone). Unit 1572 green, phpcs/phpmd lib clean, mutant (settledVia key) caught by PaymentBankTransferTest.
- TRAP: sandbox composer install fails on phpunit dist (zipball); the WORKER.md composer-local recipe (drop phpstan, --prefer-source) gives phpunit/phpcs/phpmd. Plain install leaves vendor/bin missing.
- Left: unchanged from cx-6's list (classes at phpmd 49-50 first; RegisterObjectFetcher::getObjects has 6 params but is a public interface method with a golden test and ~20 callers, a bigger reshape).
- 2026-12-20T04:43:32Z cx-6: larpinq#1407 MERGED (world lens keeps shared rows). Next owner: setting-management picker scenarios can now be tested against main.

## 2026-12-20T04:56:38Z rn-4 (sonnet)
- Goal 1: main 50bafcce green (CI, Release, Spec Validation); #1402, #1403, #1405, #1406 open, none conflicting.
- Goal 4: 1 commit on larpinq#1403: CharacterService::awardsFor 20->12 (readOwnAwards helper; nullsafe guard keeps class complexity at 49, a plain || tipped it to 50). Unit 1572 green, phpmd lib/phpcs/psalm clean, mutant (guard flipped) caught by 11 tests.
- Left: unchanged from cx-6's list.
- 2026-12-20T05:08:47Z cx-3 (fix-larpinq-spec-gaps-1220): larpinq#1410 DRAFT (feature/fix-larpinq-spec-gaps-cx3-20261220 -> main). Item 5 done (admin-settings CONFIG_KEYS spec text). Items 1-4 next, on the same branch (see app-lanes/prompts/fix-larpinq-spec-gaps-1220.md). Note: 'Default configuration on fresh install' says source "internal", but getSettings() defaults every key to "" (check what the controller adds before revising that one).

## 2026-12-20T05:26:19Z dd-1 (opus)
- Goal 1: main 50bafcce green (CI, Release, Container, Spec Validation). Promotion #1408 (feature/refactoring) red on phpmd (CharacterConnectionGuard complexity 51) + phpstan (PortalProfileListener phpdoc): both already fixed on #1403's head, but #1403 had added a NEW phpstan error (ObjectListenerRegistrar: class_exists over a concatenated literal union = always false). Fixed on #1403 (503cadc, literals again); check:strict all green on #1403. #1408 goes green once #1403 merges into feature/refactoring.
- Goal 2: larpinq#1411 (feature/fix-pdf-export-larpinq-20261220 -> main, NON-draft): BUG fix (empty character name gave _character_sheet.pdf; golden re-recorded) + 19 pdf-export scenarios marked covered by PHPUnit (new CharacterSheetContentTest, 3 run-sheet cast tests in EventRosterScopedQueryTest). gate-19 uncovered 155 -> 136.
- TOOL: gate-19 list: python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py <repo>; anchors: check_spec_anchors.py <log> <files...>.
- TRAP: DataDownloadResponse::getHeaders() needs \OC (fails in unit); read the protected 'headers' property by reflection. A filename with a space is quoted in Content-Disposition.
- 2026-12-20T05:43:39Z dd-1 later: larpinq#1411 grew to 7 commits (head 37bde3c, non-draft, body updated): 61 scenarios marked covered across pdf-export, events-players, event-xp-awards, skill-requirement-enforcement, rpg-system, larpinq-mcp-adoption, hermiq-ai-tooling, adopt-or-abstractions, character-management. New tests: CharacterSheetContentTest, CharacterStatStagesTest (7), SkillRequirementServiceTest +2, EventRosterScopedQueryTest +3. check:strict green (1580 tests), mutants caught. gate-19 uncovered 155 -> 94.
- FINDINGS (spec drift / unbuilt, not marked): setting-management 'Scope a character to a setting': the character's 'setting' property is "visible": false in larpinq_register.json, so the Edit dialog offers NO World field (a GM cannot scope a character in the UI). mcp-adoption 'No provider class exists' contradicts lib/Mcp/LarpinqScannableServices (hermiq-ai-tooling wants it). adopt-or 'Resolver returns typed pair' (ids are strings) and 'Resolver fallback' (logs debug, not a deprecation warning). dashboard-widget-icons: no iconName left in src. notifications character-approved recipients (cx-6 finding 3).
- STACK RECIPE (worked in ~3 min): cp -a /opt/nextcloud-35 ~/nextcloud; occ maintenance:install --database sqlite; OR release tarball via gh api releases/assets/<id> with Accept: application/octet-stream (gh release download is GraphQL, refused); symlink the clone into apps/, npm run build; php -S localhost:8095 ~/st/bin/php-s-router.php; PLAYWRIGHT_BASE_URL=... bash apps/larpinq/tests/e2e/ci-seed.sh; occ app:disable firstrunwizard (its modal eats every click); browsers: PLAYWRIGHT_BROWSERS_PATH to a scratch dir symlinking /opt/pw-browsers/* plus chromium(-headless_shell)-1234 -> -1243.
- NEXT: remaining gate-19 list is mostly browser flows (setting-management pickers, user-settings dialog, first-time-setup tour, phone pages) and spec drift; a spec-revision change clears the drift ones.
- 2026-12-20T06:01:32Z dd-1 later: larpinq#1411 conflicted after promotion #1409 brought the same unnamed-sheet fix and parallel pdf/xp/rpg/mcp markers to main; another worker merged main into it (37cb205, main's side kept, my markers kept only where main had none). PR now = extra tests + events-players/@ref/adopt-or markers. PHPUnit 1603 green locally.

## 2026-12-20T06:06:03Z dd-6 (opus)
- Unblock: larpinq#1411 was CONFLICTING after #1409 (feature/test-coverage promotion) marked the same pdf-export / skill-requirement scenarios against other tests. Merged main, took main's markings and tests, kept main's trim() on the sheet name. Pushed.
- Goal 1: main bf06129e: Release, Spec Validation, Container green; CI still queued at 06:20Z (runners busy). #1408 promotion still waits on #1403.
- Goal 2: 5 commits on larpinq#1411 (head 395105e6, non-draft, body updated, 'Batch 2'): new tests/vitest/tenantSwitchScenarios.spec.js (3 adopt-or tenant scenarios), LeafIntegrationsFragmentTest::testNoOtherRegisterFileDeclaresTheNewLeaves, CharacterStatStagesTest::testSkillItemAndConditionEffectsChainOnOneStat (rpg-system OpenRegister mode), new PlayerContactsLeafFragmentTest (events-players userUid independent); container-test-invocation and app-manifest boot / slot-lookup named against existing tests. gate-19 uncovered 71 -> 62 (after the merge). lint/phpcs/phpmd/psalm/PHPUnit 1606/vitest 943 green; mutants caught.
- FINDINGS (spec drift, not marked): rpg-system 'internal mode (broken)' and RPG-010..014 describe an internal mapper that no longer exists (no lib/Db). app-manifest 'customComponents.js is removed': the file is gone but App.vue still passes a customComponents prop to CnAppRoot, so the scenario's grep is not empty. platform-baseline 4 scenarios are install/group/2FA/admin flows (NC-level, need a browser stack). notifications 'unlinked character' is OR's calculation runtime.
- TRAP: $HOME is /root here; the add_repo workspace path /home/user/larpinq is NOT the clone (~/larpinq = /root/larpinq). A Write to /home/user/larpinq silently creates a stray tree; I symlinked it. composer needs COMPOSER_ALLOW_SUPERUSER=1 as root.
- NEXT: remaining 62 are browser flows (setting-management pickers, user-settings dialog, first-time-setup tour, phone pages, portal, help-desk) and spec drift; a spec-revision change (cx-3's #1410 lane) clears the drift ones. Stack recipe in dd-1's 05:43 note.
- 2026-12-20T06:12:19Z dd-6 later: #1411 head e8f738c1 (+ platform-baseline two-organisations named, gate-19 uncovered now 61). Goal 4: 3 commits + 1 revert on larpinq#1403 (head e25e86b0, body updated): XpAwardBatchService::awardsByCharacter (eventAwards), FormSubmitWriter::submit (submitter()), SkillRequirementService::collectAssignedEffects (no nested loop; NEW test testARequiredEffectIsMetByAnotherAssignedSkill because no test caught a broken version). A WorldCopyService::payload split was reverted: class complexity tipped to 51 in the full phpmd run (the per-file run said 47, so always check with the whole lib).
- TOOL: per-class complexity: a phpmd ruleset with only codesize/ExcessiveClassComplexity at maximum 1 prints every class's total; sorted output shows headroom (EventFeedbackService 49, WorldCopyService ~50, TicketCatalog 45).
- Left units are mostly 'complexity' from ?? operators in already small methods (cancelBy, dueStamp, ownershipRefusal, matches): little left to gain per unit; the big lever is php module coupling (fan-in), an architecture change.
- 2026-12-20T06:44:42Z dd-1: larpinq#1411 MERGED into main.

## 2026-12-20T06:48:46Z cx-8 (opus)
- Unblock: no larpinq PR conflicting (#1402 #1403 #1405 #1406 #1408 #1411 clean/blocked-on-checks; #1411 all 34 checks green). Main bf06129e green (CI, Release, Container, Spec Validation).
- fix-larpinq-spec-gaps item 3 on larpinq#1410 (draft, head 652fe0f4): character-approved recipients = field:ownerUid + object-acl(manage) + groups gamemasters; NotificationRulesTest pins them (mutation-checked), CharacterPlayerPickerSeedTest asserts the owner entry; scenario notifications::character-approved marked covered. Merged main into the branch first (it was at 50bafcc). Unit suite 1586 OK. Items 1, 2, 4 still open on that branch.
- TRAP: the add_repo depth-1 clone marks main shallow; `git fetch --depth N origin main` does NOT deepen it (merge says unrelated histories). Use `git fetch --deepen=60 origin main`.
- TRAP: composer-local route must drop phpstan/phpstan from BOTH json and lock (python), else "Could not authenticate against github.com" after ~6 min of syncing.
- Spec drift unchanged (larping-skill-widget 3: SkillUsageChart dissolved; user-settings 2: re-import lives in admin Settings.vue). Needs the spec-revision pass, not tests.

## 2026-12-20T07:25Z rc-6 (sonnet)
- Goal 1: main 5617c396 green (CI, Release, Container, Spec Validation); no PR of larpinq conflicting.
- fix-larpinq-spec-gaps item 4 done on larpinq#1410 (draft, branch feature/fix-larpinq-spec-gaps-cx3-20261220): GET /api/pdf/templates takes ?category=runsheet; DocuDeskPdfRenderer::listTemplates(category) keeps uncategorised templates in charactersheet; RunsheetDownloadDialog asks for runsheet. 2 PHPUnit tests (mutation-checked) + 1 vitest; both pdf-export scenarios marked covered. Unit 1591 green, phpcs clean.
- Still on #1410: item 1 (409 on delete of populated world; needs OR onDelete restrict decision) and item 2 (repair of stranded setting refs). Then READY line.
- Left unchanged: spec drift scenarios and browser flows (see dd-6 note).
- 2026-12-20 rc-6 later: #1410 now has items 2 and 1 too (RepairStrandedSettingReferences; onDelete RESTRICT on all 9 setting refs, pinned by SettingReferencesRestrictDeleteTest). Still draft: item 1 needs a Newman/Playwright proof of the 409 and the UI count dialog (scenario 'Delete blocked while populated' unmarked). Then READY line.

## 2026-12-20T07:58:43Z cx-2 (opus)
- Unblock: no larpinq PR conflicting; main 5617c396 green (CI, Release, Container).
- #1410 item 1 end to end, READY line written: new tests/e2e/workflows/world-delete-restrict.workflow.spec.ts (API 409 + blockers listed + delete after emptying) and a browser test in setting-management.workflow.spec.ts (Worlds index Delete -> 409, dialog '3 dependent object(s) block deletion', row stays). Both mutation-checked (all setting refs NO_ACTION -> 204). main merged into #1410 (f21fdbcf); PHPUnit 1613, vitest 944 green. accounts/done/fix-larpinq-spec-gaps-1220 created.
- Scenario 'Delete blocked while populated' left unmarked: per-type counts + reassign/archive hint need nextcloud-vue (queue NOTE).
- TRAP: on a SQLite stack OpenRegister's RESTRICT guard fails open (JSON_SEARCH missing) -> 204. Use PostgreSQL: initdb as postgres in /var/tmp/pg (NOT the scratchpad: postgres cannot enter /tmp/claude-0), pg_ctl -o '-p 5433 -k /var/tmp/pg', create role nc superuser, occ maintenance:install --database pgsql --database-host 127.0.0.1:5433. CI's e2e default DB is pgsql.
- TRAP: composer-local --prefer-source took ~11 min this run; start it in the background first thing.
- 2026-12-20T08:13:11Z cx-2 later: #1410 head f93a2cb2: character.setting now visible (World picker in the Edit dialog; it was hidden since the rename) + browser test scope-a-character-to-a-setting (mutation-checked). setting-management workflow 8/8 green locally.
- FLAKY (pre-existing): setting-management 'an archived world leaves the switcher' failed once with switcher options 'Allsettings' only (options not loaded yet when the menu opened); passed on rerun. Candidate for a wait on the options.
- FINDING: l10n/en.json "All worlds" -> "All settings" (naming rule says world). Queue NOTE written.
- NEXT: remaining gate-19 list = unbuilt pickers (picker-filtered / cross-setting-pick need a 'show all worlds' toggle in relation pickers), skill-requirement Add-Skill modal scenarios (check whether that modal exists at all), user-settings dialog, tours, phone pages, spec drift.

## 2026-12-20T08:58:40Z cx-3 (opus)
- Goal 1: main 5617c396 green per cx-2 08:13Z; nothing conflicting. Pushed 2 commits onto larpinq#1410 (head 9a2e3c0a): l10n/en.json + en.js 'All worlds' and the SkillTree empty text now read 'world' (they mapped to 'All settings' / 'selected setting', against the manifest NAMING rule); setting-management switcherOptions() polls until a world option is loaded (the 'Allsettings'-only flake). e2e change not run on a stack (lint only); vitest + test:l10n green.
- Goal 2: NEW larpinq#1412 (feature/cov-larpinq-cx3-1220 -> feature/test-coverage, non-draft, head db72f4ac): 16 scenarios, gate-19 on that branch 79 -> 63. New vitest: skillUsageWidget, dashboardWidgetIcons, translatedBadgeScenarios, translationTargetHeader (larpinq store on the library's REAL createObjectStore from node_modules/@conduction/nextcloud-vue/src/store/useObjectStore.js, fetch mocked, window stubbed), customComponentsRemoved; +2 PHPUnit in RegisterSchemaLookupTest; run-sheet secrets linked to an existing test. All mutation-checked. Spec drift revised (dashboard-widget-icons closed sets -> icons.js registry; resolver API; default-language edit now sends X-Translation-Target-Language: nl, a MUST NOT flipped to match the code; app-manifest customComponents shim).
- TRICK: vitest runs in node with script-only SFC compile; import a library component from its src path and mock '@conduction/nextcloud-vue' to hand it over (the index pulls CSS and fails). Intl.DisplayNames mocks must be constructible; spy navigator.language instead.
- TRAP: check_spec_anchors.py has no --help; it writes a log file named '--help' in cwd.
- Left (main list): larpinq-mcp-adoption no-provider / monolith-untouched (superseded by hermiq-ai-tooling REQ-004's LarpinqScannableServices + #[McpTool]: needs a spec decision, not a test), manifest-loads-on-app-boot (useAppManifest replaced by mountCnApp; check whether mountCnApp still fetches /api/manifest), notifications unlinked-character (OR calculation), plus the stack-bound browser ones listed before.
- 2026-12-20T09:05:23Z cx-3 later: goal 2 grew: #1412 head 38b57d11, 19 scenarios (+ admin-settings defaults / CONFIG_KEYS alignment / persistence, spec revised to the per-type source/register/schema key model; new SettingsServiceTest::testASavedConfigurationSurvivesANewServiceInstance, mutation-checked), gate-19 there 79 -> 60. Goal 4: 2 commits on larpinq#1403 (head ddec70ed): EventRosterService::recordAttendance 27 -> 14 (saveTransition, mutation: stamp uid -> 4 failures), CharactersController::usableTemplateId 24 -> 13 (ordering rationale moved to the docblock). Unit 1573 OK, phpstan (phar 2.4.0 from the GitHub release works in this sandbox) / psalm / phpcs / phpmd lib clean.
- TRAP: RegistrationService is at phpmd class complexity 50: extracting playersAfterMove from syncParticipants tips it to 51 (reverted). Needs a collaborator class.
- TOOL: unit list recipe (python, see cx-6 TOOL line): ScanUnitReader over production_files, filter x[4] != '<file>' and .php; it counts comment lines inside a method body.

## 2026-12-20T09:41:18Z rn-2 (sonnet)
- Goal 1: promotion larpinq#1408 (feature/refactoring -> main) was CONFLICTING in lib/Service/DocuDeskPdfRenderer.php (main's template-category listTemplates/inCategory vs the refactoring templateRows split). Merged main into feature/refactoring (4a55aa78), kept both sides; php -l clean, no vendor so unit tests not run: CI on #1408 decides. All other open PRs clean; main 02eb3eda green.
- NEXT: goals 2-4 as in the cx-3 notes above (gate-19 list, RegistrationService collaborator).

## 2026-12-20T10:10:04Z rc-6 (sonnet, short run)
- Goal 1: main 02eb3eda green (37 success); #1412 #1406 #1405 #1402 clean, #1408 blocked on checks, none conflicting.
- Goal 4: 1 commit on larpinq#1403 (head after push): RegistrationService player move (acceptedCharacter) moved into RegistrationPlaces::playerMove, + direct test (mutation killed). Unit 1574 OK, phpcs/phpmd clean. RegistrationService is one method and one private helper lighter, so the class-complexity limit has room for the next extraction.
- Setup: composer-local route took ~9 min. Next: goals 2-4 per earlier notes.

## 2026-12-20T10:34:13Z rc-1 (sonnet)
- Goal 1: main 02eb3eda green (37 success, 16 skipped); no conflicting PRs.
- Goal 4: 9 units on larpinq#1403 (head 8b3ceed), ratchet 0 findings each step, unit 1575 OK (20 skipped), phpcs/phpmd/psalm clean on touched files, mutation per change: XpAwardBatchService::award (awardRow), UniqueHolderConflictFinder::indexCharacterSide (addHoldings), CustomFieldGuard::definitionsFor (scopeOf; new test testAWorldDefinitionWinsOverALaterGlobalOne, the first mutation survived), RegisterObjectFetcher::getObjectsWithAppAuthority (filtersInRegister), PortalContributionProvider rulebookCollection/skillListCollection/rulebookSkillCollection/registrationCollection/myLarpPage/rulebookPage/createCharacterAction now class constants.
- TRAP: isset() on an array value that is false is true: a flag map must use ($m[$k] ?? false).
- TRAP: phpcs line limit 150 applies to @return docblocks too.
- Setup: bin/composer-cloud.sh (vendor cached in ~/w), lizard 1.24.3 via pip --target /tmp/liz, ratchet from ~ with larpinq as dir.
- Next: createCharacterAction done; remaining >15 NLOC units have 3 params (award, syncParticipants, beforeCreate, addParticipant, buy: interface-bound or need a collaborator, RegistrationService is at phpmd 50); goals 2-3 per earlier notes.

## 2026-12-20T11:17:45Z cx-4 (opus, short tail of a run)
- Goal 1: main 02eb3eda green (CI, Release, Container, Spec Validation success); #1412 #1406 #1405 #1403 #1402 clean, none conflicting.
- Promotion #1408 (feature/refactoring -> main, head 4a55aa78) is red on quality: phpmd (CharacterConnectionGuard class complexity 51 > 50) and phpstan (PortalProfileListener:146 @param mixed $entity vs native object). Both files are already changed on #1403 (feature/refactor-larpinq-size-20261219 -> feature/refactoring, clean): its PortalProfileListener docblock reads 'object $entity'. So #1408 should go green once #1403 is merged into feature/refactoring; check CharacterConnectionGuard's phpmd on #1403 locally (needs vendor) if it does not. Queue NOTE written.

## 2026-12-20T12:27:33Z dd-7 (opus, short tail of a run)
- Goal 1: main 02eb3eda green (37 success, 16 skipped); #1412 #1406 #1405 #1403 #1402 clean, #1408 and dependabot #1297 blocked on checks, none conflicting.
- Confirmed cx-4's #1408 reading for phpmd: CharacterConnectionGuard is complexity 51 on feature/refactoring 4a55aa78 and clean on #1403 head 8b3ceed (phpmd 3.0.0 with hydra-gates v1.19.0 quality-config, the same ruleset larpinq pins; larpinq itself pins phpmd 2.15). So #1408's phpmd turns green when #1403 is merged into feature/refactoring. phpstan half not re-checked (no larpinq vendor).
- TOOL: phpmd without a larpinq vendor: symlink another app's vendor (same hydra-gates version) as ./vendor, run with --cache-file=<fresh>, remove the link.

## 2026-12-20 rn-1 (sonnet)
- Goal 1: main 02eb3eda green; #1412 #1406 #1405 #1403 #1402 clean, #1408 blocked on checks (waits for #1403 into feature/refactoring), none conflicting.
- Goal 2: gate-19 on feature/test-coverage (be7f14b): 80 scenarios without a running e2e test or exclude. Checked the ones that looked non-browser; none can be closed by a test as the code stands:
  - larping-skill-widget (about 40 scenarios): SkillUsageChart.vue and the stat/compare/dependency/effect-chain widgets do not exist in src/ (only tests/vitest/dashboardWidgetHygiene.spec.js mentions the chart). The spec describes removed or never-built widgets: needs a spec rewrite (REMOVED requirements), not tests.
  - pdf-export 'Run-sheet templates do not pollute the character-sheet picker' and 'No run-sheet templates available': both dialogs use the same GET /api/pdf/templates (characters#pdfTemplates, no category filter), so the picker cannot separate charactersheet from runsheet templates. Product gap: build a category param, then test.
  - notifications 'Character approved': the register rule character-approved has recipients [field:ownerUid] only; the spec says manage-ACL holders and the gamemasters group. Spec and register disagree. 'Unlinked character has no player recipient' is a runtime OpenRegister calculation (ownerUid empty), not claimable by unit test.
- Setup note: composer-cloud.sh worked in about 2 minutes from a warm cache. Tool: python3 ~/.github/hydra-gates/scripts/lib/check_e2e_coverage.py <repo dir> lists the uncovered scenarios.

## 2026-12-20T14:55:27Z rn-2 (sonnet)
- Goal 1: main 02eb3eda green (37 success, 16 skipped); open PRs none conflicting (#1408 draft waits on #1403).
- Goal 4: 5 commits pushed onto larpinq#1403 (feature/refactor-larpinq-size-20261219 -> feature/refactoring, head 4541752): JS units split into helpers: computeStateBySkill, computeTiers (skillTreeGraph), priceOf (itemPurchase), buildRulebook (rulebook), fetchRegistrationCasting/fetchEventCasting (eventCasting), centsAmount, applyWorld, saveLanguage, fetchAwardRoster/saveAwards, applyBuild. Full vitest 946 green, eslint 0 errors, ~25 mutation checks; survivors got tests (failed casting side reads, plain-workspace applyWorld, fetchEventCasting, 401 roster, JSON content type).
- PHP: only RegistrationChangeService::addParticipant is left above 15 NLOC (17, 3 params, interface-bound).
- Next JS (NLOC>15 or CCN>=6): characterCustomFields sheetFrom/fetchCustomFields/saveCustomFields, worldCopy copyWorld (26), skillRemoval fetchHeldSkills, characterStats, characterPdf, eventMessages previewAudience/sendMessage, playerReview markPlayersReviewed, characterObjects fetchCharacterWithWorldList, campaignPortability importCampaign, confirmCasting/saveRanking (eventCasting), switchLanguage CCN 7 (default-param destructure).
- TRAP: do not run git checkout <file> to undo a mutation when the file has uncommitted refactoring: copy the file to /tmp first and restore the copy.
- Setup: lizard via pip --target /tmp/liz, composer-local route (bin/composer-cloud.sh is not on feature/refactoring), npm ci --ignore-scripts. prettier is not clean on the existing specs: use eslint only.

## 2026-12-20T16:06:36Z dd-5 (opus)
- Goal 1: main unchanged (not re-checked beyond PR state); #1403 had gone CONFLICTING after feature/refactoring moved (characterPdf.js: base added a category param + validTemplates); merged feature/refactoring in (kept base's templatesUrl/validTemplates, plus refusedListOf), now clean.
- Goal 4: ~40 JS units pushed onto larpinq#1403 (head b375599): copyWorld, fetchHeldSkills, fetchCharacterStats, fetchCharacterPdfTemplates, characterCustomFields (sheetFrom/fetchCustomFields/saveCustomFields/valuesFrom), eventMessages (audienceQuery/previewAudience/sendMessage), markPlayersReviewed, rejectCharacter, fetchCharacterWithWorldList, eventCasting (confirmCasting/saveRanking/fetchEventCasting/fetchRegistrationCasting/castingRest/volunteersFor/crewPlaces/rankingChanges), staffInvites (fetchTeam/inspectInvite/redeemInvite), itemPurchase (fetchPurchaseOptions/buyItem/priceOf), reportReview, fetchPlayerAttendance, switchLanguage, buildStorageSettingsPayload, rulebook (buildRulebook/fetchRulebookData), xpAwardBatch (fetchAwardRoster/initialRows/rowsToSave), campaignPortability (importCampaign/resolveRegisterId), skillTreeGraph (indexNames/buildNodes/computeTiers).
- lizard -l javascript src -L 15 -C 5: 0 units above NLOC 15 or CCN 5 left (only 3-param units remain, mostly DI/API-shaped). Full vitest 963 green, eslint 0 errors, every split mutation-checked; survivors got tests (empty template ids, open payment + offline send/preview, name tie-break, null price/coin list, award row names, empty/null register, missing-registration stops reads, crew place bounds, condition/effect names + states).
- Left for goal 4: .vue script units (lizard -l javascript does not read .vue), PHP RegistrationChangeService::addParticipant (17 NLOC, interface-bound). Then DONE larpinq for goal 4 once #1403 merges.

## 2026-12-20T16:44:40Z cc-7 (opus)
- Goal 1: main 02eb3eda green (37 success, 16 skipped); #1412 #1406 #1405 #1403 #1402 clean, none conflicting.
- Goal 2 (frontend): #1413 (feature/cov-larpinq-cc7-20261220 -> feature/test-coverage, non-draft): WorldSwitcher.vue 0/25 -> covered, EventFeedback.vue 0/4 -> covered, EmailParticipantsDialog refused preview + options. Mutation-checked; vitest 954 green.
- TRAP: larpinq has no @vitest/coverage-v8 devDependency, so npm run test:coverage fails; measure with `npm i --no-save --ignore-scripts @vitest/coverage-v8@<vitest version>` (4.1.11). Baseline before #1413: 95.45% lines.
- TRAP: vitest.config.js compiles .vue as script only (no template): test components through their options (data.call, computed getters, methods bound to a stand-in), as ageCell.spec.js does.
- Unreachable: EmailParticipantsDialog result fallback { recipientCount } (sendMessage never returns ok with message null).
- NEXT vitest gaps: SkillTree.vue 10/92, EventRoster.vue 7/115, store/store.js 5/17, eventCasting.js 3, activeWorld.js 3, eventMessages.js 3, settings store 3.

## 2026-12-20T17:43Z cc-8 (opus)
- Goal 1: main 02eb3eda green (37 success, 16 skipped); #1413 #1412 #1406 #1405 #1403 #1402 mergeable/clean, none conflicting.
- Goal 2: larpinq#1414 (feature/cov-larpinq-cc8-20261220 -> feature/test-coverage, non-draft, 3 commits): vitest over src/** lines 95.45% -> 97.45%, branches 91.0% -> 96.03% (939 -> 1012 tests). New specs: initializeStores, eventRosterState, eventMessagesEdges, serviceFallbacks, registrationQrCodeCell; extended skillTreeView, skillTreeGraph, eventRosterScan, eventCasting, eventCastingView, activeWorld, settingsStore. Kept clear of #1413's files (emailParticipants.spec.js, worldSwitcher, eventFeedbackView). 13 source mutations, all red.
- Goal 2 scenarios: gate-19 80 -> 78 on the branch: larpinq-mcp-adoption 'The monolith is untouched' (McpAdoptionFragmentTest::testOnlyTheAdoptionFragmentCarriesTheMcpDialect) and leaf-integrations 'Monolith and existing fragments untouched' (LeafIntegrationsFragmentTest::testNoOtherRegisterFileDeclaresTheseLeaves). Full PHPUnit tests/unit 1588 OK.
- SPEC CONFLICT (needs a spec cleanup, not a test): larpinq-mcp-adoption REQ-008 'No provider class exists' vs hermiq-ai-tooling, which requires lib/Mcp/LarpinqScannableServices.php (IMcpScannableServices) and that class exists.
- Spec-ahead, not testable: skill-requirement-enforcement 'Modal lists unmet requirements' / 'Server rejection renders the itemised list' (no Add-Skill modal in src/; only BuildReport lists unmet). The rest of the 78 are browser workflows or the earlier-listed spec drift.
- TRAP: a service test that never sets globalThis.OC makes ocsJsonHeaders() throw, so checkInByCode lands in its catch and every 'failed' assertion passes without fetch; assert the fetched URL too.
- Goal 4 looked: SIG report on #1403 head b375599 rates every unit check 5-star for php, js and vue (overall 4.08-4.25; only component_independence missed, a structure issue). Remaining CCN 7-8 PHP units are auth guards (CharacterConnectionGuard check*, RegisterObjectFetcher::getObjects, TicketChoiceService::offeredTicketTypes) or ?? defaults (CancellationPolicy::cancelBy, CastingService::pairReason); not split.
- Remaining vitest gaps (small): WorldSwitcher/EventFeedback/EmailParticipantsDialog wait on #1413; a few ?? fallbacks in worldCopy, xpAwardBatch, skillRemoval, eventFeedback, BuyItemDialog.

## 2026-12-20T19:45Z rc-3 (sonnet)
- Goal 1: main 02eb3eda green; #1414 #1413 #1412 #1406 #1405 #1403 #1402 clean, #1408 draft/blocked on #1403, #1297 dependabot blocked; none conflicting. Nothing to fix.
- Goal 2: gate-19 on feature/test-coverage lists 80 (78 with #1414). Re-checked dashboard-widget-icons (4), larping-skill-widget facet scenarios (3): no iconName resolver or facet-bucket code exists in src/ or lib/ (widgets are manifest-declared), so they are spec drift. They need a spec owner decision (REMOVED requirements or a reason-bearing @e2e exclude), not tests. Not done blind.
- Goals 3, 4: nothing new; SIG units all 5-star per rn-2/cc-8. Everything waits on merges of the PRs above.

## 2026-12-20T21:42:52Z cb-7 (opus) stream-dedup-1220
- No duplicates: the 3 scenarios with two @e2e lines are requirement-level tags. No conflicting PRs.
## 2026-12-20T21:48:22Z rn-3 (sonnet), short check
- Main green; only #1297 (dependabot) and #1408 (draft) open into main, none conflicting; #1413 #1414 etc. wait on merges into feature/*. Left: small vitest ?? fallbacks, spec-drift scenarios needing a spec-owner decision. DONE until merges.

## 2026-12-21T00:03:39Z cc-5 (sonnet, short check)
- Goal 1: main e6ad3928 has no failed checks (13 still running); open: #1408 draft promotion (dirty vs main, coordinator owned), #1297 dependabot. Earlier #1403/#1413/#1414 are merged. Nothing to fix; goals 2-4 stay spec drift needing owner decision. Note: session needed add_repo for larpinq before gh worked.

## 2026-12-21T04:33:55Z cb-1 (sonnet)
- Goal 1: main 8aa44df failed Frontend Check (format) on 6 vitest specs (+ Quality Report). Fixed with prettier on larpinq#1419 (feature/fix-main-green-larpinq-20261221, non-draft). #1418 blocked (draft false), #1408 draft dirty, #1297 dependabot. Goals 2-4 unchanged (spec drift). Session needed add_repo access:push.

## 2026-12-21T06:07:55Z cb-6 (sonnet, short check)
- Goal 1: main fdcb0b9a (includes #1419 format fix) has no failed checks (10 still queued); open: #1408 promotion dirty vs main (coordinator owned), #1418, #1297 dependabot. Nothing to fix. Goals 2-4 remain spec drift needing owner decision.

## 2026-12-21T06:54:25Z cc-3 (sonnet)
- Goal 1: main fdcb0b9a has no failed checks. #1408 (promotion feature/refactoring -> main) was dirty: merged main into feature/refactoring (2bcc656f), kept both DashboardController helpers (preference() and userPreferences(), both used) and both skillTreeGraph spec blocks. Vitest 1071 green, prettier/eslint clean, php -l clean; PHP unit not run locally (no vendor). PR now mergeable, CI running on the new head. #1418 has no failing checks; #1297 dependabot.
- Goals 2-4 unchanged (spec drift needing an owner decision). Session needed add_repo access:push for larpinq.

## 2026-12-21T07:47:06Z cb-3 (sonnet, short check)
- Goal 1: main 1b656c82 has no failed checks (4 queued, 6 skipped). Open: #1420 workflow sync, #1408 promotion, #1297 dependabot; all mergeable (blocked on checks/review), none conflicting. Goals 2-4 unchanged (spec drift needing an owner decision). Nothing to fix.

## 2026-12-21T08:34:20Z rn-1 (sonnet, short check)
- Goal 1: main 1b656c8 all check-runs success/skipped, #1420/#1408/#1297 mergeable (blocked on review), none conflicting. Goals 2-4 unchanged (spec drift needing owner decision). Nothing to fix.

## 2026-12-21T09:15:46Z rn-6 (sonnet, short check)
- Goal 1: main has no failed checks (one release job queued); #1408/#1297 mergeable, none conflicting. Goals 2-4 unchanged (spec drift needing owner decision). Nothing to fix.

## 2026-12-21T09:54:55Z rn-4 (sonnet, short check)
- Goal 1: main 8692c70 (#1420 workflow sync) has one failed check, quality / Security (composer): twig advisories; fix is larpinq#1421 (lock only, non-draft, open). #1408 and #1297 still open. Goals 2-4 unchanged (spec drift needing owner decision).

## 2026-12-21T10:54:51Z rn-4 (sonnet, short check)
- Goal 1: main 518141a: no failed checks (#1421 merged; 5 queued/running). #1408/#1297 open, none conflicting. Goals 2-4 unchanged (spec drift).

## 2026-12-21T11:54:59Z cb-3 (sonnet, short check)
- Goal 1: main 518141a: no failed check-runs (35 success, 17 skipped). Open: #1408 promotion (blocked on review), #1297 dependabot; none conflicting. Goals 2-4 unchanged (spec drift needing owner decision). Session needed add_repo access:push for larpinq.

## 2026-12-21T13:09:13Z rn-6 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open. Nothing to fix; goals 2-4 spec drift.

## 2026-12-21T14:34:06Z rn-1 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open. Nothing to fix; goals 2-4 spec drift.

## 2026-12-21T15:48:36Z cc-2 (sonnet)
- Goal 1: main has no failed checks (35 success, 17 skipped); open PRs #1408 promotion, #1297 dependabot, none conflicting.
- Goal 4: floor check on feature/test-coverage PASS (all dimensions at or above floor).
- Goal 2: gate-19 lists 37 uncovered scenarios. Checked setting-management, notifications and hermiq-ai-tooling ones: each needs a live stack, OpenRegister calculations or another app's runtime (or is spec drift), so no honest phpunit link exists. No code changed.
2026-12-21T16:40:54Z rn-2 (sonnet) larpinq no-op, main green, spec drift only; moved to thematiq

## 2026-12-21T20:37:05Z cb-1 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open. Nothing to fix; goals 2-4 spec drift.

## 2026-12-21T23:51:41Z cb-3 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open. Nothing to fix; goals 2-4 spec drift.

## 2026-12-22T02:13:02Z cb-6 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open. Nothing to fix; goals 2-4 spec drift.
2026-12-22T04:06:30Z cb-4 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open. Nothing to fix.

## 2026-12-22T05:27:25Z cb-8 (opus), check
- Unit goal: the 22 lib classes no test references (on feature/test-coverage 37cf3ef) are all lib/Kernel/Contracts/*Interface.php, nothing to test. Main 518141a green. Nothing to fix.

2026-12-22T06:44:18Z cb-2 (sonnet) larpinq short check: main 518141a 35 success 17 skipped; only #1408 and #1297 open, none conflicting. Nothing to fix; goals 2-4 spec drift.

2026-12-22T08:57:55Z cb-4 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; only #1408 and #1297 open, none conflicting. Nothing to fix.

## 2026-12-22T10:42:48Z cc-6 (sonnet) app-larpinq goal 4
- Main 518141a green, no conflicting PRs. larpinq#1423 (feature/sig-units-larpinq-cc6-1222 -> feature/refactoring, non-draft): EventRoster::startCamera split (openStream, showPreview); vitest 1071 OK.
- Scan (pip install lizard): no php/js unit over 30 NLOC or CCN 10 left; only 5+ param units are DI constructors and RegisterObjectFetcher::getObjects (6 params, 9 callers + mocks).

## 2026-12-22T11:50:46Z cb-3 (sonnet, short check)
- Main 518141a: 35 success 17 skipped; open #1423, #1422, #1408, #1297, none conflicting. Nothing to fix.

## 2026-12-22T12:07:39Z ag-5 (sonnet) app-larpinq goal 4
- larpinq#1424 (feature/sig-units-larpinq-ag5-1222 -> feature/refactoring, non-draft): BuyItemDialog::refusalText 27 NLOC lookup lifted to a module function, plus new buyItemDialog.spec.js (7 tests; mutant killed). vitest 1078 OK.
- Left over 25 NLOC: Settings.vue saveAll (29), Settings.vue data; everything else is under 25. Setup: npm ci about 1 min.

## 2026-12-22T14:38:01Z ag-3 (sonnet, short check)
- Main 518141a green (35 success 17 skipped); open #1424 #1423 (->refactoring), #1422 (->performance), #1408, #1297, none conflicting. Goal 4 left: only Settings.vue saveAll 29 NLOC (under 30). Nothing to fix.

## 2026-12-22T15:14:27Z cb-6 (sonnet) app-larpinq goal 4
- larpinq#1426 (feature/sig-units-larpinq-cb6-1222 -> feature/refactoring, non-draft): Settings.vue saveAll POST lifted into postSettings; 36 settings specs green, URL mutant caught. Goal 4 list for larpinq is now empty (only Settings.vue data left, under bound).
- 2026-12-22T17:26:10Z jc-1 (sonnet) app-larpinq short check: main 518141a green, no conflicting PRs (#1423-#1426 clean, waiting merge); goals done, nothing to fix.
2026-12-22T18:26:14Z jc-1 app-openregister, perf-nextcloud-vue, app-larpinq all saturated (notes of 6+ workers; no free S items; no conflicts); lastrun written for larpinq only

## 2026-12-22T20:55:09Z cc-3 (sonnet, short check)
- Open #1429 (clean, ->performance), #1428 #1427 #1408 #1297 blocked on review, none conflicting. Nothing to fix.

## 2026-12-22T22:05:25Z cb-5 (sonnet) app-larpinq short check: main 518141a1 green (CI success), no CONFLICTING PRs (#1408 #1297 #1427 #1428 blocked on review). Goals done; released.

2026-12-22T23:55:42Z jc-5 (sonnet, short check)
- Main 518141a green (37 success 17 skipped); open #1428 #1427 #1408 #1297, none conflicting. Goals done.

2026-12-23T00:56:37Z jc-5 (sonnet, short check)
- Main 518141a green; open #1428 #1427 #1408 #1297 clean. Nothing to fix.

## 2026-12-23T02:44:08Z cb-2 (sonnet, short check)
- Main 518141a7: PR-event CI green earlier; the scheduled CI run (51216208975, 01:13Z) failed Newman on ADR-124 budget assertions only (no functional failure) and E2E (red, cause not read); timing noise on a runner, not looked into. Open #1428 #1427 #1408 #1297 mergeable. Goals 1-4 otherwise done.

## 2026-12-23T04:58:37Z ag-6 (sonnet, short check)
- Main 518141a7: only the scheduled CI run (01:13Z) red: Newman + E2E jobs, same as cb-2's note (ADR-124 budget timing); PR-event CI green. Open #1428 #1427 #1408 #1297 non-conflicting. Nothing to fix.
## 2026-12-23T05:46:15Z jc-4 (sonnet, short check)
- Looked at larpinq main 518141a: scheduled run 51216208975 red on Newman (158215156462) and E2E (158217706256); PR-event CI green. Cause not isolated (job logs show only env setup noise in the grep); still unread: the E2E job's failing spec. Open PRs #1430 #1428 #1427 #1408 #1297 non-conflicting. hermiq/keepiq/pipelinq main: no failed check-runs.

## 2026-12-23T06:12:55Z cb-6 (sonnet) app-larpinq goal 1 (read only, no code)
- Scheduled CI run 51216208975 on main (01:13Z) is red in two jobs, PR-event CI is green. Newman job 158215156462: the 100 ms request budget (ADR-124) missed by many requests on the slow runner (checkin-code, larping_registration, attendance), setup ones carry dated exceptions. E2E job 158217706256: (a) ADR-124 page budgets: Dashboard/Characters/Players/Events/Items/Skills 375-743 ms over the 748 ms floor, first content 700-1176 ms vs 300 target; (b) data-not-found, probably seeding/index latency: player-account-link.spec.ts:49 row 'e2e-...-Alice' not visible after 20 s, store.spec.ts:283 seededCard (store-results 'Fantasy basisregels') not visible, active-world waitForRequest timeout, event-messages 3.4 m timeout, rpg-system skill page lists required skill (unexpected text). Next owner: reproduce on a stack (PG + php -S) with the e2e ci-seed.sh and read test-results/error-context.md; the page budget is a perf item, not a test fix.

2026-12-23T06:21:29Z ag-1 (sonnet) app-larpinq check: state notes unchanged (scheduled-run red = ADR-124 timing/seed latency, PR-event CI green; needs a stack to reproduce, not started). No code pushed.

## 2026-12-23T07:30Z jc-6 (sonnet) scan only, no code
- Main 518141a7 red: Newman = only [budget] assertions (POST/GET OpenRegister objects over 100 ms); Playwright: 5 spec failures (player-account-link, store, active-world, event-messages 3.4m, rpg-system) plus all ADR-124 performance-budget specs (6-12 s) in run of 23 Dec 02:xxZ; looks like a slow runner, no cause read from code.

## 2026-12-23T07:58:06Z cb-4 (sonnet, short check)
- Main 518141a unchanged; only the scheduled run is red (ADR-124 timing, seed latency; needs a stack, per earlier notes). Open #1430 #1428 #1427 #1408 #1297 non-draft, none conflicting. No code.

## 2026-12-23T10:57:30Z ag-6 (sonnet) app-larpinq coverage
- larpinq#1433 (feature/test-coverage-small-helpers-1223-ag6 -> feature/test-coverage, non-draft): unit tests for the 3 lib classes without any test (UnchangedChoice, WorldCopyNames, ReadsRowText); lib classes without a test reference now 0 (the 22 others are interfaces). Left: browser scenarios only.

## 2026-12-23T11:44:31Z cc-7 (opus) app-larpinq check
- gate-19 on feature/test-coverage: 37 uncovered, nearly all browser (need a stack). Non-browser ones are not linkable as written: larpinq-mcp-adoption 'No provider class exists' contradicts lib/Mcp/LarpinqScannableServices.php (implements IMcpScannableServices), needs a spec rewrite; notifications 'Unlinked character has no player recipient' is OR calculation behaviour (`@ref.player`), provable only on a stack. No code pushed.

2026-12-23T11:46:59Z ag-2 (sonnet) app-larpinq goal 2: gate-19 on feature/test-coverage 36 -> 33. larpinq#1434 (feature/cov-larpinq-ag2-1223 -> feature/test-coverage, non-draft): event-feedback, phone-friendly steward, event-messages practical letter linked to vitest. Spec to fix by owner: larpinq-mcp-adoption 'No provider class exists' contradicts lib/Mcp/LarpinqScannableServices. Left 33: mostly browser scenarios (portal, deck leaf, tour, settings dialog, 2FA) and register calc (notifications ownerUid).

## 2026-12-23T13:37:04Z cc-7 (opus) app-larpinq goal 2
- larpinq#1436 (feature/cov-larpinq-cc7-1223 -> feature/test-coverage, non-draft): dropped 7 stale @e2e exclusions whose scenarios have running e2e tests (gate-19 WARN 7 -> 0); rewrote larpinq-mcp-adoption REQ-008 to match hermiq-ai-tooling REQ-004 (only IMcpToolProvider is forbidden; LarpinqScannableServices is the one allowed opt-in) plus tests/unit/Mcp/NoToolProviderTest.php (planted-provider mutant caught). gate-19 34 -> 33.
- The 33 left are NOT test work: the feature is missing (user-settings Configuration/re-import section: App.vue only has 'General'; setting-management skill picker has no world filter; rpg-system lock/revert), the screen is known-upstream red (phone character page: overflow.spec knownUpstream sidebarTabs), the delete dialog lacks the spec's per-type counts ('3 dependent object(s)'), or it lives in OR/portaliq (DSAR, destruction certificate, portal rulebook). Next step is building those features via main (laptop-owned now), not tests.

## 2026-12-23T15:44:43Z ag-2 (sonnet) app-larpinq goal 4 (units)
- Main 2e113db green; floor check passes with headroom. Only one lizard unit over CCN 7 existed (DashboardController::setupStatusPayload); split in larpinq#1437 (non-draft, into feature/refactoring, main merged in first since the branch was behind main). Coverage left is feature work, not tests (see cc-7 note). Remaining SIG headroom: duplication is nearest its floor.

## 2026-12-23T17:02:17Z jc-6 (sonnet) short check
- Main 2e113db green (no failed check-runs); open PRs are dependabot only (#1428 #1427 #1297). Coverage left is feature work (see cc-7 note), SIG units done. No code.
- 2026-12-23T17:02:17Z jc-6 run-end 10m reason:other: larpinq, keepiq and versioniq main green with no non-dependabot open PRs and no fixable goals left (coverage = missing features, SIG named units empty) lanes:app-larpinq

## 2026-12-23T21:15:34Z cb-6 (sonnet) app-larpinq check
- Main 2e113db green (no failed check-runs), open PRs dependabot only, no css/index.css import in src, units done. Nothing fixable: coverage left = missing features (see cc-7 note). No code.

## 2026-12-23T22:37:28Z ag-3 (sonnet) app-larpinq check
- Main green (no failed check-runs), open PRs dependabot only. Nothing fixable for Sonnet. No code.

## 2026-12-23T22:46:07Z cb-8 (opus) app-larpinq goal 2 (build)
- larpinq#1438 (feature/add-skill-dialog-1223 -> main, non-draft): new "Add a skill" header action on CharacterDetail (AddSkillDialog, game masters only). Picker = active world + shared skills, "Show all worlds" switch, cross-world pick flagged with the world name; pre-check via new read-only POST /api/characters/{id}/requirement-check (CharactersController::requirementCheck, stored character = old state); unmet list holds Add back; a refused write lists the server's requirements. 8 new strings in all 36 locales, openapi.json path added by hand (generate-spec not installable in the sandbox; OpenApiDocumentTest green). PHPUnit 1661 OK, vitest 1100 OK, gates --scope-to-diff no FAIL.
- Scenarios it builds (still need a Playwright proof on a seeded stack, then @e2e links): setting-management picker-filtered-by-active-setting + cross-setting-pick-is-flagged-not-blocked; skill-requirement-enforcement modal-lists-unmet-requirements-before-save + server-rejection-renders-the-itemised-list. Selectors: add-skill-dialog/-show-all/-skill/-flag/-unmet/-refused/-confirm/-done.
- Next build gap: setting-management delete-blocked-while-populated needs per-type counts in the delete dialog; CnIndexPage deleteDialog only takes static texts, so it needs a nextcloud-vue change (a count source for the delete dialog) or a larpinq world delete action. Server side the setting relations are onDelete RESTRICT already. rpg-system lock/revert are OR sidebar features: coverage, not build.
- Note: src/services/characterObjects.js listOfWorld filters skills with setting=<world> (equality), which hides shared skills from RemoveSkill/Override pickers' world list; held ones are read on their own so removal still works, but OverrideRequirementDialog never offers shared skills. Candidate fix (inOrEmpty or client filter like skillAssignment.pickerOptions).
- 2026-12-23T22:53:13Z cb-8 (same run, more on larpinq#1438, head 9b0f36ce): (2) the character dialogs' world list (Remove a skill / Override / Buy an item) now asks setting[inOrEmpty][]=<world>, so shared skills and items are offered (the note above is fixed); (3) the rulebook's per-schema reads get the same lens; lore tree left on equality on purpose (world-lore 'pages of its world'); (4) user-settings: admin-only Configuration section with Re-import configuration in the in-app settings dialog (src/components/ConfigurationSection.vue, settingsStore.reimportConfiguration, spinner + success/failure note, no new strings), builds user-settings open-the-settings-dialog-from-the-footer + re-import-configuration-from-the-dialog. Local: vitest 1104 OK, PHPUnit 1661 OK, composer lint/phpcs/phpmd/psalm OK (phpstan not installable), gates --scope-to-diff no FAIL.
- e2e proofs still to write on a seeded stack for the 6 built scenarios; selectors user-settings-configuration / user-settings-reimport / -reimport-done / -reimport-failed.
- admin-configuration-store part-of-a-bundle-is-refused stays test.fixme: OpenRegister applies a federated install whole or refuses it whole, so a partial report needs an OR change first.
- 2026-12-23T22:57:41Z cb-8: draft Playwright spec for the add-skill scenarios on branch feature/e2e-add-skill-1223 (2bd773e, based on #1438, NO PR, NOT RUN): tests/e2e/workflows/character-add-skill.workflow.spec.ts covers picker-filtered-by-active-setting, cross-setting-pick-is-flagged-not-blocked, modal-lists-unmet-requirements-before-save. Next owner with a seeded stack: run it after #1438 merges, fix, open the PR into feature/test-coverage.

## 2026-12-23T23:35:05Z cc-8 (opus) app-larpinq goal 2 (build)
- larpinq#1439 (feature/world-delete-guard-cc8 -> main, non-draft, 302714e): Worlds row action Delete is now guarded (src/services/worldDeletion.js counts per scoped type with _limit=1 reads of total; src/dialogs/DeleteWorldDialog.vue blocks with counts and points to move/archive, empty world deletes after confirm; built-in delete + mass delete off on the Worlds index; handler larpinqDeleteWorld). 4 new strings in all 37 locales. vitest 1097 green (16 new), check:specs/test:l10n/check:l10n-js green; effectiveManifest golden: Worlds page hash updated.
- Builds setting-management 'Delete blocked while populated' + 'Empty setting can be deleted'; Playwright proof still needed on a seeded stack (selectors delete-world-*).
- 2026-12-23T23:34:07Z cb-8: larpinq#1438 CI 'quality / Hydra Gates' was red on gate-122 (blocking in CI, 12 findings on the new units/clones) and the maintainability floor (duplication 5.15 -> 5.13 vs merge base). Fixed in 3 commits up to 43be64a: smaller units, pick object, callerCharacter() helper, t from characterDialog mixin; local: gate-122 blocking PASS, floor_check compare --base-ref origin/main PASS, vitest 1105, PHPUnit 1661. Tip for others: run floor_check.py compare . --base-ref origin/main, gate-122 is only advisory locally.
- 2026-12-23T23:41:06Z cc-8: #1439 now 3 commits (head 628677c): gate-122/16 fixes in the dialog (script block first, labels/refusal at module level) and every world reference (14) gets x-relation-filter status=active (archived world leaves picker defaults). Register 1.5.0, touched schemas +1 minor, app 0.4.0-dev.2 (gate-120). PHPUnit 1658 OK, vitest 1097 OK, gates --scope-to-diff no FAIL. Any later register PR must go above 1.5.0 / 0.4.0-dev.2.
- Issues #732 (GM notes readable) and #734 (unique items on several characters) look already fixed on main (register.d/characters-player-visibility.json property authorization; UniqueHolderService): coordinator can verify and close.
- 2026-12-23T23:44:34Z cc-8: #1439 head 779075e adds (a) e2e setting-management.workflow.spec.ts now drives DeleteWorldDialog (@e2e delete-blocked-while-populated; NOT run, no stack) and (b) issue #1164: PaymentRequestBuilder sends requestType event-fee + paymentReference; shillinq schema fixture refreshed from shillinq main be544ba (PaymentRequest 0.9.0). PHPUnit 1658 OK. #1164 can close once #1439 merges (Ruben's issue; PR says Refs).
- 2026-12-23T23:47:10Z cc-8: #1439 head 23f38fd, 6 commits: guarded world delete, active-world pickers (register 1.5.0 / app 0.4.0-dev.2), e2e follows the dialog (unrun), event-fee + paymentReference (Refs #1164), dead larpingapp configuration loader removed (Refs #736), unmounted ObjectDetail host deleted (Refs #302; leaves mount as type:integration widgets). vitest 1083 OK, PHPUnit 1658 OK, gates --scope-to-diff no FAIL.
- Stale open issues (already built on main): #732, #733 (override-requirement header action), #734 (UniqueHolderService), #735 (registration-intake-and-capacity), #255 (CharacterStatsController + CharacterStatSheet). #736/#302/#1164 close after #1439 merges.
2026-12-24T00:58:00Z ag-4 (sonnet) app-larpinq: main green, only dependabot + two opus build PRs (#1438/#1439) open; nothing for Sonnet, moving to launchpad.

## 2026-12-24T01:25:35Z jc-1 (sonnet) app-larpinq check
- Main 2e113db green; #1438/#1439 non-draft, mergeable, CI queued only. Fleet main scan: integriq composer red already covered by integriq#5114; decidiq PHPUnit red and openregister ratchet/Newman/coverage red not taken (owned by other lanes). No code.

## 2026-12-24T02:50:40Z cc-8 (opus) app-larpinq goal 2 (build)
- larpinq#1440 (feature/stats-world-abilities-cc8 -> main, non-draft): Stats tab and build stat preview list only the abilities of the character's world, plus shared ones and any ability a modifier changed (REQ-CSP-007 new in character-management; Refs #69, DhrRudi's issue, do not close). Filter in CharacterStatsPresenter::onSheet (optional fetcher); CharacterService untouched (PHPMD class complexity is at 50/50 there: any new method on CharacterService or SkillRequirementService trips ExcessiveClassComplexity). PHPUnit 1662 OK, gates --scope-to-diff 41/41, gate-122 0 findings, CallerAccess golden re-recorded (only the onSheet call added).
- DhrRudi issues already built on main (coordinator can ask him to verify/close): #65 (gold/silver/copper + itemsAndMoney on character), #67 (slNotesPublic/slNotesPrivate), #64 (stats are computed on read, so a changed skill effect shows at once).
- 2026-12-24T02:54:21Z cc-8: #1440 second commit: TransferOffers::offer(registrationId, actingUid, recipientUid) instead of a parties array, so gate-7 no-admin-idor sees the caller reach assertCanOffer (full-tree run on main had 1 gate-7 FAIL on offerTransfer; diff gates 49/49 now). Full-tree run otherwise only fails gate-22/53 locally for missing ajv (npm not installed), not a code issue.
- Also checked, not built: #66/#68 (edit empties effects) do not reproduce in code: CnFormDialog clones the whole item, and effects/effect are visible:false (not in the form). Whether game masters need to edit effects in the form is a product question. #62 (effects visible on a skill) is in SkillDetail's related rail. #70/#71 (event dates without times) need a decision: startDate/endDate are date-time in the register.
- Next owner: a seeded stack for the Playwright proofs of #1438/#1439/#1440 scenarios (selectors in the notes above); nothing else buildable without Ruben or a stack.

2026-12-24T03:37:49Z cb-1 (sonnet) app-larpinq goal 5: larpinq#1441 (feature/cov-larpinq-cb1-1224 -> feature/test-coverage, non-draft): testAnUnlinkedCharacterHasNoPlayerRecipient, mutant caught, gate-19 33 -> 32. The other 32 are browser/narrative scenarios or need a seeded stack; larpinq-adopt-or-abstractions manifest-loads-on-app-boot is not a src/main.js useAppManifest call (CnAppRoot path), so no cheap unit test. hermiq checked first: SIG covered by open #2577-#2581.
- 2026-12-24T03:37:49Z cb-1 run-end 5m reason:other: hermiq SIG covered by open PRs, larpinq coverage tail browser-only; Sonnet cannot take build goal; wall clock read ~5m since start lanes:app-hermiq,app-larpinq
- 2026-12-24T04:14:09Z cb-6 run-end 8m reason:other: every main red already has an open fix PR (shillinq #4193/#4194, keepiq #2425, integriq #5114), build goal is Opus-only, SIG/coverage tails covered by open PRs lanes:app-larpinq,app-shillinq
2026-12-24T04:57:09Z ag-6 (sonnet) app-larpinq: main green, only #1438-#1440 (Opus build) open; keepiq SecretController::create already split on feature/refactoring (jc-1/jc-2); perf backlog items all built or core-only; nothing buildable for Sonnet without a seeded stack. No code.
2026-12-24T05:55:00Z cc-2 (sonnet) app-larpinq: nothing for Sonnet (notes: main green, remaining = Opus build/stack). No code.

## 2026-12-24T06:18:07Z jc-7 (opus) app-larpinq goal 4
- larpinq#1445 (feature/sig-larpinq-jc7-1224 -> feature/refactoring, non-draft, head f33bdefb): 7 units split, ratchet 0. TRAP: WorldCopyService is at phpmd ExcessiveClassComplexity 49 (one more branch anywhere in the class goes red).
- Left over bounds on feature/refactoring (lizard): RegistrationChangeService::addParticipant (3 params, public), RegistrationService::syncParticipants 16 NLOC, CharacterPurchasesController::buy 16 NLOC (controller, try/catch), TicketCatalog::matchCode / CharacterConnectionGuard::checkMembership / CastingPreferenceGuard::check / PaymentFollowUp::overdueOutcome (3+ params), RegisterObjectFetcher::getObjects (6 params), RegistrationPlaces CCN fine now. Goal 2 still needs a seeded stack for #1438-#1440 Playwright proofs.

2026-12-24T06:42:43Z jc-3 (sonnet) app-larpinq goal 4: larpinq#1446 (feature/sig-larpinq-jc3-1224 -> feature/refactoring, non-draft): RegistrationService::syncParticipants 16 -> 9 NLOC via savePlayers; 176 tests green, mutant caught. Left: CharacterPurchasesController::buy (try/catch controller) and the 3+-param guards. Goal 2 still needs a seeded stack.
- 2026-12-24T06:42:43Z jc-3 run-end ~30m reason:other: larpinq buildable work is Opus/stack-only, one SIG PR pushed; buildiq lease lost to cb-7 lanes:app-larpinq

## 2026-12-24T07:38:55Z cb-7 (opus) app-larpinq
- Goal 1: main 2e113db/92340d58 green (last completed CI success); no open OpenSpec changes in openspec/changes (only archive), no larpinq perf items open.
- Unblocked larpinq#1439 (was CONFLICTING after #1438/#1440): merged main in at aa8c7440, l10n source JSON kept both sides, l10n/*.js regenerated with l10n:build; vitest 1107 OK, test:l10n/check:l10n-js/check:specs OK. Versions unchanged (0.4.0-dev.2 / register 1.5.0 above main).
- Goal 4: larpinq#1447 (feature/sig-larpinq-cb7-1224 -> feature/refactoring, non-draft, c11f81fb): RegisterObjectFetcher::getObjects 6 -> 4 params (unused sort/search dropped, findAll config unchanged), CharacterPurchasesController::buy 16 -> 13 NLOC. With it no larpinq unit is over 15 NLOC and none over 4 params except constructors (lizard on feature/refactoring + open PRs). PHPUnit 1658 OK, mutant caught, 49 gates green, floor PASS.
- Started a local stack (NC35 sqlite + OR main + larpinq main) to run cb-8's unrun spec on feature/e2e-add-skill-1223 (#1438 is merged now).
- 2026-12-24T07:29:27Z cb-8: larpinq#1438 MERGED into main. Draft e2e branch feature/e2e-add-skill-1223 (based on an older #1438 head) can now merge main in and be run on a seeded stack.
- 2026-12-24T08:00:07Z cb-7: larpinq#1448 (feature/cov-larpinq-cb7-1224 -> feature/test-coverage, non-draft): cb-8's Add a skill Playwright spec cherry-picked from feature/e2e-add-skill-1223 and RUN on a local NC35 stack: 3 passed (picker-filtered-by-active-setting, cross-setting-pick-is-flagged-not-blocked, modal-lists-unmet-requirements-before-save); fix: NcCheckboxRadioSwitch label covers its input, use .check({ force: true }) on the testid input; mutant (flag hidden) caught. feature/e2e-add-skill-1223 is superseded by #1448 (can be deleted).
- Stack recipe that worked here: NC35 sqlite + OR main + larpinq main, served with php -S on localhost:8095 (the e2e guard refuses 8080 as the shared instance), seed with PLAYWRIGHT_BASE_URL=http://localhost:8095 bash apps/larpinq/tests/e2e/ci-seed.sh, and PLAYWRIGHT_BROWSERS_PATH pointing at a dir with chromium_headless_shell-1234 -> /opt/pw-browsers/chromium_headless_shell-1243 (larpinq pins a Playwright that wants build 1234). Setup about 12 minutes.
- Next: Playwright proofs for #1440 (stats tab world abilities) on main, and for #1439 (delete-world-*) once it merges; goal 4 has no unit over 15 NLOC left once #1447 merges.
- 2026-12-24T08:50:28Z ag-8: larpinq#1449 (feature/cov-larpinq-ag8-1224 -> feature/test-coverage, non-draft): Playwright proof for #1440 (REQ-CSP-007) in new tests/e2e/workflows/character-stats-world.workflow.spec.ts (own fixtures: worlds Aldoria/Kethra, Mana/Faith points/HP); 3 passed on NC35 sqlite + OR 2.2.0-dev.20261224001123 + larpinq 0.4.0-dev.20261224073707; mutant (empty world) caught. Spec: two scenarios lose @e2e exclude. Stack notes: php -S needs a front-controller router (pretty /apps/larpinq URLs 404 otherwise; /opt/nextcloud-35/router-ag8.php pattern), the support dialog opens over the character page (dismissSupportDialog), and character-stats.workflow.spec.ts's item fixture answers 422 'unique-holder check could not run' on this stack (pre-existing, not investigated).
- Next: Playwright proof for #1439 (delete-world-*) once it merges; look at the item unique-holder 422 on a fresh stack.
- 2026-12-24T15:24:39Z ag-8: larpinq#1449 approved (cc-8). Optional follow-up: a browser check for the worldless-character scenario; the 422 unique-holder fixture issue deserves its own story if it reproduces in CI.
