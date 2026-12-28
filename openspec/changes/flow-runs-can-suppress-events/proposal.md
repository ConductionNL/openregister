# Flow runs can declare that their writes suppress events

Tracking story: ConductionNL/openregister#20690

## Why

A resync or a backfill through a flow rewrites thousands of objects that already exist elsewhere. `lifecycle: import` on an object-write keeps lifecycle states, but every write still dispatches `ObjectCreatedEvent` or `ObjectUpdatedEvent` to the notification dispatcher, the activity stream, the webhooks and the object-triggered flows. A resync of 8,969 Jira cases fired dossiq's `caseAssigned` notification for about 3,800 cases, for eight people, and could echo back to the source system.

Ruben decided on 28 Dec 2026 that sync and resync may, as a flow, declare whether they suppress events: a resync or an import should not notify, a regular hourly sync usually should.

## What changes

- A flow declares `suppressEvents: true` on its trigger step's config, for every run; a single run declares it with `context.suppressEvents: true` on `POST /api/flows/{id}/run`. The run carries the flag on its token, so sub-flow runs and later slices of a paused run inherit it.
- While a step of such a run executes, its object writes are quiet: the gate that dispatches object events (`ObjectEventGate`) stamps every created, updated, deleted and draft event with `isQuiet() === true`, also when the event is deferred to `DeferredObjectEventJob`.
- The listeners that tell people or other systems skip a quiet event: schema notifications (`x-openregister-notifications`), the activity stream, both webhook listeners and the flow object-trigger listener.
- Everything that keeps data right still handles it: audit trail, search index, caches, metrics, follows, lifecycle records, and app listeners that derive data.

## Impact

- New: `OCA\OpenRegister\Event\QuietWrite` (trait on the object events), `OCA\OpenRegister\Service\Object\QuietWriteScope`.
- Changed: `ObjectEventGate`, the flow step dispatcher and run token, `DeferredObjectEventJob`, the four listener families above.
- No stored data changes; a flow without the declaration behaves exactly as today.
