# Tasks: broker-rewrites-an-injectable-secret-in-place

## 1. Contract and implementation

- [x] 1.0 `OwnerVaultSecretWriter::putForOwner()` on `NextcloudVaultCredentialStore` (design D5). Verify: PHPUnit that a write with no session, and one with another user signed in, both land in the owner's vault and `getForOwner()` reads them back.

- [x] 1.1 `rewriteInjectable()` on `CredentialBrokerInterface` and `CredentialBrokerService`, behind Guard 1 and Guard 2 of `resolveInjectableFor()`, with the proxy, token-set and outside-vault refusals (design D1, D2). Verify: PHPUnit for each refusal.
- [x] 1.2 Write under `CredentialLock`, trimmed, under the stored credential's uuid and scope, a personal secret through `putForOwner()` with the credential's owner (a personal credential without an owner is refused); record the rewrite secret-free (design D3, D4). Verify: a PHPUnit that mints a credential, rewrites its secret and reads it back with `resolveInjectable()` under the same id (this is integriq passwork-source task 1.1's check).

  - Built: `OwnerVaultSecretWriter` (on `NextcloudVaultCredentialStore`), `InjectableSecretWriter` (trim, lock, owner routing) reached through `CredentialOutbound::$secretWriter`, and `rewriteInjectable()` on `CredentialBrokerInterface` / `CredentialBrokerService`. The rewrite is recorded as a secret-free info log line, not a broker call record. Tests: `CredentialBrokerRewriteTest`, `NextcloudVaultCredentialStoreTest`.

## 2. Close out

- [x] 2.1 Tell integriq: tick passwork-source task 1.1 with a link to the merged PR.
  - Done: a hand-off line on the state branch queue names https://github.com/ConductionNL/openregister/pull/15609 for the integriq lane, which ticks passwork-source task 1.1 in integriq.
- [x] 2.2 Archive the change. Verify: `openspec validate broker-rewrites-an-injectable-secret-in-place --strict`.
  - Done: the ADDED requirement is synced into openspec/specs/credential-broker/spec.md and @spec references point at the archive.
