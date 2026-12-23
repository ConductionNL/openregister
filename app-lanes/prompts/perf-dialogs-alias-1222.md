# Lane perf-dialogs-alias-1222 (Ruben, 22 Dec 2026: one copy of @nextcloud/dialogs)

Read accounts/WORKER.md first. Repos: the 17 fleet apps that bundle @nextcloud/dialogs twice (nextcloud-vue's copy and the app's own; ~260 KB dialogs + 30 KB password-confirmation per app, see PERF-HANDOFF.md line 78).

Per app: add a webpack resolve.alias so @nextcloud/dialogs (and @nextcloud/password-confirmation) resolve to one copy, build a production bundle and confirm with the bundle analyser / source map that it appears once and that dialogs still open (unit tests touching dialogs, plus one manual smoke via the app's e2e smoke if present). One PR per app into feature/performance, several apps per run, before/after bundle sizes in the PR body and in PERF-HANDOFF.md.
End heartbeat: `end perf-dialogs-alias-1222 <n> of 17 apps, -<KB> each`. Done when all are merged.
