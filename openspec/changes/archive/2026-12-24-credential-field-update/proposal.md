# credential-field-update

## Why

Plan `integrations-as-flow-configuration` (integriq), work package 12, flow engine finding 16.
Some inject-only credentials store a JSON document rather than one value: a provider app
registration (app id, key, installation id), or one webhook secret per event. Completing such a
credential, for example storing the webhook secret a provider issues or the installation id an
app receives after it is installed, means changing one field. The broker only offers
`resolveInjectable` and `rewriteInjectable`, so a caller reads the whole document, changes it and
writes it back. The lock in `rewriteInjectable` covers only the write, so a second writer that
completes another field between that read and write is silently overwritten.

## What changes

- `CredentialBrokerService::updateInjectableFields(InjectableSecretRequest, CredentialFieldChanges)`
  sets and unsets top-level fields of the stored JSON document, behind the same access and
  allowed-app guards as `rewriteInjectable`. It is in process only: not HTTP-routed and not on
  `CredentialBrokerInterface` (callers check `method_exists`).
- `InjectableSecretWriter::updateFields()` reads and writes the document under the
  per-credential lock that `rewriteInjectable` uses, so a field update excludes a concurrent
  field update and a concurrent rewrite. A held lock is waited for once, then refused with the
  retryable `CredentialFieldConflictException`.
- Optimistic concurrency on top: `CredentialFieldChanges::expectedVersion` (the sha256 of the
  document the caller read) is refused when the document changed since. The update returns the
  new version.
- Untouched fields, nested ones included, are written back exactly as read. Nothing stored starts
  an empty document; a stored value that is not a JSON object (a plain API key) is refused.
- One audit line per update: credential, app, acting user, the names of the fields set and
  unset, and the result. Never a value.
- Refused for a proxy credential, an OAuth2 token set, a client secret and an outside-vault
  credential. No provider or credential kind is named beyond those the broker already has.

## Relation to `credential-broker-webhook-verification` (WP2)

WP2 changes the same broker file (adds `verifyHmac`, removes the #16509 facade and possibly the
provider-named kinds). This change adds methods only: `updateInjectableFields` and its private
helper after `rewriteInjectable`, a method on `InjectableSecretWriter`, and three new files. It
calls no method WP2 removes.
