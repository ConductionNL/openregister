# Tasks: report-relation-paths

- [x] 1. Write the OpenSpec change against `rapportage-bi-export` with the story's scenarios
- [x] 2. Resolve dotted relation paths in conditions, metrics and grouping (classify rules follow in openregister#20268, after the classify section from openregister#17163 is on main)
- [x] 3. Batch the relation lookups so a render does not query per object
- [x] 4. Unit tests for every scenario
- [x] 5. Update the template documentation with an example
- [x] 6. Count an unreadable related schema under `unknown`; refuse a nested path and a one-to-many relation (openregister#20319)
- [x] 7. Follow a relation into a schema of another register, read there with the caller's rights (openregister#22152)
