## ADDED Requirements

### Requirement: A view that shows only the dashboard totals reads only the totals

`GET /api/dashboard` SHALL accept `_totals=1` and then answer only the System
Totals and the Orphaned Items entries, with the same statistics as the full
answer, building no register entry. A view that shows only those totals (the
Registers sidebar) SHALL read that answer instead of the full one, and SHALL
take register and schema counts from the register list it already holds.

#### Scenario: The Registers sidebar reads the totals only

- **GIVEN** an install with many registers and schemas
- **WHEN** a user opens the Registers page
- **THEN** the page reads `GET /api/dashboard?_totals=1`
- **AND** the answer holds exactly the System Totals and Orphaned Items entries
- **AND** the sidebar shows the same totals, register count and schema count as before

#### Scenario: Without the parameter the answer is unchanged

- **GIVEN** the OpenRegister dashboard page
- **WHEN** it reads `GET /api/dashboard`
- **THEN** the answer holds the System Totals, every register entry and the Orphaned Items
