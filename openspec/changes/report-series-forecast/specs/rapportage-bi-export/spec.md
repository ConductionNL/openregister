## ADDED Requirements

### Requirement: A series section may project the next periods

A `series` report section MAY carry a `forecast` option with a `method` (`linear` or `movingAverage`), a number of `periods` (1 to 24) and, for a moving average, a `window` (2 to 24, default 3). The section MUST append one bucket per projected period after its counted buckets, keyed by the label of that period and marked `forecast: true`. `linear` MUST follow the least-squares line through the counted buckets; `movingAverage` MUST repeat the mean of the last `window` buckets; projected values MUST be rounded to two decimals and MUST NOT be below zero. When the series holds fewer buckets than the method needs, the section MUST add no bucket and MUST say why in its `forecast` block. Every writer MUST mark projected buckets and show that note. A malformed forecast MUST be refused before anything is read. A section without `forecast` MUST render as before.

#### Scenario: Linear trend
- GIVEN twelve monthly values
- WHEN a forecast of three periods is configured
- THEN three more points appear, marked as forecast, following the least-squares line

#### Scenario: Too little history
- GIVEN fewer values than the method needs
- WHEN it renders
- THEN no forecast is shown and the output says why

#### Scenario: A malformed forecast is refused
- GIVEN a template whose series section asks for an unknown forecast method or more than 24 periods
- WHEN it is rendered
- THEN it is refused with a message naming the option, before any data is read
