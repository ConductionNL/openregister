# deletion-audit-trail Delta: deleted-scans-skip-empty-tables

## ADDED Requirements

### Requirement: Trash scans pass by tables without rows

The cross-table deleted count and the cross-table deleted listing SHALL NOT
query a magic table that holds no row at all, as decided by one exact count
probe over the tables the scan would read. When the probe fails, every table
SHALL be read as before. The count and the listing SHALL answer exactly what
they answered without the probe.

#### Scenario: A table without rows

- **GIVEN** a register with a lesson table that holds no row and a room table with three deleted rows
- **WHEN** the deleted count is asked
- **THEN** it answers 3 and only the room table is queried for deleted rows

#### Scenario: The probe fails

- **GIVEN** the row probe cannot run
- **WHEN** the deleted listing is asked
- **THEN** every table is read as before

### Requirement: Trash statistics count a window only when the wider one holds rows

`GET /api/deleted/statistics` SHALL count the last seven days only when the
total is above 0, and today only when the last seven days are above 0;
otherwise that number SHALL be 0 without a cross-table walk.

#### Scenario: An empty trash

- **GIVEN** the caller's trash holds no row
- **WHEN** the statistics are asked
- **THEN** all three numbers are 0 and the tables are walked once
