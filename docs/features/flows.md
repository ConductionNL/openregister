# Flows

## Overview

A flow is a process you draw: boxes for the things that happen, arrows for what
happens next. OpenRegister runs it. A flow can start when an object changes, on
a schedule, or when a person presses Run. It can read and write objects, branch,
wait, ask a person, send a message, and call other flows.

Flows are the one flow engine for every app built on OpenRegister (ADR-065). An
app that needs a process ships a flow; it does not build its own engine.

This page is for flow authors and administrators. Everything on it describes
what the engine does today. Where the engine does less than you might expect,
the page says so.

## What flows are, and what they are not

A flow is stored as a document of **nodes** and **edges**. A node is an action.
An edge says which node runs next. Under the hood the engine turns that
document into a Petri net, which is what lets it run branches side by side and
wait for several branches to finish. You never write the Petri net yourself.

Two boundaries matter before you build anything.

**Notifications notify; flows orchestrate.** "Whenever X happens, tell Y" is a
notification rule. Declare it on the schema with `x-openregister-notifications`
(ADR-031, "Schema-declarative business logic over service classes"). See
[Webhooks & Notifications](webhooks-and-notifications.md). A flow's messaging
steps are for a send at a *point in a process*: "after the manager approved,
tell the applicant". Both go through the same notification machinery, so
templates, rate limits and opt-outs behave the same.

**API calls go through OpenConnector.** A flow calls an external API with the
`openconnector.source-call` step, against a source configured in OpenConnector
(ADR-094). OpenRegister ships no HTTP step, and no webhook-sending step, on
purpose: a source is where the base URL, the credentials and the rate limits are
configured once. A flow that needs an API and has no OpenConnector installed
cannot call it.

What flows are not:

- Not a code runner. Conditions and computed values are JSONLogic expressions.
  There is no JavaScript or PHP step.
- Not the n8n/Windmill integration. That is a separate way to hand work to an
  external tool; see [Workflow Automation](workflow-automation.md).

## The canvas

Open **Flows** in the OpenRegister navigation. A row opens the flow's overview
page (what it does, its versions and its recent runs). **Open in editor** opens
the canvas.

### Nodes carry behaviour, edges carry sequence

Each node has an `id`, a `type` (one of the step ids below) and a `config`
object. Each edge has an `id`, a `from` and a `to`:

```json
{
  "nodes": [
    { "id": "start", "type": "openregister.trigger-manual", "config": {} },
    { "id": "tag", "type": "openregister.set-fields", "config": { "set": { "reviewed": true } } },
    { "id": "done", "type": "openregister.end", "config": {} }
  ],
  "edges": [
    { "id": "e1", "from": "start", "to": "tag" },
    { "id": "e2", "from": "tag", "to": "done" }
  ]
}
```

Data moves through a flow as a list of **items**. Each item has a record
(`json`) and attachments (`binary`). Most steps act once per item, so you do not
draw a loop to process a list.

### Branches

- **Several outgoing edges run in parallel.** An edge from `a` to `b` and an
  edge from `a` to `c` run both `b` and `c`.
- **Choosing one branch** uses exits. A node declares `exits`, each with an
  `id` and optionally a JSONLogic `condition`. Edges name the exit they leave
  from with `fromExit`. Exits are tried in order; the first whose condition
  holds wins. An exit without a condition is the "else". A node that conditions
  any exit must also have an else, or the flow will not save. The reason: a token
  with nowhere to go does not error, the run just stops and looks finished.

```json
{
  "id": "check",
  "type": "openregister.switch",
  "config": {},
  "exits": [
    { "id": "large", "condition": { ">": [{ "var": "json.amount" }, 1000] } },
    { "id": "small" }
  ]
}
```

with edges `{"id": "e3", "from": "check", "fromExit": "large", "to": "approve"}`
and `{"id": "e4", "from": "check", "fromExit": "small", "to": "book"}`.

An expression sees `json` (the current item), `binary`, `itemIndex`,
`itemCount`, `context` (run metadata) and `subject` (the object the run is
about). `{"var": "json.status"}` reads the item's `status`.

### Converging edges: merge by default, join on request

Two edges arriving at one node mean "run when **either** arrives" by default.
To wait for **all** incoming edges, set `"join": true` on the node. Merge is the
default because many flows reach one exit from several mutually exclusive
paths; a join there would wait forever.

### Errors per node

A node may carry `onError`: `stop` (the default) ends the run as `failed`,
`dead_letter` ends it as `dead_letter`, `continue` logs the failure and goes
on, and `branch` sends the failed items down the node's `error` output (see
[The error branch](#the-error-branch)). A policy the engine does not know, a
typo for example, reads as `stop`, so a mistake fails safe.

### Retrying a step

A node may retry itself before its failure counts:

```json
{
  "id": "fetch",
  "type": "openregister.object-read",
  "retry": { "attempts": 2, "delaySeconds": 30, "backoff": "exponential" },
  "onError": "branch"
}
```

- `attempts` is the number of **extra** tries after the first failure. With
  `attempts: 2` the step runs at most three times. The cap is 10.
- `delaySeconds` is the wait before the first extra try. The cap is 3600 (one
  hour).
- `backoff` is `fixed` (the same wait before every try, the default) or
  `exponential` (the wait doubles per try, never above one hour).

A `retry` over a cap, or with a value that is not a whole number, is refused
when the flow is turned into a run, before any step runs, and the message names
the node, the setting and its cap.

A retry does not hold a worker while it waits. The run is suspended until the
delay has passed, the attempt number is kept on the run's resume state, and
the same step runs again with the same items. A restart of the server in
between loses nothing. Only the failure of the **last** try reaches the
`onError` policy.

> **Retry only what is safe to repeat.** A step that already had a side effect
> before it failed, such as a sent mail, a posted message or a call that a
> remote system booked, does it again on every try. Use `retry` for idempotent
> calls (a read, a lookup, a PUT of the same value), or for steps that fail
> before they change anything. For anything else, leave `retry` out and use
> the error branch to decide what happens next.

The run log has one entry per failed try. A try that will be repeated carries
its `attempt` number, the outcome `retrying` and `retryAt`, the moment of the
next try. The entry of the last try carries the outcome `failed`, or
`branched` with `itemsBranched`, the number of items sent down the error
branch.

### The error branch

With `"onError": "branch"`, a step's failure does not end the run. The failed
items leave through the node's `error` output, and the walk goes on along
that edge:

```json
{ "id": "e5", "from": "fetch", "fromExit": "error", "to": "write-note" }
```

Each failed item carries what went wrong in `json.error`:

```json
{ "message": "Object not found", "step": "fetch", "attempt": 3, "at": "2026-11-24T10:15:00+00:00" }
```

A step that handles items one by one sends only the items that failed down the
branch; the others go on along the normal edges. A step that fails as a whole
sends all of its input items.

A node with `branch` and no edge from its `error` output is refused the same
way, before any step runs, naming the node: a branch to nowhere would lose the
failed items without a trace.

### Annotations

Free notes pinned to the canvas are stored as `annotations`, each
`{id, x, y, text}`. The engine ignores them. They are not nodes, so a note can
never become something the run waits on. Any config key starting with `$`
(for example `$why`) is also a note: the engine never reads it.

### The form pane and the JSON pane

A step type can describe its own configuration fields (label, control, help
text). The editor then shows a form. A step type that describes no fields is
edited as raw JSON. The [Steps](#steps) section lists every key each built-in
step reads, so you can fill in the JSON by hand.

### Saving, versions and publishing

Saving checks every step against the steps this instance has, and checks each
step's configuration. A step whose app is enabled but does not provide that
type is refused. A step from an app that is not installed is saved with a
warning.

A flow has versions. A **published** version is what triggers and schedules
run. Its graph is fixed: to change the graph, open a new draft
(`POST /api/flows/{id}/draft`), edit, and publish it
(`POST /api/flows/{id}/publish`). Renaming a flow, editing its description or
switching it off is allowed on a published flow. A test run from the editor may
use the draft.

### Pinning a step's output for a dry run

A dry run performs only side-effect-free steps and describes the rest, so a
step that fetches or writes passes its input on unchanged. To try the steps
after it with realistic data, pin example records on the step in the JSON pane:

```json
{ "id": "fetch", "type": "http", "config": { "url": "https://example.org/api" },
  "pinnedOutput": [ { "status": "open" }, { "status": "closed" } ] }
```

In a dry run, a pinned step is neither performed nor described. Its
configuration is still checked, and its pinned records go on as its output items,
one item per record. The step's report says it used its pinned output.
`pinnedOutput` must be a list of records (objects). Anything else fails the dry
run. A real run ignores pins, so pinned examples never change what a
published flow does.

## Triggers

A trigger is the node where a run begins. A flow may carry several. Five
trigger types ship:

| Step id | Name in the palette | Config keys |
|---|---|---|
| `openregister.trigger-object` | When an object changes | `event`, `register`, `schema`, `scope`, `transition`, `changedFields` |
| `openregister.trigger-schedule` | On a schedule | `cron`, `runAs` |
| `openregister.trigger-manual` | When someone runs it | `next` |
| `openregister.trigger-calendar` | At a date on a record | `register`, `schema`, `dateProperty`, `offset`, `workingCalendar`, `runAs` |
| `openregister.trigger-webhook` | When another system calls | `runAs`, `token`, `rotateSecret` |

**`openregister.trigger-object`** names exactly one `event`, one `register` and
one `schema`. `event` must be `object.created`, `object.updated`,
`object.deleted` or `object.transitioned`; the node refuses the other catalogue
events. Both `register` and `schema` are required: there is no "any".

```json
{ "id": "onCreate", "type": "openregister.trigger-object",
  "config": { "event": "object.created", "register": "zaken", "schema": "melding" } }
```

Why one schema per trigger: objects of two schemas do not have the same fields.
A trigger that took both would hand the next step two shapes under one name.
To react to two schemas, use two trigger nodes and normalise their shapes with a
mapping step where the paths meet.

The optional `scope` names one `property` and one scalar `value`, for example
`{"property": "caseType", "value": "<uuid>"}`. It is validated and shown in the
rule overview. It does **not** filter which events start the flow: a run starts
for every matching object. Put an `openregister.filter` or
`openregister.switch` after the trigger to narrow it.

Two keys **do** decide whether a run starts:

- **`transition`**, with `event: object.transitioned` only. An object of lists:
  `actions` (the lifecycle action names), `from` and `to` (states). A run starts
  only when every list you give contains the transition's own value. An empty
  object, or no `transition` at all, starts on every transition of the schema.
  The run context carries `action`, `from`, `to` and `automatic`.

  ```json
  { "id": "onClosed", "type": "openregister.trigger-object",
    "config": { "event": "object.transitioned", "register": "zaken", "schema": "aanvraag",
                "transition": { "to": ["closed"] } } }
  ```

- **`changedFields`**, with `event: object.updated` only. A list of top-level
  property names. A run starts only when at least one of them has a different
  value after the save than before it. A nested change counts as a change of its
  top-level property. The run context carries the names that changed as
  `changedFields`, so a later step can branch on them too. An update that
  arrives without the previous version starts nothing: nothing proves a watched
  field changed.

  This is also how a flow that writes back onto its own record avoids starting
  itself again: watch the fields it reads, not the fields it writes.

Both keys are refused on any other event, and as an empty list or a list holding
anything but names. Publishing a flow refuses a `changedFields` name that is not
a property of the trigger's schema, because such a trigger would never start.
Renaming a property later is not refused, but when the schema update declares
the rename, the response lists every published trigger that still watches the
old name under `flowWarnings` (flow, step, field and its new name), so the maker
can update the trigger.

**`openregister.trigger-schedule`** carries a five-field `cron` expression and
`runAs`, the user the run acts as. `runAs` is required and must be an existing
account. Nobody is present at 03:00, and the flow's author is not used as a
stand-in. A scheduled run starts with no object; the first step has to fetch
what it works on. See [the cutover](#the-trigger-cutover-honestly) for how the
schedule itself is picked up today.

**`openregister.trigger-manual`** starts the flow on demand. Its only key,
`next`, is a hint shown after the run (an `openregister.end` node can override
it). A flow with a manual trigger says "a person starts this"; a flow with no
trigger at all just looks unfinished.

**`openregister.trigger-calendar`** starts the flow at a moment counted from a
date on each record: a contract's end date minus thirty days, a permit's expiry,
an appointment plus a week. It names the `register` and `schema` whose records
carry the date and the `dateProperty`, which must be a property of that schema
with the format `date` or `date-time`. `offset` is an ISO 8601 duration from that
date, optionally negative (`-P30D`, `P1W`, `P0D` for the date itself). The
optional `workingCalendar` names a calendar by its slug to count the offset in
working time. `runAs` is required and must be an existing account, as for a
scheduled run. The record is the run's subject. Publishing refuses a trigger
that could never fire as written.

**`openregister.trigger-webhook`** starts a run when another system posts a
signed JSON body to the flow's own address. Saving the flow issues the `token`
in that address and a signing secret, both shown once; `rotateSecret` replaces
the secret on the next save. Runs act as `runAs`. Addresses, signing and answers:
[Starting a flow from a date or from another system](../Features/flow-triggers.md).

### The event catalogue

These are the events the engine fires into flows, from
`EventCatalogService::CATALOG`. The builder reads the same list from
`GET /api/flow/event-catalog`.

<!-- flow-event-catalogue:start -->
| Event id | Fires when | Group |
|---|---|---|
| `object.created` | An object is created (old alias `created`) | Object |
| `object.updated` | An object is updated (old alias `updated`) | Object |
| `object.deleted` | An object is deleted (old alias `deleted`) | Object |
| `object.locked` | An object is locked | Object |
| `object.unlocked` | An object is unlocked | Object |
| `object.reverted` | An object is reverted | Object |
| `object.transitioned` | An object changes lifecycle state | Object |
| `object.noteAdded` | A note is added to an object | Object |
| `object.noteEdited` | A note on an object is edited | Object |
| `object.noteDeleted` | A note on an object is deleted | Object |
| `file.created` | A file is created | File |
| `file.updated` | A file is written | File |
| `file.deleted` | A file is deleted | File |
| `user.created` | A user is created | User |
| `user.deleted` | A user is deleted | User |
| `share.created` | A share is created | Share |
| `share.deleted` | A share is deleted | Share |
| `tag.assigned` | A tag is assigned | Tag |
| `tag.unassigned` | A tag is removed | Tag |
| `case.item.completed` | A case plan item is completed | Case |
| `case.item.terminated` | A case plan item is terminated | Case |
| `case.item.disabled` | A case plan item is disabled | Case |
<!-- flow-event-catalogue:end -->

`object.created`, `object.updated`, `object.deleted`, `object.transitioned` and the three
note events can be expressed as an `openregister.trigger-object` node.
The others are reached through the flow's trigger fields (`trigger`,
`triggerRegister`, `triggerSchema`), as described in
[the cutover](#the-trigger-cutover-honestly).

File, user, share and tag events have no OpenRegister object. They match on the
event id alone, so a flow on `file.created` runs for every new file. The
event's details (a file path, a user id) become the run's first item.

## Steps

All built-in steps, by the id you put in `type`. "Keys" lists every top-level
config key the step reads. A key that is not listed is one the step would
ignore, so saving refuses it. Keys starting with `$` are notes and are exempt.

Values in a config can read the item with placeholders: `{{ title }}` reads the
item's `title`. A value that is exactly one placeholder keeps its type, so a
number stays a number.

### Shaping items

**`openregister.set-fields`** (Edit fields). Sets, renames and removes fields on
every item. Keys: `set`, `compute`, `rename`, `remove`, `keepOnlySet`. `set`
takes values (placeholders allowed); `compute` takes JSONLogic expressions.
Order per item: remove, rename, set, compute. `keepOnlySet: true` drops every
field you did not set.

```json
{ "set": { "status": "in-behandeling", "handler": "{{ assignee }}" },
  "remove": ["draftNotes"] }
```

**`openregister.action-inputs`** (Action inputs). No keys. Copies the inputs an
object action was run with onto every item under `inputs`, so later steps read
`{{ inputs.reason }}`. Put it right after the manual trigger of a flow bound to
an action.

**`openregister.explode`** (Explode). Turns a list on the item into one item per
entry. Keys: `path` (required), `as` (default `item`), `keepRecord` (default
true, keeps the rest of the record on each new item, without the exploded list
itself) and `keep` (optional, a list of field paths such as `facts.caseUuid`:
only those fields come along).

```json
{ "path": "findings", "as": "finding" }
```

**`openregister.collect`** (Collect). Gathers the items into one item that holds
them as a list. Keys: `into` (default `items`), `groupBy` (optional: one item
per value of this field, the value under `key`; items without a value are left
out), `cap` (optional, the most records one list may hold), `onCap` (`fail`,
the default, or `truncate`) and `emitEmpty` (also send an item with an empty
list when nothing arrives).

```json
{ "into": "issues", "groupBy": "project.key", "cap": 500, "onCap": "fail" }
```

**`openregister.join`** (Join). Waits for the branches before it and passes
their items on once. A branch a route did not take is not waited for, so the
step after the join runs once. Keys: `key` (optional): records that arrive over
several branches with the same value here become one record, and the later
branch wins a field both set.

**`openregister.entity-read`** (Read entity). Reads the state of an entity that
another app owns, such as an `integriq.source`, onto every item. Apps register
a reader per entity type; a reader never returns secrets. Keys: `entity`
(required, the entity type), `reference` (required, slug or id, placeholders
allowed), `output` (default `entity`) and `onMissing` (`null`, the default,
`fail` or `skip`).

```json
{ "entity": "integriq.source", "reference": "{{ source }}", "output": "source" }
```

**`openregister.filter`** (Filter). Keeps the items whose `condition` holds.
Keys: `condition` (required, a JSONLogic expression, not a constant). Keeping
none is a valid result, not an error.

```json
{ "condition": { "==": [{ "var": "json.status" }, "open"] } }
```

**`openregister.aggregate`** (Aggregate). Groups the items by one or more
fields and reduces each group to one item. Keys: `groupBy` (optional, a list of
field paths; empty means one group of all items) and `reducers` (required, an
object of output field to `{"op": ..., "path": ...}`). `op` is `sum`, `min`,
`max`, `count`, `collect` or `ranges`. `ranges` takes `dateField`, an optional
`valueField` and `gapDays` (default 0), and merges days that lie at most
`gapDays` apart into one range.

```json
{ "groupBy": ["author.accountId", "leaveType"],
  "reducers": { "hours": { "op": "sum", "path": "hours" },
                "periods": { "op": "ranges", "dateField": "day", "gapDays": 3 } } }
```

**`openregister.anti-join`** (Anti-join). Keeps the items of one side that have
no match on the other side, such as records a source no longer has. Both sides
arrive as one list, for example from a merge of two branches. Keys: `sideField`
(optional, the field that names an item's side; empty means the branch it came
from), `rightValue` (required, the side value of the right items; every other
item is on the left), `leftKey` (required), `rightKey` (defaults to `leftKey`),
`emit` (`unmatched`, the default, `matched` or `all`), `matchedField` (with
`all`, the field set to true or false, default `matched`) and
`refuseEmptyRight` (fail the step when no right item arrives, so an empty
source read never marks every left item as missing).

```json
{ "sideField": "side", "rightValue": "source", "leftKey": "externalId", "refuseEmptyRight": true }
```

**`openregister.map`** (Map). Runs every item through a stored mapping. Keys:
`mapping` (required, the mapping reference).

**`openregister.batch`** (Batch items). Splits the items into batches of
`batchSize` (required, 1 or more). Each output item carries its slice under
`items`. Use it before a step that takes a bounded page at a time.

**`openregister.merge`** (Merge). Combines items arriving from several branches.
Keys: `mode` and `key`. `append` (default) keeps all, in order. `mergeByKey`
merges items that share the `key` value; the later branch wins a collision.
`unique` drops later items whose `key` value was already seen. Put
`"join": true` on the merge node when it must wait for every branch.

**`openregister.decision-table`** (Evaluate a decision table). Applies a table of
rules to each item and writes the outcome onto it. Keys: `table` (inline) or
`tableRef` (from the decision-tables register, not both), `inputMapping`,
`outputMapping`, `defaultOutputs` (written when no rule matches; empty fails the
step), `resultKey` (where to record which rules matched).

**`openregister.flow-state`** (Flow state). Remembers values between runs of the
same flow. Keys: `operation`, `key`, `as`, `default`, `value`, `from`, `record`,
`slots`, `capacity`, `leaseSeconds`, `holder`, `slot`. Operations: `get` reads
`key` into the item under `as` (falling back to `default`); `set` writes `value`,
or the item field named by `from`; `forget` removes `key`; `claim` takes a free
slot from the pool named `slots` (needs `capacity`) and puts it on the item as
`slot`; `release` gives it back. `GET /api/flow/{flowId}/state` shows what a
flow holds.

```json
{ "operation": "set", "key": "lastSyncedAt", "from": "updated" }
```

**`openregister.code`** (Run code). Runs authored JavaScript on the items. The
code never runs inside Nextcloud: the step sends it, the items and its limits
to the `flow-code-runner` ExApp and takes the items it returns. Keys: `source`
(required), `language` (only `javascript`), `mode` (`perItem`, the default, or
`allItems`), `timeoutMs` (default 5000), `memoryMb` (default 64), `egress` (a
list of public host names the code may call; none by default). A limit above
the instance's ceiling (`flow_code_max_timeout_ms`, default 30000;
`flow_code_max_memory_mb`, default 256) is refused. Without the runner the step
is not offered, and a flow that holds one is refused at save, publish and run.
A failing run fails the step, so its `onError` decides. In `perItem` mode each
output keeps its input's place, so provenance survives the step.

The refusal without the runner names it: the preflight reports the step as one
that "cannot run on this instance" because it needs the `flow-code-runner` ExApp,
rather than as a config it cannot read. Install the runner as an ExApp through
AppAPI and enable it (the runner and its install steps are in
`exapps/flow-code-runner/`); the step appears in the palette once its health check
answers. Pin the published image by its digest: runner 1.0.0 is
`ghcr.io/conductionnl/flow-code-runner:1.0.0@sha256:c73680922452ace32caa1f4c1c717c68ef2a388c8c82a30539afc11daa6f4dc3`. The step's run record keeps what ran: the `source` and its SHA-256
`sourceHash`, the mode, the runner's duration and item counts, and the runner's
log lines (also when the run failed), beside the items in and out every step
records.

Adding or changing a code step needs the `flow.code` right, which is seeded to
administrators only; grant it to a group under Admin settings, Action rights. A
maker without it gets a 403 naming `flow.code` on every save path, and an
existing flow that holds a code step cannot be edited by them either.

### Branching and ending

**`openregister.switch`** (Switch). No keys. Passes its items through unchanged;
the branch is chosen by the node's `exits` (see [Branches](#branches)). Any node
can have exits; the switch is the visible place to draw them from.

**`openregister.route`** (Route items). Sends each item down its own branch.
Keys: `rules` (required, each with a `condition` and an `output`) and `default`.
Each item goes to the first rule it matches, or to `default`. An item matching
nothing with no `default` is dropped.

```json
{ "rules": [ { "condition": { ">": [{ "var": "json.score" }, 7] }, "output": "high" } ],
  "default": "low" }
```

**`openregister.end`** (End). Ends the run on purpose. Keys: `error`, `message`,
`next`. Without `error` the run ends as `stopped`. With `"error": true` it ends
as `failed` with `message`. `next` overrides the manual trigger's hint for runs
that end here.

### Waiting

**`openregister.wait`** (Wait). Pauses the run, then carries on. Keys: `for` (a
duration such as `2 hours`; a bare number is seconds) or `until` (a moment).
The run is stored as `suspended` and a background job wakes it.

**`openregister.await-signal`** (Wait for an answer). Pauses until someone
or something answers. See [Approvals](#approvals). Keys: `question` (required),
`assignee`, `signalKey`, `heartbeatMinutes`, `failOnReject`, `correlationKey`.

### Repeating and calling other flows

**`openregister.iterate`** (Repeat until done). Runs a chain of steps once per
batch until the source produces nothing. Keys: `source` (a step, with a `type`),
`body` (a list of steps, each with a `type`), `maxIterations` (default 100),
`onLimit` (`fail`, the default, or `stop`). The iteration number is in
`context.iteration`, which is how a source asks for the next page.

**`openregister.sub-flow`** (Run a flow). Runs another flow as one step. Keys:
`flow` or `flowId`, `wait`, `fanOut`. With `wait` (the default) the child runs
now with this step's items and its output comes back. With `"wait": false` the
child is queued and this flow carries on. With `"fanOut": true` the child runs
once per item; one failing child fails the step. A flow that would call itself,
directly or round a cycle, is refused.

### Objects

Object steps act **as the run's acting user**, with that user's permissions. A
run with no resolvable user reads and writes nothing, and says why.

**`openregister.object-read`** (Read objects). Finds objects and puts them on
the item. Keys: `register`, `schema`, `filters`, `fanOut`, `limit` (default 100),
`output` (default `objects`). By default the matches land as one list under
`output`. With `"fanOut": true` the step emits one item per object, so the
next steps act on each one. A filter whose placeholder renders empty fails the
step instead of asking a wider question.

```json
{ "register": "zaken", "schema": "lock", "filters": { "status": "stale" }, "fanOut": true }
```

**`openregister.audit-trail`** (Read audit trail). Puts an object's audit
trail, or one entry of it, on each item. Keys: `object` (required, the object's
uuid; placeholders allowed), `entry` (one audit-trail entry id), `output`
(default `auditTrail`). The object is first read with the run's acting
identity, so a run that may not read the object cannot read its history. An
object or entry that does not resolve fails the step.

```json
{ "object": "{{ uuid }}", "output": "history" }
```

**`openregister.extend-input`** (Extend references). Replaces the object
references in chosen fields of each item with the objects they name. Keys:
`properties` (required, a list or comma-separated text of fields; dots reach
nested fields). A field holding a uuid, an id or a URL ending in one becomes the
object; a field holding a list of them becomes the list of objects. A field that
is absent, empty or already holds an object is left alone. The objects are read
with the run's acting identity, and a reference that does not resolve fails the
step rather than leaving the raw reference in place.

```json
{ "properties": ["owner", "case.documents"] }
```

**`openregister.object-write`** (Write an object). Creates, updates, upserts or
deletes one object per item. Keys: `register`, `schema`, `operation`, `fields`,
`payloadFrom`, `match`, `replace`, `bulk`, `skipWhen`, `output`,
`confirmDelete`, `permanent`, `maxWrites`, `onConflict`, `onMissing`,
`onNoMatch`, `subjectRole`, `owner`. `operation` is `create`, `update`, `upsert` or
`delete`; the last three need a `match`. Updates patch: a field you do not map
is left alone, unless you set `"replace": true`. A delete needs a `match` that
finds exactly one object and `"confirmDelete": true`, and is a soft delete
unless `"permanent": true`. `bulk: true` writes a whole page in one call
(create and upsert only).

`owner` names who owns the written object: a uid or a template such as
`"{{ case.behandelaar }}"`, or a list of them tried in order, where the first
that names an existing account wins (`["{{ case.behandelaar }}",
"{{ case.melder }}"]`). The account may be disabled; the owner is stored as the
directory spells the uid. A new object is created with that owner, and an
existing object moves to it, also when nothing else on it changed. When no
candidate names an account, the owner stays as it is (on a new object, the run
identity) and the item's `_write` reports `ownerUnresolved`; a resolved one
reports `owner` and `ownerChanged`, in a dry run too, and the step report counts
the objects that moved under `ownerChanged`. The run identity still writes the
object. Before anything of an item is written, the step asks whether the run
identity may assign that record (the stored one, or the one it is about to
create): as an administrator, or where the record's authorization grants it
`assign`. If not, the item fails with the reason and nothing of it is written.
An owner change is an `ownership_handover` entry in the object's audit trail,
and the previous owner is notified unless that is the run identity itself.
`owner` cannot be combined with `delete` or `bulk`.

```json
{ "register": "zaken", "schema": "melding", "operation": "update",
  "match": { "uuid": "{{ uuid }}" }, "fields": { "status": "afgehandeld" } }
```

**`openregister.object-note`** (Add a note). Writes a note on the object of
each item. Keys: `uuid`, `message`, `visibility`, `externalId`, `dedupe`,
`author`, plus the sync keys `sourceSystem`, `sourceUrl`, `sourceVersion`,
`metadata`, `createdAt`, `authorName`, `unknownAuthor`, `sourceVisibility`,
`visibilityMap`, `adopt`, `adoptAuthor`, `sync`, `deleted` and `failFast` ([Synced notes](synced-notes.md)).
Each item leaves with `_note: {outcome, noteId}`; a note that cannot be written
fails its item, not the run, unless `failFast` is set.

**`openregister.object-follow`** (Follow an object). Makes a user follow the
object of each item, so they hear about its changes. Keys: `uuid` (optional, the
object; empty means the item's own object), `userId` (required, the account
that follows; placeholders such as `{{ watcher }}` are allowed) and `notify`
(optional, true or false; unset keeps the default or an existing follow's
choice). The step needs the right to update the object, and the follower must
be an enabled account that may read it. Each item leaves with
`_follow.outcome`: `followed`, `present` (an existing follow is kept) or
`refused` with a reason. A refused follower does not fail the run.

**`openregister.transition`** (Lifecycle transition). Moves the object through a
declared lifecycle transition, with the same guards and audit as a direct move.
Keys: `action` (the transition), `data`, `object` (another object than the
item's). A refused move fails the step.

**`openregister.link-object`** (Create or link an object). Keys: `register`,
`schema`, `data`, `relation`, `handoff`. With `register`, `schema` and `data` it
creates a related object and, when `relation` names a property, writes the new
uuid into it. With `handoff` it runs the schema's declared hand-off to another
app. If that app is not installed the step fails.

**`openregister.lock-object`** (Lock an object). Holds the object for this run.
Keys: `uuid` (default: the item's object), `duration` (default one hour),
`waitSeconds` (how long to keep retrying while another run holds it, default one
hour), `process`, `subjectRole`. A held lock parks the run and retries; when the
wait runs out the step fails. It never breaks someone else's lock.

**`openregister.write-file`** (Write a file). Saves content from each item as
a file on an object; a file with the same name is replaced. Keys: `fileName`
(placeholders allowed; any folder part is dropped), `content` (a template such as
`{{ document.data }}`, default the item's `content` field), `encoding` (`text` or
`base64`), `uuid` (default: the item's object, as for tag-object), `share`. The
step acts as `runAs`, else whoever triggered the run, and needs the right to
update the object. Like every upload, the bytes are scanned by files_antivirus
first and the verdict is stored on the file; without a working scanner nothing
is written. Each item gets `writtenFile: {id, name}`. A missing object, an empty
name or content, invalid base64, a missing right, a refused scan or a refused
write fails the step; all items are checked before the first file is written.

```json
{ "fileName": "receipt-{{ order }}.pdf", "content": "{{ pdf }}", "encoding": "base64" }
```

**`openregister.tag-object`** (Tag an object). Adds or removes a Nextcloud
tag on each item's object. Keys: `operation` (`add` or `remove`), `tag`
(placeholders allowed), `color` (set on a tag it creates, or on an existing tag
without one), `uuid` (default: the item's object), `createIfMissing`. The step
acts as `runAs`, else whoever triggered the run, and the object must be one that
identity may update; otherwise the step fails. Adding a tag the object already
has, or removing one it lacks, changes nothing, so a flow triggered on a tag
event does not start again because of its own step.

```json
{ "operation": "add", "tag": "urgent", "color": "#d10000" }
```

Which object: a configured `uuid` (a template such as `{{ lead }}`), else the
item's own `uuid`, else the `@self.id` of the item when the item is an object
itself, as an object trigger hands it.

A sales manager labels every large lead. The flow starts on a lead being
created, keeps the leads whose `value` is above 10000, and tags them:

```json
{
  "nodes": [
    { "id": "created", "type": "openregister.trigger-object",
      "config": { "event": "object.created", "register": "sales", "schema": "lead" } },
    { "id": "large", "type": "openregister.filter",
      "config": { "condition": { ">": [{ "var": "json.value" }, 10000] } } },
    { "id": "tag", "type": "openregister.tag-object",
      "config": { "operation": "add", "tag": "Large deal", "color": "d94c3d" } },
    { "id": "end", "type": "openregister.end" }
  ],
  "edges": [
    { "id": "a", "from": "created", "to": "large" },
    { "id": "b", "from": "large", "to": "tag" },
    { "id": "c", "from": "tag", "to": "end" }
  ]
}
```

A lead of 25000 gets the tag "Large deal" in red; a lead of 4000 gets nothing.
`GET /api/objects/{register}/{schema}/{id}/tags` lists it. The step's form in
the flow editor:

![The "Tag an object" step's form: action, tag, colour, object and the create switch](flow-tag-object-step-form.png)

**`openregister.object-note`** (Add a note). Writes a note on the object of each
item and needs the right to update it. Keys: `uuid` (empty means the item's object),
`message`, `visibility`, `externalId`, `dedupe` (`externalId` or `message` skips a
note already there) and `author` (file the note under another account; only when
the run acts as an administrator). Each item leaves with `_note.outcome` `created`
or `present`.

**`openregister.object-follow`** (Follow an object). Makes a user follow the object
of each item. Keys: `uuid` (empty means the item's object), `userId` (can use item
fields such as `{{watcher}}`) and `notify`. The run needs the right to update the
object, and the follower must be an enabled account that may read it; otherwise the
item leaves with `_follow.outcome: refused` and the reason, not an error. An
existing follow is kept (`present`).

**`openregister.unlock-object`** (Unlock an object). Keys: `uuid`. Releases a
lock this run holds. Optional: a run releases all its locks when it ends,
however it ends. This step only releases sooner.

**`openregister.harvest-source`** (Harvest a source). Keys: `sourceId`. Runs the
source's harvest pipeline once under a per-source lock and emits the run summary
as its one item. A disabled source, a type with no registered fetcher and a
source without a mapping fail the run (`source-disabled`, `fetcher-missing`,
`mapping-missing`); a run that finds the lock held is skipped (`already-running`).
A source with a schedule and an account gets a flow with this step written for
it; see [Add a harvest protocol from your app](../development/harvest-protocols.md).

**`openregister.case-open`** (Open a case). Keys: `definition` (the case plan),
`uuid`. Starts a case plan on the object. If it already has one, the item says
so (`case.opened: false`) and the flow carries on.

**`openregister.case-advance`** (Advance a case). Keys: `item`, `to`, `reason`,
`uuid`. Moves one plan item (a stage, task or milestone) to a new state. A move
the plan does not allow fails the step.

### People

**`openregister.user-task`** (Ask a person or group). Creates a task for a
person, a group or an agent, and waits for the answer. The task sits in the
task inbox (**Tasks**, `/api/flow-tasks`), where it can be claimed, delegated,
completed or cancelled. Main keys: `title`, `description`, `assignee`,
`candidates`, `outcomes`, `outcomeKey` (default `task`), `dueAt`, `expiresAt`,
`failOnReject`. The full list also covers routing (`candidateUsers`,
`candidateGroups`, `candidateRole`, `routingStrategy`, `routingFallback`,
`performerType`, `prompt`, `priority`), timers (`sla`, `calendar`, `ladder`,
`escalationRules`, `onTimeout`, `onExpiry`), `onReject`, `heartbeatMinutes`,
`advance`, `attachTo`, `purpose`, `legalEffect` and the form keys `formKind`,
`formSchema`, `formAction`, `formFields`, `formId`, `formRequireChecklist`.

**`openregister.portal-task`** (Ask a party outside the organisation). Asks the
applicant or another party on the case, through the portal, and waits for an
answer or upload. Keys: `title`, `description`, `partyRole`, `uploadRequired`,
`uploadMaxFiles`, `uploadAcceptedTypes`, `uploadMaxSizeMb`, `outcomeKey`,
`reasonField`, `dueAt`, `expiresAt`, `onTimeout`, `onReject`,
`heartbeatMinutes`, `advance`.

### Messaging

Notifications notify; flows orchestrate. Use these steps for a send at a point
in the process. For "whenever X happens, tell Y", use a schema notification
rule instead ([Webhooks & Notifications](webhooks-and-notifications.md)). For an
external API, use `openconnector.source-call`: there is deliberately no
send-webhook step.

All three go through the same notification machinery as a schema rule
(ADR-031): the same recipient resolution, `{{ field }}` placeholders, rate
limits and switches. They pass their items through unchanged. A send that fails
fails the step, so a completed run never hides an undelivered message. A
recipient list that resolves to more people than the configured bound is
refused before anything is sent.

**`openregister.send-notification`** (Send a notification). An in-app Nextcloud
notification; web push rides along under the normal rules. Keys: `recipients`
(required: user ids, group ids, or an item field such as `{{ assignee }}`;
groups are expanded), `title`, `message` (required).

```json
{ "recipients": ["{{ assignee }}"], "title": "New report",
  "message": "Report {{ title }} is waiting for you." }
```

**`openregister.send-email`** (Send an email). Keys: `recipients` (required),
`subject`, `body` (required), `externalRecipients`, `messageCategory`.
Recipients take the same forms, plus email addresses when
`externalRecipients` allows them: `none` refuses addresses, `object` mails only
addresses on the item, `any` mails every valid address. `messageCategory`
decides whether an opt-out applies; empty means service mail.

**`openregister.send-talk-message`** (Send a Talk message). Keys:
`conversation` (required, a token or an item field), `message` (required). The
message is posted as the run's acting user, who must already be a participant.
The step never adds anyone to a conversation; "not a participant" fails it.

**`openregister.survey-invite`** (Invite to a survey). Sends one survey
invitation per item, after an optional `delay` that suspends the run as the
Wait step does. Keys: `register`, `survey`, `respondent` (required),
`subject` (the item's own object when empty), `expiresIn` (default 30 days),
`delay`. The outcome is put on the item under `surveyInvitation`, with the
answering `url` for a sent invitation, so a following
`openregister.send-email` step can mail the link. An invitation refused by the
fatigue limit is recorded as blocked rather than sent.

### Calling an MCP tool

`openregister.mcp-client` calls one tool on an external MCP server for every
item, so any MCP server can act in a flow without a connector of its own.

| Setting | What it does |
| --- | --- |
| `serverUrl` | The address of the MCP server. Required. |
| `toolName` | The tool to call. Required. May use `{{ field }}` from the item. |
| `arguments` | The tool's arguments as a JSON object. Values may use `{{ field }}` from the item. |
| `credentialId` | The id of a stored credential that signs in to the server. Empty for a server that needs no sign-in. The flow names the credential, never its value. |
| `resultKey` | The field on the item that receives the answer. Defaults to `mcp`. |
| `continueOnToolError` | Keep the item going when the tool itself reports an error. |

The answer lands on the item under `resultKey`: the tool's `content`, its
`structuredContent`, `isError`, and `text` (the text parts joined). A tool that
reports an error fails the item unless `continueOnToolError` is set. A server
that cannot be reached or refuses the call always fails the item, so the step's
error setting decides what happens next.

### Steps that need a right

Some steps reach people or remove data, so putting one in a flow is a right of
its own, separate from the right to create or change flows:

| Right | Needed by |
| --- | --- |
| `flow.node.send-email` | `openregister.send-email` |
| `flow.node.send-notification` | `openregister.send-notification` |
| `flow.node.send-talk-message` | `openregister.send-talk-message` |
| `flow.node.object-delete` | `openregister.object-write` with `delete` |
| `flow.node.object-owner` | `openregister.object-write` with `owner` |

Administrators always hold every right. Anyone else needs the right through a
group. Without it, the step is marked `locked` for them in the node catalogue
(`GET /api/flow/node-catalog`) that the editor reads. Every save path refuses a
flow that holds a step they may not place: create, update, publish, draft,
adopt and BPMN import. The refusal is a 403 that names the step type and the
right. The check covers the new document and the stored one, so a flow that
already holds the step cannot be changed by someone without the right either.

**Granting a right.** Administrators set the rights in **Administration
settings → Open Register → Action rights**, grouped as Flows, Flow steps,
Objects and Other. Each right shows what it allows and which step types need
it, with a group picker. "Every signed-in user" is the open grant, and a right
with no group chosen is held by administrators alone. The same matrix is served
by `GET` and `PUT /api/settings/action-rights` (administrators only), with
`groups` keyed by right. A `PUT` changes only the rights it names, and an
unknown right is refused with a 400 that names it. `nodeRights` in the same
body lets an administrator move a step type onto another right, or lift its
requirement with `null`. The administrator's map wins over what the step
declares: an entry for `openregister.object-write` replaces both
`flow.node.object-delete` and `flow.node.object-owner` for every such step. `GET /api/permissions` publishes the rights with their step types
under `actions`, so other apps can read who may do what.

![The Action rights section of the Open Register admin settings](../screenshots/openregister-action-rights.png)

**On upgrade.** A repair step (`InitializeFlowNodeRights`) adds every declared
step right that is missing from the matrix as `["admin"]`, and leaves every
entry that already exists as it is. A customised `flow.create`, for example,
keeps its groups. After the upgrade, only administrators can put these steps
into a flow until an administrator grants them to a group. Flows that already
hold such a step keep running. Changing one needs the right.

### Steps from other apps

Other apps add steps to the palette through the same registration event
OpenRegister uses. `openconnector.source-call` comes from OpenConnector and
`hermiq.agent-step` from Hermiq; their documentation lives with those apps. A
flow naming a step from an app that is not installed still saves (with a
warning) and becomes runnable when the app is enabled.

## Approvals

`openregister.await-signal` pauses a run until an answer arrives. Use it for a
system that calls back, or for a simple yes/no. For a person who has to be
found, told and able to delegate, use `openregister.user-task`; for a party
outside the organisation, `openregister.portal-task`.

**1. Ask.** The step needs a `question`. `assignee` records who should answer
(a user or group id).

```json
{ "id": "approval", "type": "openregister.await-signal",
  "config": { "question": "Approve the grant for {{ applicant }}?", "assignee": "managers" } }
```

**2. Tell the person.** The await step itself sends nothing. Put a
`openregister.send-notification` or `openregister.send-email` step before it to
tell the approver, with a link to the case.

**3. Answer.** The answer is a POST to the run:

```bash
curl -u manager:pass -X POST -H 'Content-Type: application/json' \
  https://your-instance/index.php/apps/openregister/api/flow-runs/<run uuid>/resume \
  -d '{"decision": "approve", "reason": "Budget available"}'
```

When the step declares a `correlationKey` such as `grant:{{ uuid }}`, a caller
can answer by key instead of run id:
`POST /api/flow-run-signals/{key}`. No match gives 404; more than one match gives
409 and wakes nothing.

Who may answer: when the step recorded an `assignee`, only that user (or a
member of that group) may answer. A step with no `assignee` can be answered by
anyone who may resume the run. Whoever answers must also be allowed to run the
flow: its owner, someone it is shared with to `run`, or an administrator. An
assignee without that share gets "no such flow", so share the flow with the
approver (or their group) to run before you assign them.

A POST without a `decision` is a nudge, not an answer: the step goes back to
waiting. That makes a double click harmless.

**4. Route on the answer.** The whole payload is written onto every item under
`signalKey` (default `signal`). Branch on it with exits:

```json
{ "id": "decide", "type": "openregister.switch", "config": {},
  "exits": [
    { "id": "yes", "condition": { "==": [{ "var": "json.signal.decision" }, "approve"] } },
    { "id": "no" }
  ] }
```

A rejection (`reject` or `rejected`) is not a failure by default; route on it.
Set `"failOnReject": true` to end the run as `failed` instead.

**The heartbeat.** While waiting, the step wakes every `heartbeatMinutes`
(default 15, minimum 5) and checks for an answer. An answer wakes the run on the
next worker pass either way; the heartbeat is a safety net for a lost wake-up.

**When nobody answers.** The run stays `suspended` and keeps checking. It is not
failed automatically: the engine's 14-day reaper only fails runs suspended
*without* a wake-up time, and every built-in waiting step, this one included,
always sets one. While the run waits, a scheduled flow does not start a new run
(the scheduler skips a flow whose previous run is still active). There is no
per-step timeout on `openregister.await-signal` and no endpoint to cancel one
run. To end it, answer it (for example with `"decision": "reject"`). For
deadlines and escalation, use `openregister.user-task`, which has `dueAt`,
`expiresAt` and the business timers.

## Runs

Every run is stored. **Flows → a flow → its overview** lists recent runs; a run
opens its detail page. The API is `GET /api/flow-runs` (filter by `flowId`,
`status`, `since`), `GET /api/flow-runs/{uuid}`, `GET /api/flow-runs/active`
and `GET /api/flow-runs/summary`.

You see the runs you started, plus every run of the flows you own.

### Statuses

| Status | Meaning |
|---|---|
| `queued` | Waiting for the background worker |
| `running` | A worker is executing it now |
| `suspended` | Paused mid-graph: a wait, an answer, a task or a lock |
| `awaiting_consent` | Waiting for a person to allow the delegation the run needs |
| `completed` | Reached its end |
| `stopped` | Ended on purpose: an end step, or the kill switch |
| `failed` | A step failed (with `onError: stop`), or the run was reaped or expired |
| `dead_letter` | A step failed and its `onError` was `dead_letter` |

`completed`, `stopped`, `failed` and `dead_letter` are final. The others are
"active".

### What a run records

Per step, the run log records the number of items in and out, a sample of the
first 5 input and output items, and up to 50 log lines the step wrote (each up
to 500 characters). The sample is small on purpose: it shows the shape, not the
data. Run history is kept for the period an administrator sets (**Keep run
history for (days)** in the flow settings); a flow can set its own
`retentionDays`.

The flow itself carries the last finished run: `lastRunUuid`,
`lastRunStatus`, `lastRunMessage` and `lastRunAt` (empty means it never ran).
`status` and `statusMessage` hold the engine's verdict on the flow, for example
why it cannot run.

### Retry and resume

- **Retry** (`POST /api/flow-runs/{uuid}/retry`) works on a finished run only. It
  queues a **new** run for the same flow and subject, from the start, with
  trigger `retry`. The old run is left as it was. Steps that already wrote or
  sent will do so again. A retry is a real run, so a flow with no published
  version refuses it (409 with the reason), even when the original was a test
  run of the draft.
- **Resume** (`POST /api/flow-runs/{uuid}/resume`) works on a `suspended` run
  only. It delivers an answer (see [Approvals](#approvals)) and the worker
  continues from where the run paused.

Both are allowed to whoever may run the flow: its owner, someone it is shared
with to `run`, and administrators. A retry acts as the person who retries it,
not as whoever started the original run.

### Limits

A run may take `limits.maxRuntimeMinutes` (or the instance setting, default 60)
of worker time before it is stopped at the next step; 0 means no limit. A run
fires at most 1000 steps; one that reaches the cap, for example a loop with no
way out, fails with "Flow did not settle within 1000 transitions". A run left in `running` by a worker that died is
failed by the reaper, not restarted, because restarting would repeat its side
effects. A run still `queued` after 24 hours is expired as `failed`.

### Quiet runs: a resync that tells no one

A resync or a backfill rewrites objects that already exist elsewhere. Without
care, every write announces itself: a resync of thousands of cases would send a
notification for each assignee, fire every webhook and could echo each change
back to the system it came from. A flow can declare that its writes are quiet:

- for every run, with `"suppressEvents": true` on its trigger step's config;
- for one run, with `"context": {"suppressEvents": true}` on `POST /api/flows/{id}/run`.

The run carries the declaration on its token, so the sub-flows it starts and the
later slices of a paused run are quiet too. A regular hourly sync usually leaves
it off, so people still hear about what changed.

While a step of a quiet run executes, every object event it causes is marked
quiet (`isQuiet()`), also when the event is deferred to a background job.

| Skipped for a quiet write | Still runs |
|---|---|
| schema notifications (`x-openregister-notifications`) | audit trail |
| the activity stream | search index and caches |
| webhooks | metrics and follows |
| flows triggered by object events | lifecycle records and listeners that derive data |

### Why a half-wired flow saves but will not run

A node with no outgoing edge, that is not an end node and is not marked
`"exit": true`, is a dead end: the run would stop there and report
`completed`. Saving such a flow is allowed, because a flow is half-wired while
you build it; saving warns. **Running** it is refused, naming the nodes, on
every path: the Run button, triggers, schedules and sub-flow calls.

## Stopping things

What exists today:

- **Switch one flow off.** Set `enabled` to false. Triggers and the scheduler
  no longer start it. Runs already queued or suspended are not ended by this.
- **The kill switch (whole instance).** An administrator turns on
  **Kill switch: stop all flow execution now** in the flow settings (app
  config `flow_kill_switch`). Every run, on every flow, ends as `stopped` at its next
  step, and the run log names the check that stopped it. It is checked before every
  step, so a run that resumes after a wait is caught too. Nothing can exempt a
  flow from it. Turn it off to let new runs through; stopped runs stay stopped
  (retry them if needed).
- **A halt for one organisation.** An administrator can halt one app's steps
  for one organisation (`POST /api/organisations/{uuid}/halts`, with an app and
  an optional step-id prefix). Steps it covers are refused for that
  organisation's runs. Remove it with
  `DELETE /api/organisation-halts/{id}`.
- **An end step.** `openregister.end` stops a run on purpose.
- **Stale runs.** The background worker fails runs stuck in `running` (after 15
  minutes by default, never sooner than the runtime a run is allowed), expires
  runs `queued` for over 24 hours, and fails runs suspended with no wake-up time
  after 14 days.

What does not exist:

- There is no endpoint or button to cancel one run. Use the kill switch, wait
  for the reaper, or answer the step the run waits on.
- A flow cannot be deleted while one of its runs is unfinished.

## Sharing

What governs access to a flow:

- Every flow belongs to one **organisation**. You only see and open flows of
  your active organisation. A share never crosses it.
- **Rights.** Five named rights, each seeded for all signed-in users and
  narrowable by an administrator: `flow.read` (list and open flows),
  `flow.create`, `flow.update` (edit your own flows, adopt one nobody owns,
  dry-run), `flow.delete`, and `flow.run` (may start flows at all).
- **Who sees and runs a flow.** Its owner, whoever it is shared with, and
  administrators. Anybody else gets "no such flow". A flow nobody owns yet is
  visible to everyone who may adopt it (`flow.update`), and runs for nobody
  until somebody adopts it.
- **A share grants read or run, never edit.** Only the owner (or an
  administrator) changes the flow, its share list, or deletes it.
- **Whose rights a run uses.** A run you start acts as you. A triggered run acts
  as the user whose action caused the event. A scheduled run acts as the
  trigger's `runAs`. When none of these names anyone, the run is refused: the
  flow's owner is never used as a stand-in.
- **Run history** is visible to whoever started the run and to the flow's owner.
  A share does not carry it: a recipient sees only the runs they started,
  because a run log records the data the flow touched.

### Sharing a flow

The owner manages the list with `GET` and `PUT /api/flows/{id}/shares`. A `PUT`
replaces the whole list, so revoking is a `PUT` without that person:

```json
{ "sharedWith": [
  { "type": "user",  "id": "bram",    "permission": "read" },
  { "type": "group", "id": "finance", "permission": "run" }
] }
```

- `read` lets the recipient see the flow. `run` lets them start it as well.
- `group` `authenticated` means everyone in the organisation.
- A malformed entry refuses the whole list (400) rather than storing a shorter one.
- `GET /api/flows/shared-with-me` lists the flows others shared with you.

Flows that existed before sharing was added were shared with exactly the
groups that could read (`flow.read`) and run (`flow.update`) them before, so
nobody lost a flow. On an instance with the seeded rights that is
`authenticated` with `run`; the owner can narrow it.

### Whose credentials a run uses

`credentialIdentity` on a flow decides whose credentials its steps resolve
through the credential broker:

- `runner` (the default): the user the run acts as. A recipient who runs your
  flow uses their own credentials, and the step fails when they hold none.
- `owner`: the flow **lends its owner's credentials**. A colleague you shared
  the flow with to run can then make calls signed with your credential. That is
  a delegation of your authority, so only you, the owner, can switch it on.
  Not a recipient, and not an administrator.

It grants use, never sight: steps get the owner's user id and go through the
broker, which returns no secret on its routed path. Every run records the
identity it resolved as (`credentialIdentity` on the run), separately from who
triggered it (`triggeredBy`) and whom it acts as (`runAs`), so a call made with
a lent credential stays attributable. A step reads it from the run context key
`credentialIdentity` and passes it to the broker as `actingUserId`; a request
cannot set it.

Copying flows to another organisation or instance does exist, as part of a
configuration set. An installed flow arrives disabled and owned by the person
who installed it.

## Shipping flows

An app ships a flow inside its register configuration, on a schema, under
`x-openregister-flows`:

```json
{
  "slug": "melding",
  "configuration": {
    "x-openregister-flows": [
      {
        "name": "Notify the team about a new report",
        "description": "Tells the intake group when a report arrives.",
        "trigger": "object.created",
        "triggerRegister": "zaken",
        "nodes": [ ... ],
        "edges": [ ... ]
      }
    ]
  }
}
```

The keys read are `name` (required), `app`, `description`, `trigger`,
`triggerRegister`, `cron`, `executionMode`, `nodes`, `edges` and `limits`. The
declaring schema becomes the flow's trigger schema.

What happens (`SchemaFlowImportListener`, on every schema save and configuration
import):

- A new declaration becomes a flow that is **disabled and has no owner**, with
  version 1 published. Nothing runs yet. Someone adopts it
  (`POST /api/flows/{id}/adopt`, which makes the caller the owner) and switches
  it on. Adopting is the moment a person takes responsibility for it.
- A later import **updates** that same flow (matched on app, name and schema)
  instead of adding a copy. It never re-enables a flow an administrator switched
  off and never changes its owner. A changed graph is published as the next
  version when the rules allow; otherwise the previous version keeps running and
  a warning is logged.
- A broken declaration is logged and skipped. It does not stop the schema from
  saving or its other flows from importing.

When to ship and when to author in place: ship a flow when the process belongs
to the app and every installation should have it, so it is versioned with the
app. Author in the editor when the process is local to one organisation.

## The trigger cutover, honestly

Triggers used to be four fields on the flow: `trigger`, `triggerRegister`,
`triggerSchema` and `cron`. They hold exactly one trigger. Trigger **nodes**
replace them, but the fields have not gone away. Both are live, with one rule
deciding which wins.

**Which regime a flow is in.** For object events:

- A flow whose **published** version has at least one complete
  `openregister.trigger-object` node is *converted*. It fires from its nodes
  alone. Its trigger fields are ignored for every event.
- A flow with no such node is *unconverted*. It fires from its trigger fields,
  as before, provided it has a published version, is enabled and has an owner.

So look at the published graph: an `openregister.trigger-object` node with
`event`, `register` and `schema` filled in means nodes; anything else means the
fields.

**What re-authoring changes.** Adding an object trigger node and publishing
switches the flow to nodes. From then on:

- deleting a trigger node really unsubscribes the flow from that event;
- several trigger nodes give several entry points;
- the old trigger fields no longer fire anything, so a flow that also relied on
  a field-based event (for example `file.created`, which has no node form) stops
  firing on it. Keep such a flow unconverted, or split it.

Deleting the **last** object trigger node turns the flow back into an
unconverted one, and its trigger fields apply again if they are still set.

**What is still field-only:**

- Every catalogue event except `object.created`, `object.updated` and
  `object.deleted`.
- The schedule. The scheduler picks flows whose `trigger` is `schedule` and
  whose `cron` is set. An `openregister.trigger-schedule` node supplies `runAs`
  (whose rights the run uses); it does not put the flow on the schedule by
  itself. A scheduled flow needs both today.
- An unscoped object trigger. Empty `triggerRegister` and `triggerSchema` mean
  "any register, any schema". A node cannot say that, on purpose. Such a flow
  keeps its fields until it is scoped. The workaround is one
  `openregister.trigger-object` node per register and schema pair it really
  needs, with a mapping step if the shapes differ.

The fallback to the fields is the deprecation path, not a second permanent
model. Flows still on it are the ones to re-author.

## Related Features

- [Put a task on a record](record-tasks.md): the record page's Tasks tab over
  the same task inbox
- [Workflow Automation](workflow-automation.md): handing work to external tools
  (n8n, Windmill), schema hooks and declarative lifecycles
- [Object Actions](object-actions.md): verbs a schema declares that run a
  transition, a stored flow or inline flow steps, listed per object
- [Webhooks & Notifications](webhooks-and-notifications.md): notification rules,
  the "whenever X, tell Y" side of the boundary
- [Event-Driven Architecture](event-driven-architecture.md): the events the
  trigger catalogue is built on
- [Object Storage & Lifecycle](object-storage.md): locks and lifecycle
  transitions used by the object steps
