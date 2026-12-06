---
kind: code
---

## Why

The store finds bundles only through GitHub: discovery is a topic search on
api.github.com and a package is read from its tarball there, both hard-coded.
An end-to-end test of a store install (larpinq admin-configuration-store 1.3:
install a seeded bundle into one world) therefore needs a public GitHub
repository carrying the discovery topic, which is an external system a test
stack cannot seed. A GitHub Enterprise host cannot be used either.

## Decision

An administrator can name another API base in the app-config key
`federated_config_api_base` (default `https://api.github.com`, unchanged when
the key is empty). Anonymous discovery and anonymous package and bundle reads
go to that base with the same paths, so a fixture server that answers
`/search/repositories` and `/repos/{owner}/{repo}/tarball/{ref}` stands in for
GitHub. A value that is not an absolute http(s) URL with a host, or that
carries a query, fragment or credentials, is ignored. Brokered reads and every
write (publish) are unchanged: the broker keeps its own host.

The bundle signature check is unchanged, so a bundle from another base is
trusted exactly as much as one from GitHub. Nextcloud's own outbound-request
rules (no local addresses unless `allow_local_remote_servers`) still apply.

Rejected: a local-file store source (a second discovery code path to keep in
step), and a public fixture repository on GitHub (an external system, and not
wanted by the 30 Nov decision).

## What Changes

- `GitHubApiBase` (Service/Config): resolves and validates the base.
- `FederatedConfigService` anonymous reads and `GitHubRepoReader` anonymous reads use it.

## Impact

- Default behaviour unchanged. Reversible: clear the key.
- Unblocks larpinq admin-configuration-store 1.3 (seeded store e2e).
