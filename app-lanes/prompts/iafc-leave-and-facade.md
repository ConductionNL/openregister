# Lane iafc-leave-and-facade: the Tempo leave package fixes, the sick-leave rule, and the last facade caller (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. This lane takes over items 34, 35, 36 and 37 of `app-lanes/prompts/iafc-iq-sync-fixes.md` (read them there in full). They were added after that lane last started, and it is marked done.

- **Item 34 + 35, Tempo leave:**
  - lifecycle import; userId through resolveUser (user map, then e-mail, then display name), otherwise keep the stored value, never an invented `ex-...` id;
  - the reason labelled with the Tempo account key;
  - the settings re-read after both aggregates;
  - keep.unmapped;
  - a stable period identity across the year boundary;
  - later, a batched per-author-year backfill (after iafc-import-keeps-states).
  WP7's commits on integriq `wp7/integration-iq`: `c7090d450`, `d3e9495e4`, `206cc9b38`.
- **Item 37, sick leave by account AND issue (Ruben):**
  - package setting `leaveAccountIssues` (default `{}`), on the leave-row path AND the time-entry path (`tempo-worklog-facts`, `tempo-worklog-entry-ids`); WP7: `1655b54d0`, `0a1c5f9b2`;
  - the Conduction overlay: private jira-migration branch `wp7/leave-account-issues` (`8cc0ce4`), `{"CONDUCTION": ["17866","16883"]}`.
- **Item 36:** the integriq repair step "stored job class migration" still uses the system-operation facade openregister removed (#16639). Move it to the current API; test it on an openregister without the facade.
- **A time entry's `sourceStatus` must not depend on a schema default.** The package freezes `sourceStatus` at its stored value; when that is null the field is omitted, and humaniq's schema default ("active", new on 22 Dec) fills it, so a Tempo re-sync reported ~3,200 updates. Write an explicit value on create (the Tempo worklog's status, or "active"), and freeze only a non-null stored value.

PRs: integriq (package + code), jira-migration (overlay), each with package tests on synthetic data. When open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-leave-and-facade`, say finished.
