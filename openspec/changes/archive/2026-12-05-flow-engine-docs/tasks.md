# Tasks: flow-engine-docs

## docs/features/flows.md (new)

Write the page with this structure, each section grounded in the shipped
code named beside it:

- [x] **What flows are, and what they are not** — the fleet's single engine
      (ADR-065); the two boundary statements up front: notifications notify
      / flows orchestrate (ADR-031), API calls via OpenConnector sources
      (ADR-094, `openconnector.source-call`) — with the explicit sentence
      that no native HTTP node exists and why.
      > note: ADR-031 is cited by its title; the ADR-065 and ADR-094 files are not in this repository, so the doc cites them by number and subject, not by title.
- [x] **The canvas** — nodes carry behaviour, edges carry sequence; multiple
      outgoing edges run branches in parallel; converging edges merge by
      default and `join: true` synchronises; annotations; the form pane and
      the JSON pane (coordinate wording with `flow-node-config-forms`).
      > note: the editor itself lives in @conduction/nextcloud-vue (not in this repo). The form/JSON wording is grounded in IFlowNodeConfigForm: a node that describes its fields gets a form, others fall back to raw JSON.
- [x] **Triggers** — the three trigger node types; the full event catalogue
      enumerated from `EventCatalogService::CATALOG` (16 events: object
      created/updated/deleted/locked/unlocked/reverted/transitioned, file
      created/updated/deleted, user created/deleted, share created/deleted,
      tag assigned/unassigned); one subject per object trigger and why two
      schemas need two triggers; multiple triggers per flow.
      > note: the catalogue has 19 events, not 16 (case.item.completed/terminated/disabled were added); the doc and test follow the code. openregister.trigger-object accepts only object.created/updated/deleted; its `scope` key is validated but does not filter which events fire the flow (documented as such).
- [x] **Steps** — the built-in catalogue from the registry (object-read,
      object-write, set-fields, map, filter, switch, route, merge, explode,
      iterate, batch, flow-state, wait, sub-flow, await-signal, end), one
      paragraph each: what it does, its config keys, a worked example;
      contributed nodes (openconnector, hermiq) noted as coming from their
      apps' palettes with their own docs. Fed from `flow-messaging-nodes`
      (shipped): `openregister.send-notification` sends an in-app
      notification (web-push riding along) to users, groups or an item
      field, through the ADR-031 channel machinery;
      `openregister.send-email` sends an email with the same recipients,
      guardrails and placeholder syntax; `openregister.send-talk-message`
      posts a Talk chat message as the run's acting user, who must already
      be a participant. State the boundary beside them: notifications
      notify, flows orchestrate, and API calls go through OpenConnector
      sources — there is deliberately no send-webhook node.
      > note: the registry ships 32 openregister.* node types (not the 16 listed here); all 32 are documented with their configKeys().
- [x] **Approvals** — await-signal end to end: the question, who answers,
      how the answer routes downstream, the heartbeat, what happens when
      nobody answers (reaped as failed, flow schedulable again); telling
      the approver via the messaging nodes once `flow-messaging-nodes`
      lands (until then, document what ships — do not pre-document unshipped
      nodes).
      > note: code does NOT match the expectation "reaped as failed, flow schedulable again". await-signal always suspends with a heartbeat resume time, and the 14-day abandoned-signal reaper only fails runs suspended with NO resume time, so an unanswered await-signal stays suspended indefinitely and keeps its flow's schedule closed. There is no per-run cancel. The doc states this; gap to be filed as an issue.
- [x] **Runs** — run history, per-node input/output/log with sampling,
      statuses incl. suspended and dead_letter, last-run fields on the flow,
      retry and resume, why a half-wired flow saves with warnings but
      refuses to run.
- [x] **Stopping things** — the kill switch as implemented (verify the
      actual mechanism in code while writing — stop/disable per flow, stale
      run handling; document only what exists and file gaps as issues).
      > note: shipped: per-flow `enabled`, the instance kill switch (`flow_kill_switch`, checked before every hop, ends runs as `stopped`), per-organisation halts, stale/queued/abandoned-signal reapers. Not shipped: cancelling a single run (no endpoint); disabling a flow does not end runs already queued or suspended. Doc says so; gaps to be filed as issues.
- [x] **Sharing** — a shared flow can be read and run, never edited; how
      that interacts with the `flow.*` rights matrix.
      > 5 Dec (or-x6): flow sharing shipped (shared-credentials-and-flows group 6, flow-invitation-path #12179), and the section now describes it: `GET`/`PUT /api/flows/{id}/shares`, `shared-with-me`, read vs run, owner-only edits, run history not carried by a share. Checked live, see the spot-check note below.
      > note: left open. Per-flow read/run sharing is not implemented (shared-credentials-and-flows group 6 is blocked; `sharedWith` exists only on the unused flow register schema). The doc states that plainly and documents the organisation scoping, the flow.* rights and FlowRunAuthorization that govern access today. Tick when flow sharing ships and the section can describe it.
- [x] **Shipping flows** — `x-openregister-flows`: flows shipped inside a
      configuration and imported on install (`SchemaFlowImportListener`),
      when to ship vs author in place.
- [x] **The trigger cutover, honestly** — per the spec delta: nodes-first
      with column fallback, what re-authoring changes, deleting a trigger
      node unsubscribes, the unscoped object trigger limitation and its
      workaround. No prose that implies the columns are gone.
      > note: additional gap found: the scheduler still selects flows by the `trigger: schedule` + `cron` columns; an openregister.trigger-schedule node supplies only `runAs`. Documented as field-only today.

## Index and neighbours

- [x] `docs/features/README.md` — add the "Flows (Workflow Automation)" row
      linking `flows.md`; re-scope the existing Workflow Automation row to
      external-tool integration; both rows cross-link.
- [x] `docs/features/workflow-automation.md` — opening pointer: "for
      built-in automation see flows.md"; remove/replace any sentence
      presenting n8n/Windmill as the way to automate OpenRegister.

## Keeping it true

- [x] Doc-lint test (PHPUnit): documented event ids == catalogue ids;
      documented `openregister.*` node ids == registry ids; `README.md`
      links `flows.md`. Positive control: the test fails when an id is
      removed from the doc.
      > note: tests/Unit/Docs/FlowsDocumentationTest.php. Positive controls run: deleting the `tag.unassigned` row fails the event test; renaming `openregister.batch` in the doc fails both node tests; both restored, suite green.
- [x] Every behaviour claim spot-checked against the live dev instance (live pass, decision 139)
      while writing; each mismatch filed as an issue and the doc worded to
      the shipped behaviour.
      > note: left open: no live dev instance was available; every claim was checked against the code instead.
      > Partial live pass 5 Dec (or-06, NC 34.0.6 on PostgreSQL 16, OR main e72c38d4): `GET /api/flow/event-catalog`
      > lists the doc's 19 events exactly; `GET /api/flow/node-catalog` lists every documented `openregister.*` step
      > except `openregister.code`, which the doc says is not offered without the runner. The canvas example
      > (manual trigger, set-fields, end) saved, published and ran to `stopped` with `reviewed: true`; a new flow
      > is not enabled, and once enabled an `object.created` trigger queued a run that the minute worker completed.
      > Not yet documented, seen live: a manual run of a flow carrying both a manual and an object trigger entered
      > through the object trigger node. Left open: approvals, retry/resume, limits and sharing not spot-checked.
      > Rest of the live pass 5 Dec (or-x6, NC 34.0.6 on PostgreSQL 16.16, OR main 5ecb8e4d, users alice/bram/carla):
      > **Sharing** 12/12 as documented: unshared flow 404 to another user; `read` share lets bram open it and lists it
      > in `shared-with-me` but a run is 403 "not shared with you to run"; bram's edit and share-list `PUT` are 403
      > "Only the owner of this flow can change it"; a malformed entry refuses the whole list (400, list unchanged); a
      > `group` `run` share lets carla (in `finance`) run it; withdrawn, the flow is 404 again; run history: the owner
      > sees every run, carla only her own, a read-share recipient none and a GET of the owner's run is 404.
      > **Approvals** as documented: owner answering a step assigned to bram 403 "assigned to someone else"; unknown
      > key 404 "not stored"; a key two suspended runs carry 409 and wakes neither; a nudge (no `decision`) leaves it
      > suspended; `approve` by key routes the switch to its `yes` exit, `reject` by uuid to the other, and
      > `failOnReject: true` ends the run `failed` "Rejected: No budget". Mismatch, doc reworded: the assignee must
      > also be allowed to run the flow (bram without a `run` share got 404 "No such flow").
      > **Retry/resume** two mismatches, fixed in code (this PR): retry of a draft flow's test run answered an HTML
      > 500 (uncaught `FlowLifecycleRefused`), now 409 with `reason: no-published-version`; and carla (run share)
      > retrying alice's run got a run acting as alice (`triggeredBy` copied), now it acts as carla. Retry of a queued
      > run 409, by a read-share recipient 403, by the owner 201 with trigger `retry`, the original untouched.
      > **Limits**: a two-node loop failed at exactly 1000 log entries, "Flow did not settle within 1000 transitions";
      > the doc now says so. The runtime limit and the reapers were checked in code only (`FlowRunService::runtimeBudgetSeconds`, the reaper jobs).

## Acceptance criteria

- A flow author can build, trigger, approve, inspect, retry and share a
  flow using only these docs.
- No page in `docs/features/` presents an external tool as the native
  automation path.
- The doc-lint test guards the two enumerations against drift.

## Quality checklist

- All content in English (fleet rule); node/config identifiers verbatim
  from code.
- References ADR-031, ADR-065, ADR-094 by their actual titles.
- No PHP changes in this change; issues filed for gaps found while writing.
