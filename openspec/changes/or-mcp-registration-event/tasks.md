# Tasks: or-mcp-registration-event

- [x] `RegisterMcpToolProvidersEvent`.
- [x] `collectAnnouncedMcpProviders()`, collected before the alias scan, with
      appId de-duplication and non-fatal failure.
- [ ] Migrate `nextcloud-app-template` (first — new apps copy it).
      > blocked (or-12, 5 Dec): the migration is a change in ConductionNL/nextcloud-app-template, which this lane cannot reach; queued for the coordinator.
- [ ] Migrate hermiq, openbuild, opencatalogi, decidesk.
      > blocked (or-12, 5 Dec): each app's own lane migrates its MCP provider to the event; queued for the coordinator.
- [ ] Remove `collectPerAppMcpProviders()`, `buildMcpProviderCandidates()`,
      `tryResolveMcpProviderCandidate()` and the discovery cache — follow-up,
      once the fleet has migrated.
      > blocked (or-12, 5 Dec): waits until the fleet has migrated (the two tasks above).
