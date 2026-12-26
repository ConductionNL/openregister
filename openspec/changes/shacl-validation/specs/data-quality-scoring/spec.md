## ADDED Requirements

### Requirement: The `shacl` rule type scores conformance to the schema's shapes (REQ-RCN-010)

The quality scorer and the audit evaluator MUST accept the rule type `shacl` beside `required`, `format` and `freshness`. Its sub-score MUST be graded: `1 - shapesViolated / shapesEvaluated`, read from the object's last SHACL report (`validation.shacl`, written by the SHACL write validator of `shacl-validation`), where only results of severity `sh:Violation` make a shape count as violated and a shape counts once; `shapesEvaluated` 0 MUST score 1.0; an object without a report under a schema with attached shapes MUST score 0.0 for the rule; a schema without attached shapes MUST treat the rule as not usable (it contributes nothing, as an unknown rule type does). The rule MUST appear in the audit run's failures with the `sh:` constraint parameters the object failed.

#### Scenario: An audit over SHACL conformance
- GIVEN an audit over every object of a schema with rules `[{"type": "shacl"}]` and tolerance 1.0, and 6 of 1,210 objects violating the attached shapes
- WHEN it runs
- THEN the run's score is the mean of the per-object sub-scores (1,204 at 1.0, the 6 below 1.0), its verdict is `fail`, and its failures name the 6 objects with rules such as `sh:pattern postcode`
- @e2e exclude {audit evaluation with no screen of its own; asserted by phpunit:Service\Quality\QualityAuditEvaluatorShaclTest::testAnAuditOverShaclConformance}

#### Scenario: Warnings do not lower the score
- GIVEN an object whose SHACL report has two `sh:Warning` results and no violation
- WHEN it is scored with a `shacl` rule
- THEN the sub-score is 1.0
- @e2e exclude {scorer rule; asserted by phpunit:Service\Quality\QualityScorerShaclTest::testWarningsDoNotLowerTheScore}

#### Scenario: One wrong field ranks above six
- GIVEN a node shape with 20 property shapes, one object violating one of them and another violating six
- WHEN both are scored with a `shacl` rule
- THEN the sub-scores are 0.95 and 0.70, and the lowest-quality listing shows the six-field object first
- @e2e exclude {scorer rule; asserted by phpunit:Service\Quality\QualityScorerShaclTest::testOneWrongFieldRanksAboveSix}
