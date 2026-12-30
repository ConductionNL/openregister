# Tasks

- [x] Find in `ExampleSetInstaller` where the prerequisites (mock brp/kvk/bag registers) are written to the set's record before the account refusal check.
- [ ] Move the refusal check first, or make the record transactional. Not done on purpose: the check validates objects against the registers the prerequisites import, and remove needs the record of that import. The listing reads only the set's own data instead (next task), and names what was kept.
- [x] Make the listing's "installed" depend on the set's own data, not on the prerequisites.
- [x] Unit test for the refused case.
