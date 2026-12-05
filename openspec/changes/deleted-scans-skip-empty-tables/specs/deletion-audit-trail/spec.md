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
