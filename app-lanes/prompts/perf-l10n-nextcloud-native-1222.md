# Lane perf-l10n-nextcloud-native-1222 (Ruben, 22 Dec 2026: hook the library's translations into Nextcloud's own l10n system)

Read accounts/WORKER.md first. Repos: ConductionNL/nextcloud-vue (PR to development) and the fleet apps.

Today nextcloud-vue bundles all 37 catalogues into every app (src/l10n/index.js, registerTranslations()/mountCnApp() synchronous); English is already slimmed (nextcloud-vue#2368), the ~200 KB Dutch catalogue still ships to every reader. Ruben's choice: use Nextcloud's l10n system, which already injects only the user's language (the server serves an app's l10n/<lang>.js and `t(appId, ...)` reads it).

1. Design the smallest route: the library's strings land in each app's own l10n/<lang>.js/.json at build time (a build step or a shared script that merges the library catalogue into the app's l10n folder), and the library's t() reads them through @nextcloud/l10n for the app id, so nothing is bundled. Keep registerTranslations()/mountCnApp() working for apps not yet migrated (non-breaking).
2. Build it in nextcloud-vue (PR to development) plus the merge step, then migrate apps one PR each (feature/perf-l10n-native-<date> to feature/performance), starting with the biggest bundles.
3. Measure each app's main bundle before/after on a production build and the page speed on the reference stack; numbers in PERF-HANDOFF.md (tick the line 65 [L] item when the fleet is done).
End heartbeat: `end perf-l10n-nextcloud-native-1222 <apps migrated>/<total>, bundle -<KB>`. Done when every app is migrated.
