## ADDED Requirements

### Requirement: A report template can count the search trail
A report template MAY set `dataSource.type` to `searchTrail`. Its `total` and `grouped` sections MUST then count the search trail entries of the template's period, from the first day's start to the last day's end, narrowed by `filters` on `register`, `schema`, `user` and `expires` (a value, a list of values, `IS NULL` or `IS NOT NULL`), and by `expired: true`, which keeps the entries whose `expires` lies before the render moment, read from the database clock that `expires` is compared with when the trail is cleared. A `before` bound MUST be accepted on `expires` only, and `expires` together with `expired: true` MUST be refused with a message naming both. A grouped section MAY group by `register`, `schema` or `user`, and MUST be counted in the database with one grouped query, largest first, without reading the entries into PHP and without a cap on the number of entries; the group of entries without a value keeps an empty key and is captioned `(no value)`, as the roll-up section captions it. A filter on another field, a grouping on another field and any other section type MUST be refused with 400. Only an administrator MAY render such a template.

#### Scenario: A section counts the search trail
- GIVEN search trail entries in a period, some outside it
- WHEN a template with data source `searchTrail` renders a total section for that period
- THEN the count is the number of entries in the period
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testATotalSectionCountsTheEntriesOfThePeriod}

#### Scenario: Filters on the trail's own fields
- GIVEN entries with and without an expiry
- WHEN a section filters on `expires` being empty
- THEN only the entries without an expiry are counted
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testAFilterOnTheExpiryReachesTheTrail}

#### Scenario: Expired trails
- GIVEN entries whose expiry has passed and entries whose expiry lies ahead
- WHEN a section filters on `expired: true`
- THEN only the entries whose expiry lies before the render moment, taken from the database clock, are counted
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testExpiredReadsAsAnExpiryBeforeTheDatabaseClock, SearchTrailNullFilterTest::testABeforeNowBoundComparesWithTheDatabaseClock}

#### Scenario: Grouping
- GIVEN entries for several registers and users
- WHEN a grouped section groups by `register` or `user`
- THEN each group carries its own count, largest first
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testAGroupedSectionCountsPerRegisterLargestFirst, testAGroupedSectionCountsPerUser}

#### Scenario: A grouped section is counted in the database
- GIVEN a section grouped by `register`, `schema` or `user` over more than 50,000 entries
- WHEN the report is rendered
- THEN the counts per value come from one grouped query, largest first, and no entries are read into PHP
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testAGroupedSectionIsCountedByTheTrailNotReadIntoPhp, CountableSearchTrailTest}

#### Scenario: `before` only on `expires`, and not with `expired`
- GIVEN a section with `{before: ...}` on a field other than `expires`, or with both an `expires` filter and `expired: true`
- WHEN the section is validated
- THEN it is refused with a message naming the problem
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testBeforeIsRefusedOnAColumnOtherThanExpires, testAnExpiresFilterTogetherWithExpiredIsRefused}

#### Scenario: The group without a value is captioned
- GIVEN a grouped section where some entries have no value for the group field
- WHEN the report is rendered
- THEN that group keeps an empty key and is captioned `(no value)`
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testTheGroupWithoutAValueIsCaptionedAndKeepsAnEmptyKey}

#### Scenario: Only administrators read the trail
- GIVEN a reader who is not an administrator
- WHEN a `searchTrail` template renders
- THEN it is refused
- @e2e exclude {engine seam; PHPUnit ReportSearchTrailCountsTest::testOnlyAnAdministratorReadsTheTrail}
