# Tasks

- [x] 1.1 Decide each of the six scenarios: change the spec or build the behaviour (DECIDED by Ruben, 27 Dec 2026: build all five)
- [ ] 1.2 Update `openspec/specs/deletion-audit-trail/spec.md` through this change
- [ ] 1.3 Build what is decided, with unit tests
  - [x] 1.3.1 Government records: refuse an `objectDeleteRetention` under ten years while an archival schema exists (400)
  - [ ] 1.3.2 Purge: write a `system.purge` audit row per purged object
  - [ ] 1.3.3 Erasure: build `gdpr.pseudonymized` for the three erasure scenarios
  - [x] 1.3.4 Hash chain: reword the scenario to the sweep that seals cascade rows
- [ ] 1.4 Link each remaining scenario to its tests
