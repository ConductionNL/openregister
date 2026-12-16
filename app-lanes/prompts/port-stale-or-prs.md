# Port three stale openregister PRs onto current main (coordinator via merge-a, 16 Dec 2026)

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md bind (git identity Ruben van der Linde <ruben@conduction.nl>, no AI trailers, no [skip ci], never rebase or force-push, composer via ~/st/bin/composer-cloud.sh). Decide everything yourself; never ask.

Three non-draft openregister PRs by rubenvdlinde are CONFLICTING and 1800-2500 commits behind main. Their change is NOT on main (checked 16 Dec 08:30Z by ag-7: no deferAnnouncement / announceDeferredInsert in lib/). Merging main into their old branches is not workable; port each as a fresh branch from current main, the way openregister#16365 ported #15830.

1. openregister#13820 (app-lane/live-8/create-audit-before-listeners, 2 commits): a create's audit row is written before the created-event listeners run (MagicMapper::insert gets deferAnnouncement, announceDeferredInsert(); SaveObject's create path writes the audit row then announces in a finally). Port to `feature/fix-create-audit-before-listeners`, base main. Keep the golden + unit test commit. This is a fix: PR to main.
2. openregister#13609 (perf/referenced-by-probe, 1 commit): ReferencedByService reads only the tables that mention the object. Port onto `feature/performance` (work branch feature/perf-referenced-by-probe, PR into feature/performance, merge it yourself with a merge commit per BRANCH-MODEL.md) if main does not already narrow that scan; check MagicCrossTableReaderInterface on main first.
3. openregister#14064 (perf/spa-pages-carry-boot-reads, 3 commits): the Applications and Files pages carry the shell's boot reads (routes, ApplicationsController, UiController, FilesController + openspec change). Same route as 2, into feature/performance, if main's UiController does not already do it.

Per port: php -l, phpcs (phpcs.xml) on touched files, the touched unit tests and their goldens with main as baseline. Fix PRs to main: open NON-DRAFT only when green, then write `- <UTC> port-stale-or-prs (pool <worker>) READY openregister#<new>` and `SUPERSEDED openregister#<old> by #<new>` in COORDINATOR-QUEUE.md; never close the old PR (the coordinator or Ruben does). If main already carries a change, write `SUPERSEDED openregister#<old> by <main sha8>` instead.

Finished when all three have a READY/merged port or a SUPERSEDED line: say finished.
