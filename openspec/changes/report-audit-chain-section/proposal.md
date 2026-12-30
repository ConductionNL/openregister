# Report section that verifies the audit-trail chain

## Why

An evidence report, such as humaniq's per-run payroll audit report (ConductionNL/humaniq#1833), has to prove that the records it covers were not changed afterwards. OpenRegister already seals every audit-trail row into a hash chain and can verify it (`AuditHashServiceInterface::verifyChain()`), but a report template cannot ask for that check, so each app calls it from its own code. Ruben decided on 27 Dec 2026 that such a report is a template on the generic report engine, which needs a section for the chain check.

## What changes

- A report template may declare a section of type `audit-chain`. It reads the objects of its register and schema with its filters, narrowed to the period like any other section, with the caller's rights.
- It finds the first and last audit-trail row id of those objects and calls `verifyChain()` over that range. It computes no hash of its own.
- The section's data carries `auditChain` (`valid`, `entriesVerified`, `brokenAt`, `range`) and a two-column table, so the HTML, PDF and spreadsheet writers show it as they show any table, and the JSON writer states the result as it is.
- A broken chain is reported with the row it breaks at; the rest of the report still renders.
- When no object is in scope, or none has an audit-trail row, the section says that no entries were verified. It never falls back to verifying the whole chain.
- Only administrators and members of the auditor group may read the audit trail, so only they may render such a section; anyone else is refused, as for any section over data they may not read.

## Impact

Templates without an `audit-chain` section render as before. The section type is added to the report template schema in `lib/Settings/report_templates_register.json`.
