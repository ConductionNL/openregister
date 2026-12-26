## ADDED Requirements

### Requirement: A report section may be limited to the members of another section

A `grouped` report section MAY name `within`, the `key` of another `grouped` section of the same template. Its groups MUST then be limited to the group keys of that section, and its data MUST carry `withinCount`, the number of those keys. A `metric` section MAY read the size of a named section's set with `WITHIN(key)` and the number of groups a section kept with `GROUPS(key)`. The template generator MUST compute a named section before the sections that name it, and MUST refuse a `within` that names no grouped section, and a cycle, before any data is read. Templates without these options MUST render as before.

#### Scenario: A section is limited to the members of another section
- GIVEN a section `recentUsers` grouped by `userId` over agent sessions updated in the last 90 days, and a section grouped by `userId` over completions
- WHEN the completions section declares `within: recentUsers`
- THEN only people in `recentUsers` appear in it, and its `withinCount` is the number of people in `recentUsers`

#### Scenario: A threshold level reads the ratio to that set
- GIVEN the limited section `complete` and the section `recentUsers`
- WHEN a metric section computes `GROUPS(complete) / WITHIN(recentUsers) * 100` with thresholds
- THEN its level (all, some, none) follows that share
- AND when `recentUsers` is empty the metric has no value and reads as none, not as an error

#### Scenario: A within that cannot be met is refused before reading
- GIVEN a template whose section names `within` a key no grouped section has, or two sections that name each other
- WHEN the report is asked for
- THEN it is refused with a message naming the section, and nothing is read

#### Scenario: Existing templates are unchanged
- GIVEN the shipped report templates
- WHEN they render before and after the change
- THEN every figure is the same, and the user's read rights still limit what is counted
