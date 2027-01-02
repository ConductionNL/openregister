# Tasks

- [x] Write the OpenSpec change `openspec/changes/archive/2027-01-01-flow-child-payload-reference/` with the two scenarios
- [x] Detect whether a child flow's trigger or expressions read `payload` (`SubFlowPayloadUse`)
- [x] Without `fanOut` and without such a read, pass `parentRunUuid` instead of the copied `payload` (`SubFlowChildRuns::withPayloadReference`)
- [x] Unit tests for both scenarios (`SubFlowChildPayloadReferenceTest`, `SubFlowPayloadUseTest`)
