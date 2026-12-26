## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates

A template MAY set `logReads: true`. Each render of such a template writes one `read` entry to the audit trail per object it counted, attributed to the user who rendered it, at the time of the render, naming the template. The entries are written in bulk. A template without the option writes no read entries.

#### Scenario: Reads are logged
- **GIVEN** a template with read logging on
- **WHEN** a user renders it
- **THEN** one read entry per counted object is written to the audit trail with the user, the template and the time

#### Scenario: Off by default
- **GIVEN** a template without the option
- **WHEN** it renders
- **THEN** no read entries are written

#### Scenario: One entry per object per render
- **GIVEN** a template with read logging on whose two sections count the same object
- **WHEN** it renders
- **THEN** that object has one read entry for the render
