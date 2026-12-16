# perf-ncvue-dashboard-cond (one-off, coordinator 16 Dec 2026)

nextcloud-vue#2679 (perf/dashboard-conditions-workspace, 12 Dec) is WITHDRAWN: it conflicts with development in CnDashboardPage.vue, workspaceDefaults.js and its spec, and development already landed most of it (workspace tokens in visibleWhen reads, token-filled signature, toggle seed #2799, appInstalled, banner sink). The part still missing is the per-condition incremental re-read (`widgetEvalByDef` in #2679's diff): when one workspace condition changes, only the widgets whose visibleWhen reads that condition re-evaluate, instead of every widget.

Work (WORKER.md rules apply: Ruben's git identity, no AI trailers, no [skip ci], never force-push):
1. Clone ConductionNL/nextcloud-vue, branch `feature/perf-dashboard-condition-reread` from `development` (nextcloud-vue keeps development).
2. Read #2679's diff (`gh api repos/ConductionNL/nextcloud-vue/pulls/2679/files`) for the widgetEvalByDef idea; re-implement only that on current development, against development's CnDashboardPage.vue as it is now.
3. Unit test it (a condition change re-evaluates only the dependent widgets; unrelated widgets keep their cached result). Run `npm test` for the touched specs, `npm run lint`, `npm run check:docs`, `npm run check:jsdoc`.
4. Open ONE PR to development. Non-draft only when the checks above pass and no new red; else draft. Write `- <UTC> perf-ncvue-dashboard-cond (pool <worker>) READY nextcloud-vue#<n>` in COORDINATOR-QUEUE.md when ready.
5. Never write benchmark figures on the state branch.

Finished when that PR is open and ready (or when development already contains an equivalent re-read: then say so in the queue). Say finished.
