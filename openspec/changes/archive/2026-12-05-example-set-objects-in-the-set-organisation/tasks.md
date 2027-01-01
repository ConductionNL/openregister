# Tasks: example-set-objects-in-the-set-organisation

- [x] 1. `ExampleSetInstaller::setOrganisation()` and `forSetOrganisation()`: a new object is created inside `OrganisationContext::run()` for the set's organisation; test `ExampleSetObjectsInTheSetOrganisationTest` (the fake store records the context of each create).
- [x] 2. Live: remove and install `zuiddrecht` on NC 34.0.6 + MariaDB with dossiq/portaliq development. Before: every case in Default Organisation and Sanne's Mijn zaken lists none of her seeded cases. After: 55 new cases in `zuiddrecht`, Sanne's Mijn zaken lists them, and the install report holds the same eight 'Not written' lines as before (Collectives/Deck/Talk absent and the three that follow from them).
