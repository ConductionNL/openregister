# Tasks

- [x] 1. Anti-join `refuseEmptyRight` (finding 28), with tests (`AntiJoinNodeTest`).
- [x] 2. Inclusive join in the engine (`FlowInclusiveJoin`, used by `FlowEngine::selectTransition()` and `FlowStreamPass::finish()`) and the join step (finding 22), with engine tests (`FlowInclusiveJoinTest`) and node tests (`JoinNodeTest`).
- [x] 3. Collect step (finding 26), with tests (`CollectNodeTest`).
- [x] 4. Entity readers contract (`RegisterFlowEntityReadersEvent`, `FlowEntityReadRequest`, `FlowEntityReaders`) and the entity-read step (finding 24), with tests (`FlowEntityReadersTest`, `EntityReadNodeTest`).
- [x] 5. Registration in the built-in node bundles and the service bindings; the registration and taxonomy tests list the three new steps.
- [x] 6. integriq registers an `integriq.source` reader exposing webhook state without secrets (integriq, WP13 or a follow-up).
- [x] 7. The sync packages replace their duplicated branches with a join step (integriq, WP6 follow-up).

  6 is integriq `lib/Flow/SourceEntityReader.php`, registered as `integriq.source` by `FlowEntityReaderListener` (integriq change `source-entity-reader`). 7 is integriq#5194: `github-case-publish` and `jira-issue-children` meet at an `openregister.join` step instead of carrying their tails twice.
