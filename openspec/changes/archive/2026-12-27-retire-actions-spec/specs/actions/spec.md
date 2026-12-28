## REMOVED Requirements

### Requirement: REQ-001: The system SHALL provide a CRUD API for schema-attached workflow actions
**Reason**: The `Action` entity is retired. Its routes under `/api/actions`, its controller, mapper and execution path are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister drives no external workflow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). The condition matching that `ConditionMatcher` kept is specified in `openspec/specs/row-field-level-security/spec.md`.

### Requirement: REQ-002: The system SHALL execute matching workflow actions when object lifecycle events fire
**Reason**: The `Action` entity is retired. Its routes under `/api/actions`, its controller, mapper and execution path are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister drives no external workflow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). The condition matching that `ConditionMatcher` kept is specified in `openspec/specs/row-field-level-security/spec.md`.

### Requirement: REQ-003: The system SHALL support synchronous and fire-and-forget execution modes per action
**Reason**: The `Action` entity is retired. Its routes under `/api/actions`, its controller, mapper and execution path are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister drives no external workflow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). The condition matching that `ConditionMatcher` kept is specified in `openspec/specs/row-field-level-security/spec.md`.

### Requirement: REQ-004: The system SHALL retry failed action executions with configurable backoff until max retries are reached
**Reason**: The `Action` entity is retired. Its routes under `/api/actions`, its controller, mapper and execution path are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister drives no external workflow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). The condition matching that `ConditionMatcher` kept is specified in `openspec/specs/row-field-level-security/spec.md`.

### Requirement: REQ-005: The system SHALL execute actions with a cron schedule when they fall due
**Reason**: The `Action` entity is retired. Its routes under `/api/actions`, its controller, mapper and execution path are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister drives no external workflow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). The condition matching that `ConditionMatcher` kept is specified in `openspec/specs/row-field-level-security/spec.md`.
