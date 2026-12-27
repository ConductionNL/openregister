# DSAR Deadline Escalation: paged temporal sweep

## ADDED Requirements

### Requirement: The temporal sweep reads in pages within a page budget and resumes
The temporal re-evaluation sweep SHALL read each schema table in pages of a fixed size, in
primary-key order, so its memory does not grow with the size of the table. One run SHALL read at
most a fixed number of pages over all tables. When a run spends its page budget before the end of
a table, it MUST store the schema and the offset of the first unread row, and the next run MUST
continue from there. A run that reaches the end of the last table MUST clear the stored position.
A stored position that names a schema no longer swept MUST be ignored, and the sweep starts from
the beginning.

#### Scenario: A large register sweeps within the limit

@e2e exclude memory use of a background job is not UI-observable; covered by PHPUnit TemporalSweepPagingTest (ten thousand rows sweep with flat peak memory)

- **GIVEN** a register with 10,000 objects that have temporal calculations
- **WHEN** the sweep runs at 512 MB
- **THEN** it completes, reading in pages, with flat peak memory

#### Scenario: A sweep resumes where it stopped

@e2e exclude the resume position of a background job is not UI-observable; covered by PHPUnit TemporalCalculationSweepServiceTest and TemporalSweepPagingTest

- **GIVEN** a sweep that spent its page budget in the middle of a table
- **WHEN** the next run starts
- **THEN** it continues from the stored schema and row offset
- **AND** it clears the stored position once it has read the last table to its end
