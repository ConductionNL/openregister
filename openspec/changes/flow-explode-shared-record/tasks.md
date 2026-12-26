# Tasks: flow-explode-shared-record

- [x] 1. Measure where the copies arise: the firing commit re-reads and JSON-decodes the run's items under its lock (`FlowRunCommit::writeFiring()`), redacts every item, and hands the decoded items back (cb-8's reading of 25 Dec 2026, on the story).
- [x] 2. Store a value the items hold alike once: the run row packs it into the `placeItems` column (`FlowRunSharedValues::packed()`, written by `FlowRunMapperSupport`) and reading the row unpacks and re-shares it (`FlowRun::setter()`), so every step reads the same values.
- [x] 3. Add the validation hint for explode steps that keep the whole record (`IFlowNodeConfigAdvice`, `node-config-advice` warning).
- [x] 4. Measure with the 57-part case (450 MB before; integriq#5230 brings it to 40 MB in the package). Measured in `FlowRunSharedValuesTest`: the stored column and the read-back run hold the record about once (under 2 MB) instead of 57 times (about 40 MB).
- [x] 5. Follow-up (story #17241): an array whose JSON is below `MIN_STRING_BYTES` is not packed, so packing never enlarges the column; the step row of a firing carries counts and key names, never items, so it needs no packing; the memory re-sharing stays as it is (about 4 ms per `setPlaceItems` on the 57-part case).
