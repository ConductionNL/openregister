## ADDED Requirements

### Requirement: A section counts the members of one data source that another lacks

A `metric` or `grouped` report section MAY declare
`difference: { from, subtract, on }`. The section MUST read `from` as its
source and count, per group of `groupBy` (or in total for a metric section),
the members of `from` for which no object of `subtract` has the same values in
the key fields listed in `on`. `from.expand` MUST name a key field of `from`
whose list value gives one member per distinct value. A `condition` on the
section MUST limit the counted objects of `from`. Both sources MUST be read
through the row reader with the reading user's rights. The option MUST be
refused, before anything is read, on a section that is not metric or grouped,
sets a metric other than `count` or `conditionalShare`, or has a malformed
declaration.

#### Scenario: Count what is missing

- **GIVEN** request objects listing an audience of user ids per announcement version, and receipt objects per user and announcement version
- **WHEN** a section declares `difference: { from: request (expand audience), subtract: receipt, on: [audience = user, version] }` and groups by `version`
- **THEN** each group counts the members of the audience that have no receipt with the same user and version

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportDifferenceSectionTest.php::testEachGroupCountsTheMembersThatHaveNoMatch (phpunit)

#### Scenario: A deadline on the difference

- **GIVEN** the same section with the condition `deadline < TODAY`
- **WHEN** it renders
- **THEN** only the missing members whose request is past its deadline are counted, which gives "overdue"

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportDifferenceSectionTest.php::testAConditionOnFromCountsOnlyTheMembersOfMatchingRows (phpunit)

#### Scenario: Rights

- **GIVEN** a user who may not read some requests or receipts
- **WHEN** the user renders the template
- **THEN** objects the user may not read are neither counted nor used to subtract, because both sources come from the row reader, which searches with the user's rights

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportDifferenceSectionTest.php::testObjectsTheReaderMayNotReadNeitherCountNorSubtract (phpunit)

#### Scenario: An unusable difference is refused

- **GIVEN** a `difference` on a series section, with a sum metric, with `conditionalShare`, or without `on`
- **WHEN** the template is checked
- **THEN** it is refused with a message naming the section

@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportDifferenceSectionTest.php::testAnUnusableDifferenceIsRefusedUpFront (phpunit)
