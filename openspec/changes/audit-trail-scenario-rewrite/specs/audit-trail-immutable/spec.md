## MODIFIED Requirements

### Requirement: The audit trail MUST be exportable for compliance audits
The audit trail MUST support export in formats suitable for external auditors. Every exported row MUST carry its chain fields, so an auditor can check the exported range against the instance's chain verification.

#### Scenario: Export audit trail for date range
- GIVEN an administrator exports the audit trail for a period
- WHEN the export is generated
- THEN the export MUST include every entry inside the period and no entry outside it
- AND every exported row MUST carry a filled `hash` and `previousHash`
- AND the chain over the exported id range MUST be verifiable through `GET /api/audit-trails/verify?from={firstId}&to={lastId}`, because the chain is keyed with a tenant key that stays inside the instance

### Requirement: Audit-Trail Access, Export, and Administrative Deletion Surface
The service MUST expose audit-trail retrieval scoped to a single object with register/schema membership validation that still succeeds when the register or schema has been soft-deleted, MUST count and list entries with the same filters/pagination, and MUST export entries in CSV, JSON, XML, and TXT formats. Deletion of audit entries, single or in bulk, MUST be refused: `DELETE /api/audit-trails/{id}`, the bulk deletion and clearing the trail answer 405, for administrators too, as the requirement "Audit trail entries MUST NOT be deletable or modifiable" asks.

#### Scenario: Bulk deletion is refused
- **GIVEN** an administrator selects several audit entries, by ids or by a filter
- **WHEN** the bulk deletion or the clear-all request runs
- **THEN** the system MUST answer 405 with `{"error": "Audit trail entries cannot be deleted"}`
- **AND** every selected entry MUST remain unchanged
