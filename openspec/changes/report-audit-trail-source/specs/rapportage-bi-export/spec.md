## ADDED Requirements

### Requirement: A report template can count the audit trail
A report template MAY set `dataSource.type` to `auditTrail`. Its `total`, `grouped` and `series` sections MUST then count the audit trail entries that the rendering user may read, narrowed to the template's period on the entry's `created`, to the optional `register` and `schema`, and to `filters` on `action`, `user`, `object` and `cause`. A grouped section MAY group by `action`, `user`, `userName`, `register`, `schema`, `object`, `objectUuid` or `cause`. A filter on another field, a grouping on another field and a `metric` section MUST be refused with 400. An entry about an object the user may not read MUST NOT be counted, as the scoped audit list does not show it. Without `type` a template counts objects, as before.

#### Scenario: Count changes
- GIVEN audit trail entries for a register
- WHEN a template with data source `auditTrail` groups by action and month
- THEN the counts equal the entries in the trail

#### Scenario: Rights
- GIVEN a user who may not read some objects
- WHEN the user renders it
- THEN entries for those objects are not counted

#### Scenario: A filter the trail cannot answer is refused
- GIVEN a template with data source `auditTrail` and a filter on `ipAddress`
- WHEN it is rendered
- THEN the render is refused with 400 naming the filter
