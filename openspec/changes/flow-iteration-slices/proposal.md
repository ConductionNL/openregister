# Proposal: a repeat step can run in slices, so a run of any size stays bounded

## Why
A backfill reads its source one page at a time inside a repeat step, so one process holds one
page. But one run still did every page in one process: an initial Jira sync of 20,000 issues is
about 40,000 waited sub-flow runs, hours of work, far past one request's or one worker job's time
limit. The backfill must be one inspectable run that goes on across processes from the page it
reached, keeps nothing per record across pages, and still moves its incremental cursor only when
the whole run completes.

## What changes
- **Slices.** A repeat step (`openregister.iterate`) with `passesPerRun` and/or `maxSecondsPerRun`
  (default 600 s once either is set) keeps its next pass and its next page cursor in its resume
  slot after every pass. When a slice has run its passes or its seconds, whichever comes first, it
  suspends the run with `resumeAt` now. The flow worker resumes the run in a new process and the
  step goes on from the kept page. A pass that fails leaves the slot at the last completed pass, so
  a retry goes on from the failed page; nothing is skipped and nothing is read twice.
- **`collect: false`.** A repeat step returns the items that entered it instead of every pass's
  items. Opt in; the default is unchanged. A sliced step requires it, since its passes run in
  different processes.
- **Cursor pages read from the loop's input.** Paging by cursor, every pass seeds the source with
  the items that entered the loop, so the source renders the same query on every page. Before, pages
  after the first were read from a bare item, so a query built from the item's settings changed
  after page one.
- **Progress and cancel.** A suspended run's list row carries `progress` per sliced step (passes
  done, cursor, slices used). `POST /api/flow-runs/{uuid}/cancel` stops a queued or suspended run;
  its end is published as for any other end, so what a run settles on its end is dropped, not applied.
- **Named counts.** An edit-fields step may declare `count`: per name, a JSONLogic expression summed
  over its items and added to its report. The run summary adds the counts of its steps up under
  `counts`, and a sub-flow step adds its children's counts as it adds their outcomes. A flow uses it
  to say what is not a write, for example how many relations found no target.

- **A waited sub-flow is never taken up by the worker.** Measured with the flow worker running
  beside a backfill: between two steps a child run's row read `queued`, the worker took it up and
  walked its last steps a second time (2 of 300 children ran their own sub-flow twice), and once a
  parent got a child back as `queued` and failed. A waited child, and a test run its request walks, is now
  written `running` and stays `running` between its steps (`FlowRunQueueOptions::HELD_BY_CALLER` in its
  starting context).
- **A suspended step keeps its report.** The log entry of a step that suspends carries what it
  reported, as a completed step's does, so the outcomes of every slice reach the run summary.

## Impact
Generic. A repeat step without the new keys runs exactly as before, except that cursor pages after
the first now see the loop's input. A scheduled flow already skips a tick while its previous run is
active, a suspended one included, so a backfill paused between slices never gets a second run
beside it from the schedule.
