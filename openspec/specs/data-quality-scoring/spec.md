# data-quality-scoring Specification

## Purpose
TBD - created by archiving change mdm-foundation. Update Purpose after archive.

## Requirements

### Requirement: Declarative per-object data-quality scoring
OpenRegister SHALL support a schema annotation `x-openregister-quality` that declares a
non-empty list of quality `rules`, from which a per-object quality score in the range
`[0,1]` is computed and materialised onto the object on create and update. The annotation
key SHALL be registered in `Schema::ANNOTATION_VOCABULARY` and SHALL be shape-validated at
schema import; a malformed annotation MUST degrade to a non-fatal warning (the schema still
stores objects, the score simply is not materialised). The score SHALL be the
weight-normalised mean of each rule's sub-score, where each rule declares a `type`, a
`field`, and an optional numeric `weight` (default 1). Supported rule types: `required`
(present and non-empty → 1.0, else 0.0), `format` (value matches a named `format` of
`email`/`url`/`date` or a custom regex `pattern` → 1.0, else 0.0; absent field → 0.0), and
`freshness` (half-life decay of a date field against now → `[0,1]`; absent/unparseable → 0.0).
The score SHALL be written to the field named by the annotation's `field` (default
`qualityScore`); an optional `statusField` SHALL receive a `good`/`fair`/`poor` label derived
from optional `thresholds`. The scorer MUST be pure and null-safe: an unknown rule type or a
malformed rule contributes a zero sub-score rather than aborting, and scoring MUST never fail
the object save.

#### Scenario: Complete object scores high
- **WHEN** an object with `name`, a valid `email`, and a recent `updatedAt` is saved under a schema declaring `required` rules on `name`/`email`, a `format:email` rule, and a `freshness` rule
- **THEN** the materialised `qualityScore` MUST be at or near `1.0`
- @e2e exclude covered by tests/Unit/Listener/QualityScoreOnSaveScenarioTest.php::testCompleteObjectScoresHigh (phpunit)

#### Scenario: Incomplete object scores lower
- **WHEN** an object missing a required field is saved under the same schema
- **THEN** the materialised `qualityScore` MUST be strictly less than `1.0`, reflecting the proportion of satisfied weighted rules
- @e2e exclude covered by tests/Unit/Listener/QualityScoreOnSaveScenarioTest.php::testIncompleteObjectScoresLower (phpunit)

#### Scenario: Weighting biases the score
- **WHEN** two `required` rules apply with weights 3 and 1 and only the weight-3 field is present
- **THEN** the score MUST be `0.75`
- @e2e exclude covered by tests/Unit/Service/Quality/QualityScorerTest.php::testWeightingFavoursHeavyRule (phpunit)

#### Scenario: Invalid format scores zero for that rule
- **WHEN** a `format:email` rule applies to a field whose value is not a valid email
- **THEN** that rule's sub-score MUST be `0.0`
- @e2e exclude covered by tests/Unit/Service/Quality/QualityScorerTest.php::testFormatEmailValidAndInvalid (phpunit)

#### Scenario: Freshness decays with age
- **WHEN** a `freshness` rule with a 180-day half-life applies to a date field that is 180 days old
- **THEN** that rule's sub-score MUST be approximately `0.5`
- @e2e exclude behaviour asserted in unit tests, no screen of its own; asserted by phpunit:Service\Quality\QualityScorerTest::testFreshnessHalfLifeDecaysToHalf

#### Scenario: Status label derives from thresholds
- **WHEN** an annotation declares a `statusField` and `thresholds` `{ good: 0.8, fair: 0.5 }` and an object scores `0.9`
- **THEN** the materialised status MUST be `good`; a score of `0.6` MUST be `fair`; a score of `0.2` MUST be `poor`
- @e2e exclude covered by tests/Unit/Service/Quality/QualityScorerTest.php::testStatusThresholds (phpunit)

#### Scenario: Malformed annotation is non-fatal
- **WHEN** a schema is imported with an `x-openregister-quality` annotation that has no `rules` or an unknown rule `type`
- **THEN** the schema import MUST still succeed
- **AND** the invalid annotation MUST be ignored with a logged warning
- @e2e exclude a schema import and a server log line, with no screen that shows the warning; PHPUnit AdvisoryAnnotationChecksTest::testAnInvalidBlockIsLoggedAndIgnored (quality case) and QualityScorerTest::testNullSafeAndNonFatalOnUnknownType

#### Scenario: Object with no usable rules is trivially compliant
- **WHEN** an object is scored against an empty or fully-unusable rule set
- **THEN** the score MUST be `1.0`
- @e2e exclude no screen of its own; asserted by phpunit:Service\Quality\QualityScorerTest::testNoRulesIsTriviallyCompliant

### Requirement: A quality audit declares a population, a rule set and a tolerance (REQ-RCN-003)

A quality audit SHALL be a named record declaring the population it measures
as an object query, the rules to evaluate over it, and a tolerance the
result is judged against. It MAY declare a schedule. The rules SHALL be
evaluated by the same scorer that computes a per-object score on save, so
one rule cannot mean two things. An audit whose population query is invalid,
or whose rule set is empty, SHALL be refused at save naming the fault.

#### Scenario: a steward measures the address register

- **GIVEN** an audit over every object of one schema, with rules on `postcode` and `houseNumber` and a tolerance of 0.95
- **WHEN** it runs
- **THEN** it reports one score for the population and a verdict against the tolerance
- @e2e exclude quality audits have no screen (POST /api/quality-audits/{id}/run is API-only); PHPUnit QualityAuditEvaluatorTest::testARunReportsOneScoreAndAVerdict and QualityAuditServiceTest::testARunScoresThePopulationAndKeepsTheVerdictAndTheFailures

#### Scenario: an empty rule set is refused

- **GIVEN** an audit declaring a population and no rules
- **WHEN** it is saved
- **THEN** the save fails naming the missing rules
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Quality\QualityAuditServiceTest::testAnEmptyRuleSetIsRefusedNamingTheMissingRules

### Requirement: A quality audit run is kept, with its failures and the tolerance it was judged against (REQ-RCN-004)

A run SHALL record the moment, the actor or the schedule that started it,
the number of records evaluated, the score, the tolerance as it stood at the
run, the verdict, and the records that failed with the rules they failed.
The tolerance SHALL be stored on the run, so a later change to the audit
does not re-judge a past run. Runs SHALL be kept and readable in sequence,
and the failing records of a run SHALL be exportable.

#### Scenario: a past run keeps its verdict

- **GIVEN** a run that passed at a tolerance of 0.90
- **WHEN** the audit's tolerance is later raised to 0.98
- **THEN** the past run still reads as passed at 0.90
- @e2e exclude quality audit runs have no screen (GET /api/quality-audits/{id}/runs is API-only); PHPUnit QualityAuditEvaluatorTest::testAPastRunKeepsItsVerdict and QualityAuditServiceTest::testARunKeepsTheToleranceItWasJudgedAgainst

#### Scenario: the trend is readable

- **GIVEN** three monthly runs of one audit
- **WHEN** the audit is read
- **THEN** the three scores are returned in sequence with their dates
- @e2e exclude quality audit runs have no screen (GET /api/quality-audits/{id} is API-only); PHPUnit QualityAuditServiceTest::testTheTrendIsTheAuditsRunsInSequence and QualityAuditControllerTest::testAnAuditReadsWithItsRunsInSequence

#### Scenario: the failures are workable

- **GIVEN** a run with forty failing records
- **WHEN** its failures are exported
- **THEN** each row names the record and the rules it failed
- @e2e exclude a CSV body with no screen of its own; asserted by phpunit:Service\Quality\QualityAuditServiceTest::testTheFailuresExportNamesEachRecordAndItsRules (the row reads the record and its rules joined)
