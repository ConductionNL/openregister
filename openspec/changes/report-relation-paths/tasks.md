# Tasks: report-relation-paths

- [x] 1. Write the OpenSpec change against `rapportage-bi-export` with the story's scenarios
- [ ] 2. Resolve dotted relation paths in conditions, metrics and grouping (grouping and DATEDIFF done; a condition reads a filled path, and the classify section that runs conditions arrives with openregister#17163, so its wiring follows that merge)
- [x] 3. Batch the relation lookups so a render does not query per object
- [ ] 4. Unit tests for every scenario
- [x] 5. Update the template documentation with an example
