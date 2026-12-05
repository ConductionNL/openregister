# Tasks: federated-store-api-base

## 1. The engine

- [x] 1.1 `GitHubApiBase` resolves `federated_config_api_base`, falling back to GitHub for an empty or unusable value. Verify: `GitHubApiBaseTest`.
- [x] 1.2 `FederatedConfigService` anonymous discovery and bundle reads, and `GitHubRepoReader` anonymous package reads, use the base; brokered reads do not. Verify: `FederatedConfigDiscoveryOutcomeTest`, `GitHubRepoReaderTest`.

## 2. Consumers

- [ ] 2.1 larpinq admin-configuration-store 1.3: the e2e stack runs a fixture server answering the search and tarball paths, sets the key, and installs a seeded bundle into one world.
  - Blocked: a larpinq e2e (larpinq lane and repository); queued in COORDINATOR-QUEUE.md.
