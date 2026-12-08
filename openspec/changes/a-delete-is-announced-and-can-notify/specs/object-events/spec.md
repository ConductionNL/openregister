## ADDED Requirements

### Requirement: A delete MUST be announced, soft or permanent

A delete SHALL dispatch `ObjectDeletedEvent` (or `DraftDeletedEvent` for a
draft) once, whether the object is only marked deleted or removed for good.
The event SHALL say which through `isSoft()`. A listener that removes what
belongs to the object (notes, tasks, links, watchers, read state, dedup state,
projections) SHALL act on a permanent delete only, so a restored object keeps
them.

#### Scenario: a normal delete runs the delete listeners
- **GIVEN** an object with a flow trigger on `object.deleted`
- **WHEN** a user deletes it through the API without `permanent`
- **THEN** the row SHALL be marked deleted
- **AND** `ObjectDeletedEvent` SHALL be dispatched with `isSoft()` true
- **AND** the flow SHALL run

#### Scenario: a restored object keeps its notes and watchers
- **GIVEN** an object with notes and watchers
- **WHEN** it is soft-deleted and then restored
- **THEN** its notes and watchers SHALL still be there

#### Scenario: a permanent delete prunes
- **WHEN** an object is deleted permanently
- **THEN** `ObjectDeletedEvent` SHALL be dispatched with `isSoft()` false
- **AND** its notes, watchers and read state SHALL be removed
