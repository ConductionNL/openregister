# Running plan: integrations as flow configuration (from 21 Dec 2026)

**Goal (Ruben):** Jira (with Tempo) and GitHub sync completely on the local environment, as flows on the flow engine. Every engine finding gets fixed right away, as a generic fix. Keep going until both sync fully.

**Ruben's decisions:**
- Q1: humaniq entries are written as plain OpenRegister objects.
- Q2: the Conduction overlay lives in jira-migration (private).
- Q3: the #16509 methods leave OpenRegister in beta.6.
- Flow steps get sub-steps.
- Fix the page-at-a-time mode.
- Flows are exported and imported through the **UI and API**, not through occ.
- GitHub: the App is the recommended route. A token plus an organisation webhook is the alternative, also as pure configuration.

## Work packages

| WP | What | Repo | Status |
|---|---|---|---|
| WP1a | Dry run that actually reads, object-write options, tombstone reuse, run summary | OR | building |
| WP1b | Nodes (note, follow, aggregate, anti-join), note trigger, ignoreWritesFrom, JSONLogic ops, resolveUser | OR #16587 | MERGED 21 Dec |
| WP2 | Webhook verification profile, verifyHmac; #16509 removed; integriq degrades safely | OR + iq | building |
| WP3 | Source generics (paging, cursor, contracts, pace, probe steps, export with flows) | iq #4987 | MERGED 21 Dec (with #4979) |
| WP4 | uuidFor, convertFormat, mapping functions, content-scrub, contract-merge | iq #4986 | MERGED 21 Dec |
| WP5 | Webhook registration, JWT exchange, provider app registration | iq #4985, #4988, #4989 MERGED 21 Dec |
| WP8 | Visible paging: flow step sub-steps + page-at-a-time (findings 5, 6) | OR + iq | started 21 Dec |
| WP10 | Portable flows: stable identity/slug/configuration membership, import as a new draft, export/import via API + UI (findings 7, 9, 3) + saveObjects semantics and undeclared properties (10, 12) | OR #16598 + iq #5003 | MERGED 21 Dec |
| WP11 | Expressions: structured results, function names with an owner (findings 1, 4) | OR + iq | started 21 Dec |
| WP12 | Separate source config into request and lifecycle settings (finding 15) + field-level broker write for JSON credentials (finding 16) | iq #4990 + OR #16597 | MERGED 21 Dec |
| WP6 | Configuration packages Jira/Tempo + GitHub (App and token), Conduction overlay, repair step, Newman, docs | iq #4995, jira-migration #16, dossiq #10192 | PRs open, HELD until WP7 validates (depend on WP1a/1b/2/10) |
| WP13 | integriq flow-node gaps: cursor advance in flows, per-run variables, source-call paging, explode keepRecord, mapping fail() to contract lastError, content-scrub over lists (findings 18-21, 25, 27) | iq #4998, #5000, #5001, #5002 + OR #16594 | #5000 MERGED; #4998 after #4992 (contains it); #5002 after OR #16592; #5001 after #4995 |
| WP14 | OR engine: join, collect, entity-read, anti-join refuseEmptyRight, fail(), mapping engine traps | OR #16592 (after #16587), #16593 (after WP11 OR PR) | PRs open; check:strict still to run (disk was full) |
| WP15 | OR engine token semantics: OR-merge, multi-exit routing, leftover tokens, parallel-stream run harness (findings 30-34) | OR | queued (starts when OR builders finish, disk) |
| WP16 | OR engine hygiene: list/object form fields, trigger events = catalog, note event payload, FlowExpression via DI + operator registry, shared node helpers, note lookup by metadata, gate-122 on new nodes (findings 35-41, 43-45, 48) | OR | queued (load/disk) |
| WP17 | integriq follow-ups: AppRegistrationCredentials + BrokerWebhookSecrets onto updateInjectableFields; declare `configuration.request` in the source schema (version bump); polls onto entity-read once #16592 is in; webhook.flow via FlowReferenceResolver in #4995 (finding 46) | iq | queued |
| WP18 | New flow screens (boards approved by Ruben 21 Dec, design-system #1587 merged): nc-vue CnFlow* full canvas, step picker click/drag/keyboard, floating panels; OR editor/run pages; integriq flow links | nc-vue + OR + iq | started 21 Dec |
| WP7 | Local integration: all branches on :8080, parity check, real sync of Jira and GitHub, switch-over, delete the old code, normalise sync references (finding 11) | all | STARTED 21 Dec on integration branches (Ruben); tunnel approved for the webhook test only |

## Findings
See ENGINE-FINDINGS.md. Every new finding gets a package or goes into a running one, the same day.

## Merging
Ruben gave merge permission on 21 Dec. I merge each PR with `--admin` once its builder reports local green (diff check plus one check:strict, inherited reds named). integriq #4983 (the plan), #4979, #4987, #4986 and #4988 are merged. After every merge I tell the running builders whose branch depends on it.
