# Tasks: flow import hygiene

- [x] 1. The flow-version back-fill leaves a disabled flow as a draft (`FlowVersionOneBackfill`), with a test.
- [x] 2. `FlowTriggerFilter` matches `ignoreWritesFrom` by uuid or by slug through the holder flow (finding 43), with tests.
- [x] 3. `check-migration-version-bump.php` defaults to `origin/main` (finding 48).
- [x] 4. A webhook trigger on a disabled flow may leave `runAs` empty, as a schedule trigger may (`TriggerWhileDisabledInterface`); enabling validates in full (Group A item 2, F4), with tests.
- [x] 5. The trigger-index repair sweeps trigger rows whose flow no longer exists (`FlowTriggerMapper::deleteOrphaned`), so a deleted flow no longer keeps an event subscription (iafc-or-hygiene Group G item 3), with tests.
- [x] 6. The configuration import's publish of app-shipped flows is documented as the one exception to "an import never publishes" (finding 44, coordinator decision 22 Dec 2026: no behaviour change), in the spec and at `ConfigurationFlowTransfer::publishImportedFlow`.
- [x] 7. A flow import is per flow and leaves nothing half-applied: the new draft and the graph save of one flow run in one transaction (`FlowImportDrafts::draftThenSave`, F3), with tests.
