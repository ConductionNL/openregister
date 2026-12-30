# Inventory: each requirement against lib/ on main (28 Dec 2026)

Verdicts: **remove** (describes only the removed adapter layer; no class in
`lib/` implements it), **keep** (live code; the scenarios get a test link),
**check** (resolved: every check row is now keep or remove).

Searched `lib/` for `N8nAdapter`, `WindmillAdapter`, `WorkflowEngineInterface`,
`WorkflowEngineRegistry`, `HookExecutor`, `WorkflowResult`, `HookRetryJob`,
`DeployedWorkflow` and `WorkflowEngineController`: none exists.

## workflow-engine-abstraction

| Requirement | Verdict | Evidence |
| --- | --- | --- |
| Engine Interface Definition | remove | no `WorkflowEngineInterface` |
| n8n Adapter Implementation | remove | no adapter |
| Windmill Adapter Implementation | remove | no adapter |
| Engine Registration and Discovery | remove | no registry, route or entity; single-flow-engine REQ-SFE-101 |
| Workflow Execution API (Sync and Async) | remove | no engine API |
| Execution Status Tracking via WorkflowResult | remove | no `WorkflowResult` |
| Result Callback Handling by HookExecutor | remove | no `HookExecutor` |
| Engine Configuration Entity | remove | tables dropped, single-flow-engine REQ-SFE-102 |
| Multi-Engine Support | remove | one engine by ADR-065 |
| Engine Health Monitoring | remove | no engine to probe |
| Error Handling and Failure Mode Application | remove | built on `HookExecutor` / `HookRetryJob`, removed in #3382
| Retry and Background Recovery | remove | built on `HookExecutor` / `HookRetryJob`, removed in #3382
| Execution Timeout Configuration | remove | built on `HookExecutor` / `HookRetryJob`, removed in #3382
| Workflow Variable Injection (Object Context) | remove | built on `HookExecutor` / `HookRetryJob`, removed in #3382
| Engine-Specific Credential Management | remove | engine credentials went with the engines; shared credentials are `credential-broker` |
| Execution Audit Trail | remove | built on `HookExecutor` / `HookRetryJob`, removed in #3382
| Engine Migration Support | remove | no second engine to migrate to |
| Deployed Workflow Tracking | remove | no deployed-workflow table; flows are stored by `flow-storage` |
| Lifecycle Transition HTTP Surface | keep | `TransitionController::transition()` / `availableActions()`, `TransitionControllerTest` |
| Storage Migration HTTP Surface | keep | `MigrationController::status()` / `migrate()`, `MigrationControllerTest`, `MigrationControllerGoldenTest` |
| Magic-Table Sync HTTP Surface | keep | `TablesController` sync / syncAll, `TablesControllerTest`, `TablesControllerSyncGoldenTest` |

## workflow-integration

| Requirement | Verdict | Evidence |
| --- | --- | --- |
| n8n SHALL be the primary workflow engine | remove | single-flow-engine REQ-SFE-101 |
| Register events MUST trigger workflow executions | keep, rewritten | `RunFlowOperation::onEvent()`, `RunFlowOperationTest` |
| Schema hooks MUST support configurable workflow triggers | remove | built on removed classes; now `schema-hooks` spec, `HookStoppedException` users |
| Workflows MUST use the Workflow Execution API | remove | no engine API |
| Workflow execution status MUST be tracked and logged | remove | built on removed classes; now `flow-runs` |
| Workflows MUST support result callbacks that modify object data | remove | built on removed classes; now flow object-write nodes (`flow-object-write-node`) |
| Workflows MUST support conditional execution based on object data | remove | built on removed classes; now `flow-logic`, `flow-rule-parity` |
| The system MUST provide pre-built workflow templates | remove | built on removed classes; now `flow-store` |
| Workflow error handling MUST support configurable failure modes | remove | built on removed classes; now as above |
| Failed workflow executions MUST support automatic retry with backoff | remove | built on removed classes; now `flow-heartbeat-recovery` |
| Workflow executions MUST create an audit trail | remove | built on removed classes; now `flow-runs` |
| Workflows MUST support multi-step approval chains | remove | built on removed classes; now `flow-approval-consolidation`, `approval-workflow` |
| Workflows MUST support scheduled execution | remove | built on removed classes; now `flow-scheduled-trigger` |
| Workflows MUST receive register context as variables | remove | built on removed classes; now `RunFlowOperation` |
| Workflows MUST support testing and dry-run execution | remove | built on removed classes; now `flow-test-run` |
| The system MUST provide a workflow configuration UI | remove | built on removed classes; now `flow-editor` |

Where a **check** row turns out to be fully described by the named flow spec,
the requirement is removed here with a pointer to that spec, so a behaviour is
specified once.
