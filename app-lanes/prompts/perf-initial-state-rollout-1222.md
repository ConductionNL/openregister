# Lane perf-initial-state-rollout-1222 (Ruben, 22 Dec 2026: accept opencatalogi#3154 and roll the pattern out)

Read accounts/WORKER.md first. opencatalogi#3154 (DRAFT, perf-1 26 Nov) sends setup_status + walkthrough_preferences as initial state with the SPA page (BeforeTemplateRenderedEvent listener beside SetupStatusReport), so the nextcloud-vue shell skips GET /api/setup/status and both walkthrough preference reads: 3 API requests fewer on every page. Ruben accepted the hydra gate-123 component_independence drop (85.9 -> 85.8%) this costs.

1. Bring #3154 up to date with main, make it non-draft, write READY opencatalogi#3154 (note 'gate-123 drop accepted by Ruben 22 Dec' in the PR body).
2. Roll the same listener out to every AppHost app (one PR per app into feature/performance; several per run), each with a unit test that the initial state carries both values, and a request count before/after on one page.
3. Track per app in PERF-HANDOFF.md (line 148 item); tick it when all apps are done.
End heartbeat: `end perf-initial-state-rollout-1222 <n> apps`. Done when every AppHost app has it.
