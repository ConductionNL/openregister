# Tasks: configset-install-tracks-a-configuration

## 1. The engine

- [x] 1.1 `ConfigSetShareableConfigType::deserialise()` creates a Configuration (`sourceType` `store`, named after the bundle) and imports the set into it. Verify: `ConfigSetShareableConfigTypeTest`.

## 2. Consumers

- [ ] 2.1 larpinq admin-configuration-store 1.3: `tests/e2e/store.spec.ts` installs a seeded set into one world (live green with this change applied, 30 Nov).
  - Blocked: a larpinq e2e (larpinq lane and repository); queued in COORDINATOR-QUEUE.md.
