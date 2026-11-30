# Tasks: runtime-projected-group-rights

## 1. Contract

- [x] 1.1 `RuntimeGroupRightsInterface` in `lib/Kernel/Contracts`, bound in `CoreServiceBindings` to `RuntimeGroupRights` (REQ-RPG-001). Verify: `tests/Unit/Service/Authorization/RuntimeGroupRightsTest.php`.

## 2. Reconciler

- [x] 2.1 `RuntimeGroupRights::addTo()`, called by `GroupRightsReconciler`, adds runtime-declared rules for the app's declared groups to its stored rights before the repair (REQ-RPG-001). Verify: `tests/Unit/Service/Authorization/GroupReconcilerRightsTest.php::testARuleTheAppDeclaredAtRuntimeIsKept`, `testARuntimeRuleThatWentMissingIsRestored`, `testARuntimeRuleForAGroupTheAppDoesNotDeclareIsIgnored`, `testARuntimeDeclarationForASameSlugSchemaOfAnotherAppIsNotApplied`.

## 3. Consumer

- [ ] 3.1 dossiq `CaseTeamAccessProjector` declares its desired case-schema block through the contract before writing it (dossiq change; live check: a handling-team member keeps their cases after `occ app:enable portaliq` and a `GroupReconcilerJob` run).
