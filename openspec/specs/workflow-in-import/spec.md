---
status: done
---
# Workflow in Import

## Purpose

Says what an import file's `workflows` component does today. Until 2026-09-03 the import pipeline deployed workflow definitions to external engines (n8n, Windmill), wired them as schema hooks and tracked them as `DeployedWorkflow` rows. That layer was removed with the external engine adapters in "one flow engine, and it is ours" (ConductionNL/openregister#3382, commit 4112b935e): zero engines were configured and every path was unreachable. Automation now lives in OpenRegister's own flows, which a schema declares and an import installs; that behaviour is specified in `event-driven-architecture` and `schema-import`, not here.

What is left is a stable shape: an import file may still carry a `workflows` array and an export still writes the key, but nothing is deployed.

---

## Requirements

### Requirement: An import does not deploy workflows

The import pipeline SHALL NOT deploy `components.workflows` entries to any engine, create `DeployedWorkflow` rows or wire hooks from them. An entry in the array SHALL be accepted without failing the import, and SHALL NOT appear in any bucket of the result. The import result SHALL keep `workflows` with the buckets `deployed`, `updated`, `unchanged` and `failed`, all empty, so clients that read the result see the same shape as before. A schema's flows and webhooks are installed from the schema itself, per `event-driven-architecture`.

#### Scenario: A workflow entry in an import file is not deployed

- **GIVEN** an import file whose `components.workflows` holds one entry with `name`, `engine` and `workflow`
- **WHEN** the file is imported
- **THEN** the import SHALL complete
- **AND** the result's `workflows.deployed` and `workflows.failed` SHALL be empty

- @e2e exclude an import-result contract with no screen of its own; asserted by phpunit:Service\Configuration\ImportHandlerTest::testImportFromJsonSkipsWorkflowsWhenRegistryNotSet

#### Scenario: The result keeps the workflows shape

- **GIVEN** an import that runs to the end
- **WHEN** its result is read
- **THEN** `workflows` SHALL be present and be an array

- @e2e exclude an import-result contract with no screen of its own; asserted by phpunit:Service\Configuration\ImportHandlerTest::testImportFromJsonDoesNotSkipWhenStoredVersionIsEmpty

### Requirement: An export carries an empty workflows section

A configuration export SHALL write `components.workflows` as an empty list. Workflows are no longer deployed to engines, so there is nothing to export; the key stays so readers of the format do not break.

#### Scenario: An export has an empty workflows section

- **GIVEN** a configuration with no registers
- **WHEN** it is exported
- **THEN** `components.workflows` SHALL exist and SHALL be an empty list

- @e2e exclude an export-format contract with no screen of its own; asserted by phpunit:Service\Configuration\ExportHandlerTest::testExportConfigCarriesAnEmptyWorkflowsSection

### Requirement: A schema's flows and webhooks are installed by the import, not by a workflow component

What replaced hook wiring during import: an imported schema's flows and notification webhooks are installed from the schema's own declaration, including when the import saved it unchanged. This is specified, with its scenarios and tests, in `event-driven-architecture` ("An import of an unchanged schema still installs what it declares").

#### Scenario: An unchanged schema still installs what it declares

- **GIVEN** a re-import whose save of a schema changes nothing and so fires no update event
- **WHEN** the import finishes that schema
- **THEN** the schema's flows and webhooks SHALL still be installed, once

- @e2e exclude an import step with no screen of its own; asserted by phpunit:Service\Configuration\ImportHandlerUnchangedSchemaInstallsTest and phpunit:Service\Configuration\SchemaImportInstallerTest::testBothInstallersRunForTheSchemaWithoutWarnings

## Cross-References

- **event-driven-architecture** -- Installs a schema's flows and webhooks on import.
- **data-import-export** -- The import and export pipeline this spec's result and section shapes belong to.
