## ADDED Requirements

### Requirement: A grouped report section keeps only the groups that reach a figure

A `grouped` report section MAY declare `keep`, an object with `atLeast` and/or `atMost`. Each bound MUST be a number or the `key` of a `total` section of the same template. Only the groups whose figure meets every bound MUST remain in the section's data, and `GROUPS(key)` MUST count the groups that remain. The template generator MUST compute a named total before the section that names it, and MUST refuse a `keep` that is malformed or names no `total` section before any data is read. Templates without `keep` MUST render as before.

#### Scenario: A section keeps the groups that reach a fixed figure
- GIVEN a section grouped by `userId` with the distinct count of `lessonSlug`, where anna completed 5 lessons and bram 3
- WHEN the section declares `keep: {atLeast: 5}`
- THEN only anna is in its groups

#### Scenario: A section keeps the groups that reach another section's total
- GIVEN a `total` section `lessons` that counts the current lessons (5)
- WHEN the grouped section declares `keep: {atLeast: lessons}`
- THEN only the people with 5 or more completed lessons are in its groups, and `GROUPS(<key>)` counts them

#### Scenario: A keep that cannot be met is refused before reading
- GIVEN a `keep` that names no `total` section, or is not an object of `atLeast` and `atMost`
- WHEN the report is asked for
- THEN it is refused with a message naming `keep`, and nothing is read

#### Scenario: Existing templates are unchanged
- GIVEN the shipped report templates
- WHEN they render before and after the change
- THEN every figure is the same, and the user's read rights still limit what is counted
