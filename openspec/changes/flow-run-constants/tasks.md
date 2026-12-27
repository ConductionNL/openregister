# Tasks: flow-run-constants

- [x] 1. `FlowRunConstants`: view, strip, settle (lift declared fields into the token), declaration check. Verify: PHPUnit `FlowRunConstantsTest`.
- [x] 2. The engine lays constants under every step's items and takes them off what the step returns (`FlowEngine::dispatchStep`). Verify: `FlowRunConstantsTest::testAWalkLaysTheConstantUnderEveryLaterStep`.
- [x] 3. A sub-flow seed carries each record without the constants; the child reads them from its token. Verify: `FlowRunConstantsMemoryTest`.
- [x] 4. Preflight refuses a malformed `runConstants`. Verify: `FlowRunConstantsTest::testAMalformedDeclarationIsRefused`.
- [x] 5. Memory: a poll of 500 synthetic records with a 120 KB settings blob, fanned out to waited sub-flows, keeps its outcomes and its largest run row drops from about 49 MB to under 3 MB. Verify: `FlowRunConstantsMemoryTest` (`OR_FLOW_MEMORY_RECORDS=500 OR_FLOW_MEMORY_REPORT=<file>` prints the numbers).
