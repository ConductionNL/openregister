## ADDED Requirements

### Requirement: An object's chunks are keyed by the object's uuid (REQ-006)

The extraction index MUST store, replace and delete an object's chunks by the object's uuid, and the content search
MUST resolve a chunk's owner by that uuid. Two objects in different register/schema tables that share a numeric id
MUST never replace or shadow each other's chunks. File chunks keep their file id.

#### Scenario: Two objects with the same numeric id keep their own chunks
- GIVEN objects A and B in different register/schema tables that share the numeric id 42, both extracted
- WHEN A is extracted again after a change
- THEN only A's chunks are replaced, and B's chunks are unchanged

#### Scenario: Search finds each by its own text
- GIVEN A and B extracted with different words
- WHEN a user who may read both searches for a word only B has
- THEN B is found and A is not

#### Scenario: Existing chunks keep working
- GIVEN chunks extracted before this change
- WHEN the migration has run
- THEN they are keyed the new way and search still finds their objects
