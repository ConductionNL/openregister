# The run-subject repair step reads only the runs it still has to seed

## Why
`SeedFlowRunTriggerSubject` runs on every update and every `occ app:enable`. It read every flow run, page by page with an offset, and skipped the ones that already had subjects in PHP. An instance that was seeded before still read its whole `openregister_flow_runs` table on each update. Reported in openregister#14848, where an update ran out of 6 GiB in this step. The column fix (only the six columns the step uses) is already on main; this change does the two remaining fixes from that report.

## What changes
- A mapper read, `FlowRunMapper::findUnseededSubjectRuns()`, selects only runs with no `subjects` (NULL) and a non-empty `subject_uuid`, by ascending `id`, after a given id.
- The step pages through that read by the last id it saw (keyset) instead of an offset.

## Impact
Upgrade performance only; what the step writes is unchanged. Code: `lib/Db/FlowRunWriterInterface.php`, `lib/Db/FlowRunMapper.php`, `lib/Repair/SeedFlowRunTriggerSubject.php`, and their unit tests.
