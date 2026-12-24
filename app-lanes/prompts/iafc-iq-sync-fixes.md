# Lane iafc-iq-sync-fixes: integriq fixes found by the local Jira dry run, plus the WP17 follow-ups, 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. Branch from integriq `main`; small PRs to main.

The local integration (WP7) ran the Jira backfill as a flow dry run. It needed these fixes, made only locally. Make them properly, with tests.

## Fixes
1. **Security regression from #4990 (merged).** `CallService` hydrated lifecycle keys, including the source's webhook secret, into every outgoing call, so Jira refused every call. That means a webhook secret was sent to the provider in requests.
   - Find how a lifecycle key reaches the request despite `SourceConfiguration`. Fix the cause, so only declared request options and `configuration.request` are merged.
   - Add a regression test proving that no `webhook`, `registration` or other lifecycle key, and no secret, reaches the Guzzle options.
   - Put this first, in its own PR.
2. **Dry-run participation** (needs lane iafc-wp1a-sync-run's interfaces `IFlowReadOnly`, `IFlowWriteSimulation` and `FlowRunMode`). Until that PR merges, build against its branch `feat/flow-engine-sync-readiness-run` by pointing `INTEGRIQ_OPENREGISTER_SRC` at it, and update the OpenRegister stubs.
   - The read nodes source-call (GET), source-paginate and source-probe declare `IFlowReadOnly`.
   - contract-commit and contract-merge implement `IFlowWriteSimulation`.
   - Contract match must not claim or save contracts in a dry run: the first local dry run wrote 445 'claimed' contracts.
   - Nodes read the dry-run flag only through `FlowRunMode::isDryRun()`.
3. **Duplicate sources on configuration import.** Preview and import match a source only on a data `slug`, while the seed sets only `@self.slug`. Match on both.
4. **Finding 46.** `webhook.flow` / `webhookFlow` in the configuration packages' code (from #4995) must go through `FlowReferenceResolver`, so a slug works.
5. **WP17 items:**
   - `AppRegistrationCredentials` (#4989) and `BrokerWebhookSecrets` (#4985) use OpenRegister's atomic `updateInjectableFields` (#16597, merged) instead of a full read and rewrite.
   - Declare `configuration.request` in the source schema of the integriq register JSON, with a schema version bump.
   - After openregister #16592 merges: move the Jira/Tempo polls from `settings.webhooksActive` to the `openregister.entity-read` step with the `integriq.source` reader (#5002).

## Local fixes already made by WP7 (take these, add the missing tests)
They are on integriq branch `wp7/integration-iq` (an integration branch, never a PR). Cherry-pick them onto your own branches:
- **`01b400eec`, fix 1:** `CallService::hydrateReadableConfiguration` hydrates only the request part; `SourceConfiguration::lifecycleSettings` is removed. A webhook-secret credentialRef had made every Jira call fail, first with "resolves to 0 credentials", then with "secret field outside authentication".
- **`6f8f0ffa1`, fix 2:** `IFlowReadOnly` on apply-mapping, source-paginate and source-probe. source-call gets `IFlowWriteSimulation`: GET and HEAD are performed, other methods are 'skipped'.
- **`efa96a7fb`, fix 2 (contracts):** passes dryRun into `ContractTargetSecurer::startPage`, and `secureOrRecord` saves nothing in a dry run.

## More from the local integration
6. **SECURITY test for the packages (#4995, F2).** The 'readable' filter (`facts.restricted == false`) let RESTRICTED Jira issues through, because every var read null and JSONLogic treats null == false loosely. It is fixed on #4995 (commit 1868964aa, vars `json.`-prefixed).
   - Add a package test proving a restricted issue is filtered out.
   - Make the filter strict: `=== false`, or an explicit `!!`.
7. **Package (F3, F7).**
   - The package ships `runAs: ""` on its webhook triggers. Give them a documented placeholder the overlay must set, and say in the README which credential provider the webhook secrets use (generic-apikey).
   - #5001 edits the same flow files as WP7's fix commit. After merging, rerun the idempotent transform `fix_package_flows.py`, or redo its four rules by hand:
     - exit:true on sinks;
     - drop `input: ""`;
     - `json.` on vars;
     - source-call `responseMapping` to the body.
8. **F6.** The configuration import (UI and API) takes one JSON document, but a package ships as a folder; the README and the docs say "choose the folder or a zip". Accept a zip (and multi-file upload) through the codec's existing `join()` logic.
9. **F8.** The source test drops the early-exit CallLog's code and message; the UI only shows "returned no response data". Return the real reason.
10. **F17.** apply-mapping's validator refuses `input: ""`, while the node at run time treats empty as the whole record. Make them agree.
11. **Fix 3 above (F5)** was worked around locally by PATCHing a data slug.

12. **GitHub token route (WP6 package, README).** The broker provider `github` is host-locked: the broker makes the call, and the token cannot be injected app-side. So the token route needs the source shape `configuration.authentication = {credentialRef: github-issues-token}`, without the package's `Authorization: Bearer {{...}}` header. Fix the package and the README to that shape, or document provider `generic-bearer`. The README must also say the credential has to be ORGANISATION-scoped: a personal credential fails in background runs (occ, cron, webhooks), because the owner guard needs a session.
13. **Next-link paging (#4992, page-at-a-time mode).** A next-link page was requested with the first page's Guzzle `query` option, which replaced the URL's own query. Page 2 re-read offset 0, and the read stopped after 2 pages as "repeated next". WP7 committed a fix on `wp7/integration-iq`: `SynchronizationService::positionApiFetch` drops query and pagination for `MODE_NEXT_LINK`, as it already did for link-header paging. Bring it onto #4992's branch (`feature/source-paginate-page-at-a-time`) with a regression test, and say so in #4992 before the merge train merges it.

14. **Jira relations get follower-shaped duplicates (WP6 package).** `jira-issue-relations` received 605 items for 445 issues: the poll's 'upsert' sub-flow returns the children sub-flow's final items, one per follower. That produced 106 relation-write failures in the dry run.
    - Make the relations step take the issues from 'tidy' (one item per issue), or dedupe on the issue key.
    - Add a package test asserting one item per issue reaches the relations.

15. **Tempo leave never reaches its flow** (same pattern as item 14). `tempo-worklogs-poll` feeds 'leave' with the 'upsert' sub-flow's output (3,167 work entries after the 'work' filter) instead of the worklogs, so the 43 leave worklogs never reach `tempo-leave`. The reference has leave 7 created / 4 updated.
    - Add an edge from 'tidy' to 'leave'.
    - Add a package test asserting a leave worklog reaches `tempo-leave`.
    - Check every package flow for this "sub-flow output instead of the source items" pattern.

16. **GitHub package fixes found by the GitHub dry run** (local on `wp7/integration-iq`; bring them to #4995 with tests):
    - On a first run `since` rendered empty, and GitHub answered 422. `since=epoch` returns nothing (a GitHub quirk). Use `2000-01-01T00:00:00Z` as the floor.
    - Since #16594, `explode` drops the exploded list from the kept `settings`, so `settings.repositories` was gone and every issue was out of scope. The poll now explodes a copy (a set-fields step 'scope').
    - **Ruben's decision on the token route:** the token is a `generic-bearer` credential (inject-only, like Jira and Tempo), with the package's own `Authorization: Bearer` header. Write that into the README; this replaces item 12's broker-call shape.
    - The configuration import created a duplicate `github-api` next to the seeded source. That is fix 3 (F5) again.

17. **CRM package (found by the CRM dry run).**
    - `crm-poll`'s sla-read and sla-write used register 'sla', but the SLA policy lives in 'pipelinq'. Schema slaPolicy 98 sits in both registers 18 (pipelinq) and 20 (sla); the reference load and the tickets use pipelinq. The read found nothing and would have created a second policy. WP7's fix on `wp7/integration-iq` uses register 'pipelinq'. Bring it to #4995 with a test.
    - The content-scrub step reports no scrub count; the reference counted 41. Make the step report how many values it scrubbed (counts only, never the values).

18. **SERIOUS: the cursor moves on even when every item was left out** (found by the real Jira run).
    - All 445 items were left out at the contract step, yet the run "completed" and advanced the incremental cursor, so the next poll would have skipped those issues for good.
    - Rule: a left-out or failed item holds the cursor back to before itself, or is recorded in `retryOriginIds`/`lastError` so the next run retries it. The cursor only moves past items that were written or are unchanged.
    - Test with a run where every item and where some items are left out. This touches #4998 (cursor advance in flows): fix it there or right after it.
19. **Contract claims over soft-deleted contracts.** Soft-deleted contracts leave tombstones under their derived uuid, and a new claim then fails with "not found in the object index". The claim path must reuse the tombstone. This needs openregister's G-OR15 tombstone reuse (WP1a, `MagicTombstoneReuse`) on the save path the contract nodes use. Coordinate with lane iafc-wp1a-sync-run.

20. **Note authors (Ruben, 21 Dec; REVISED the same evening: synced notes).** The packages use the external actor of lane iafc-synced-notes instead of a text prefix, once that lands. The original decision, kept for the match order: Match a Jira comment author to an account with `resolveUser`: account id, then a unique email, then a unique display name. If nobody is found:
    - file the note as the run user;
    - put the Jira author's display name in the note text ("<Name> via Jira:");
    - put the original author in the note metadata.

    Never create or invent an account. WP7 has this on `wp7/integration-iq` (`jira-comment-to-note`). Bring it to #4995 with a test for a matched author and an unmatched one.

21. **Notes are recognised by Jira comment id (Ruben, 21 Dec)**, through iafc-synced-notes' `adopt` (one stamp of the ~16k loaded notes) and `sync` modes. The old Python load stored ~16k notes without an `externalId`, and with the "via Jira" prefix (item 20) a text dedupe no longer finds them.
    - The package gets a one-off repair flow (WP7 is building it on `wp7/integration-iq`, e.g. `jira-notes-stamp-external-id`). It stamps each loaded note with its Jira comment id, matched on case + text. Ambiguous matches are left out and listed. Text and author are never changed.
    - `jira-comment-to-note` then dedupes on `externalId`.
    - Bring both to #4995 with tests.
    - CRM: lead and ticket `assignee` use `resolveUser`, else stay empty, as the README says (WP7 has the fix).

22. **CRM real run:** lead-write and ticket-write need `lifecycle: import`, as case-write has. Without it a new lead in state "won" is refused ("A new object starts in open"), and the failure aborted the poll. WP7's fix is on `wp7/integration-iq`.
23. **A comments switch:** `settings.comments.enabled` (default true) with a filter before comments-route in `jira-issue-children` (WP7 is adding it). It lets the cases sync run before synced notes land, and lets an organisation opt out of comments.

24. **SERIOUS: a replace write must never reset fields the target app owns** (found by the Tempo idempotence run).
    - `tempo-worklog-upsert`'s entry-write uses `replace: true` without keeping humaniq's fields. Every run rewrote every entry, and a replace resets `approvalState` to draft: an approved time entry would go back to draft on the next sync and could lose its `timesheetId`.
    - The fix: `keep.fields` [sourceStatus, approvalState, timesheetId, userId, breakMinutes, overtime] on entry-write (WP7 is adding it on `wp7/integration-iq`).
    - Do the same for EVERY write in the packages: Jira case-write, CRM lead-write and ticket-write, and the GitHub writes. Every field the target app owns or derives (statuses, assignments, approvals, links set in the UI, defaults) is kept.
    - Add a package test per write: an object edited in the target app (for example an approved time entry) is unchanged after a sync.

25. **The keep lists WP7 added** (`wp7/integration-iq` `d1c9adb03`, full list in its logs): entry-write +14, case-write +230, lead-write +30, ticket-write +68.
    - Bring them to #4995 now.
    - Replace them with `keep: {unmapped: true}` once iafc-wp1a-sync-run ships it.
    - Fields the template sets conditionally (closedAt, wonAt, resolvedAt) stay out of keep.

26. **GitHub backfill of closed issues** (Ruben: "get all the data"). The settings had `backfillClosed`, but nothing read it, and a first read took open issues only (`state: cursor ? all : open`). WP7's fix on `wp7/integration-iq`: the poll passes `variables.backfillClosed`, and state is `all` when there is a cursor or backfillClosed is true. Bring it to #4995 with a test, and default `backfillClosed` to true in the package.

27. **GitHub reads with `state=all`** (found by the GitHub dry run).
    - The synchronization's `maxPages` was 100, so the read stopped at 10,000 items, 8,867 of them pull requests (the issues endpoint lists PRs too). openregister has more than 16,000 issues and PRs. WP7 raised maxPages to 500 in the package (`wp7/integration-iq`).
    - Make sure a read stopped by the page cap does NOT advance the cursor (an incomplete read), with a test.
    - Consider filtering pull requests out at the source, so the sync doesn't page through every PR: a separate closed-issues read since the window, or GitHub's search API in windows.
    - The step-variable fix: `'{{ settings.backfillClosed }}'`, since step variables are rendered by FlowTemplate, not Twig.

28. **GitHub sync reads the issue SEARCH** (WP7's package change on `wp7/integration-iq`, which supersedes the page-cap idea in item 27).
    - `/search/issues`, with `q = repo:<repo> is:issue updated:>=<cursor or 2000-01-01>`, sort updated asc, Link-header paging, maxPages 10.
    - It returns no pull requests (the issues list returned 8,867 PRs in the first 10,000 and drove one Apache worker to 1.4 GB). It returns at most 1,000 per query, so a full read is complete and the cursor moves; the next run takes the rest.
    - Bring it to #4995 with a test, and document the 1,000-per-query behaviour.
    - **General rule:** a read capped by maxPages must not advance the cursor, and repeated capped runs then re-read the same pages. Prefer complete windowed reads.

29. **The real Jira run** (WP7's package fixes on `wp7/integration-iq`):
    - `6e5c1c4b2`: keep lists never hold readOnly properties except the frozen `identifier`. Removed: 69 from case-write, 9 from lead-write, 3 from ticket-write.
    - `jira-issue-to-case` sends `resultType` when an issue is done (dossiq's closing input). It reaches dossiq only once iafc-wp1a-sync-run ships object-write `inputs`: move `resultType` into `inputs` then.
    - Bring both to #4995.

30. **Small items from WP7's final report:**
    - The source test controller drops the early-exit CallLog's code and message; same as item 9.
    - The package README must name the provider of the webhook-secret credentials (generic-apikey).
    - The occ source test returns 404 on a probe step for a fine-grained token (probably `/orgs/<org>`). Make the probe work for a fine-grained token, or skip it with a clear reason.
    - **The integriq code fixes still only on `wp7/integration-iq`:** cherry-pick these onto your PR branches (items 1, 2 and 13): `01b400eec` (CallService), `6f8f0ffa1` (dry-run read nodes, source-call simulation), `efa96a7fb` (contract match in a dry run), `ffb218747` (next-link query).
    - None of WP7's package changes has unit tests; this lane adds them.

31. **The packages' keep lists become `keep.unmapped: true` plus the frozen fields** (case: identifier and the three relation fields; ticket: agreement; entry: sourceStatus), -269 lines. Case-write passes `inputs {resultType}`. WP7's commit `dd4035831` on `wp7/integration-iq`; it needs `keep.unmapped` and iafc-wp1a-followups' fixes. #4995 is merged, so this is a new PR on main.

32. **Jira case-write convergence** (WP7 `b302fa401` on `wp7/integration-iq`): `statusHistory` renders `'[]'` when empty and is cast with `jsonToArray`, and `currentStatusEnteredAt` is formatted `|date(Y-m-d\TH:i:sP, UTC)`. Bring it to main with a package test (whole seconds in UTC; a list, or an empty list).

33. **A transient provider error fails the whole backfill** (found by the notes idempotence run, 22 Dec). Jira answered 503 on `GET /rest/api/3/issue/44123/watchers`, the children run failed, and the poll failed at issue 443 of 445 (the cursor held, so nothing was lost).
    - **source-call:** retry with backoff on 429, 502, 503 and 504, honouring `Retry-After` and the source's `retryPolicy`/pace. Use the generic retryPolicy if it exists; make it apply to source-call steps.
    - **Package:** optional reads (watchers, and comments if a case is still written without them) use `onError: continue` and record the error as `lastError` on the contract, so one optional read never stops the case or the backfill.
    - Tests: a 503 followed by a 200 is retried; a persistent 503 on watchers lets the case through, with the error recorded.

34. **Tempo leave (from the local leave dry run; WP7 `c7090d450` on `wp7/integration-iq`):**
    - the author-years aggregate drops `settings`; tempo-leave reads jira-tempo-settings again after the aggregate;
    - request-write gets `lifecycle: import`;
    - **Ruben (22 Dec): synced Tempo leave is APPROVED**, existing drafts included;
    - **userId: resolveUser** (user map, then email, then display name), otherwise KEEP the stored value. Never write an invented id (no `ex-...` fallback);
    - the reason is labelled with the Tempo account key, as the load did.
    Bring all of it to main with package tests.

35. **Leave, more (WP7 `d3e9495e4` + `206cc9b38` on `wp7/integration-iq`):**
    - request-write uses `keep.unmapped`;
    - userId through resolveUser, then the Jira emailAddress, then the displayName, from one `GET /rest/api/3/user` per group;
    - the reason is "account <keys>";
    - the settings are re-read after the periods aggregate as well.
    Also two open points:
    - **A period that crosses a year** (e.g. 2026-12-21 → 2027-01-01) is merged when a run reads both years, but a later run that reads only 2027 creates a second, overlapping request from 2027-01-01 (a different uuid). The period identity must be stable whichever years a run reads; derive it from the first day of the contiguous leave, and look one day back across the year boundary.
    - **Backfill of the other ~410 old drafts** (20 employees, 2021-2026): run tempo-leave per author-year in batches (bounded memory), only after iafc-import-keeps-states lands.

36. **An integriq repair step still uses the removed system-operation facade** (found during `occ upgrade` on the local :8080, 22 Dec). The "stored job class migration" repair step fails with "system-operation context is not available" and writes nothing. openregister removed `SystemOperationCredentials`/`SystemOperationContext` in beta.6 (WP2, #16639, Ruben's Q3). Find every remaining integriq caller (repair steps, background jobs, commands) and move it to the current API (sessionless credentials through `SessionlessCredentials::offeredBy()`, or whatever the repair actually needs). Test that the step runs on an openregister without the facade.

37. **Sick leave by account AND issue (Ruben, 22 Dec).**
    - Package (generic): `tempo-worklog-to-leave-row` gets the setting `leaveAccountIssues` (default `{}`). An account in `leaveAccounts` gives its leave type only when `leaveAccountIssues` has no entry for that account, or the entry lists the worklog's `issue.id`. Other organisations keep the account-only rule.
    - Conduction overlay (private jira-migration `integriq-config/mappings/jira-tempo-settings.json`, tempo): `"leaveAccountIssues": {"CONDUCTION": ["17866", "<CON-1702 issue id>"]}`.
      - CON-2272 "Verzuim" is 17866;
      - CON-1702 is added because Ruben ruled the 2022 "corona" bookings sick leave.
      - VERLOF stays account-only (Ruben: VERLOF on CON-2272 is holiday leave).
    - WP7 has the analysis and a draft. Package and overlay as two small PRs (WP7: integriq `1655b54d0` + `0a1c5f9b2` on `wp7/integration-iq`; jira-migration `wp7/leave-account-issues` `8cc0ce4`, overlay ids 17866 and 16883). The time-entry path (`tempo-worklog-facts`, `tempo-worklog-entry-ids`) must use the SAME gate, or a CONDUCTION worklog off those issues is neither leave nor a time entry. Tests: CONDUCTION on CON-2272 is sick; on CON-1702 it is sick; on another issue it is not leave; VERLOF anywhere is holiday.

## Checks
- integriq: its single check:strict run plus `npm run lint`.
- Open one PR per fix group, and say which merge after which openregister PR.
