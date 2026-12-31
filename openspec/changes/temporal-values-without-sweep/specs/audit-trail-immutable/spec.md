# Audit trail: reads a calculation makes for itself

## ADDED Requirements

### Requirement: A read made to compute a value is not a user-facing read
Reads that OpenRegister makes to compute a value SHALL NOT write a `read` audit entry: resolving a calculation's `@ref` and `@aggregate` references (on any save, by any saver), rematerialising calculations, refreshing calculations that read a changed object, and firing a calculation moment. These reads SHALL use the per-call opt-out of `find()` (`audit: false`). The save, rematerialisation or moment that caused them keeps its own audit entry. A user's read of the same object through the API SHALL still be logged as a `read`.

#### Scenario: saving a case does not log reads of its case type
@e2e exclude a backend side effect with no screen of its own; asserted by PHPUnit ReferenceResolverTest
- **GIVEN** audit trails are enabled and a case schema whose calculations read `@ref.caseType` and `@ref.statusType`
- **WHEN** a user saves a case
- **THEN** the audit trail holds the case's `update` entry and no `read` entry for the case type or the status type

#### Scenario: a user's read is still logged
@e2e exclude a backend side effect with no screen of its own; asserted by PHPUnit ReadHistoryServiceTest
- **GIVEN** audit trails are enabled
- **WHEN** a user opens the case type through `GET /api/objects/{register}/{schema}/{id}`
- **THEN** the audit trail holds a `read` entry for that user and the case type
