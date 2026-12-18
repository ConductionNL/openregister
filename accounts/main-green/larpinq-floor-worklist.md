# larpinq maintainability floor worklist (jc-8, 2026-12-18T05:37:00Z, main 378f25de)

Biggest lever (estimate): PHP unit interfacing (units with 3+ parameters, 1504 lines), then PHP unit complexity (McCabe > 5, 1252 lines), then PHP duplication. Largest 3+ parameter units (nloc, params, unit):

- 33 3 lib/Service/EventMessageService.php:202 EventMessageService::queue
- 28 4 lib/Service/RegistrationChangeService.php:126 RegistrationChangeService::addParticipant
- 27 3 lib/Service/TransferOffers.php:95 TransferOffers::offer
- 27 3 lib/Service/XpAwardBatchService.php:123 XpAwardBatchService::award
- 26 4 lib/Service/EventRosterService.php:256 EventRosterService::recordAttendance
- 24 3 lib/Service/CastingSolver.php:68 CastingSolver::solve
- 24 3 lib/Service/RegistrationChangeService.php:78 RegistrationChangeService::cancel
- 23 3 lib/Service/RegistrationPaymentService.php:105 RegistrationPaymentService::afterWrite
- 22 3 lib/Service/RegistrationService.php:384 RegistrationService::syncParticipants
- 21 3 lib/Service/CastingSolver.php:107 CastingSolver::costMatrix
- 21 6 lib/Service/CastingSolver.php:224 CastingSolver::closestColumn
- 21 3 lib/Service/CharacterConnectionGuard.php:133 CharacterConnectionGuard::checkMembership
- 19 3 lib/Listener/RegistrationListener.php:141 RegistrationListener::beforeWrite
- 19 3 lib/Service/CastingService.php:200 CastingService::write
- 19 3 lib/Service/FormSubmitWriter.php:107 FormSubmitWriter::submit
- 19 3 lib/Service/RegistrationService.php:350 RegistrationService::placeOutcome
- 18 3 lib/Service/CharacterResubmissionService.php:79 CharacterResubmissionService::resubmit
- 18 3 lib/Service/XpAwardBatchService.php:249 XpAwardBatchService::refusalOf
- 17 4 lib/Service/CastingSolver.php:193 CastingSolver::assignRow
- 16 3 lib/Service/AttendanceTransition.php:127 AttendanceTransition::stamps
- 16 3 lib/Service/RegisterObjectFetcher.php:285 RegisterObjectFetcher::getObjectsWithAppAuthority
- 15 3 lib/Service/CastingService.php:169 CastingService::refusal
- 15 3 lib/Service/CharacterConnectionGuard.php:200 CharacterConnectionGuard::checkBuild
- 15 3 lib/Service/EventCareRecords.php:224 EventCareRecords::recordFor
- 15 3 lib/Service/RegistrationChangeService.php:225 RegistrationChangeService::participant

Measure: python3 <.github hydra-gates>/scripts/lib/floor_check.py against-floor <larpinq clone> (use the .github#1116 branch feature/fix-floor-single-component until it merges). Per-unit list: hydra-gates scripts/lib/check_sig_maintainability.py report <clone> --counting plain --json out.json (languages.php.widest_units / most_complex_units / largest_units).

## rc-6 2026-12-18 (larpinq#1373, non-draft)
Interfacing 4.72 vs floor 4.66 and overall 5.01 vs 4.99 now met. Still below: duplication 4.95 vs 5.14 (vue 4.64 is the lowest, 198 redundant lines; php 5.06; js 5.16), unit_size 4.71 vs 4.73, unit_complexity 4.84 vs 4.88. Done this run: EventMessageService, TransferOffers, EventAudience, AttendanceTransition, TicketCatalog, XpAward payload, ParticipantContact, IdListNormaliser, PaymentFollowUp, PaymentSettlementCommand, RegistrationChangeService::cancel, PortalProfileListener, CharacterConnectionGuard transition, JS eventCasting/eventMessages/characterObjects. Next: vue duplication (jscpd clones), then php units >30 lines (Application::registerAppHostGenerics 42, PortalContributionProvider::playerActions 32, AttendeeXpAward::award 32, PlayerAttendanceService::history 31, ObjectListenerRegistrar::register 30, ApiPathAliases::withVersionedAliases 30) and js (rulebook buildRulebook 34, eventMessages previewAudience, worldCopy copyWorld). Local tests: composer install needs the sandbox route in WORKER.md and takes ~10 min; do not use a downloaded phpunit.phar (auto mode refuses it).

## jc-8 2026-12-18T06:43:57Z (larpinq#1373 head 861a9c2b)
Measured on the branch: overall 5.04, interfacing 4.77, size 4.72 and complexity 4.87 now within the 0.01 tolerance; only duplication is red, 5.06 vs floor 5.14 (php 5.14 / 164 lines, vue 4.87 / 141, js 5.12 / 43). Done this run: casting write/refusal, addParticipant(participant), placeOutcome, beforeWrite params; templateDownload, eventDialog and characterDialog(characterName) mixins for the dialogs; StatusRefusedException base for 4 refusals; portal OBJECT_FIELDS; preferences target(). Left in duplication (mostly import/constructor boilerplate): RunsheetDownloadDialog vs CharacterPdfDownloadDialog templates (20 lines: a shared PdfTemplateDialog would take them, but its tests call component options directly and need rewriting), RemoveSkillDialog/OverrideRequirementDialog/BuyItemDialog/ApplyBuildDialog script heads, BuildReport vs XpAwardDialog, controllers' use blocks (RegistrationPayments/RegistrationChanges, EventMessages/Casting), FactionMembership vs CharacterRequirement listener, the two TimedJobs.
- jc-8 2026-12-18T06:46:55Z (+c3f4434a): PdfTemplateDialog now renders both PDF dialogs; duplication 5.09 vs floor 5.14 (all other values within tolerance). Next lever: the shared script head of RemoveSkillDialog/BuyItemDialog/OverrideRequirementDialog (data status/character/selected/busy/refusal: a characterAction mixin; their specs call X.data() and must read the mixin too), then BuildReport vs XpAwardDialog/CharacterCustomFields/RegistrationChanges.
- 2026-12-18T07:05Z jc-6 (larpinq#1373 +4d0a5ff): characterDialogState() shared by RemoveSkill/BuyItem/Override dialogs (vitest 58 ok, eslint clean); duplication not re-measured. Next: BuildReport vs XpAwardDialog/CharacterCustomFields/RegistrationChanges, controllers' use blocks, the two TimedJobs.

## jc-5 2026-12-18T07:20:08Z (larpinq#1373 head 4d0a5ff, measurement only, no code this run)
Measured with `python3 ~/.github/hydra-gates/scripts/lib/floor_check.py against-floor <clone>` (8 s, the .github checkout the setup script installs): overall 4.95 vs 4.99, duplication 5.10 vs 5.14 (php 5.14, js 5.12, vue 5.00), size and complexity within tolerance, interfacing 4.77 ok; component_independence/entanglement read 'none' (that is the .github#1116 single-component fix, not code). A 6-line-window scan (normalised lines, no imports/comments) lists the remaining clones: vue: OverrideRequirementDialog/RemoveSkillDialog (3 windows: template skeleton select + refusal note + done note), AgeCell/TranslatedNameCell (2: wrapper span + value), BuildReport/CharacterCustomFields (2), ApplyBuildDialog/BuildReport, EmailParticipantsDialog/XpAwardDialog, BuyItemDialog/RemoveSkillDialog, and one block shared by CopyWorld/EmailParticipants/PdfTemplate/RejectCharacter/RemoveSkill dialogs; php: EventFeedbackJob/RegistrationPaymentJob (constructor + run), CastingPreferenceListener/UniqueHolderListener, RegisterObjectFetcherInterface/RegisterObjectFetcher (docblock duplicates of the interface), PaymentFollowUp/TicketCatalog, AttendanceStampListener/PlayerReviewListener/XpAwardProvenanceListener, Repair BackfillCharacterStatus/GiveAcceptedRegistrationsACheckinCode. Cheapest next levers: the three listeners (shared base or trait), the two Repair steps, the two TimedJobs (a DailyJob base taking the logger message), then the dialogs' shared done/refusal template.

## rc-2 2026-12-18T07:43:47Z (larpinq#1373)
Pushed DailyJob base (EventFeedbackJob + RegistrationPaymentJob) and StampingListener base (AttendanceStamp/PlayerReview/XpAwardProvenance listeners). Unit Listener+BackgroundJob 242 green, phpcs clean, psalm no new errors. Floor: duplication 5.10 vs 5.14 (was 5.09), overall 4.95 vs 4.99, rest within tolerance. Next: the two Repair steps (Backfill/GiveAccepted), CastingPreferenceListener/UniqueHolderListener, RegisterObjectFetcher docblocks vs interface, vue dialog done/refusal template (BuildReport/CharacterCustomFields, AgeCell/TranslatedNameCell). Local tests: the WORKER.md composer route works (phpunit and psalm in vendor/bin).

## rc-5  (larpinq#1373)
Pushed RegisterBackfillStep base (BackfillCharacterStatus + GiveAcceptedRegistrationsACheckinCode share the constructor). php -l clean; no vendor here so unit tests not run. Floor not re-measured (floor_check.py needs the .github checkout, absent). Next: CastingPreferenceListener/UniqueHolderListener, RegisterObjectFetcher docblocks vs interface, vue dialog done/refusal template.
