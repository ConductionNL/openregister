## Tasks

- [x] 1. OpenSpec change `report-audit-chain-section` with the four scenarios.
- [x] 2. Section type `audit-chain` in the report engine (`lib/Search/Service/Reporting/ReportAuditChainSection.php`, `lib/Service/Audit/AuditTrailIdRange.php, lib/Service/Audit/ObjectAuditChain.php behind the Kernel contract ObjectAuditChainInterface`), reusing `AuditHashServiceInterface::verifyChain()`; no new hashing.
- [x] 3. Render the result in the HTML, PDF, JSON and spreadsheet writers: a two-column table for HTML, PDF and spreadsheets, `auditChain` in JSON.
- [x] 4. Unit tests per scenario: `ReportAuditChainSectionTest`, `ReportTemplateAuditChainTest`, `AuditTrailIdRangeTest`.
