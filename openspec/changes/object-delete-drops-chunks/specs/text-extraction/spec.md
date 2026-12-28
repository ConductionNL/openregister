## ADDED Requirements

### Requirement: A deleted object takes its content-search chunks with it

A permanent delete of an object SHALL remove every content-search chunk of that object, matched by the object's uuid and never by a numeric id. Chunks left by earlier deletions SHALL be reported as orphaned by the index reconciliation.

#### Scenario: A deleted object's chunks go with it
@e2e exclude a server-side listener (ObjectChunksPruneListener prunes chunks on a permanent delete) with no screen of its own; asserted by PHPUnit in ObjectChunksPruneListenerTest
- **GIVEN** an object whose text was extracted into chunks
- **WHEN** the object is deleted
- **THEN** its chunks are removed by its uuid, and a search for a word only it held finds nothing

#### Scenario: Another object under the same numeric id keeps its chunks
@e2e exclude a server-side listener that deletes by uuid, never by numeric id, with no screen of its own; asserted by PHPUnit in ObjectChunksPruneListenerTest
- **GIVEN** objects A and B in different register/schema tables that share a numeric id, both extracted
- **WHEN** A is deleted
- **THEN** B's chunks are unchanged

#### Scenario: Chunks left by earlier deletions are found
@e2e exclude a reconciliation probe query (IndexReconciliationProbes::orphanedObjectChunksQuery) with no screen of its own; asserted by PHPUnit in IndexReconciliationTest and IndexReconciliationProbesShapeTest
- **GIVEN** object chunks whose object no longer exists
- **WHEN** the index reconciliation runs
- **THEN** they are reported as orphaned, as orphaned file chunks are today
