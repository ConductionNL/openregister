# Tasks

- [x] 1.1 Strip `runAsDeclaredBy` from every node of an imported flow in `ConfigurationFlowTransfer` before it is written
- [x] 1.2 Run `FlowTriggerValidatorInterface::validate()` on the imported flow before `persistFlow()`; a refusal skips the flow
- [x] 1.3 A refused flow is counted in `skipped.flows` by `ImportHandler::importFlowComponent()` (its existing catch)
- [x] 1.4 Unit tests for the three scenarios in `tests/Unit/Service/Flow/ConfigurationFlowTransferTest.php`
