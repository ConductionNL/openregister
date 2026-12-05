## 1. Publish on upgrade

- [x] 1.1 `FlowVersionService::publishShippedUpdate()`: the four conditions, then `createDraft()` + `publish(publishedBy: null)`.
- [x] 1.2 `SchemaFlowImportListener::upsert()` calls it on the update path through the container, never raising.

## 2. Verification

- [x] 2.1 `tests/Unit/Service/Flow/FlowShippedUpdatePublishTest.php` (real FlowVersionService, FlowDefinitionPin hashing and FlowSemanticVersion): a changed shipped graph becomes version 2, published, version 1 deprecated; a person's version, an open draft, an unchanged graph and a flow with no published version are left alone.
- [x] 2.2 `SchemaFlowImportListenerTest`: a re-import calls `publishShippedUpdate()` with the updated flow; a failing publish is not fatal (both fail on the old code). A first import publishes version 1 as nobody and leaves the flow disabled, so a clean store install ships a runnable, unadopted flow.
- [x] 2.3 Flow (1,498) and Listener (420) unit suites green.
- [x] 2.4 Live: re-import opencatalogi with a changed `publiccode-github-harvest` flow and see version 2 published.
  - 2026-12-05, sandbox Nextcloud 34 on PostgreSQL 16, OpenRegister main plus opencatalogi development: the first install published version 1 of "GitHub publiccode harvest" with `published_by` null. Changing the schedule node's cron (`15 3 * * *` to `45 3 * * *`) in `lib/Settings/register.d/publiccode-github-harvest.json` and running `occ upgrade` on a bumped app version gave version 2, published, `published_by` null, a new definition hash, and version 1 `deprecated`. The head carries the new cron and the flow stayed disabled.
