# Proposal: lifecycle-keeping-states-query

## Why
A historic import (the register import with `historic=true`, or an app's own
migration through `LifecycleStatesKeeperInterface::keepingStates()`) keeps each
row's lifecycle state. A consuming app's own create-side listener cannot see
that scope, so it still stamps its default on the create: humaniq stamps every
imported leave request `draft`, which overwrites the state the import carried
(found on a live run of integriq's Jira/Tempo sync, 20 Dec 2026).

## What changes
- A new read-only kernel contract `LifecycleStatesQueryInterface::isKeepingStates(): bool`. It is a separate interface, not a method on `LifecycleStatesKeeperInterface`, because stackiq and decidiq tests implement that one and would break.
  OpenRegister's `LifecycleStatesKeeper` is its only implementer and answers
  from `KeepLifecycleStatesScope::isActive()`.
- It opens nothing and lifts nothing; asking it is never an elevation (ADR-099).
- humaniq's create stamp skips only while it answers true (separate PR in
  humaniq, after this release).

## Impact
Additive kernel contract method. No route, schema or migration change.
