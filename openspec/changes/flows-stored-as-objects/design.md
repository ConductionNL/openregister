# Design: flows stored as objects

## Context

`flow-engine-unification` made `openregister_flows` the single flow store and kept the `flow`
schema only as an import shape. Around 59 classes under `lib/` reach flows through `FlowMapper`
and its role interfaces. Ruben's decision of 27 Dec 2026 moves them back onto objects so the
object primitives (grants, audit trail, archival) apply to flows too.

## Decisions

### D1. Copy first, read second, retire last

A big-bang switch would touch every flow reader in one change. Instead the objects are made to
exist first, with the table still authoritative; the engine then reads objects behind the
interfaces it already uses; only then do writes move and the table go. Each step can ship and be
rolled back alone.

### D2. The object keeps the row's identity

The object takes the row's uuid, so every reference to a flow (runs, versions, links, timers,
triggers) keeps resolving. Owner and organisation are written as the object's own metadata, not as
properties, so the object's RBAC and multitenancy see them.

### D3. What is copied, and what is not

Copied: the definition (see `FlowObjectFields::DEFINITION`), including `sharedWith`, which #17658
turns into grants. Not copied:

- uuid, owner, organisation, created, updated: the object's metadata carries them.
- `sharedUsers`, `sharedGroups`: the entity derives them from `sharedWith` for its query.
- `status`, `statusMessage`, `lastRun*`: the outcome of the last run. They change on every run and
  belong with the runs; #19436 reads them from `openregister_flow_runs`.

An empty retention or audit setting is left out, so it keeps following the administrator setting.

### D4. Keeping what the table guarded

The table design compensated for losing object RBAC with three things. On objects:

- **Owner**: the object's owner is the row's owner (D2).
- **Organisation scoping**: the object's organisation is the row's organisation, so multitenancy
  scopes reads the way the mapper's organisation filter did.
- **Per-flow guard on run, update and delete**: stays in the services that call it today; #19436
  must keep `FlowRunController::retry()` and its siblings behind it (the IDOR of or#2290).

### D5. The copy writes as no one, and never overwrites

The command reads and writes without RBAC or tenant filtering, because it runs for every owner at
once from the command line. Each object is written with `failIfExists`, so a concurrent run or a
flow that already has its object is never overwritten.

## Risks

- **Two stores drift.** Between slice 1 and slice 3 a flow edited in the table is not reflected in
  its object. Slice 2 must either re-run the copy as an upsert or write both; the copy alone is not
  enough once objects are read.
