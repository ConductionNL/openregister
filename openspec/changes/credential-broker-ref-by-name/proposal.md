# A credential reference may be the credential's name

## Why

Configuration packages name the credentials they use (`credentialRef: "jira-cloud-webhook-secret"`), because a credential's uuid differs per installation. The broker resolved every reference through the object lookup (id, uuid, slug, uri), and the `brokeredcredential` schema generates no slug, so a name was always "credential not found". The live webhook test of 22 Dec 2026 showed it: every signed Jira and Tempo delivery answered 401 until the trigger's `credentialRef` was replaced by the uuid by hand.

## What changes

- The broker resolves a reference that is not a uuid as a credential name: it finds the credentials with exactly that name and keeps the ones the caller is admitted to (the same access guard the call itself runs, for the acting user or organisation; with a session, within the session's organisation).
- Exactly one: the call continues with its uuid. None: the call is refused as before ("credential not found"). More than one: the call is refused, because one name must never silently pick one of two credentials.
- It applies to every broker entry point that takes a reference: brokered requests (also for a background user), `resolveInjectable`, `rewriteInjectable`, `updateInjectableFields`, `resolveInjectableFields` and `verifyHmac`.
- A uuid keeps resolving exactly as before. The secret is still never returned or logged.

## Impact

- No schema change and no migration: names are already stored on every credential.
- Package flows and sources that ship `credentialRef: "<name>"` start working without an installation-specific uuid.
