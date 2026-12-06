# Tasks: credential-outside-vault-reference

## 1. Model

- [x] 1.1 `custody` and `vaultRef` on `brokeredcredential`, and the `outside-vault` kind in `credential-providers.json`; schema version bumped. Verify: `tests/Unit/Settings/CredentialBrokerRegisterTest.php` reads both properties after import.
- [x] 1.2 Mint refuses a secret on an `outside` credential and requires a `vaultRef` whose connection the caller may use. Verify: `CredentialBrokerServiceTest` for both refusals.

## 2. Reader

- [x] 2.1 `OutsideVaultReader` for HashiCorp Vault KV v2 and OpenBao with token and AppRole login, two second timeout, request-scoped cache. Verify: unit test against a fake HTTP client for login, read, a missing key and a 403.
- [x] 2.2 Branch on `custody` in `resolveInjectable()` and the proxy path after both guards; failures set `lastError` to a fixed sentence. Verify: `CredentialBrokerServiceTest` asserts the guards run before the reader and that no secret appears in logs or responses.

## 3. Page, ADR, proof and docs

- [x] 3.1 Credential page shows "held in an outside vault", the path and the last read time. Verify: component test.
  - server half built (26 Nov, build/credential-outside-vault-reference): a read the vault answers stamps `lastReadAt` on the credential (at most once a minute, `OutsideCustody::READ_STAMP_INTERVAL`) and clears the read failure it left in `lastError`; `lastReadAt` is a `brokeredcredential` property (schema 1.6.0), so `GET /api/credentials` lists it beside `custody` and `vaultRef.path`. Tests: `tests/Unit/Service/Credential/OutsideCustodyTest.php`, `CredentialBrokerOutsideVaultTest.php`, `tests/Unit/Settings/CredentialBrokerRegisterTest.php`. Open: the page itself is `CnCredentials` in nextcloud-vue (another repository), which renders "held in an outside vault", the path and this time, with its component test there.
  - page built (5 Dec, or-03): nextcloud-vue#2827 (merged on development). `CnCredentials` keeps `custody`, `vaultRef.path` and `lastReadAt` and shows "Held in an outside vault", "Path: …" and "Last read …" ("Not read yet" before the first read), en and nl. Component test `tests/components/CnCredentials.spec.js` (2 new, red without the change). OpenRegister takes it with the next `@conduction/nextcloud-vue@dev`.
- [x] 3.2 Hydra PR adding the outside-reference paragraph to ADR-064; link it here.
  - https://github.com/ConductionNL/hydra/pull/818 (decision #9; merge queued as MERGE PLEASE for the coordinator, 5 Dec 2026).
- [x] 3.3 Add `tests/e2e/ci/credential-outside-vault.spec.ts` against an OpenBao container in CI: create a connection and an outside credential, call a source through the proxy, and assert the call used the vault's value.
      > 5 Dec 2026 (or-03, TESTING): blocked, needs an OpenBao server; running the downloaded OpenBao binary in this sandbox was refused. Runs where an OpenBao container is available (CI or a rig with docker images allowed).
      > 5 Dec 2026 (or-05, overflow): done. The sandbox runs docker (`dockerd` started by hand). `tests/e2e/ci/outside-vault-rig.sh` starts OpenBao 2.x in dev mode behind TLS on `https://vault.example.com` and an echo for the provider host `https://api.mollie.com`, both on 127.0.0.1 with a self-signed certificate imported into Nextcloud's trust store (the broker only accepts an https origin on 443 with a registrable host name, and a proxied call only goes to the provider's own base URL). The spec creates a token-login `outside-vault` connection and a `mollie` credential with `custody: outside`, calls `POST /api/credentials/{id}/session-request`, and the upstream received `Authorization: Bearer <the vault's value>`; after the value changes in the vault the next call carries the new one; the listing shows `custody`, the path and `lastReadAt` and never the value; an app the credential does not allow gets 403. Live on Nextcloud 35.0.3 + PostgreSQL 16: 2 passed.
- [x] 3.4 Document the setup in `docs/`, including the vault policy the AppRole needs.

Acceptance:
- No outside secret is ever written to Doriath, the Nextcloud vault, the database or a log.
- An app that may not use a credential cannot make the broker read its outside secret.
