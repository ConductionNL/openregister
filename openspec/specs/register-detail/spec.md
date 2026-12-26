---
status: done
---

# register-detail Specification

## Purpose

What the register detail page shows about a register, so that an implementer can call it from another system.

## Requirements
### Requirement: The register detail page shows the register's identifiers

The register detail page SHALL show the register's ID, UUID and slug, each labelled, with a copy button beside each. A register without a slug SHALL show no slug row.

#### Scenario: The identifiers are on the detail page
- **GIVEN** a register with an ID, a UUID and a slug
- **WHEN** I open Gegevens, Registers and then that register's detail page
- **THEN** the page shows its ID, UUID and slug, each labelled

#### Scenario: An identifier can be copied
- **GIVEN** the same detail page
- **WHEN** I press the copy button beside an identifier
- **THEN** that value is on the clipboard and the page confirms it was copied

#### Scenario: A missing slug is not shown as empty
- **GIVEN** a register without a slug
- **WHEN** I open its detail page
- **THEN** the slug row is left out instead of shown empty
