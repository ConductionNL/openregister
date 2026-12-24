> **STATUS 21 Dec (Ruben): the sync is being rebuilt on integriq synchronisations and flows in lane `integriq-jira-sync-on-flows-1221`. Do not extend the job or its services here. Finish only the open cloud proofs (3.4g, 3.4d-5) and hand the rest to that lane.**
> **FAST TRACK (Ruben, 20 Dec 21:30): priority 0.** Merge on local green is authorised for this lane's PRs: once the diff check, the full suite and main merged in are all green locally, hand back `MERGE ON LOCAL GREEN <repo>#<n> <lane>` in COORDINATOR-QUEUE.md. The laptop merges with --admin and doesn't wait for CI. Don't wait on other lanes: do whatever has no dependency first.
> **Don't wait on the OR change for webhooks:** finish and prove the POLLING path now (backfill plus the 15-minute or nightly reconcile) and get #4937 out of draft. The webhook receivers switch to OR's verifyWebhookSignature once lane or-sessionless-inject-resolve-1220 lands (it is being built on the laptop now). The humaniq isKeepingStates decision still stands (OR plus humaniq PRs).

# Lane integriq-jira-tempo-sync-1220: integriq keeps Nextcloud in sync with Jira and Tempo through January

Ruben, 20 Dec 2026: Conduction's Jira data loads into a local test instance first and then into cloud.conduction.nl. **During January both must stay in sync with Jira**, until there is proof that the hub works and Jira can be dropped. The credentials are **stored in keepiq and reached through integriq**: OpenRegister's credential broker (backed by keepiq, `DoriathCredentialStore`) holds them inject-only. No token ever sits in a source config, an env file or a log.

This supersedes "Tempo → humaniq one-off" (19 Dec). The historical load stays the validated Python importer in ConductionNL/jira-migration (`importer/pipelines/*`, loaded from the dump). integriq does the live sync from then on, and it backfills the gap since the dump (24 Aug 2026).

Repository: ConductionNL/integriq, base `main` (several small PRs). Read: integriq sources and synchronisations (the tenderned / croatia-eojn register.d connectors are worked examples of a paged REST source plus a mapping into a register), `lib/Settings/register.d/passwork-source-template.json` (broker credential pattern, `configuration.authentication.credentialId`), the BrokeredCallService, and openregister `lib/Settings/credential-providers.json` (`generic-basic`: the secret is the token only and the username stays readable in config; `generic-bearer`). Mapping truth: jira-migration `importer/transform.py` and `pipelines/{issues,comments,worklogs,leave,crm}.py`, `10b-crm-mapping.md`, and the strippenkaart lane's `10c` once it lands.

## Build
1. **Spec** (opsx change `jira-tempo-sync`), named by what it does: an issue-tracker source and a time-tracking source, with Jira Cloud and Tempo Cloud as the first adapters.
2. **Source templates** (register.d, shipped disabled):
   - `jira-cloud`: location `https://<site>.atlassian.net`, auth Basic with `configuration.authentication.username` (e-mail) plus a broker credential (generic-basic).
   - `tempo-cloud`: `https://api.tempo.io/4`, auth generic-bearer.
   - Probe endpoints: `/rest/api/3/myself` (an expired token answers 404 and empty search results, not 401, so the probe must check that the body is the account) and `/4/work-attributes`.
   - `search` is 410, so use `/rest/api/3/search/jql` with nextPageToken.
3. **Synchronisations**, incremental by `updated >= <cursor>` (Jira) and `updatedFrom` (Tempo), every 15 minutes, `dryRun` first:
   - Jira issues and comments → dossiq Issue cases (conduction-issues package, `externeSleutel` = Jira key).
   - Tempo worklogs → humaniq TimeEntry, linked to the case by key, with the provenance (Tempo account, customer, WBSO attribute) kept as the Python pipeline keeps it.
   - CRM, BEHEER and ISO projects → pipelinq, per 10b.
   - Strippenkaarten → shillinq, once 10c exists. Until then, leave a TODO task in tasks.md, not a stub.
   - Leave → humaniq.
   - **Ids are deterministic and identical to the Python importer's** (UUIDv5 over `jira:<KEY>`, worklog ids likewise; read transform.py). That way the historical load and the live sync converge on the same objects instead of duplicating them.
   - Deletions in Jira become a soft "removed in Jira" status, never a hard delete.
4. **One direction**: Jira and Tempo → Nextcloud. Never write to Jira or Tempo.
5. **Budget**: respect Jira and Tempo rate limits (Retry-After). Log counts per run, never values.
6. **Tests**: PHPUnit for the mappings, using synthetic fixtures shaped like the dump (no real data). Newman for a dry run and a real run against recorded fixtures. Prove idempotence: a second run changes nothing.
7. **Docs** (integriq `docs/`, writing skill): "Keep Nextcloud in sync with Jira and Tempo". Cover creating the tokens, registering them with the credential broker (UI, plus the API call `POST /apps/openregister/api/credentials` with provider generic-basic / generic-bearer and allowedApps integriq), enabling the sources, the dry run, and switching off once Jira is dropped.

## Changes by Ruben, 20 Dec 2026, 12:xx (override anything above that conflicts)
- **Event-based, not cron-based.** The sync is driven by webhooks. Polling is only a safety net: one reconcile pass, nightly or on demand, plus the first backfill.
  - Jira Cloud: integriq registers an admin webhook with the brokered admin token (`POST /rest/webhooks/1.0/webhook`; events jira:issue_created/updated/deleted, comment_created/updated/deleted, worklog_*, issuelink_*, project_*). It uses a JQL filter per enabled project and a webhook secret held in the broker. Verify the signature or secret on every delivery, dedupe by delivery id, and unregister the webhook when the source is switched off.
  - Tempo Cloud: verify from Tempo's API docs whether v4 offers webhook subscriptions. If it does, use them. If it does not, Tempo is the one polled source: `updatedFrom` every 15 minutes, documented as the exception.
  - Local stacks cannot receive webhooks (no public URL). Test with recorded webhook payloads (Newman) plus the reconcile pass. The webhook path is proven on cloud.
- **The final run is integriq, online.** The Python jira-migration importer is the discovery and reference tool: its mappings, the counts it read back, and the fixes it needed (jira-migration PR #8) tell you what the integriq mapping must do. The data on cloud.conduction.nl comes only through integriq: a backfill of all history, then webhooks.
  - Read the fixes from PR #8: dossiq's case `identifier` is generated and frozen, so the Jira key is sent as the case number and re-runs come back unchanged. List-valued properties were refused by the case schema. Historic humaniq leave cannot be created as "approved" through the normal path; use the historic register import.
- **Archived projects (97 projects, 9,410 issues) are part of the backfill.** jira-migration `scripts/dump_archived.py` reached them read-only without a restore, so use the same API route. If that is not enough, the brokered token has full admin rights: Ruben allows unarchiving them through the API for the backfill. Unarchiving is a laptop step, never one a cloud worker takes; write the exact calls in FOR-RUBEN.
- **Fidelity:** carry Jira data in native form, never flattened to text. See lane jira-data-completeness-1220 for the gap matrix; implement its mappings in this sync.

Finished when the spec is archived, all PRs are merged, and a local run against fixtures converges with ids from the Python importer. Then create accounts/done/integriq-jira-tempo-sync-1220. In FOR-RUBEN write only the go-live switch: which sources to enable on which instance.

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. No client data in this public repo. Never read or print a credential value. Hand back as `READY integriq#<pr> integriq-jira-tempo-sync-1220`.
