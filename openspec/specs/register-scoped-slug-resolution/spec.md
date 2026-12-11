---
status: in-progress
---

# register-scoped-slug-resolution Specification

**OpenSpec changes**
- register-scoped-slug-resolution

## Purpose

Defines how a schema slug resolves when a caller supplies a register context, what
happens when it does not resolve, and how a register whose `schemas` list has been
lost is repaired from physical storage.

Naming a register makes it a **boundary**. A caller that named one is never served a
schema from outside it — not from another register, not from another application,
and not from a same-slug duplicate within its own application. Global resolution
remains available to callers that name no register.

The behaviour matters because its failure is quiet. Measured on the development
instance 2026-08-16: DocuDesk's Document Register (id 6) carried an empty `schemas`
list while nine `docudesk`-owned schemas shared the slug `anonymizationLink`. Global
resolution returned schema 5084, which has no table under register 6, so slug reads
returned an **empty result set** while four rows sat unreachable in
`oc_openregister_table_6_9177`. An empty result is indistinguishable from "this
register holds no objects", which is why the defect went unnoticed.

## Requirements

### Requirement: A register-scoped schema-slug miss MUST NOT fall back to global resolution

When a caller supplies a register context and identifies a schema by slug, the
system MUST resolve that slug only among the schema ids the register carries, and
MUST throw `SchemaNotInRegisterException` when none matches.

The exception message MUST name the register, the requested slug, and the count of
same-slug schemas elsewhere on the instance, and MUST name the repair command. A
bare "schema not found" reads as "your slug is wrong", which is the one conclusion
that is certainly false when duplicates demonstrably exist.

#### Scenario: A slug the register does not carry is refused

- **GIVEN** a register carrying schemas `[9173, 9174, 9177]`
- **WHEN** a caller resolves a slug none of them carries
- **THEN** the system MUST throw `SchemaNotInRegisterException`
- **AND** MUST NOT call the global resolver
- @e2e exclude {no screen: no page sends a schema slug with ?register=; an API refusal belongs in Newman; asserted by RegisterScopedSchemaResolverTest::testUncarriedSlugIsRefusedRatherThanResolvedElsewhere and SchemasControllerShowRegisterScopeTest::testSlugCarriedElsewhereButNotByTheRegisterIsRefused}

#### Scenario: A register-less caller keeps global resolution

- **GIVEN** a caller that supplies no register context
- **WHEN** it resolves a schema slug
- **THEN** the system MUST resolve globally exactly as before
- @e2e exclude {no screen: no page sends a bare schema slug to the schema endpoint; asserted by SchemasControllerShowRegisterScopeTest::testNoRegisterParamKeepsGlobalResolution}

### Requirement: A lost register-schema linkage MUST be repairable from physical storage

A schema row carries no register column, so a register's `schemas` list cannot be
rebuilt from the schema table. The system MUST reconstruct it from the physical
object tables, whose names encode the pairing as
`oc_openregister_table_<registerId>_<schemaId>`.

The repair MUST be additive only, MUST NOT infer linkage from slug similarity or
application ownership, and MUST be exposed as an operator command that is dry-run by
default.

#### Scenario: Linkage is reconstructed from table names

- **GIVEN** a register with an empty `schemas` list and physical tables for schemas `9173`, `9174`, `9177`
- **WHEN** the repair inspects it
- **THEN** it MUST report those three ids together with each one's live row count
- @e2e exclude {no screen: repair service behind an occ command; asserted by RegisterSchemaLinkageRepairServiceTest::testReconstructsLostLinkageFromTableNames}

#### Scenario: The repair never removes an existing id

- **GIVEN** a register carrying an id with no physical table
- **WHEN** the repair runs
- **THEN** that id MUST be retained, because a schema may be linked before its first object is written
- @e2e exclude {no screen: repair service behind an occ command; asserted by RegisterSchemaLinkageRepairServiceTest::testRepairIsAdditiveAndNeverRemoves}

### Requirement: Every register-scoped call site MUST enforce the refusal

The refusal MUST hold at every site that resolves a schema slug with a register in
hand, so that no path retains the fallback:

- `ObjectService::setSchema()`
- `ObjectService::searchObjectsBySlug()`
- `Service\Flow\Nodes\ObjectWriteNode`
- `Service\Flow\Nodes\ObjectReadNode`
- `Controller\SchemasController`

A single retained fallback re-opens the defect for whichever consumer happens to
use that path, so the requirement is enumerated by call site rather than stated
generally.

#### Scenario: The write path refuses rather than writing into a foreign schema

- **GIVEN** register `document` carries no schema with slug `generatedDocument`
- **AND** a schema `generatedDocument` owned by another application exists
- **WHEN** an object write targets register `document` and schema slug `generatedDocument`
- **THEN** the write MUST be refused with `SchemaNotInRegisterException`
- **AND** no object row MUST be created in any table
- @e2e exclude {no screen: the refusal happens inside a flow run's write node; the run page shows only the error text and cannot show that no row was written; asserted by ObjectWriteNodeResolutionBehaviourTest::testASchemaSlugTheRegisterDoesNotCarryIsRefusedNotResolvedGlobally}

#### Scenario: The flow read node refuses rather than returning an empty set

- **GIVEN** a flow `ObjectReadNode` targets register `document` with slug `anonymizationLink`
- **AND** the register's `schemas` list is empty
- **WHEN** the node runs
- **THEN** the node MUST fail with `SchemaNotInRegisterException`
- **AND** MUST NOT return an empty result set, which would be indistinguishable from "no objects exist"
- @e2e exclude {no screen: the refusal happens inside a flow run's read node; no page drives a read node over a mis-linked register; asserted by ObjectReadNodeBehaviourTest::testASchemaSlugOutsideTheRegisterIsRefusedNotResolvedGlobally}

### Requirement: The repair command MUST be dry-run by default

`occ openregister:registers:relink-schemas` MUST NOT write anything unless
`--write` is passed explicitly. Without it, the command MUST print each affected
register, the schema ids it would add, and each id's live row count, then exit
without mutation.

Writing to 17 registers as a side effect of a routine command is the same class of
surprise this change removes; the operator MUST see the change before it happens.

#### Scenario: Default invocation changes nothing

- **GIVEN** 17 registers have recoverable linkage
- **WHEN** `occ openregister:registers:relink-schemas` runs with no flags
- **THEN** it MUST print all 17 registers with their recoverable ids and row counts
- **AND** the `schemas` column of every register MUST be byte-identical afterwards
- @e2e exclude {no screen: an occ command; asserted by RelinkRegisterSchemasCommandTest::testDryRunRendersEvidenceAndAppliesNothing}

#### Scenario: Explicit write applies exactly what the dry run printed

- **GIVEN** a dry run reported register `6` gaining ids `9173`, `9174`, `9177`
- **WHEN** the command runs again with `--write`
- **THEN** register `6`'s `schemas` list MUST contain `9173`, `9174` and `9177`
- **AND** the command MUST report the number of registers actually changed
- @e2e exclude {no screen: an occ command; asserted by RelinkRegisterSchemasCommandTest::testWriteAppliesEachRegisterWithRecoverableSchemaIds and RegisterSchemaLinkageRepairServiceTest::testRepairIsAdditiveAndNeverRemoves}

#### Scenario: A single register can be targeted

- **GIVEN** the operator wants to repair only register `6`
- **WHEN** `occ openregister:registers:relink-schemas --register=6 --write` runs
- **THEN** only register `6` MUST be modified
- **AND** the other 16 recoverable registers MUST be left unchanged
- @e2e exclude {no screen: an occ command; asserted by RelinkRegisterSchemasCommandTest::testRegisterOptionIsCastToIntAndPassedToInspect and RegisterSchemaLinkageRepairServiceTest::testInspectCanTargetOneRegister}
