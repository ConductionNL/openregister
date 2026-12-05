# Tasks: or-mcp-registration-event

- [x] `RegisterMcpToolProvidersEvent`.
- [x] `collectAnnouncedMcpProviders()`, collected before the alias scan, with
      appId de-duplication and non-fatal failure.
- [ ] Migrate `nextcloud-app-template` (first — new apps copy it).
      > built (hermiq lane, 5 Dec): nextcloud-app-template#203 (`McpProviderListener` on the event, alias removed, README updated); open, waiting on a merge (MERGE PLEASE in the coordinator queue).
- [ ] Migrate hermiq, openbuild, opencatalogi, decidesk.
      > hermiq: merged, hermiq#2213 (listener when the event exists, alias only without it).
      > opencatalogi: nothing to migrate. It ships no hand-written provider any more (opencatalogi-mcp-adoption); it registers `IMcpScannableServices::opencatalogi`, which this change leaves alone.
      > decidesk (now decidiq): decidiq#2648, open, waiting on a merge.
      > openbuild (now buildiq): buildiq#2089, open, waiting on a merge.
- [ ] Remove `collectPerAppMcpProviders()`, `buildMcpProviderCandidates()`,
      `tryResolveMcpProviderCandidate()` and the discovery cache — follow-up,
      once the fleet has migrated.
      > blocked (or-12, 5 Dec): waits until the fleet has migrated (the two tasks above).
