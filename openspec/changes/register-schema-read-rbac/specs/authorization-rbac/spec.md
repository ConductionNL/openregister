## MODIFIED Requirements

### Requirement: No dormant Solr-era RBAC bypass on the read path

Read-path RBAC on registers and schemas SHALL be enforced by default. The
previously-disabled "solr hotfix" bypass SHALL be removed, since the external
Solr backend no longer exists (ADR-007). A read that uses a register or a schema
to do other work (serve or authorize an object, a job, a listener, a repair or an
import) SHALL pass `_rbac: false` with a comment at the call site; a read that
returns the definition to the caller SHALL keep the default.

#### Scenario: Read RBAC is active

- **GIVEN** a user without the read permission on registers or schemas
- **WHEN** code reads a register or a schema with `RegisterMapper::find()` or `SchemaMapper::find()` and default arguments
- **THEN** `verifyRbacPermission('read', ...)` is evaluated and the read is refused with HTTP 403
- **AND** no `@todo remove this hotfix for solr` bypass remains in the mapper

#### Scenario: An explicit system read still works

- **GIVEN** a repair, seed or import step that passes `_rbac: false` with a comment at the call site
- **WHEN** it reads a register or a schema
- **THEN** the read is not refused
