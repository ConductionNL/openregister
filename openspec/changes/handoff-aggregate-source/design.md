# Design: aggregate handoff source

## Dialect

```json
{
  "id": "time-entries-to-invoice",
  "targetSemanticType": "https://openregister.app/ns#Batch",
  "trigger": "manual",
  "aggregate": {
    "select": { "status": "approved", "billed": false },
    "groupBy": ["client", "period"],
    "statusField": "deliveryStatus"
  },
  "mapping": { "minutes": { "from": "minutes" }, "date": { "from": "date" } }
}
```

- `select` is a map of property to value. A member matches when every listed property equals the value (strict comparison after JSON decoding). It is an equality filter on purpose: the object list query already supports it, and a richer query language is not needed for the known consumers.
- `groupBy` is a non-empty list of property names of the source schema. Members with the same values for all of them form one group. A member that lacks a grouping property groups under `null` for it, so it is never silently dropped.
- `statusField` is optional. When set, it must be a property of the source schema.

## Payload

One payload per group:

```json
{
  "group": { "client": "<uuid>", "period": "2026-10" },
  "members": [ { "<mapped fields of member 1>" }, "..." ],
  "memberIds": ["<sorted uuids>"],
  "idempotencyKey": "<sha256 hex>"
}
```

## Idempotency key

`sha256(handoffId + "\n" + join("\n", sort(memberIds)))`. The handoff id is part of it so two handoffs over the same members do not collide; the members are sorted so the order the query returns them in does not matter. Adding or removing one member gives a new key, which is right: it is a different batch.

## Status write-back

`pending` is written to every member before the payload is sent, `synced` when the receiver accepts it and `failed` when it refuses it or is unreachable. A failed group can be sent again and carries the same key. Writing `pending` first means a crash between sending and the write-back leaves the members visibly unfinished instead of looking untouched.

## Decisions

- D-1 Aggregate sits beside `HandoffSourceRef`, not inside it: a single-object handoff keeps its exact code path, so the fourth scenario holds by construction.
- D-2 Grouping and the key are pure functions (`HandoffAggregateGrouper`) with no Nextcloud dependency, so they are unit-tested without a stack.
- D-3 The receiver is the provider of the target kind, as for a single-object handoff. Each group becomes one target object, created through `ObjectService::saveObject` under the caller's create permission on the provider schema. An aggregate targets the kind `https://openregister.app/ns#Batch`, whose contract has the mandatory fields `members` and `idempotencyKey` and the optional fields `group` and `memberIds`, and the provider's `handoffContract` binds them like any other contract field. Before creating, the engine looks for a target object with the same `idempotencyKey`; when one exists the group counts as accepted and no second object is created, so a repeat is harmless on the receiving side too.
- D-4 Orchestration lives in its own service (`HandoffAggregateService`), not in `HandoffService`, which is already at its size limit. It reads the entry, resolves the provider (`HandoffAggregateProvider`: schema, register, binding) through `HandoffBindings`, and checks create permission before anything is read. The outside world reaches the run through one port (`HandoffAggregatePort`: candidates, deliver, saveStatus); `HandoffAggregateProviderPort` implements it on real objects, and a test implements it in memory. `HandoffAggregateRun` groups the candidates and `HandoffAggregateDelivery` delivers one group, so every unit stays within the maintainability limits.
