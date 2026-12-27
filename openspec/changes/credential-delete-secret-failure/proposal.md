---
kind: code
---

# Proposal: a credential whose secret cannot be removed says so

Engine finding from the `integrations-as-flow-configuration` local integration (lane iafc-or-hygiene, Group D item 4).

## Problem

`DELETE /api/credentials/{id}` soft-deletes the credential object first and then removes the stored secret from the credential store (Nextcloud vault, Doriath). The object goes first on purpose: a delete the object store refuses keeps both. The second step is not guarded. When the store cannot remove the secret (the Doriath seam is unreachable, the vault throws), the object is already gone, the request ends in an unhandled exception, and the secret stays stored with no live credential pointing at it. Nobody is told which credential it was.

A normal delete is fine: both stores remove the secret, and the 730-day retention keeps only the object's metadata.

## Proposed change

The delete catches a failure of the store. The answer is an HTTP 500 with a message that says the credential was deleted but its stored secret could not be removed, and the credential's id, so an administrator can remove the secret. The order stays: object first, secret second.

## Out of scope

- A sweep that removes secrets whose credential object is gone.
- Restoring a soft-deleted credential (its secret is gone after a normal delete).
