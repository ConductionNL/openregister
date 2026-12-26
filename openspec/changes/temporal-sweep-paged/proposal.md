# Temporal sweep reads in pages and resumes

## Why

On a production instance with PHP's 512 MB limit the hourly `TemporalCalculationSweepJob` died with "Allowed memory size exhausted" (ConductionNL/openregister#17232). The sweep read every object of a temporal schema in one unbounded query, so its memory grew with the size of the table: about 9,000 cases were enough to take the cron process down with it.

## What changes

- The sweep reads each schema table 200 rows at a time, in primary-key order, so a run holds one page of objects in memory, not the whole table.
- One run reads at most 50 pages (10,000 rows) over all tables. When that budget runs out mid-table, the schema and row offset are stored in app config (`temporal_calculation_sweep_cursor`), and the next run continues there. A run that reaches the end of the last table clears the cursor.
- A cursor that names a schema no longer swept, or that cannot be read, starts the sweep from the beginning.

Nothing changes for schemas, notifications or the summary the job logs.

## Impact

- `lib/Service/Calculation/TemporalSweep/TemporalSchemaSweeper.php` (paged reads), new `SweepPages` and `TemporalSweepCursor`, `TemporalCalculationSweepService` (page budget and cursor).
- An instance whose temporal schemas hold more than 10,000 rows in total sweeps them over several hourly runs instead of one.
