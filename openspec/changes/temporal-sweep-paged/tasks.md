# Tasks

- [x] 1. Read each schema table in pages of 200 rows instead of one unbounded query (`TemporalSchemaSweeper`)
- [x] 2. Limit one run to 50 pages and store the schema and offset where it stopped (`SweepPages`, `TemporalSweepCursor`, `TemporalCalculationSweepService`)
- [x] 3. Continue from the stored position on the next run, and clear it at the end of the last table
- [x] 4. Unit tests for paging, the budget, the resume and a 10,000-row memory measurement
- [ ] 5. Measure the job on a reference stack with 10,000 objects at 512 MB
