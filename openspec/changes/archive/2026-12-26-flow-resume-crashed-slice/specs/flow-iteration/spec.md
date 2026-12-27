## ADDED Requirements

### Requirement: A sliced run whose process died must continue from its last finished slice when its step is replay-safe

A repeat step that runs in slices MAY declare `replaySafe: true`. When the claim reaper finds an abandoned claim at such a step, and the run's resume slot for that step records at least one finished slice, the reaper MUST park the stream again, due at once, and re-arm the run, so the next pass resumes the step from the pass index and cursor committed at the end of the last finished slice. A step that does not declare `replaySafe`, or a run without a finished slice, MUST be reaped as before. The same slice dying a third time MUST fail the stream and the run with a reason that names the slice and the number of crashes.

#### Scenario: A crash costs one slice
- GIVEN a repeat step with `passesPerRun` and `replaySafe: true` whose run finished slices 1 to 12
- AND the worker process died in slice 13
- WHEN the stale-run reaper finds the abandoned claim
- THEN the stream is parked as `suspended`, due now, and the run is re-armed instead of failed
- AND the next pass starts the step at the pass index and cursor committed at the end of slice 12

#### Scenario: A step that is not replay-safe is not replayed
- GIVEN a sliced repeat step without `replaySafe`
- WHEN its process dies mid-slice and the reaper finds the claim
- THEN the stream and the run are failed as today, with the abandoned-branch reason

#### Scenario: Repeated crashes stop
- GIVEN a replay-safe sliced step whose slice 13 already died twice
- WHEN slice 13 dies a third time and the reaper finds the claim
- THEN the stream and the run are failed with a reason naming slice 13 and three crashes
- AND the run is not re-armed
