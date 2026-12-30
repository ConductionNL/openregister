# Proposal: flow runs can suppress events

## Why
A resync or a backfill writes what another system already holds. On cloud a resync of 8,969 Jira cases fires dossiq's `caseAssigned` notification for every case with an assignee (about 3,800 notifications for 8 people), and every GitHub backfill does the same. `lifecycle: import` on the object write keeps lifecycle states but does not stop the events. Ruben decided (28 Dec 2026): "sync and resync may, as a flow, declare whether or not they suppress events; for resync and import it is illogical, but for a regular hourly sync you do want to send a notification for example."

## What changes
- A flow declares `suppressEvents: true` on its trigger step's config; one run declares it with `context.suppressEvents: true` on `POST /api/flows/{id}/run`. The run carries the flag on its token, so its later slices and the sub-flow runs it starts inherit it.
- Every node of such a run executes inside the quiet-write scope (`QuietWrites`). An object event made inside it reports `isQuiet() === true` (`QuietAwareEvent`), also when it is deferred to `DeferredObjectEventJob` (the job argument carries `quiet`).
- Silent on a quiet write: schema notifications (`x-openregister-notifications`), the activity stream, webhooks, and object-triggered flows. Skipping the flow triggers is the guard against echo: a resync cannot send its cases back to Jira or GitHub, also where a trigger's `ignoreWritesFrom` misses a writing flow (`jira-issue-relations`, `github-case-publish` lists none).
- Not suppressed: the audit trail and history, search index, caches, metrics, follows, lifecycle records, and every listener that keeps derived data right. Apps that notify from their own PHP listeners read `isQuiet()` on the event.

## Not in this change
- An object-write step option. The run is the unit that is a resync or not; a per-step option is not needed by any flow today.
- Realtime UI push (GraphQL subscriptions, object write push) keeps running: it refreshes open screens and tells nobody.
