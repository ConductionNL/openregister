# Callers use the versioned API

## What was wrong

Every API route of OpenRegister is served twice: at its deprecated unversioned
path (`/api/...`) and at its `/api/v1/` alias (REQ-OAS-PATH-001). That doubles
OpenRegister's share of the instance's route table (2348 of 3608 routes, 1139
of them aliases), and Nextcloud's router fetches and searches the whole
compiled table on every request, pages and API calls alike (~6 ms per request
of which ~3 ms the duplicates, measured 27 Nov 2026). Ruben decided on 27 Nov
2026 to retire the unversioned paths once every fleet caller uses `/api/v1`.
No caller does yet: OpenRegister's own frontend and `@conduction/nextcloud-vue`
call the unversioned paths only.

## What changes

- OpenRegister's own frontend calls the `/api/v1/` paths. It ships with the
  routes it calls, so it never meets an OpenRegister without the aliases.
  Paths that get no alias keep theirs: GraphQL, MCP, metrics, health,
  federation, calendar feeds, WFS and paths that already carry a version.
- The platform capability (`openregister.platform`, public, in every page's
  initial state) publishes `apiPath: "/api/v1"`, the app-relative prefix of
  the versioned paths. A client that sees it can call `/api/v1`; a client that
  does not (an OpenRegister from before the aliases) keeps the unversioned
  paths. `@conduction/nextcloud-vue` maps its requests that way, so fleet apps
  move with their next library raise and keep working against older
  OpenRegister releases.
- Retiring the unversioned routes is a later change, once fleet callers are on
  `/api/v1`.

## Not in this change

Paths the server hands out (flow node `optionsFrom`, webhook URLs, VTODO
links, contract paths) stay unversioned here; the retirement change moves
them. `RegisterApi.vue` (the API documentation view) and `apiSamples.js`
keep showing the paths the register OpenAPI documents name.
