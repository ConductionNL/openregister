# Tasks: federated-store-api-base

## 1. The engine

- [x] 1.1 `GitHubApiBase` resolves `federated_config_api_base`, falling back to GitHub for an empty or unusable value. Verify: `GitHubApiBaseTest`.
- [x] 1.2 `FederatedConfigService` anonymous discovery and bundle reads, and `GitHubRepoReader` anonymous package reads, use the base; brokered reads do not. Verify: `FederatedConfigDiscoveryOutcomeTest`, `GitHubRepoReaderTest`.

## 2. Consumers

- [x] 2.1 larpinq admin-configuration-store 1.3: the e2e stack runs a fixture server answering the search and tarball paths, sets the key, and installs a seeded bundle into one world.
  - 5 Dec (or-x5): green. `tests/e2e/_store-fixture.ts` answers the search and tarball paths and is set as `federated_config_api_base`; the larpinq lane ran `tests/e2e/store.spec.ts` live today on Nextcloud 34 + PostgreSQL 16, OpenRegister main: 5 passed, 1 fixme, twice, the seeded bundle lands in one world. Recorded in larpinq admin-configuration-store 1.3, archived in larpinq#1235.
