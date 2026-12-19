# hub-eboekhouden-connector-1219

## 2026-12-19T16:50:01Z cx-2
- The vendor API was checked against e-Boekhouden's own OpenAPI document, https://api.e-boekhouden.nl/openapi/v1.json (REST v1). SOAP is not used.
- integriq#4915 (draft), branch feature/hub-eboekhouden-connector-1219: opsx change accounting-source-eboekhouden (valid --strict). Tasks 1.1, 2.1 and 2.2 are done. Task 2.3 is built: EBoekhoudenSource with fixtures and 13 PHPUnit tests, all green; phpcs, phpmd and psalm are clean. 2.3 stays open because the sign rules for types 1-6 and the VAT split are provisional (finding sign-rule-unverified).
- shillinq#4059 (draft), branch feature/hub-eboekhouden-connector-1219: opsx change accounting-source-import (valid --strict). Spec only.
- Next: integriq 2.4 (inject-only credential from the broker plus withholdBodies on the eboekhouden connection) and 3.1 (seed the source template: base URL, disabled, plus the catalogue golden hashes). Then 3.2: draw the connection board on identity.conduction.nl/screens. After that, shillinq 1.1/1.2/2.1.
- Blocked on Ruben: task 1.2 needs a test administration and an API token (see FOR-RUBEN).

## 2026-12-19T17:19:05Z cx-2 (second pass)
- integriq#4915 (still draft): task 3.1 is done. The eboekhouden source template seeds through register.d with withholdBodies, the catalogue golden hashes are updated, and the transport is bound in ServiceBindings (registration-order fixture and ServiceRegistrarTest updated). Task 2.4 is done: EBoekhoudenSourceFactory resolves an inject-only API token through the broker. The full unit suite is green, apart from two inherited items: the live-network EndoflifeDateLiveSyncTest and one warning.
- shillinq#4059 (still draft): task 1.1 is done. ImportBatch has sourceKind, sourceConnection, periodFrom and periodTo, with en/nl strings; the schema-l10n ratchet stays at baseline and l10n parity is OK. Import, Fragment, Golden, Register, Schema and Manifest unit tests: 3211 OK. The full suite takes more than 9 minutes and was not run.
- Next: integriq 3.2, draw the connection board on identity.conduction.nl/screens. shillinq 1.2: ImportPipelineService reads from the source through an integriq event (ADR-041 typed event; check the integriq ConnectionCallRequestedEvent pattern). shillinq 2.1: sourceRef plus hash idempotency.
