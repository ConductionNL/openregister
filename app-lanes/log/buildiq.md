# buildiq app lane log
PHASE 1 BUILD
- 2026-12-05T08:47:18Z run 1 started; scope: every open change in buildiq openspec/changes (35)
- 2026-12-05T08:49:43Z START operate-organisation-scoped-apps branch app-lane/buildiq/operate-organisation-scoped-apps (T10)
- 2026-12-05T09:13:44Z MERGED operate-organisation-scoped-apps buildiq#2084 (a3e23fa2): T10 built (option b), scope switch + wizard scope-loss bugs fixed, organisation e2e 4/4 live. All tasks ticked.
- 2026-12-05T09:29:14Z START logic-script-step branch app-lane/buildiq/logic-script-step (T07)
- 2026-12-05T09:29:47Z MERGED logic-script-step buildiq#2085 (e4d84d16): T07 live green with and without OR's flow-code-runner. All tasks ticked.
- 2026-12-05T09:30:19Z BLOCKED schedules-editor-flow-migration: sections 2-4 wait on openregister flow-sync-decomposition (46/46 tasks open, nothing built) and hydra adr-092; 1.3 is a pre-start re-grep. Left open.
PHASE 2 BOARD COMPARISON
- 2026-12-05T09:33:16Z BOARD pass: BqEditAutomation (script step labels nl match: Een script uitvoeren, reason when off/no runner) and BqAdminSettings Functies card (Scriptstappen in automatiseringen toestaan + hint) match live; no PR needed. Composer-wide difference noted (board: full-page step list with side panel; live: dialog), outside these changes. No board for the organisation-scope switch.
PHASE 3 TESTING
