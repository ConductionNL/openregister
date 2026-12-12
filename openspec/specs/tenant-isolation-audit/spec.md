---
status: done
---

# Tenant Isolation Audit

## Purpose

Define cross-tenant access audit logging, isolation verification, and automated isolation testing to ensure that tenant boundaries are never breached in a SaaS deployment. This provides the evidence trail required for BIO/ISO 27001 compliance and builds confidence that the shared-database multi-tenancy model provides adequate isolation.

**Source**: BIO/ISO 27001 audit requirements; government procurement requirement for demonstrable tenant isolation; ISAE 3402 evidence trail.

## Requirements

### Requirement: Cross-tenant access attempts MUST be logged to the audit trail
Any attempt to access data belonging to a different organisation (whether successful due to admin override or blocked) MUST be recorded in the audit trail with full context.

#### Scenario: Blocked cross-tenant access is logged
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** user `jan` with active Organisation `org-A` attempts to access an object belonging to Organisation `org-B`
- **AND** the `MultiTenancyTrait::verifyOrganisationAccess()` blocks the request
- **THEN** an audit trail entry MUST be created with type `cross_tenant_access_denied`
- **AND** the entry MUST include: `userId`, `sourceOrganisation` (org-A), `targetOrganisation` (org-B), `entityType`, `entityId`, `action`, `timestamp`, `ipAddress`

#### Scenario: Admin cross-tenant access (when override enabled) is logged
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** an admin user accesses data from a different Organisation via admin override
- **THEN** an audit trail entry MUST be created with type `cross_tenant_access_admin_override`
- **AND** the entry MUST include the same fields as denied access plus `adminOverrideJustification` if provided

#### Scenario: Audit entries are immutable
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** a cross-tenant audit trail entry is created
- **THEN** it MUST NOT be modifiable or deletable via any API
- **AND** it MUST be stored with a SHA-256 hash of the entry content for tamper detection

### Requirement: Tenant isolation MUST be verifiable via automated checks
The system MUST provide an API endpoint for administrators to run isolation verification checks that confirm no data leakage exists between tenants.

#### Scenario: Isolation verification confirms no cross-tenant data
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an administrator calls `POST /api/admin/isolation-verify`
- **THEN** the system MUST query every schema table and verify that all rows have a valid `_organisation` value matching an existing Organisation
- **AND** the system MUST verify that no Organisation's query filter returns objects belonging to another Organisation
- **AND** the response MUST include a verification report with pass/fail per schema and total object counts per organisation

#### Scenario: Isolation verification detects orphaned data
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own
- **WHEN** the verification finds objects with `_organisation` values that do not match any existing Organisation
- **THEN** the report MUST flag these as `orphaned_data` with the count and affected schemas
- **AND** the report MUST include remediation guidance

### Requirement: Suspended and deprovisioning organisations MUST have API access blocked at middleware level
The `TenantQuotaMiddleware` MUST check the Organisation status and block all API access for non-active organisations.

#### Scenario: Suspended organisation API access is blocked
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an API request is scoped to an Organisation with `status: "suspended"`
- **THEN** the middleware MUST return HTTP 403 Forbidden
- **AND** the response MUST include `{"error": "Organisation is suspended", "status": "suspended"}`
- **AND** an audit trail entry MUST be created for the blocked access attempt

#### Scenario: Deprovisioning organisation API access is blocked
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an API request is scoped to an Organisation with `status: "deprovisioning"`
- **THEN** the middleware MUST return HTTP 403 Forbidden
- **AND** the response MUST include `{"error": "Organisation is being deprovisioned", "status": "deprovisioning"}`

#### Scenario: Retained organisation API access is blocked
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an API request is scoped to an Organisation with `status: "retained"`
- **THEN** the middleware MUST return HTTP 403 Forbidden
- **AND** the response MUST include `{"error": "Organisation access has ended and its data is retained", "status": "retained"}`

#### Scenario: Provisioning organisation only allows admin API access
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** a non-admin API request is scoped to an Organisation with `status: "provisioning"`
- **THEN** the middleware MUST return HTTP 403 Forbidden
- **AND** admin users MUST still be able to access the Organisation for setup purposes

### Requirement: Tenant isolation metrics MUST be available for monitoring
The system MUST expose tenant isolation health metrics for monitoring systems.

#### Scenario: Isolation metrics endpoint returns current state
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **WHEN** an administrator calls `GET /api/admin/isolation-metrics`
- **THEN** the response MUST include: total number of organisations, number per status (active/suspended/archived), cross-tenant access denial count (last 24h), last isolation verification timestamp and result

### Requirement: A log line names the tenant pseudonymously and never carries a secret (REQ-SLE-003)

Application and audit log lines SHALL carry the organisation UUID and a
pseudonymous actor reference rather than a person's name or e-mail. Token
values, passwords and credential values SHALL be redacted before the line
is written. When redaction cannot be established, the line SHALL be
dropped and a counter SHALL record the drop.

#### Scenario: a token never reaches the log
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a request carrying a bearer token that fails
- **WHEN** the failure is logged
- **THEN** the line names the organisation and holds no part of the token

#### Scenario: an unredactable line is dropped and counted
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **GIVEN** a log payload the redactor cannot establish as clean
- **WHEN** it is written
- **THEN** no line is emitted and the dropped-line counter increases by one
