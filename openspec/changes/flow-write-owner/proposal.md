# Proposal: a flow write can set the owner of the record it writes

## Why
A flow's object-write step writes every object as the run identity, and that identity becomes the
owner. For a synchronisation that is wrong: on cloud.conduction.nl the Jira backfill wrote about
9,000 dossiq cases and every one is owned by the sync account, where each belongs to the issue's
behandelaar. `SaveObject` already accepts an explicit owner on create (portal drafts), and nothing
moves the owner of an existing object from a flow.

Tracking story: ConductionNL/openregister#17154. Consumer: ConductionNL/integriq#5263.

## What changes
- `owner` on `openregister.object-write`: a uid or a template resolved per item, or a list of them
  tried in order (the first that names an existing account wins). Only a string or an integer names
  an account, and the owner is stored as the directory spells the uid. A create passes it as the
  explicit owner of the new object. An update, the update half of an upsert, and an upsert
  that finds the object unchanged move the object to it when it names another existing account
  (enabled or disabled), through `ObjectOwnershipService::assign()`.
- A name that is no account, or a template that resolves to nothing: a create falls back to the
  run identity, an update leaves the owner, and the item's `_write` record reports
  `ownerUnresolved`. A resolved owner is reported as `owner` and `ownerChanged`, in a dry run too.
- Refused at save time with `delete` and with `bulk`, and when it is not a non-empty string.

## The guard
ADR-099 forbids impersonation by default, so naming an owner needs a real right, checked twice.

1. **At save time, the author:** a step with `owner` requires the node right
   `flow.node.object-owner` through the existing `IFlowNodeRequiresRight` mechanism. The repair step
   that seeds node rights grants it to administrators, and an administrator can grant it to a group
   in the action rights. Every save path refuses a flow holding such a step for an author without it.
   This stops somebody who may author flows from pointing a step at an administrator's `runAs` and
   having it give records away.
2. **At run time, the run identity, per item:** before anything of an item is written (and in a dry
   run) the step asks `ObjectOwnershipService::mayAssign()`, inside the step's `runAs()`, whether the
   run identity may assign that record: the stored record for an update, or the record about to be
   created (its payload, register, schema and organisation, still unowned, so ownership cannot answer
   yes) for a create.
   A rule that depends on the record's owner or data is therefore decided on the real record. That is the rule an administrator's handover already
   follows: an administrator may, anybody else only where the schema's (or object's) authorization
   declares `assign` and admits them. It is the narrowest existing right that means "may give
   records in this register away", and it is scoped per record, where a node right is instance-wide.
   An item the run identity may not hand over fails with the reason and nothing of it is written.
   Each owner change goes through `assign()`, which checks again against the stored object.

The run identity stays the writer: the create's audit entry and every `ownership_handover` entry
name it. The previous owner is told of a handover, except when the previous owner is the run
identity itself: the node marks such a handover quiet for its caller (`OwnershipHandover::$quietForCaller`),
so a sync account moving its own records does not notify itself thousands of times, while a flow
running as somebody who moves that person's record to a colleague still tells them. The step report
counts the objects that moved under `ownerChanged`, including objects otherwise unchanged.

## Impact
A step without `owner` behaves exactly as before. `ObjectOwnerTransferInterface` gains
`mayAssign()`; OpenRegister is its only implementation.
