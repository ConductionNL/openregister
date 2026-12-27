# Tasks

- [x] 1. In `ObjectFileMigration::moveFile()`, before `freeName()`: when the target holds the name, compare size and content hash; on a match, remove the source and count it in a new tally entry
- [x] 2. A share check on the source's file id (through `ObjectFileShareReowner`), so a shared source is never removed
- [x] 3. Show the new count in `ObjectFileMoveCounts::sentence()`
- [x] 4. Unit tests for the scenarios
- [x] 5. Spec delta in an OpenSpec change for the object-file move
