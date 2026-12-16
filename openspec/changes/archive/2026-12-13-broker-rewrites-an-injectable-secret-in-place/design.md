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

## D5: a personal secret is written to its owner's vault, not the caller's

Found while starting the build (13 Dec 2026). `NextcloudVaultCredentialStore::put()`
picks the vault from the scope: organisation goes to the system identity, personal goes
to `currentUserId()`, the signed-in user. That is right for the owner's own
`PUT /api/credentials/{id}`, and wrong for this rewrite: a sessionless in-process caller
(a background sync acting for the owner) has no signed-in user, and a caller admitted
through a share runs as the recipient. Either would write the new secret into a vault the
next read never looks in, and the owner's vault would keep the old value.

Reads already solve this: `OwnerVaultSecretReader::getForOwner()` reads a personal secret
from its owner's vault, and `secretOf()` uses it whenever the credential names an owner.
The write gets the same shape: an `OwnerVaultSecretWriter::putForOwner(uuid, secret,
ownerUid)` on the stores that key by user, and `rewriteInjectable()` writes a personal
secret through it with the owner from the credential object. A store keyed by credential
alone (Doriath) keeps the plain `put()`. A personal credential with no owner on record is
refused rather than written to whoever is signed in.
