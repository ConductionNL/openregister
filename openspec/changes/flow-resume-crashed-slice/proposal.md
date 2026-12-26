# A sliced run whose process died continues from its last finished slice

## Why

A repeat step that runs in slices (`passesPerRun`, `maxSecondsPerRun`; change flow-iteration-slices) parks its stream after every slice and keeps where it is in the step's resume slot: the pass index and the page cursor. When the worker process dies inside a slice (on cloud.conduction.nl, 26 Dec 2026, the Tempo backfill died twice of memory exhaustion in the shared cron process), the claim reaper fails the stream and the run: "took stream ... at step pages and never finished it ... it was NOT re-run". The run then starts over, because the synchronisation cursor only moves when the whole run completes. The restart re-reads every page already written: 5,750 worklogs the first time, 6,250 the second.

The resume slot committed at the end of the last finished slice is still in the run. For a step whose work is safe to repeat (upserts), the only thing lost is the slice that died.

## What changes

- A repeat step may declare `replaySafe: true`: its inner work may be done twice without harm (an upsert, a read). Nothing else is replayed.
- When the claim reaper finds an abandoned claim at such a step, and the run holds a resume slot from at least one finished slice, it parks the stream again (`suspended`, due now) and re-arms the run, instead of failing them. The next pass resumes the step from the committed pass index and cursor, so the crash costs one slice.
- The slot counts how often the same slice died. The third crash of one slice fails the stream and the run with a reason that names the slice and the count, so a slice that always kills its process does not loop.
- A step without `replaySafe`, or a run that never finished a slice, is reaped as today, with today's reason.

## Impact

- `lib/BackgroundJob/FlowRunWorker.php` (the claim reaper) and a small recovery class next to `AbandonedFlowClaim`.
- `lib/Service/Flow/Nodes/IterationSliceConfig.php` (reads `replaySafe`).
- No schema change: the crash count lives in the step's resume slot, beside `progress`.
- Story: ConductionNL/openregister#17276. Related: #17075 (sliced repeat steps), #17080 (stale-run cancel), integriq#5281, stackiq#3087.
