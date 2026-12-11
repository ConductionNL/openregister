# Tasks: runtime-projected-group-rights

## 1. Contract

- [x] 1.1 `RuntimeGroupRightsInterface` in `lib/Kernel/Contracts`, bound in `CoreServiceBindings` to `RuntimeGroupRights` (REQ-RPG-001). Verify: `tests/Unit/Service/Authorization/RuntimeGroupRightsTest.php`.

## 2. Reconciler

- [x] 2.1 `RuntimeGroupRights::addTo()`, called by `GroupRightsReconciler`, adds runtime-declared rules for the app's declared groups to its stored rights before the repair (REQ-RPG-001). Verify: `tests/Unit/Service/Authorization/GroupReconcilerRightsTest.php::testARuleTheAppDeclaredAtRuntimeIsKept`, `testARuntimeRuleThatWentMissingIsRestored`, `testARuntimeRuleForAGroupTheAppDoesNotDeclareIsIgnored`, `testARuntimeDeclarationForASameSlugSchemaOfAnotherAppIsNotApplied`.

## 3. Consumer

- [x] 3.1 dossiq `CaseTeamAccessProjector` declares its desired case-schema block through the contract before writing it (dossiq change; live check: a handling-team member keeps their cases after `occ app:enable portaliq` and a `GroupReconcilerJob` run).
  - Live, 5 Dec 2026 (lane portaliq, overflow): Nextcloud 34.0.6 on PostgreSQL 16.16, OpenRegister main a9a1cad5, dossiq development 3a6c88f1, portaliq development 770b6c2b. A `behandelaars` member reads a case of a team case type assigned to another group (GET 200, in the list); a non-member gets 404. After `occ app:enable portaliq` and a forced `GroupReconcilerJob` run the rule is still on `case` and the member still reads it. Control: with `runtime_group_rights_dossiq` removed the same reconcile strips the rule and the member gets 404; dossiq's `CaseTeamAccessProjectionJob` re-declares it and the next reconcile keeps it.
