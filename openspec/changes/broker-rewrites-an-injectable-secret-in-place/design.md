# Design: the broker rewrites an inject-only secret in place

## D1: same guards as the read, not the owner-only HTTP rule

`PUT /api/credentials/{id}` is owner-only because a person is changing what the
credential is. An in-place rewrite by an allowed app is the app keeping the credential
it was already allowed to read current; it is admitted by the same Guard 1 (access,
scope-dispatched, sessionless `actingUserId` / `actingOrganisationId`) and Guard 2
(allowed app) as `resolveInjectableFor()`. An app that may read the secret may replace
it with the value the upstream handed back; it may not change name, provider,
allowedApps or scope.

## D2: only inject-only, OpenRegister-held secrets

A proxy credential's secret never leaves OpenRegister, so no app holds a newer value to
write. A token set rotates through `OAuth2RefreshService`. An outside-vault reference is
held elsewhere. All three are refused with `CredentialAccessDeniedException`, the same
refusal `resolveInjectable()` gives for a token set.

## D3: lock, write, release; a failed write keeps the old value

The rewrite takes `CredentialLock::acquire()` for the credential. When another rewrite
holds it, the caller gets a refusal and re-reads with `resolveInjectable()` (integriq's
"re-read" step in passwork-source D3). The store write is a single `put()`; when it
throws, nothing else changed and the caller keeps the old value.

## D4: trimmed like every other write

The secret goes through the same trim as mint and rotate (requirement "A credential
secret is trimmed of surrounding whitespace before storage"); an empty result is refused,
never stored.
