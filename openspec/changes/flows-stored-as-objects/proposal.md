---
kind: code
---

## Why

Flows cannot be shared through object grants, because a flow is not an object. It is a row of
`openregister_flows` (`Db\Flow`), and the grant primitive addresses objects only. So flows keep a
sharing list of their own (`sharedWith`), next to the grants every other object uses.

On 27 Dec 2026 Ruben decided, on openregister#17658, that flows move onto the existing `flow` schema
and the engine reads them as objects. Sharing through grants (#17658) and removing the bespoke lists
(#17660) follow that move.

This reverses a deliberate choice. The archived change `flow-engine-unification` moved flow
definitions off objects onto the native table, to drop the per-app resolver indirection. Its
proposal names the cost: definitions lose per-object RBAC and grants, so the table carries `owner`
and `organisation`, queries are organisation-scoped, and run, update and delete take a per-flow
guard. The move back must keep all three.

## What changes

The move is three stories, each depending on the one before:

1. **Copy (this change's first slice, #19435).** The `flow` schema declares every definition field
   of `Db\Flow`. `occ openregister:flows:to-objects` copies each flow row into a `flow` object with
   the same uuid, owner and organisation. Dry run by default; a second run copies nothing. The table
   stays the store the engine reads.
2. **Read (#19436).** The engine reads flows from the objects, behind the existing lookup
   interfaces, with the trigger index and the read cache kept in step.
3. **Write and retire (#19437).** Every flow write goes to the object; the table is dropped.

## Impact

- `lib/Settings/flow_register.json`: fifteen properties added to `flow`, register version 1.5.0.
- New: `FlowObjectFields`, `FlowObjectCopy`, `FlowsToObjectsCommand` (registered in `appinfo/info.xml`).
- No behaviour of the engine changes in the first slice: nothing reads the objects yet.
