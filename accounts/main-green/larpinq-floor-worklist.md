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
