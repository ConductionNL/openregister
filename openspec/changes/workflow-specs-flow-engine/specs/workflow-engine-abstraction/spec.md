# workflow-engine-abstraction (delta)

## REMOVED Requirements

### Requirement: Engine Interface Definition

**Reason**: `WorkflowEngineInterface` was removed with the external engines in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: n8n Adapter Implementation

**Reason**: The n8n adapter was removed in #3382 (commit 4112b935e).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Windmill Adapter Implementation

**Reason**: The Windmill adapter was removed in #3382 (commit 4112b935e).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Registration and Discovery

**Reason**: There is no engine registry, route or entity any more (single-flow-engine REQ-SFE-101).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow Execution API (Sync and Async)

**Reason**: The engine execution API went with the adapters in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Execution Status Tracking via WorkflowResult

**Reason**: `WorkflowResult` was removed in #3382; flow runs record their own status (`flow-runs`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Result Callback Handling by HookExecutor

**Reason**: `HookExecutor` was removed in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Configuration Entity

**Reason**: The engine tables were dropped (single-flow-engine REQ-SFE-102).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Multi-Engine Support

**Reason**: ADR-065 makes OpenRegister's flow engine the only engine.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Health Monitoring

**Reason**: There is no external engine to probe.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine-Specific Credential Management

**Reason**: Engine credentials went with the engines; shared credentials are specified in `credential-broker`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Engine Migration Support

**Reason**: There is no second engine to migrate to.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Deployed Workflow Tracking

**Reason**: The deployed-workflow table went with the engines; flows are stored as specified in `flow-storage`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.
### Requirement: Error Handling and Failure Mode Application

**Reason**: Its scenarios are `HookExecutor::determineFailureMode()` and the `onEngineDown`/`onTimeout` modes, removed in #3382. A failed flow run is recorded as specified in `flow-runs`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Retry and Background Recovery

**Reason**: `HookRetryJob` was removed in #3382. Interrupted flow runs are recovered as specified in `flow-heartbeat-recovery`.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Execution Timeout Configuration

**Reason**: Hook and engine timeouts went with `HookExecutor` in #3382. A flow bounds itself through its `limits` (`flow-engine`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflow Variable Injection (Object Context)

**Reason**: The CloudEvent hook payload was built by `HookExecutor`, removed in #3382. A matched flow receives the object from `RunFlowOperation::runMatchedFlows()` (`flow-native-triggers`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Execution Audit Trail

**Reason**: `HookExecutor::logHookExecution()` was removed in #3382. Flow runs and their steps are the trail (`flow-runs`).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

