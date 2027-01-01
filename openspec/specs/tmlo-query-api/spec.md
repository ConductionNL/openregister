---
status: done
---

# tmlo-query-api Specification

## Purpose

Provides query and summary API endpoints for filtering and aggregating objects by their TMLO archival metadata. Recovered from the archived tmlo-metadata change on 2026-05-02 — the archive operation created the spec directory but never moved the canonical spec.md across. Sibling specs (tmlo-export, tmlo-auto-populate, tmlo-metadata-schema) landed cleanly; this one was orphaned.

## Requirements



### Requirement: Query objects by archival status

The system SHALL provide API query parameters to filter objects by their TMLO archival metadata. The following query parameters SHALL be supported on the existing objects list endpoint:

- `tmlo.archiefstatus` -- Filter by archival status (exact match)
- `tmlo.archiefnominatie` -- Filter by archival nomination (exact match)
- `tmlo.archiefactiedatum[from]` and `tmlo.archiefactiedatum[to]` -- Filter by archival action date range
- `tmlo.vernietigingsCategorie` -- Filter by destruction category (exact match)

#### Scenario: Filter objects by archiefstatus
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** a GET request is made to `/api/objects/{register}/{schema}?tmlo.archiefstatus=semi_statisch`
- **THEN** only objects with `tmlo.archiefstatus = "semi_statisch"` SHALL be returned

#### Scenario: Filter objects by archiefactiedatum range
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** a GET request is made with `tmlo.archiefactiedatum[from]=2025-01-01&tmlo.archiefactiedatum[to]=2025-12-31`
- **THEN** only objects with archiefactiedatum within the specified range SHALL be returned

#### Scenario: Filter objects ready for destruction
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** a GET request is made with `tmlo.archiefnominatie=vernietigen&tmlo.archiefstatus=semi_statisch`
- **THEN** only objects nominated for destruction that are in semi-static status SHALL be returned

### Requirement: Archival status summary endpoint

The system SHALL provide a summary endpoint that returns counts of objects grouped by archival status for a given register and schema.

#### Scenario: Get archival status summary
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** a GET request is made to `/api/objects/{register}/{schema}/tmlo/summary`
- **THEN** the response SHALL contain counts per archiefstatus: `{ "actief": N, "semi_statisch": N, "overgebracht": N, "vernietigd": N }`

#### Scenario: Summary for register without TMLO
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **WHEN** a summary is requested for a register without TMLO enabled
- **THEN** the response SHALL return a 400 error indicating TMLO is not enabled on this register
