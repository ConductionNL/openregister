# Tasks

- [x] Write the OpenSpec change (proposal, spec delta with these scenarios, tasks)
- [x] Add the `searchTrail` source next to `auditTrail` in `lib/Search/Service/Reporting/`
- [x] Filters, periods and grouping on the trail's fields
- [x] Unit tests for every scenario

## Follow-up (ConductionNL/openregister#21232)

- [x] Add a grouped count to the search trail log and the Kernel contract `CountableSearchTrailInterface`
- [x] Use it in `ReportSearchTrailCounts` and drop the 50,000 cap for grouped sections
- [x] Check how `expires` is written and compare in that zone
- [x] Limit `before` to `expires`
- [x] Refuse `expires` together with `expired: true`
- [x] Caption the group with no value
- [x] Bring the new units inside the unit-ratchet bounds
