# Flow run logs stay small

## Why
A flow run row stored every item of every step. Measured on 21 Dec 2026 on a local Jira backfill: the parent run was 75 MB and each child run 1.25 MB, and a Tempo dry run makes about 3,000 child runs. The run page took about 60 s to open, Chrome crashed opening it, and twice the Docker engine went down while Postgres unpacked these rows (integriq `integrations-as-flow-configuration`, finding F15).

## What changes
- **This change, first slice:** a terminal run keeps only the first five items per place in `placeItems`. That column is execution state for resuming a live run; nothing resumes a finished one (a retry starts a new run from the context), so the full lists were dead weight. The cut happens in `FlowRunMapper::update`, the one choke point every terminal status write passes.
- **Later slices (tasks.md):** counts plus a bounded sample for the run's `items` served by the run API, a debug option for full items, keeping every failed write's reason (on top of WP1a), and a repair step for existing large rows.

## Impact
- `lib/Db/FlowRun/FlowRunTerminalPlaceItems.php` (new), `lib/Db/FlowRunMapper.php`.
- No API shape change: `placeItems` stays `place => items`. The frontend does not read it.
- `items` is untouched: a finished child's `items` is the result its parent sub-flow and a webhook response read.
