## ADDED Requirements

### Requirement: Reports MUST offer percentiles and histograms over per-object values
A calculated metric MUST accept `MEDIAN(x)` and `P<n>(x)` for n from 1 to 99, where `x` is a numeric field or a `DATEDIFF`; the value is interpolated linearly between the two nearest ranks. A `histogram` section MUST count objects per bucket of a numeric `field` or of `dates`, with `buckets` as ascending upper bounds, each inclusive, and one more bucket above the last bound. `TODAY` as a date field MUST be the moment of the run. An object without a value MUST NOT be counted. Both MUST read the objects with the caller's rights.

#### Scenario: Median and percentile
- GIVEN a metric section over `DATEDIFF(closedAt, startedAt)`
- WHEN the metrics `MEDIAN` and `P90` are requested
- THEN the values equal a reference calculation on the same data
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDistributionTest::testMedianAndP90EqualAReferenceCalculation

#### Scenario: Age buckets
- GIVEN open objects with a `startedAt` date
- WHEN a histogram section buckets `DATEDIFF(TODAY, startedAt)` into 0-7, 8-30, 31-90 and more than 90 days
- THEN every object is counted in exactly one bucket and the buckets add up to the total
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDistributionTest::testAgeBucketsCountEveryObjectOnceAndAddUpToTheTotal and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDateDifferenceTest::testTodayIsTheRunsMomentAndIsNotReadAsAField
