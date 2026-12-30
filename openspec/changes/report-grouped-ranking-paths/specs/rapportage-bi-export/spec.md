## ADDED Requirements

### Requirement: Every grouped report section MUST honour or refuse the top-N options

A grouped section that is read from a status history, a `currentValue` rule, the audit trail, a vocabulary or a `sumexpr` expression MUST apply `orderBy`, `direction`, `limit` and `other` as a plain grouped section does. A pivot section (`columnBy`) or a section with a metric list (`metrics`) MUST refuse them before anything is read, naming the option.

#### Scenario: Ranking on a non-plain grouped section
- @e2e exclude {no screen: a report template is ranked by the reporting service when it renders and no page shows or drives it; asserted by tests/Unit/Search/Service/Reporting/ReportStatusHistoryTest.php::testAGroupedSectionIsOrderedAndCutAsItAsks, ReportSectionQueryCurrentValueTest.php::testAGroupedSectionIsOrderedAndCutAsItAsks, ReportAuditTrailCountsTest.php::testAGroupedSectionIsOrderedAndCutAsItAsks, ReportVocabularyRowsTest.php::testAVocabularySectionIsCutAfterItsRowsAreInSoACutValueDoesNotReturnAsZero and ReportExpressionSumTest.php::testAGroupedExpressionSectionIsOrderedAndCutAsItAsks}
- **GIVEN** a grouped section with `limit: 2` that is a status-history, `currentValue`, audit-trail, vocabulary or `sumexpr` section
- **WHEN** the report renders
- **THEN** it keeps the top two groups and a rest row, as a plain grouped section does

#### Scenario: Ranking where it has no meaning
- @e2e exclude {no screen: a template is checked when it is run and no page shows the refusal; asserted by tests/Unit/Search/Service/Reporting/ReportGroupRankingTest.php::testAPivotOrMetricListSectionRefusesAnOrderingOption}
- **GIVEN** a pivot (`columnBy`) or a metric-list section with `limit`
- **WHEN** the template is checked
- **THEN** it is refused before anything is read, with a message naming the option
