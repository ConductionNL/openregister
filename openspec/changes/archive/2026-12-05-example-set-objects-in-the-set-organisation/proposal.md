## Why

Decision 25 Nov 2026 (FINISH-ORDER DECISIONS, Ruben): "OR example-set install writes a set's objects under the
organisation whose slug equals the set id." It was not built. `occ openregister:example-set:install zuiddrecht`
creates the organisation `zuiddrecht` (Gemeente Zuiddrecht) from the cast, then writes every object under the
installing caller's active organisation, on occ the Default Organisation. Since portaliq acts for its portal's
organisation (portal-acts-for-its-organisation), the Zuiddrecht portal finds none of Sanne's seeded dossiq cases:
her Mijn zaken shows only what she sent herself. Reproduced on 29 Nov 2026 on NC 34.0.6 + MariaDB (and earlier on
PostgreSQL, COORDINATOR-QUEUE 25 Nov).

## What Changes

- `ExampleSetInstaller::createObject()` runs the store's create inside `OrganisationContext::run()` for the
  organisation whose slug is the set id (from the run's organisation index), so OpenRegister stamps that
  organisation on the new row. Without one the create runs as before.
- Kept objects, changes to objects the set did not create, and every other write are untouched.

## Impact

- Two private methods on the installer; the fake store records the context of each create; one test class
  (`ExampleSetObjectsInTheSetOrganisationTest`).
- A set already installed keeps its rows where they are; remove and install again to move them.
