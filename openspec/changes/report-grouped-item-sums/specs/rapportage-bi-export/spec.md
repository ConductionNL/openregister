## ADDED Requirements

### Requirement: A grouped section MUST be able to sum the counts that nested items carry
A grouped report section MUST accept `items` (a property holding a list of objects) or `entries` (a property holding a map of counts) and, with `metric: "sum"`, MUST sum the numbers those items or entries carry over all objects of the section, one row per group. The objects MUST be read with the caller's rights, and an item or entry without a number MUST add nothing.

#### Scenario: Items of a list of objects
- **GIVEN** three objects whose `pages` each hold a list such as `[{"path": "/a", "count": 4}, {"path": "/b", "count": 1}]`
- **WHEN** a grouped section names `items: "pages"`, `groupBy: "path"`, `metric: "sum"` and `field: "count"`
- **THEN** each path MUST be one row whose value is the sum of its counts over all three objects

#### Scenario: Entries of a map of counts
- **GIVEN** objects whose `devices` is a map such as `{"desktop": 12, "mobile": 7}`
- **WHEN** a grouped section names `entries: "devices"` with `metric: "sum"`
- **THEN** each key of the map MUST be one row whose value is the sum of its numbers over the objects

#### Scenario: Together with top-N
- **GIVEN** such a section with `orderBy`, `direction` and `limit`
- **WHEN** it renders
- **THEN** the cut and the `other` row MUST apply to the summed rows
