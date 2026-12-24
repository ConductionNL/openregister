> **LOCAL, NOT A POOL LANE (Ruben 21 Dec): built on the laptop with sub-agents. No cloud worker leases this.**
# Lane integriq-jira-sync-on-flows-1221: the Jira and Tempo sync runs as integriq synchronisations and flows

Ruben, 21 Dec 2026: the Jira/Tempo sync must be traceable in integriq itself. Today it is not. Rebuild it on integriq's synchronisations and flows (his choice, over "add tracing to the job" and "run as is, rebuild later"). The cloud migration of Jira waits for this lane.

Repository: ConductionNL/integriq, base `main`, several small PRs. Model: opus.

## The rule this lane enforces (Ruben, 21 Dec: "base it on integriq" never meant custom code in integriq)
**No Jira- or Tempo-specific PHP may remain in integriq.** Jira and Tempo become a **configuration package**: sources, synchronisations, mappings and flows as register.d / configuration JSON, importable and exportable with `integriq:config:import` / `config:export`. The code that is left must be generic, named by what it does, and usable for any issue tracker or time tracker.
- ADR-022 (apps consume OpenRegister abstractions): OpenRegister already has the flow engine, the expressions and the audit trail. Use them; don't run a parallel engine in a background job.
- ADR-031 (schema-declarative business logic) and Ruben, 10 Oct, dec 182 (procedures are configuration, code is generic, named by what it does).
- A missing generic capability (e.g. "Atlassian Document Format to markdown" as a format converter, deterministic UUIDv5 ids from a template, paging by `nextPageToken`, webhook registration on a source) is built as a generic mapping step, node or source feature, with its own spec and tests. If something truly can't be generic, it needs an ADR exception in integriq's own ADR that names the hard requirement. A `QUESTION` to Ruben comes first.

 (read it before you design)
- integriq main has the sync as hand-written PHP: `lib/BackgroundJob/JiraTempoSyncJob.php`, `JiraReconcileJob.php` and about 60 services in `lib/Service/JiraTempoSync/`. They cover issues, comments, results, watchers, worklogs, leave, CRM (pipelinq), strippenkaarten (shillinq), webhooks and the "removed in Jira" reconcile.
- Settings are one JSON app-config value, `jira_tempo_sync` (`SyncSettings.php`), not integriq configuration objects.
- What you can follow today:
  - The HTTP calls go through the `jira-cloud` and `tempo-cloud` sources and the call engine, so they show in the call log.
  - A run logs one line of counts (`jira-tempo-sync.run`, info level).
- What you cannot follow:
  - which Jira issue became which case;
  - when an object last synced, or why it failed;
  - any of it in the integriq UI.
- The original lane prompt (`integriq-jira-tempo-sync-1220.md`, item 3) asked for **synchronisations**. The lane built a job instead. This lane closes that gap.
- The mappers are correct and proven. Treat them as the **specification** of what the configuration must produce, not as code to keep: `JiraIssueCaseMapper`, `TempoWorklogMapper`, `TempoLeaveMapper`, `Crm*Payload`, `StrippenkaartMapper`, `JiraIds` (UUIDv5 identical to the Python importer) and the `Scrub` rules. This lane changes how they are run, not what they produce.

## Goal
Every kind becomes an integriq Synchronisation over the `jira-cloud` or `tempo-cloud` source, visible and runnable from the integriq UI. The kinds are issues → dossiq cases, comments → notes, worklogs → humaniq time entries, leave → leave requests, CRM → pipelinq, and strippenkaarten → shillinq.
- **Every source object gets a synchronisation contract.** Jira key or Tempo worklog id → target object uuid, with the last sync time, its hash and the last error. An admin can then open an issue key and see its case, or open a case and see its Jira origin.
- **Every run is a synchronisation log** with created, updated, unchanged, failed, restricted and unmappable counts, plus the failures per object, readable in the UI. The run is not a log line.
- **The steps run as an OpenRegister flow graph.** Read what is there first: `occ integriq:synchronization-to-flow`, `integriq:flow:steps-to-graph`, and OpenRegister's `lib/Service/Flow/` (FlowEngine, nodes Router, Filter and SetFields, `FlowExpression`, flow runs). Where a mapping can't be expressed with existing nodes and mappings, add a generic node or mapping step (see the rule above). Never a Jira-named class.
- **Configuration lives in integriq configuration objects** (sources, synchronisations, mappings, flows), so a config export carries the whole sync. `jira_tempo_sync` keeps only what has no other place, or migrates into those objects with a repair step.
- **Webhooks feed the same synchronisations.** The Jira and Tempo receivers (`JiraWebhookReceiver`, Tempo subscriptions, `verifyWebhookSignature` through the OpenRegister contract) trigger the synchronisation for the one object. They don't take a separate code path. The background job keeps only the reconcile and backfill trigger.
- **The dry run is a property of the synchronisation run** (integriq's existing test or dry-run mode, if it has one). It writes no objects and no contracts, and still shows the counts and per-object outcomes.

## Parity gate (the lane is not done without it)
Run the old job and the new synchronisations in dry-run against the same Jira and Tempo, on a local stack with the recorded fixtures (Newman). The counts per kind must be identical. Then real-run the new path twice: the second run is all unchanged.

Laptop reference dry run, 21 Dec 06:51Z, old job, backfill from 2026-08-24:
- Jira issues: read 445, created 89, updated 356, results 255, notes 927.
- Tempo worklogs: read 3,210, created 2,294, updated 466, unchanged 407; leave created 7, updated 4.
- CRM: read 79; leads 31 created, 33 updated; tickets 1 created, 4 updated, 1 unchanged; SLA 1 kept; scrub findings 41.

Once parity holds, delete the old job and every Jira- or Tempo-specific class (no dead code). The PR lists, for each deleted service, the configuration or generic step that replaced it. Check before handing back: `grep -rliE 'jira|tempo' lib/` leaves only generic code and comments that name Jira as an example.

## Also fix (found in the laptop dry run, 21 Dec)
1. **The connection test ignores `probeEndpoint`.** `integriq:source:test tempo-cloud` without `--endpoint` calls the root and gets a 404. The Test connection button does the same thing, so Tempo looks broken while `/work-attributes` answers 200. Use `configuration.probeEndpoint` and `probeExpect` when no endpoint is given.
2. **The shipped `jira-cloud` source has no credential link.** It lacks `configuration.authentication.password = {credentialRef: {credentialName: "jira-cloud-api-token"}}`, which `tempo-cloud` has for its token. A user following the dossiq guide "Connecting to Jira", step 4 (set location and username), ends up with an unauthenticated source. Ship the link in the template, and add the username field to the Edit source form.
3. **The run counts are invisible.** They are only an info log line, and a default instance logs at warning level, so the guide's step 6 ("read the log line `jira-tempo-sync.run`") shows nothing. The synchronisation log fixes this. Update dossiq `docs/user-guide/admin/05-connect-jira.md` (steps 4 to 7) and integriq's own page to the new UI path, with screenshots (writing skill).
4. **Identifier clash with an existing load.** dossiq case `identifier` is frozen. Cases created by the Python reference load carry dossiq's own sequence (`2026-4899`), not the Jira key, while their uuid is the same UUIDv5. An update from the sync must not try to change the identifier. Count such a case as `updated` with the identifier left alone, and note it in the contract. Cloud starts empty, so there the Jira key is the case number from the start. Test both.

## Rules
- Spec first: an opsx change `jira-sync-on-synchronisations` (delta on `jira-tempo-sync`), named by what it does.
- No Jira-specific classes in the generic layer.
- One direction: Jira and Tempo → Nextcloud only.
- No token in a config, a log or a fixture.
- Tests: PHPUnit for each node or mapping step, Newman for the dry run, the real run and idempotence, plus the parity run above. Synthetic fixtures only, never real Jira data.
- Small PRs on `main`. Hand back `READY integriq#<n>` per PR. This lane is not fast-tracked: the normal merge rules apply.
- Questions Ruben must answer: `QUESTION` in COORDINATOR-QUEUE.md, batched, and carry on with whatever doesn't depend on the answer.
- Kill processes by PID only, never `pkill` by name. Never force-push. Merge main into your branch, never rebase a pushed branch.
- When done: `accounts/done/integriq-jira-sync-on-flows-1221`. Set the old lane `integriq-jira-tempo-sync-1220` to point here in its STATUS line, so nobody extends the job.
