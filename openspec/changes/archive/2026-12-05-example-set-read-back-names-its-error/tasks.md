# Tasks

- [x] 1. Proposal, design, delta.
- [x] 2. `proven()` reads with `readRow()` and names the read's error.
- [x] 3. Unit test in ExampleSetInstallerTest.
- [x] 4. Read the ministry build's proof with this commit.
  - 5 Dec (or-05, overflow): workspace-demo Image run 47535400975 (DEMO=ministry, 15:31Z) built OpenRegister at 97cb5311, which carries this commit (`proven()` uses `readRow()`). Its proof says "decidiq decision-stage: 5 declared, 5 created, 0 already there, 0 found afterwards" and names the five `dossiq/mvz-nota-wdto-stap-*` stages as "Not on the instance" with no "(the read failed: ...)": the reads did not fail, the rows were really absent. The next ministry builds at the same OpenRegister (run 47537177162 at 15:51Z, run 47549564116 at 17:56Z) report "5 declared, 5 created, 0 already there, 5 found afterwards" and no missing line, so the loss was fixed outside OpenRegister.
