# hub-eboekhouden-connector-1219

## 2026-12-19T16:50:01Z cx-2
- The vendor API was checked against e-Boekhouden's own OpenAPI document, https://api.e-boekhouden.nl/openapi/v1.json (REST v1). SOAP is not used.
- integriq#4915 (draft), branch feature/hub-eboekhouden-connector-1219: opsx change accounting-source-eboekhouden (valid --strict). Tasks 1.1, 2.1 and 2.2 are done. Task 2.3 is built: EBoekhoudenSource with fixtures and 13 PHPUnit tests, all green; phpcs, phpmd and psalm are clean. 2.3 stays open because the sign rules for types 1-6 and the VAT split are provisional (finding sign-rule-unverified).
- shillinq#4059 (draft), branch feature/hub-eboekhouden-connector-1219: opsx change accounting-source-import (valid --strict). Spec only.
- Next: integriq 2.4 (inject-only credential from the broker plus withholdBodies on the eboekhouden connection) and 3.1 (seed the source template: base URL, disabled, plus the catalogue golden hashes). Then 3.2: draw the connection board on identity.conduction.nl/screens. After that, shillinq 1.1/1.2/2.1.
- Blocked on Ruben: task 1.2 needs a test administration and an API token (see FOR-RUBEN).
