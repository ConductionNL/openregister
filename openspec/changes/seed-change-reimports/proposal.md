# Proposal: a seed-only change is imported

An app that ships seed data and changes only that seed data, at the same version and with the same `components`, hit the unchanged-configuration skip, so the new seed objects never reached the register.

The definition hash the skip compares now covers `x-openregister.seedData` next to `components`, and the import rules generation is raised so every app imports once more. Nothing else about the skip changes: an unchanged configuration still skips.

Tracking: ConductionNL/openregister#19394.
