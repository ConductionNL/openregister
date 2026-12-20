---
status: done
---

# e-Depot BagIt Output Format

## Purpose

RFC 8493 (BagIt 1.0) SIP serialization as a per-connection output option in `SipPackageBuilder` (archival-transfer-hardening): a connection whose `edepot_package_format` is `bagit` produces a bag with `bagit.txt`, `bag-info.txt` (payload oxum, bagging date, source-organization), a complete `manifest-sha256.txt` + `tagmanifest-sha256.txt`, and SIP content under `data/`; the plain-zip layout stays the byte-for-byte default so existing connections are unchanged, and the same content serializes losslessly in either format.

**OpenSpec changes**: [archival-transfer-hardening](../../changes/archive/2026-07-06-archival-transfer-hardening/) _(archived 2026-07-06)_

## Requirements

### Requirement: BagIt 1.0 SIP serialization option
OpenRegister's `SipPackageBuilder` SHALL offer BagIt 1.0 (RFC 8493) serialization as an output
format option alongside the existing plain-zip SIP layout, selected per e-Depot connection in the
e-Depot settings (default remains plain zip — no behaviour change for existing connections). A
BagIt package MUST contain the bag declaration (`bagit.txt` with version and encoding),
`bag-info.txt` (incl. bagging date, payload oxum, source-organization from the register/settings),
a complete `manifest-sha256.txt` covering every payload file, a `tagmanifest-sha256.txt` covering
the tag files, and the SIP content (per-object MDTO XML, metadata JSON, and payload files) under
`data/`. The same transfer content MUST serialize losslessly in either format.

#### Scenario: Connection configured for BagIt produces a valid bag

@e2e openspec/specs/edepot-bagit-output/spec.md#connection-configured-for-bagit-produces-a-valid-bag

- **WHEN** a transfer executes against an e-Depot connection whose output format is `bagit`
- **THEN** the produced package contains `bagit.txt`, `bag-info.txt`, `manifest-sha256.txt`, `tagmanifest-sha256.txt`, and all SIP content under `data/`
- **AND** every payload file's SHA-256 in the manifest matches its content
- @e2e exclude {a package build with no screen of its own; asserted by phpunit:Service\Edepot\SipPackageBuilderGoldenTest::testASingleBagitPackage (golden bagit-single: bagit.txt, bag-info.txt, manifest-sha256.txt and tagmanifest-sha256.txt beside a data/ payload, each manifest line verified against the entry's content)}

#### Scenario: Default connections are unaffected

@e2e openspec/specs/edepot-bagit-output/spec.md#default-connections-are-unaffected

- **WHEN** a transfer executes against a connection with no output format configured
- **THEN** the package is the existing plain-zip SIP layout, byte-structure unchanged
- @e2e exclude {a package build with no screen of its own; asserted by phpunit:Service\Edepot\TransferListServicePersistenceTest::testAnUnknownFormatFallsBackToZip (no usable format configured gives packageFormat zip) and phpunit:Service\Edepot\SipPackageBuilderGoldenTest::testASingleZipPackage (golden zip-single: the plain SIP layout)}

#### Scenario: Manifest completeness is enforced


- **WHEN** the builder assembles a bag and any payload file cannot be checksummed
- **THEN** the build fails (no bag with an incomplete manifest is ever handed to a transport)
- @e2e exclude {a package build with no screen of its own; asserted by phpunit:Service\Edepot\BagitPayloadTest::testThePayloadIsCountedAndAnUnreadableFileRefusesTheBag (an unreadable payload file throws, refusing an incomplete manifest) and phpunit:Service\Edepot\EdepotTransferServiceBehaviourTest::testABuildFailureFailsTheAttemptWithoutSending (a failed build is never handed to the transport)}
