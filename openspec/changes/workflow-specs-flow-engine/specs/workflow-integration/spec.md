# workflow-integration (delta)

## REMOVED Requirements

### Requirement: n8n SHALL be the primary workflow engine

**Reason**: n8n support was removed in #3382; OpenRegister drives no external engine (single-flow-engine REQ-SFE-101).

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.

### Requirement: Workflows MUST use the Workflow Execution API

**Reason**: The engine execution API went with the adapters in #3382.

**Migration**: Use OpenRegister's own flow engine (`lib/Service/Flow/`), reached from Nextcloud's workflow engine through `RunFlowOperation`; see `openspec/specs/single-flow-engine/spec.md`.
