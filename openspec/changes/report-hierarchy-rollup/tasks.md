## Tasks

- [x] 1. OpenSpec change `report-hierarchy-rollup` (engine extension E10): proposal, design and spec delta with the story's scenarios.
- [x] 2. `ReportRollUp`: subtotals per level, per-branch sign rules, depth limit, unknown keys as roots.
- [x] 3. `ReportRollUpSection` reads the tree's nodes with the caller's rights and hands them with the grouped amounts to `ReportRollUp`; `ReportTemplateGenerator` calls it for a `rollUp` section and validates `rollUp` before anything is read.
- [x] 4. Every writer (csv, xlsx, ods, html, pdf, json) renders the rows with their level.
- [x] 5. Unit tests for every scenario: `ReportRollUpTest` (engine) and `ReportRollUpSectionTest` (tree read, generator, refusals, html and caption).
- [x] 6. Template documentation with an example: `docs/Features/report-template-rollup.md`.
