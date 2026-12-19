# hub-keepiq-passwork-finish-1219

## 19 Dec 2026, rn-8
- keepiq#2338 (draft, branch feature/hub-keepiq-passwork-finish-1219): admin section (owners, Integriq link, Stop sync + confirm), connection settingsUrl, store fix ({results} answers were read as empty, so every run would have re-created all items), Sync Passwork dialog (secret-held master password, vault → team folder map, run, report, stopped / not-owner / no-Integriq / not-linked / wrong-key / expired / other states, resumable), `passworkSyncOwner` initial state, From Passwork marker (`passworkSyncedAt` on list rows), 43 strings in all 36 locales, admin guide `docs/passwork-sync.md` (5.1). Ticked 1.2 (boards published).
- integriq#4913 (non-draft, ready): ticks passwork-source 2.1c (.github#1058 merged).
- Left open in keepiq 4.2: the Playwright run against a stubbed Passwork source in integriq mock mode, with the REQ-PWS-003 canary check, and dropping the `@e2e exclude` lines in `openspec/changes/passwork-sync/specs/passwork-sync/spec.md` it covers. Needs a NC 35 stack with keepiq + integriq (setup script) and a node http mock like integriq's `tests/e2e/passwork-source.spec.ts`. When that is green, take #2338 out of draft (READY line).
- External (FOR-RUBEN): keepiq 1.1 / integriq 1.2 recordings, keepiq 5.2 pilot. integriq 4.2 and keepiq 5.3 (archive) wait on those.
