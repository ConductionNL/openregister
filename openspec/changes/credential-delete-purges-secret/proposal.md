# Deleting a credential by any route removes its stored secret

## Why
`DELETE /api/credentials/{id}` soft-deletes the `brokeredcredential` object and then removes its stored secret (`CredentialDeletion`). A delete through the generic objects API (`DELETE /api/objects/{register}/{schema}/{id}`) soft-deletes the same object but never touches the credential store. The secret then outlives its credential for the whole retention of the soft-deleted object (730 days). Found by lane iafc-or-hygiene, group D item 4.

## What changes
- A new Integrations listener, `CredentialSecretPurgeListener`, behind the Kernel contract `CredentialSecretPurgeListenerInterface`, runs on every `ObjectDeletedEvent`, soft or permanent. When the deleted object is a `brokeredcredential` it asks the credential store to delete the secret in the credential's own scope (`organisation` when the object says so, else `personal`).
- The store's delete is idempotent, so the controller path removing the secret first is harmless.
- A store failure is logged by uuid and exception class only, and never fails the delete.

## Impact
- Integrations area: the listener, its binding and its registration after webhook delivery in the ordered listener list.
- No schema, route or migration change.
