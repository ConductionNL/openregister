
## 2026-12-18T13:31:05Z jc-7
- Main (3fc6dd3) Hydra Gates: only the maintainability floor is red. gate-106 is gone (rename landed via #2927); the migration for it is filinq#2941 (READY).
- Floor measured locally: unit_interfacing 2.81 -> 2.76, component_independence/entanglement 5.50 -> none. With .github#1116's floor_check the component pair returns to 5.50; with .github#1135 nothing changes for the floor. So after #1116 the one code item left is unit_interfacing (+0.05 needed): cut parameter counts in the widest PHP/JS units (3+ params share). Not started; next run: run check_sig_maintainability.build_report (pass jscpd=None, load_lizard()[0]) with worst(n=40) per language, refactor the widest non-constructor PHP units onto value objects, re-run floor_check against-floor.

## 2026-12-18T13:38:59Z jc-7 (continued)
- Measured with the floor's counting (check_sig_maintainability.py report . --profile five-star --components-from-scope --counting plain --single-component unrated): rating depends ONLY on PHP's 3+ parameter band (main: 16637 of 76084 NLOC, share 0.2187). Simulated: -500 NLOC -> 2.83, -1000 -> 2.90; the 5+ band does not move it. Target: move >= ~330 NLOC of PHP units (non-constructor) from 3 params to <= 2 to reach 2.80 (floor 2.81, tolerance 0.01).
- Draft filinq#2942 (feature/fix-main-green-filinq-1218-13): 4 refactors, 3+ band now 16595. Next run: continue on that branch with 3-param private units (list: ProhibitionPolicyService::applyPolicyToEntity 42, AnonymizationPersistenceService::createOneConsent 40, SettingsInitializer::resolveTemplateVersionLocation 40, DisclosureDecisionContextBuilder::document 36, EmailIngestionService::ingest 35, FlowOperationJob::outcome 34, SigningEvidenceService::sealed 34, ...; 186 private 3-param units in all), re-run floor_check against-floor with .github#1116's floor_check, then mark #2942 READY.

## 2026-12-18T13:47:46Z jc-7 (end)
- filinq#2942 READY (4bde9d32): unit_interfacing 2.80 under the floor's counting, floor PASS with .github#1116's floor_check. Only thin margin (2.80 vs 2.81-0.01): any new 3+ param PHP unit on main before merge can push it back under; if CI says so, refactor 2-3 more private 3-param units (list above).
- Left on filinq main: component pair = .github#1116 (Ruben). Then the lane can be finished once main's next run is green.
