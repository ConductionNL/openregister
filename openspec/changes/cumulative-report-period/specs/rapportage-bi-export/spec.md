## ADDED Requirements

### Requirement: A cumulative report template counts everything up to the period's end

A report template, its data source or one section MAY set `cumulative: true`. The period of a render MUST then cap only the upper end of the date field, and the section's own bounds on that field MUST stay. A section MAY set `cumulative: false` to be narrowed to the whole period. A template without the key MUST be narrowed to the whole period as before.

#### Scenario: A cumulative template is not narrowed to the period's start
- GIVEN a template with `cumulative: true` and objects whose date field lies before the requested period
- WHEN it renders with `from` and `to`
- THEN every object with its date field up to `to` counts, and nothing after `to` counts

#### Scenario: A section's own date bounds survive the period
- GIVEN a section of a cumulative template that filters its date field with `gte` on a parameter
- WHEN it renders with a period
- THEN the section keeps its own lower bound and the period only caps the upper end

#### Scenario: Other templates are unchanged
- GIVEN a template without `cumulative`
- WHEN it renders with a period
- THEN each section is narrowed to the whole period on its date field
