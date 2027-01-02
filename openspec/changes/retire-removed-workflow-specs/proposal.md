# The removed workflow code leaves workflow-operations

## Why

`openspec/specs/workflow-operations/spec.md` still holds five requirements for code that is gone: execution history (`WorkflowExecution`), scheduled workflow triggers, test hook / dry run through `/api/engines/{id}/test-hook`, a schema Workflows tab that edits hooks against engines, and execution history retention. The migration `Version1Date20260903150000` drops `openregister_workflow_executions`, `openregister_scheduled_workflows` and the engine tables, `appinfo/routes.php` has no `/api/engines` route, and `SchemaWorkflowTab.vue` is a 44-line stub. The coverage report lists their scenarios as uncovered, and they can never get a test.

`workflow-engine-abstraction` was already cleaned by the change `workflow-specs-flow-engine` (#20137): its n8n and Windmill adapters, `WorkflowEngineInterface`, the engine registry and `HookExecutor` requirements are gone and it keeps only the three live HTTP surfaces. The approval-chain requirement of `workflow-operations` left in `approval-chain-spec-sync` (#17742).

## What changes

- The five remaining requirements are removed from workflow-operations, each with the reason and where the live behaviour is specified (`flow-runs`, `flow-scheduled-trigger`, `flow-test-run`, `flow-editor`).
- The spec keeps its purpose and one paragraph naming what was removed.
- No code changes.

## Out of scope

- `mariadb-ci-matrix` still names the workflow-operations migrations; it is a separate requirement about migrations that exist.

Tracking: ConductionNL/openregister#22440.
