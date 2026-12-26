# Proposal: the object file move recognises files it already moved

## Why

The upgrade step that moves object files into the `openregister` account (REQ-OFOA-004) gives a file a numeric suffix whenever its name is taken in the target folder. When a run stops part way, the next run finds the files it already moved and moves the copies still left in people's homes next to them as `name (1).ext`. An administrator then sees every such file twice. The story is ConductionNL/openregister#17452; the observation came from ConductionNL/openregister#14848.

## What Changes

- `ObjectFileMigration::moveFile()` checks, before it picks a free name, whether the target folder already holds a file of the same name with the same size and the same SHA-256 content hash. When it does, and the source file's id has no shares, the source is removed and counted under a new tally entry `alreadyMoved`.
- A source that has shares is moved under a free name as before, so its shares move with it and are re-owned. A share check is added to `ObjectFileShareReowner` (`hasShares()`).
- Content that cannot be compared (a read error, a missing hash) counts as different: the source is moved under a free name and never removed.
- The sentence the repair step and `occ openregister:files:move-to-account` print adds the count of files already moved.

## Impact

- `lib/Files/Service/File/ObjectFileMigration.php`, `lib/Files/Service/File/ObjectFileShareReowner.php`, `lib/Files/Repair/ObjectFileMoveCounts.php`.
- The run's tally gains `alreadyMoved`. No API, route, schema or database change.
- Spec: `file-actions` REQ-OFOA-004 is modified: the step deletes no file except an unshared source whose exact copy is already in the target.
