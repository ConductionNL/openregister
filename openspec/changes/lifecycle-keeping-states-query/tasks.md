# Tasks: lifecycle-keeping-states-query

- [x] 1.1 `LifecycleStatesQueryInterface::isKeepingStates()`, bound in FlowWiring and answered by `LifecycleStatesKeeper` from `KeepLifecycleStatesScope::isActive()`.
- [x] 1.2 Tests: false outside, true inside `keepingStates()`, false again after; asking opens no scope.
- [ ] 2.1 humaniq: the leave request create stamp skips while `isKeepingStates()` answers true (humaniq PR, after the OpenRegister release).
