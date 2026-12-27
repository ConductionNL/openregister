## ADDED Requirements

### Requirement: A report section may read the history of a status field

A template's `dataSource` or a section MAY name `statusHistory`, a field of the schema. Such a section MUST count the transitions of that field read from the audit trail of each object the section reads with the caller's rights: one transition per change of the field from one value to another, with `from`, `to` and the time spent in `from`. The value an object is created with MUST NOT count as a transition, and the status an object is in now MUST NOT add a duration. A `grouped` section MUST group by `status`, `from`, `to` or `transition`, a `total` section MUST give one row, and the metric MUST be `count`, or `avg`, `sum`, `min` or `max` of the duration in `durationUnit`. Any other type, grouping, metric or unit MUST be refused before anything is read. The caller MUST be able to read the field. Templates without `statusHistory` MUST render as before.

#### Scenario: Time in status
- GIVEN objects whose `status` changed several times
- WHEN a template over `statusHistory` averages the time per status
- THEN the averages equal a reference calculation

#### Scenario: Transitions
- GIVEN the same objects
- WHEN a grouped section groups by `from` and `to`
- THEN each transition is counted once per occurrence

#### Scenario: A section a status history cannot answer is refused
- GIVEN a status history section of type `series` or `metric`, grouped by another field, with a `columnBy`, or with an unknown metric or unit
- WHEN the report is asked for
- THEN it is refused with a message naming what is allowed, and nothing is read

#### Scenario: The caller's read rights hold
- GIVEN a status field the caller may not read
- WHEN a status history section over it is rendered
- THEN the report is refused as not authorised
