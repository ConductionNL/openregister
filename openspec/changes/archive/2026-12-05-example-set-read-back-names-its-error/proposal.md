# An example set's read-back names why an object could not be read

## Why
The ministry demo's image build stops at the example set's proof: "Not on the instance: decidiq
decision-stage dossiq/mvz-nota-wdto-stap-1" (workspace-demo runs 47490074091, 47492801768), while
the same run says "5 created". The proof reads each object back with `ExampleSetStore::row()`,
which returns null both when the row is absent and when the read throws, so the report cannot
tell a lost object from a read that failed, and the cause stays hidden.

## What changes
- `ExampleSetInstaller::proven()` reads back with `readRow()` and, when the read failed, appends
  the read's error to the missing line: `<type> <name> (the read failed: <error>)`.
- A row that is simply not there reads as before. Exit codes do not change.
