## 2026-12-14T18:31:39Z cb-8
- Read main run 49313137324 (latest completed with jobs; 18:16Z runs cancelled). Red: eslint, phpcs, phpmd, psalm, phpstan, Hydra Gates, check:schema-l10n (dossiq#9962), format (dossiq#9964 merged), check:debt-ratchet, Quality Report.
- phpcs: 3 line-length errors -> dossiq#9965. eslint: 2 errors -> dossiq#9966.
- Next: psalm (exit 255 per COMMON.md), phpstan, phpmd, check:debt-ratchet (+2 eslint disables, +5 phpmd, +3 phpunit skips, +3 psalm per cb-5), Hydra gates (24 after gate-4). vendor cached at ~/w/vendor-dossiq-88f52488a87e only in this sandbox.

## 2026-12-15T07:32:10Z cb-8
- Read run 49364475615 PHPUnit (stable35/8.3): 16 failures. Opened dossiq#9985 (MERGE PLEASE) for 3 of them. GenericDashboardController stub: OR main constructor takes 5 args. RoleActsTest: the regex did not match prettier-wrapped t() calls. ApplicationTest: boot now subscribes AddContentSecurityPolicyEvent instead of calling addDefaultPolicy. Not run locally: composer did not finish through the proxy.
- Left: CaseTypeRightsEnforcedAccessTest x13. It needs vendor/doctrine/dbal in the sibling openregister checkout; CI clones openregister without composer install, so this needs a shared-workflow change or a test that loads dbal another way. Also left: phpmd structural, Hydra gates, e2e.
- 2026-12-15T07:32:53Z cb-8 lost the lease race to cb-1. Untried idea for CaseTypeRightsEnforcedAccessTest: in CI the app is at server/apps/dossiq, and Nextcloud's server/3rdparty/doctrine/dbal/src is the DBAL that OpenRegister actually runs on. The test (or SiblingOpenRegister) could fall back to that path when the sibling vendor/ is missing. Not built.

## 2026-12-17T05:50:34Z jc-8 (pool)
- Pushed fcbf84cf onto dossiq#10027: gate 6 (orphan-auth) fixed by deleting CaseChangeGate::requireChange and TransitionStep::assertGroupAuthorized/assertGuardsPassed (superseded by refusal() and CaseEdgeGuard::judge()) and their tests.
- Local full gate run (hydra-gates ., no npm ci) also lists 14, 22/53/116 (ajv missing locally), 49, 60, 102; jc-7's CI-scope list was 6,7,23,46,57,106,124.
- Gate 57: MandaatEscalatieService::createEscalatie is superseded by CaseMandates::escalate (escalateCreate route uses it); removing it means the interface method, openTarget/saveCreated and 7 tests in MandaatEscalatieServiceTest/CoverageTest. Not done this run.
- Gate 49: DecisionAdviceController::override is a name false positive (calls advice->find, which throws only the caught DecisionAdviceRefusal).
- Gate 106: slug supplierQualification (register.d/99-supplier-qualification.json) belongs to shillinq; needs a rename + migration decision.
- 2026-12-17T05:50:59Z jc-8 (pool): gate 57 left: createEscalatie is the fixture of 7 tests (approve/reject/reroute seed rows through it); deleting it needs those tests to seed MandaatEscalatie rows directly, and a decision whether approve/reject of legacy rows stays

## 2026-12-17T06:14:59Z ag-7 (pool)
- dossiq#10029: cherry-picked fcbf84cf (gate 6) from the merged #10027 branch, plus gate 57: MandaatEscalatieService::createEscalatie/openTarget/saveCreated + interface method removed; MandaatEscalatieServiceTest seeds open rows via openEscalation(); path test uses resolveEscalatiePath(); failed-create coverage test removed. resolveEscalatiePath now has no lib caller (read-only; left).
- Gate 46 breakdown: 222 findings, the biggest targets are openspec/specs/flow-tasks, object-lifecycle, flow-send-email-external-recipients, flow-business-timers, integration-leaf-foundation, notificatie-engine (OpenRegister-owned specs cited from dossiq) and unarchived openspec/changes/* paths. Needs a rule for cross-repo @spec (point at openregister's spec, or drop) before a mechanical repoint.
