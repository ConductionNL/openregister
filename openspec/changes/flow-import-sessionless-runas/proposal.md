# A flow imported without a session cannot run as a named user

## Why

`FlowTriggerValidator` treats a save with no user session as code-initiated and asserts no delegation, by design. For a configuration import with no session (an app's install, `SyncConfigurationsJob` importing a remote bundle) that means a trigger with `runAs: "bob"` is stored without a `runAsDeclaredBy` stamp, and the fire-time check then lets it run as bob without any grant. Reported in #7895; story #17383, split from #17381.

Decided by Ruben on 26 Dec 2026 (option b): such a flow is stored as an unpublished draft with `runAs` kept, and an administrator publishes it through the normal save path, which checks the grant.

## What changes

- New `ImportedDelegationHold` lists the triggers of an imported flow that name a `runAs` other than the importing user and carry no `runAsDeclaredBy` stamp. Without a session there is no importing user, so every trigger naming a user is listed.
- `ConfigurationFlowTransfer` asks it before publishing. A flow with a held trigger is written as a draft and not published; a warning names each held trigger (node id and user). The other components of the import are untouched.

## Out of scope

- Imports with a session: #17381 (the validator refuses a `runAs` the importer holds no grant for, and stamps the importer when they do).
- Refusing an unstamped `runAs` at fire time.
