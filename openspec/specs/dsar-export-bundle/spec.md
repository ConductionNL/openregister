# dsar-export-bundle Specification

## Purpose
The answer to a data-subject request as a deliverable: an assembled and signed export bundle, a one-time download token, and the dossier assembled for a regulator.

## Requirements

### Requirement: Assemble and sign the export bundle
OpenRegister SHALL assemble a data-subject export bundle for a case by reusing
`DataSubjectRequestService::assembleAccessExport`, and SHALL NOT re-implement subject-data
discovery or assembly (ADR-011). The bundle SHALL be rendered as a **PDF disclosure document** and
SHALL carry a **SHA-256 content hash** so its integrity is verifiable. Signing is isolated behind a
swappable `PadesSigner` interface. **A PAdES-LTV digital signature is a deferred enhancement** (the
interim signer attaches the SHA-256 hash only) — the 2026-07-04 spike found no ready EUPL-compatible
LTV signer (tc-lib-pdf 8.65 discards the timestamp / stubs B-T; pyHanko is the leading candidate when
resumed). (A machine-readable art-20 *portability* payload — e.g. JSON/CSV with a JAdES/CAdES
signature — is likewise a deferred follow-up and out of scope here.) The assembly MUST run
through `ObjectService` under the caller's RBAC + multitenancy scope, and the bundle-generation
action MUST be recorded in the case's immutable audit trail pinned to the DSAR processing activity
(`ObjectEntity::setProcessingActivityId()`).

#### Scenario: Bundle is assembled from the existing access-export primitive
- **WHEN** a steward generates the export bundle for a case
- **THEN** the bundle contents MUST be assembled via `DataSubjectRequestService::assembleAccessExport`
- **AND** the generation MUST be recorded in the case's immutable audit trail
- @e2e exclude covered by tests/Unit/Service/Gdpr/Export/ExportGoldenTest.php::testGenerateAssemblesSignsRecordsAndMints (phpunit; the one save goes through the audited CaseObjectAccessor)

#### Scenario: Bundle is integrity-verifiable
- **WHEN** an export bundle is generated
- **THEN** the PDF bundle MUST carry a SHA-256 content hash via the `PadesSigner` seam
- **AND** altering the bundle bytes MUST invalidate the recorded hash
- **AND** a real PAdES-LTV signature MAY later replace the interim hash-only signer with no call-site change
- @e2e exclude covered by tests/Unit/Service/Gdpr/Export/ExportBundleServiceTest.php::testUnsignedSignerAttachesHashAndMarksUnsigned and ::testSignerDependencyIsTheSwappableInterface (phpunit)

### Requirement: One-time secure download token
OpenRegister SHALL issue a single-use, time-boxed secure download token for a generated bundle. The
download endpoint MUST require the token and MUST be authenticated and case-scoped (never
`@PublicPage`). The token MUST be burned on the first successful download so it cannot be replayed;
a second attempt with the same token MUST be refused.

#### Scenario: Token permits exactly one download
- **WHEN** a valid one-time token is presented to the download endpoint
- **THEN** the signed bundle MUST be returned
- **AND** a second request with the same token MUST be refused
- @e2e exclude covered by tests/Unit/Service/Gdpr/Export/OneTimeDownloadTokenStoreTest.php::testTokenPermitsExactlyOneDownload (phpunit)

#### Scenario: Download requires authentication and case scope
- **WHEN** an unauthenticated caller, or a caller without access to the case, presents a token
- **THEN** the download MUST be refused
- @e2e exclude covered by tests/Unit/Controller/DsarCaseControllerActionsTest.php::testDownloadRefusesAnAnonymousCaller and tests/Unit/Controller/DsarCaseControllerTest.php::testDownloadBundleReturns404WhenCaseAccessIsDenied (phpunit)

### Requirement: Regulator dossier assembly
OpenRegister SHALL assemble a regulator dossier for a case from the case's evidence sub-collection,
its redaction records, and its audit trail, so the dossier reflects what was collected, what was
redacted (with grounds), and the case history. The dossier assembly MUST read through the same
RBAC-scoped case object and MUST NOT expose data outside the caller's authorisation.

#### Scenario: Dossier reflects evidence, redactions, and history
- **WHEN** a regulator dossier is assembled for a case
- **THEN** it MUST include the case's collected evidence, its redaction records with grounds, and its audit-trail history
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Gdpr\Export\ExportBundleServiceTest::testDossierReflectsEvidenceRedactionsHistory

@e2e A steward generates a signed bundle for a case, downloads it once via the one-time token (a replay is refused), and assembles a regulator dossier that reflects the case's evidence and redactions.
