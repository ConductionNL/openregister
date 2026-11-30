# RBAC Scopes Specification (delta)

## ADDED Requirements

### Requirement: Rules an app projects at runtime are declared rights (REQ-RPG-001)

OpenRegister SHALL offer apps the Kernel contract `RuntimeGroupRightsInterface`
to declare, per register or schema the app ships, the authorization rules it
writes at runtime for the groups it declares. A declaration SHALL replace the
app's earlier runtime declaration for that register or schema, and an empty one
SHALL withdraw it. The group-rights reconciler (REQ-RAH-003) SHALL treat a
runtime-declared rule as declared: it SHALL keep it, and restore it when it is
missing. It SHALL honour only rules of groups the app declares, on registers
and schemas of that app; a runtime rule of any other group SHALL be ignored.

#### Scenario: a handling team keeps its cases after another app imports
<!-- @e2e exclude Covered by PHPUnit GroupReconcilerRightsTest::testARuleTheAppDeclaredAtRuntimeIsKept; live check is dossiq task 3.1. -->

- **GIVEN** dossiq declares group `behandelaars` and, at runtime, declares and writes `{group: behandelaars, match: {caseType: {$in: [ct-1]}}}` on read and update of schema `case`
- **WHEN** another app's configuration imports and the reconciler runs
- **THEN** the rule is still on `case`, and no audit row names it

#### Scenario: a withdrawn team rule is removed
<!-- @e2e exclude Covered by PHPUnit GroupReconcilerRightsTest::testWithoutTheRuntimeDeclarationTheSameRuleIsRemoved. -->

- **GIVEN** the team left every case type and dossiq declared the block without its rule
- **WHEN** the reconciler runs
- **THEN** the rule is removed and an audit row names the removal

#### Scenario: a runtime declaration cannot grant another group
<!-- @e2e exclude Covered by PHPUnit GroupReconcilerRightsTest::testARuntimeRuleForAGroupTheAppDoesNotDeclareIsIgnored. -->

- **GIVEN** an app declares at runtime a `delete` rule for `team-noord`, a group it does not declare
- **WHEN** the reconciler runs
- **THEN** `team-noord` is not given `delete`
