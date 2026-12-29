## ADDED Requirements

### Requirement: A report section may verify the audit-trail chain of its objects

A report template MAY declare a section of type `audit-chain`. The section MUST read the objects of its register and schema with its filters, narrowed to the report period, with the caller's rights. It MUST find the first and last audit-trail row id of those objects and MUST call `AuditHashServiceInterface::verifyChain()` over that id range, computing no hash of its own. Its data MUST carry `auditChain` with `valid`, `entriesVerified`, `brokenAt` and `range` as `verifyChain()` returned them, and a table of the same result that the HTML, PDF and spreadsheet writers render. When no object is in scope, or none has an audit-trail row, the section MUST verify nothing and say so. Only an administrator or a member of the auditor group MAY render the section.

#### Scenario: The chain of the objects in scope is verified
- GIVEN a template with a section of type `audit-chain` over a schema, filtered to the objects of one payroll run
- WHEN the template renders
- THEN the section resolves the audit-trail rows of those objects, calls `AuditHashServiceInterface::verifyChain()` over their id range, and shows `valid`, `entriesVerified`, `brokenAt` and `range` as returned

#### Scenario: A broken chain is reported, never hidden
- GIVEN an audit-trail row in the range whose stored hash no longer matches
- WHEN the template renders
- THEN the section reads `valid: false` with the `brokenAt` row, and the rest of the report still renders

#### Scenario: No objects, no range
- GIVEN a filter that matches no object, or objects without audit-trail rows
- WHEN the template renders
- THEN the section says no entries were verified instead of verifying the whole chain

#### Scenario: Rights apply
- GIVEN a user who may not read the audit trail
- WHEN that user renders the template
- THEN the section is refused, as any section over data the user may not read
