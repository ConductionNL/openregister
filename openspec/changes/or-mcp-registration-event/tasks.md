# Tasks: or-mcp-registration-event

- [x] `RegisterMcpToolProvidersEvent`.
- [x] `collectAnnouncedMcpProviders()`, collected before the alias scan, with
      appId de-duplication and non-fatal failure.
- [x] Migrate `nextcloud-app-template` (first — new apps copy it).
      > or-12, 5 Dec: nextcloud-app-template#204 (development): `McpToolProvidersListener` registers `ExampleToolProvider` on `RegisterMcpToolProvidersEvent`, the service alias is gone, README and a unit test (red without the listener) follow.
- [x] Migrate hermiq, openbuild, opencatalogi, decidesk.
      > or-12, 5 Dec, read on each development branch: hermiq#2213, buildiq (was openbuild) #2089 and decidiq (was decidesk) #2648 announce their provider on the event. opencatalogi has no tool provider: it registers `IMcpScannableServices::opencatalogi`, a different contract this change does not touch.
- [ ] Remove `collectPerAppMcpProviders()`, `buildMcpProviderCandidates()`,
      `tryResolveMcpProviderCandidate()` and the discovery cache — follow-up,
      once the fleet has migrated.
      > blocked (or-12, 5 Dec): the apps named above have migrated, but others outside this change still register the `IMcpToolProvider::{appId}` alias (at least petstore, and portaliq per its README); removing the scan now would drop their tools. Remove it once a fleet search for `IMcpToolProvider::` finds no registration.
      > hermiq lane (overflow), 5 Dec: fleet search over every app's `development` branch. Migrated to the event, PRs open on development (diff checks and unit suites green, merges queued): petstore#101, portaliq#3632, shillinq#3623, stackiq#2428 (portaliq, shillinq and stackiq keep the alias only when the event class is absent, as hermiq, buildiq and decidiq do). Still alias-only: launchpad (`lib/AppInfo/Application.php`), owned by the local launchpad lanes. The scan can go once those four merge and launchpad migrates.
