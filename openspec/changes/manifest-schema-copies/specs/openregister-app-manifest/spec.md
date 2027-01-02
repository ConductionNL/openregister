## MODIFIED Requirements

### Requirement: REQ-OR-MAN-001 Manifest file exists at canonical location

OpenRegister SHALL ship a `src/manifest.json` validated against the v2 schema
published by `@conduction/nextcloud-vue` per ADR-024 §1-2. The file SHALL set
`$schema` to the published GitHub raw URL of
`nextcloud-vue/src/schemas/app-manifest-v2.schema.json`. The file MUST NOT
fork or duplicate the schema.

#### Scenario: Schema is referenced, not duplicated

- **WHEN** a reviewer inspects `src/manifest.json`
- **THEN** the `$schema` field points at the canonical v2 schema URL
- **AND** the only copies of that schema file in the repository are `tests/schemas/app-manifest-v2.schema.json` (a CI-portability fallback) and `lib/Settings/schemas/app-manifest-v2.schema.json` (read at runtime by `FormBodyValidator`, because PHP cannot load the schema from the npm package)
- **AND** both copies are identical
- @e2e exclude {a repository file check with no screen of its own; asserted by phpunit:tests/Unit/Settings/ManifestSchemaCopiesTest.php}
