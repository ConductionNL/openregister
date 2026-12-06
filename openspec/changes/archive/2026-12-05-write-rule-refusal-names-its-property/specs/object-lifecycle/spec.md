## ADDED Requirements

### Requirement: A refused write rule names its property and rule

An update refused because it changes a `readOnly` or an `immutable` property SHALL be raised as a `WriteRuleRefusedException`, a `ValidationException` that carries, per offending property, the property name, the rule it broke (`readOnly` or `immutable`) and the message, so an app can answer the refusal without parsing text. The object API's answer SHALL be unchanged.

#### Scenario: An app reads which property broke which rule

- **GIVEN** a schema whose `caseNumber` is `immutable` and holds a value
- **WHEN** an update changes `caseNumber`
- **THEN** the refusal SHALL be a `WriteRuleRefusedException` whose violations hold `{property: caseNumber, rule: immutable}`
- @e2e exclude {asserted in tests/Unit/Service/ObjectServiceReadOnlySystemOperationTest.php::testTheRefusalNamesEachPropertyAndItsRule}
