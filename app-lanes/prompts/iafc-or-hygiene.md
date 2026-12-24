# Lane iafc-or-hygiene: openregister engine findings (WP16) and the flow-import bugs found by the local integration, 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` and `iafc/ENGINE-FINDINGS.md` on this branch, and follow them. Branch from openregister `main`; small focused PRs to main, one per group.

## Group A: import bugs, found by the local integration (do these first)
1. **`occ maintenance:repair` published 15 imported draft flows** (the semverSource backfill repair). Rule: an import never publishes. Fix the repair so it never changes a flow's lifecycle state, and test it.
2. **Webhook flows are refused on import when `runAs` is empty.** Make the import accept them as drafts that cannot be published or fire until `runAs` is set, and say so in the import preview.
3. **Finding 44:** `ConfigurationFlowTransfer` (openregister's own configuration import) still matches by uuid only and still publishes. Align it with the portable import (#16598): match by uuid, then app plus slug; land as a draft; never publish.
4. **Finding 43:** `FlowTriggerFilter` must compare `ignoreWritesFrom` through `FlowReferences::refersTo()`, so slugs work.
5. **Finding 48:** `check-migration-version-bump.php` defaults to `origin/development`, which no longer exists. Default to `origin/main`.

## Group B: WP16 engine hygiene (findings 35-41, 45)
- **35:** list and object field types in the node form, so `ignoreWritesFrom`, `scope`, `transition` and `changedFields` are editable outside the JSON pane.
- **36:** the trigger node's event list comes from the event catalog (object.locked/unlocked/reverted).
- **37:** `ObjectNoteAddedEvent` carries the object, so no extra lookup.
- **38:** `FlowExpression` comes through DI, with an operator registry instead of the global static.
- **39:** existing nodes adopt `FlowRunActor` and `FlowFieldPath::read`, removing the duplicates.
- **40:** look notes up by their metadata (externalId), not by paging every note.
- **41:** gate 122 on the new node code.
- **45:** the flow editor shows `slug` and `configuration`.

## Group C: from the local integration (WP7)
- **F4:** the trigger-webhook runAs check runs at import, even for a disabled draft. Move it to enable and publish (covers Group A item 2).
- **Import atomicity (F3):** a package import partly succeeded when two flows were refused. Make the import report per flow and leave nothing half-applied, or document clearly that it is per flow.
- **F12:** object-note and object-follow implement `IFlowWriteSimulation` with dry-run outcomes. This needs `IFlowWriteSimulation` from the WP1a PR; branch after it merges.
- **F15 moved to its own lane, iafc-run-log-size (priority 3):** the run log stores every step's full items: a parent run is 75 MB and each child 1.25 MB. The run page took about 60 s, and Chrome crashed on it. Store bounded samples plus counts per step, with the full items only on demand and paged, and keep old runs readable.
- **F16:** the run page must say clearly that a run is a dry run (today it shows only "Een testuitvoering").
- **F18:** the End node throws `FlowStop`, so in a multi-branch flow it ends every branch; only `exit: true` ends one path. Decide and spec it (End ends its own path, or a documented `scope`), and keep `stopped` as a success outcome.

## Group D: the `github` credential provider (found by the GitHub dry run)
- **Its allow rules miss what a GitHub sync needs:**
  - `GET /repositories/*`: GitHub's Link-header next page, refused with 403;
  - `GET /orgs/*`;
  - `POST /repos/*/issues/*/comments`;
  - GET, POST and DELETE on `/orgs/*/hooks` and `/orgs/*/hooks/*`.
  Ruben chose the `generic-bearer` route for now, so this is not blocking. Propose a reviewed rule set in the PR; widening a security scope needs Ruben's yes before merge.
- **It refuses sessionless calls even for an organisation credential** ("vault→Doriath migration only runs in a user session"), while inject-only credentials work sessionless. Scheduled and webhook runs are sessionless.
- **The credentials listing (`GET /api/credentials`) shows only personal credentials,** so an admin cannot see or manage the organisation credentials a sync uses. Show them, with their scope, to whoever may manage them.
- **A deleted credential is soft-deleted with a 730-day retention.** Check whether the stored secret survives the delete. If it does, purge it on delete.

## Group E: MOVED to lane iafc-synced-notes (item 7); skip these two
- **object-note checks the author before its dedupe,** so even a note that already exists fails when its author has no account. Run the dedupe first.
- **One failed note fails the whole backfill:** the failure propagates from the children to the upsert to the poll. A failed note must be a failed ITEM (with `_write.outcome = failed` and the reason), not a failed run, unless the flow opts into fail-fast.

- **object-note needs a `metadata` config key,** so an import can keep the original author (`originalAuthor`, `originalAuthorId`) on the note.
- **Setting `externalId` on an existing note** must be possible through the note API or object-note, for the one-off stamp of loaded notes. Check, and add it if missing.

- **FlowTemplate leaves Twig syntax silently unrendered.** Step variables are rendered by FlowTemplate (plain `{{ path }}`), so a Twig ternary such as `{{ a ? 'x' : 'y' }}` stays as literal text, with no error. Refuse it at save time with a clear message, or support the expression.

## Group F: small items from the local integration (WP7 final report, 22 Dec)
- Sub-flow child runs need a `parentRunUuid`, so a run can be traced to its children and summaries roll up. Coordinate with iafc-wp1a-sync-run, which has the same item as F14; one of you builds it.
- The run page must show that a run is a dry run (also F16).
- Inherited and unrelated, for the record only: `occ upgrade` and `occ maintenance:repair` exit 1 on the `mail` app's schema check (`Version5007Date20260108124422`, a TypeError).

## Group G: main reds found by the coordinator (22 Dec), do first
- `tests/Unit/Service/ExampleSet/ExampleSetFlowRunsGoldenTest::testFlowRunsMatchGolden` fails on main since #16633: `FlowRun::jsonSerialize` now adds `mode` and `summary`, and the golden lacks them. Re-record the golden, after checking that the example-set flow-run export SHOULD carry `mode` and `summary`. If not, make the example-set export use the summary-free serialisation.
- `NoteServiceAudienceTest::testAReplyWhoseParentVanishesBeforeItsGroupsAreReadHasNoGroups` errors on main. Find the cause and fix it.

- **Triggers keep queuing runs for a flow that no longer exists:** 88 `object.created` runs queued for flow `30e07359…`, which isn't in the flows table, seen two days running. The trigger subscription must be removed when its flow is deleted, and a queued run for a missing flow should end as `failed: flow gone` once, not pile up.

- **object-note's real run reports no outcome counts** (adopted/created/present/ambiguous/unmatched/failed), only `_note` per item, while its dry run does. Give the real run the same step-report counts, so a backfill can be checked without a database query (found by the real Jira notes run, 22 Dec).

- **A run's maximum runtime is measured with the wall clock** (corrected 22 Dec). A Tempo settle batch failed with "exceeded its maximum runtime of 3600 seconds (8,307.5 elapsed)" because the system clock jumped about 2 h 17 min mid-run (a WSL time resync), not because the run was slow. Measure runtime with a monotonic clock (`hrtime`), or as the sum of the run's active passes. Also check that it does not count queue time. Test it with a simulated clock jump.

## Checks
Per PR: the static stages plus the touched areas' phpunit folders (COMMON.md).
