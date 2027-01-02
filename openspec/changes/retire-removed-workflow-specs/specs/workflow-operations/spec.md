# workflow-operations (delta)

## REMOVED Requirements

### Requirement: Workflow Execution History
**Reason**: The `WorkflowExecution` entity and its table `openregister_workflow_executions` were removed with the external engine layer (migration `Version1Date20260903150000`, #3382). No hook executor persists executions any more.
**Migration**: A flow's runs and their step logs are specified in `openspec/specs/flow-runs/spec.md`.

### Requirement: Scheduled Workflow Triggers
**Reason**: The `ScheduledWorkflow` entity, its table `openregister_scheduled_workflows` and the TimedJob that evaluated it were removed with the same migration; only that migration still mentions scheduled workflows.
**Migration**: A flow starts on a schedule through its scheduled trigger: `openspec/specs/flow-scheduled-trigger/spec.md`.

### Requirement: Test Hook / Dry-Run Execution
**Reason**: `POST /api/engines/{id}/test-hook` is gone; `appinfo/routes.php` has no `/api/engines` route and no engine is registered.
**Migration**: A flow is tried with sample data through its test run: `openspec/specs/flow-test-run/spec.md`.

### Requirement: Workflow Configuration UI
**Reason**: The Workflows tab that edited schema hooks against registered engines and listed execution history no longer exists; `SchemaWorkflowTab.vue` is a stub and the engine dropdown, `adapter.listWorkflows()` and the test-hook dialog have no backend.
**Migration**: Flows are edited in the flow editor: `openspec/specs/flow-editor/spec.md`.

### Requirement: Execution History Retention
**Reason**: The background job that pruned `WorkflowExecution` records went with the table.
**Migration**: Terminal flow runs are pruned by their retention window in `FlowRunWorker`: `openspec/specs/flow-runs/spec.md`.
