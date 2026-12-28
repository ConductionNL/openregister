## ADDED Requirements

### Requirement: A flow run can declare that its writes suppress events

A flow MUST be able to declare, for every run (`suppressEvents: true` on its trigger step's config) or for one run (`context.suppressEvents: true` when started through `POST /api/flows/{id}/run`), that the object writes of its steps are quiet. The run MUST carry the declaration on its token, so the sub-flow runs it starts and the later slices of a paused run are quiet too. Every object event a quiet write dispatches, also through event deferral, MUST report `isQuiet()` true. Listeners that tell people or other systems (schema notifications, the activity stream, webhooks, object-triggered flows) MUST skip a quiet event; listeners that keep data right (audit trail, search index, caches, metrics, lifecycle records) MUST still handle it.

#### Scenario: A declared flow writes quietly and is still audited
- GIVEN a flow whose trigger step declares `suppressEvents: true`
- WHEN one of its steps creates an object
- THEN the dispatched `ObjectCreatedEvent` reports `isQuiet()` true
- AND an audit trail row is still written

#### Scenario: A quiet run's sub-flow is quiet too
- GIVEN a run started with `context.suppressEvents: true`
- WHEN it starts a sub-flow that writes
- THEN the sub-flow's writes are quiet too

#### Scenario: A flow without the declaration notifies as before
- GIVEN a flow without the declaration
- WHEN it writes
- THEN the events are not quiet and notifications fire as today

#### Scenario: A quiet event sends no schema notification
- GIVEN a quiet `ObjectCreatedEvent` on a schema with an `x-openregister-notifications` rule
- WHEN the notification listener handles it
- THEN no notification is dispatched

#### Scenario: A quiet event reaches no webhook and triggers no flow
- GIVEN a quiet object event
- WHEN the webhook listeners and the flow trigger listener handle it
- THEN no webhook is delivered and no object-triggered flow is queued

#### Scenario: A deferred quiet event stays quiet
- GIVEN event deferral is on (`defer_object_events`)
- WHEN a quiet write's event is deferred
- THEN the job argument carries `quiet` and the re-dispatched event is quiet
