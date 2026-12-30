## MODIFIED Requirements

### Requirement: Reports MUST offer percentiles and histograms over per-object values
A calculated metric MUST accept `MEDIAN(x)` and `P<n>(x)` for n from 1 to 99, where `x` is a numeric field or a `DATEDIFF`; the value is interpolated linearly between the two nearest ranks. A `histogram` section MUST count objects per bucket of a numeric `field` or of `dates`, with `buckets` as ascending bounds: a bucket MUST hold the values from its lower bound (inclusive) to its upper bound (exclusive), with one bucket below the first bound and one from the last bound up. A histogram over `dates` MUST round each difference down to whole units before bucketing. Bucket labels MUST name the range they count: `under 7`, `7-29` for whole units or `7 to under 30` for a field, and `90+`. A histogram section whose `buckets` are not ascending numbers, or that names neither a `field` nor `dates`, MUST be refused before any object is read. `TODAY` as a date field MUST be one moment per run. An object without a value MUST NOT be counted. Both MUST read the objects with the caller's rights.

#### Scenario: Median and percentile
- GIVEN a metric section over `DATEDIFF(closedAt, startedAt)`
- WHEN the metrics `MEDIAN` and `P90` are requested
- THEN the values equal a reference calculation on the same data
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDistributionTest::testMedianAndP90EqualAReferenceCalculation

#### Scenario: A fractional value sits under a label that includes it
- GIVEN a histogram over `DATEDIFF(TODAY, startedAt)` with buckets `[7, 30, 90]`
- WHEN an object is 7.2 days old
- THEN the date difference is rounded down to whole days (7) before bucketing
- AND the object is counted under the label `7-29`, and the last bucket is labelled `90+`
- AND a histogram over a plain numeric field keeps fractions and labels its buckets `7 to under 30`
- AND every object is counted in exactly one bucket and the buckets add up to the total
- @e2e exclude a report computation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDistributionTest::testAgeBucketsCountEveryObjectOnceAndAddUpToTheTotal and phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportDistributionTest::testAFieldHistogramKeepsFractionsAndLabelsItsBucketsToUnder

#### Scenario: A malformed histogram is refused before anything is read
- GIVEN a template with a histogram section whose `buckets` are not ascending numbers, or that names neither a `field` nor `dates`
- WHEN the report is generated
- THEN it is refused with `400` before any object is read, as a malformed metric expression already is
- @e2e exclude a template check, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Search\Service\Reporting\ReportTemplateGeneratorTest::testAMalformedHistogramIsRefusedBeforeAnythingIsRead
