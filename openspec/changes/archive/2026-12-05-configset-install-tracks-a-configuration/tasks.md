# Tasks: configset-install-tracks-a-configuration

## 1. The engine

- [x] 1.1 `ConfigSetShareableConfigType::deserialise()` creates a Configuration (`sourceType` `store`, named after the bundle) and imports the set into it. Verify: `ConfigSetShareableConfigTypeTest`.

## 2. Consumers

- [x] 2.1 larpinq admin-configuration-store 1.3: `tests/e2e/store.spec.ts` installs a seeded set into one world (live green with this change applied, 30 Nov).
  - 5 Dec (or-x5): green. The larpinq lane ran `tests/e2e/store.spec.ts` live today on Nextcloud 34 + PostgreSQL 16 with OpenRegister main 98f57bc7 (carries #11533): 5 passed, 1 fixme, twice; a store install of a configuration set puts 28 skills in the chosen world and none in the other. Recorded in larpinq admin-configuration-store 1.3, archived in larpinq#1235.
