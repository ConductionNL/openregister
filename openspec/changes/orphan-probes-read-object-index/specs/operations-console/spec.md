## ADDED Requirements

### Requirement: The consistency check finds orphaned relations and follows where objects live

The `orphan-relations` and `orphan-follows` probes SHALL count a row as orphaned only when neither `openregister_objects` nor the object index of the magic tables lists its uuid, and SHALL NOT run while the object index backfill is incomplete.

- @e2e exclude {background consistency probe with no screen of its own; the four scenarios are asserted by ConsistencyCheckShippedProbesTest (the object-index subquery on both probes, and no query while the index is incomplete)}

#### Scenario: A relation to a live object is not reported

- **GIVEN** an object stored in a magic table and a relation row whose `target_uuid` is that object
- **WHEN** the consistency check runs the `orphan-relations` probe
- **THEN** the relation is not reported

#### Scenario: A follow on a live object is not reported

- **GIVEN** an object stored in a magic table and a follow row on it in `openregister_watchers`
- **WHEN** the `orphan-follows` probe runs
- **THEN** the follow is not reported

#### Scenario: A row whose object is really gone is still reported

- **GIVEN** a relation row and a follow row whose object exists in no magic table
- **WHEN** both probes run
- **THEN** both rows are reported as orphaned

#### Scenario: The probes do not run on an incomplete object index

- **GIVEN** the object index backfill has not completed
- **WHEN** either probe runs
- **THEN** it reports that it could not run and no rows
