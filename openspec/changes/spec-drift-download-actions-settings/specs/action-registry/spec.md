## REMOVED Requirements

### Requirement: Action MUST be a first-class Nextcloud database entity with full CRUD lifecycle
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Actions MUST support binding to multiple schemas via a many-to-many relationship
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Actions MUST support all entity event types including non-object events
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: ActionListener MUST replace/augment HookListener for action-based event handling
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Actions MUST support filter conditions for fine-grained event matching
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Actions MUST support scheduled (cron-based) execution
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Actions MUST have full CRUD API with pagination, search, and filtering
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Actions MUST support a dry-run (test) endpoint
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Action execution MUST be logged and tracked with statistics
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Action retry MUST use the existing retry infrastructure
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Action events MUST be dispatched for action lifecycle changes
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Schema migration from inline hooks to Action entities MUST be supported
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.

### Requirement: Multi-tenancy and RBAC MUST be enforced on Action entities
**Reason**: The `Action` entity is retired. Its controller, mapper, listener, events and `/api/actions` routes are gone, and `lib/Migration/Version1Date20260903150000.php` drops the `oc_openregister_actions` table: OpenRegister has one flow engine (ADR-065).

**Migration**: Event-driven and scheduled automation is a flow; see `openspec/specs/single-flow-engine/spec.md` (REQ-SFE-101 and REQ-SFE-102). Actions on one object are served by `ObjectActionsController` under `/api/objects/{register}/{schema}/{id}/actions`.
