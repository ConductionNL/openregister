# Tasks

- [x] 1. Tests first: the example-set party fake's `find` refuses as an anonymous occ read (fails: "no object ... to put the party on"); PartyRoleServiceTest: the trusted import finds a party the caller could not read; a fake store keeping a moment in UTC and '' as null (fails: two lost paths).
- [x] 2. PartyService::findUnscoped; ExampleSetParties::write and PartyRoleService::importParty use it; addParty unchanged.
- [x] 3. ExampleSetProof: '' stored as null is the same; ExampleSetChanges::lost and revert use the proof.
- [x] 4. EXSET-LAND re-installs the Zuiddrecht set on :8080 after merge.
  - 5 Dec 2026 (or-x2): re-installed on a fresh Nextcloud 34 + PostgreSQL 16 sandbox with OpenRegister main cf695e99 (only OpenRegister enabled): `occ openregister:example-set:install zuiddrecht --password-from-env` exit 0, every declared account, group and object found afterwards (brp 14, kvk 7 + 7, data-subject-requests 1, public-space 13), "Every declared account, group and object is on this instance." A second run with `--refresh` exit 0: 0 created, all already there, nothing lost. The party paths (task 2) run only when the apps that declare parties are enabled; they are pinned by the unit tests of tasks 1 to 3.
