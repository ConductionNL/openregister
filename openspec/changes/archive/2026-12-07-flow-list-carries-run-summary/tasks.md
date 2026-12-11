# Tasks

- [x] 1.1 `FlowRunSummaryReader`: the summary read with the run-history scope (admin all, others own runs + owned flows, no session nothing), at most 200 flows
- [x] 1.2 `GET /api/flows?runSummarySince=` adds `runSummary` + `runSummarySince`; absent or unreadable adds nothing
- [x] 1.3 Unit tests: reader scope, cap and since parsing; list answer with and without the parameter
- [x] 2.1 nextcloud-vue: the flow store passes `runSummarySince` and skips `GET /api/flow-runs/summary` when the list carried it (nextcloud-vue PR)
- [x] 3.1 Live: list summary identical to `GET /api/flow-runs/summary` for the same ids and moment; Flows page before/after on the reference stack (PR body)
