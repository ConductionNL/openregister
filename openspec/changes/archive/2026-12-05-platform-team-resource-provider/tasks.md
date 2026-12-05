# Tasks: platform-team-resource-provider

- [x] 1.1 A team resource provider listing objects whose owning-team property names the team (D-1).
- [x] 1.2 A paged, cursor-based listing with the reader's access applied (D-2).
- [x] 1.3 A schema declaration opting its objects onto team pages, defaulting to out (D-3).
- [x] 1.4 A per-object answer for whether it belongs to a team, read from the property.
- [x] 2.1 `tests/e2e/ci/platform-team-resources.spec.ts`: a team page listing its cases, an opted-out schema absent.
      > 5 Dec 2026 (or-03): green on Nextcloud 34 + PostgreSQL 16 (1 passed): the team's case is on `GET /ocs/v2.php/teams/{teamId}/resources`, another team's case and the opted-out schema's object are not.
- [x] 2.2 Unit tests: the paging cursor, the access filter, the belongs-to answer.
- [x] 2.3 `openspec validate platform-team-resource-provider --strict`.
      > 2026-11-25: `Change 'platform-team-resource-provider' is valid` (strict), on main 50949d88a4b.
- [x] 3.1 Hand over to the dossiq lane: declare the schemas and the owning-team property, register no provider.
  - handed over 5 Dec 2026 (or-03) as a HANDOVER line in COORDINATOR-QUEUE.md.
