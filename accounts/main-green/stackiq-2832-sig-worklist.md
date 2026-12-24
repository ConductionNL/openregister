# stackiq#2832 gate-122 worklist (rc-5, 2026-12-19T02:25:26Z, head 0d593fd0)

CI ratchet bounds are the FIVE-STAR ones for units this PR adds or changes: NLOC > 15, McCabe > 5, 3 or more parameters (constructors count), and a new 6+ line clone. The job message says 60/10/5 but the findings use 15/5/3. Local repro: python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_sig_maintainability.py ratchet --base-ref <origin/main> . (default bounds, lizard==1.24.3; jscpd for clones). Plus the floor pair (component_independence/entanglement none, base=head, .github#1116) is shared and not this PR's.

```
[gate-122] sig-maintainability: FAIL — 36 unit(s) or duplicated fragment(s) this change adds or makes worse exceed the SIG ratchet (NLOC > 60, McCabe > 10, 5+ parameters, or a new 6+ line clone). Split the unit, pass a value object, or reuse the existing code. See /tmp/hydra-gates.kPVea4r2/hydra-gate-sig-maintainability.log
[hydra-gates]   [gate-122] sig-maintainability: FAIL — 36 unit(s) or duplicated fragment(s) this change adds or makes worse exceed the SIG ratchet (NLOC > 60, McCabe > 10, 5+ parameters, or a new 6+ line clone). Split the unit, pass a value object, or reuse the existing code. See /tmp/hydra-gates.kPVea4r2/hydra-gate-sig-maintainability.log
lib/BackgroundJob/EnvironmentProbeJob.php:49 EnvironmentProbeJob::__construct: 3 or more parameters: 4
lib/Command/EnvironmentProbeImportCommand.php:72 EnvironmentProbeImportCommand::execute: McCabe > 5: 6
lib/Command/EnvironmentProbeImportCommand.php:72 EnvironmentProbeImportCommand::execute: NLOC > 15: 22
lib/Controller/EnvironmentProbeImportController.php:45 EnvironmentProbeImportController::__construct: 3 or more parameters: 3
lib/Service/Environment/EnvironmentProbeImport.php:118 EnvironmentProbeImport::wanted: NLOC > 15: 22
lib/Service/Environment/EnvironmentProbeImport.php:151 EnvironmentProbeImport::match: McCabe > 5: 6
lib/Service/Environment/EnvironmentProbeImport.php:198 EnvironmentProbeImport::save: NLOC > 15: 19
lib/Service/Environment/EnvironmentProbeImport.php:258 EnvironmentProbeImport::normalise: NLOC > 15: 17
lib/Service/Environment/EnvironmentProbeImport.php:47 EnvironmentProbeImport::__construct: 3 or more parameters: 3
lib/Service/Environment/EnvironmentProbeImport.php:88 EnvironmentProbeImport::walk: McCabe > 5: 6
lib/Service/Environment/EnvironmentProbeImport.php:88 EnvironmentProbeImport::walk: NLOC > 15: 20
lib/Service/Environment/EnvironmentSummaryService.php:147 EnvironmentSummaryService::withOutages: 3 or more parameters: 3
lib/Service/Environment/EnvironmentSummaryService.php:169 EnvironmentSummaryService::outages: McCabe > 5: 8
lib/Service/Environment/EnvironmentSummaryService.php:169 EnvironmentSummaryService::outages: NLOC > 15: 23
lib/Service/Environment/EnvironmentSummaryService.php:75 EnvironmentSummaryService::summary: NLOC > 15: 24 (was 20)
lib/Service/Environment/ProbeAddressGuard.php:109 ProbeAddressGuard::resolve: NLOC > 15: 16
lib/Service/Environment/ProbeAddressGuard.php:55 ProbeAddressGuard::refusal: McCabe > 5: 9
lib/Service/Environment/ProbeAddressGuard.php:55 ProbeAddressGuard::refusal: NLOC > 15: 24
lib/Service/Environment/ProbeCheck.php:100 ProbeCheck::isDue: 3 or more parameters: 3
lib/Service/Environment/ProbeCheck.php:100 ProbeCheck::isDue: McCabe > 5: 6
lib/Service/Environment/ProbeCheck.php:68 ProbeCheck::row: 3 or more parameters: 4
lib/Service/Environment/ProbeCheck.php:68 ProbeCheck::row: NLOC > 15: 18
lib/Service/Environment/ProbeCollaborators.php:36 ProbeCollaborators::__construct: 3 or more parameters: 4
lib/Service/Environment/ProbeExpectation.php:139 ProbeExpectation::jsonValue: 3 or more parameters: 3
lib/Service/Environment/ProbeExpectation.php:46 ProbeExpectation::resolve: McCabe > 5: 6
lib/Service/Environment/ProbeExpectation.php:46 ProbeExpectation::resolve: NLOC > 15: 17
lib/Service/Environment/ProbeExpectation.php:79 ProbeExpectation::judge: 3 or more parameters: 4
lib/Service/Environment/ProbeExpectation.php:79 ProbeExpectation::judge: McCabe > 5: 10
lib/Service/Environment/ProbeExpectation.php:79 ProbeExpectation::judge: NLOC > 15: 21
lib/Service/Environment/ProbeRunner.php:165 ProbeRunner::save: NLOC > 15: 18
lib/Service/Environment/ProbeRunner.php:54 ProbeRunner::__construct: 3 or more parameters: 4
lib/Service/Environment/ProbeRunner.php:72 ProbeRunner::run: NLOC > 15: 17
lib/Service/Environment/ProbeRunner.php:98 ProbeRunner::start: NLOC > 15: 19
lib/Service/Environment/ProbeSchedule.php:113 ProbeSchedule::rows: NLOC > 15: 19
lib/Service/Environment/ProbeSchedule.php:53 ProbeSchedule::__construct: 3 or more parameters: 3
lib/Service/Environment/ProbeSchedule.php:69 ProbeSchedule::due: NLOC > 15: 18
```
