# Tasks: flow-explode-shared-record

- [x] 1. Measure where the copies arise: the firing commit re-reads and JSON-decodes the run's items under its lock (`FlowRunCommit::writeFiring()`), redacts every item, and hands the decoded items back (cb-8's reading of 25 Dec 2026, on the story).
- [ ] 2. Store a kept explode record once per source item and let its items reference it; join it back before the next step reads (option a, like `FlowRunConstants`).
- [x] 3. Add the validation hint for explode steps that keep the whole record (`IFlowNodeConfigAdvice`, `node-config-advice` warning).
- [ ] 4. Measure with the 57-part case (450 MB before; integriq#5230 brings it to 40 MB in the package).
