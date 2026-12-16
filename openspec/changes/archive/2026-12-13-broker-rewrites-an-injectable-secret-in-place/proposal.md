# Proposal: the broker rewrites an inject-only secret in place

## Why

integriq's `passwork-source` change (integriq `openspec/changes/passwork-source`, task 1.1)
needs a session-style credential that refreshes itself: Passwork answers a call with
"token expired", integriq refreshes once, and the new access and refresh token must be
written over the SAME credential id, because every source points at that id.

OpenRegister can do this today only for OAuth2 token sets
(`OAuth2RefreshService::persist()`, used by `OAuth2ConnectionWriter::store()` on a
re-authorisation). For any other credential the only in-place write is the owner's
`PUT /api/credentials/{id}`, which needs the owner's HTTP session. The broker contract
(`CredentialBrokerInterface`) has `mintCredential`, `request`, `resolveInjectable`,
`providerOf` and `forget`, but no write to an existing credential. A trusted in-process
caller (a background sync, a source call without the owner's session) therefore cannot
keep a rotating secret current without minting a new credential and re-pointing every
source, which is exactly what passwork-source design D3 rules out.

## What changes

- `CredentialBrokerInterface` gains `rewriteInjectable(InjectableSecretRequest $request,
  #[\SensitiveParameter] string $secret): void`: the same two guards as
  `resolveInjectableFor()` (access, allowed app), then the same refusals (a proxy or
  token-set credential is not rewritten this way, an outside-vault credential is not
  OpenRegister's to write), then a trimmed `CredentialStore::put()` under the stored
  credential's uuid and scope.
- The write runs under the existing per-credential `CredentialLock`, so two callers that
  refresh at once do not both write; the loser re-reads.
- The broker records the rewrite like a brokered call (secret-free).
- No new HTTP route: like `resolveInjectable()`, it is reachable only from in-process code.

## Impact

- Unblocks integriq passwork-source task 1.1 (and through it 3.1).
- No schema change, no migration. Existing callers are untouched.
- Dependent apps: none change; the method is additive on the interface.
