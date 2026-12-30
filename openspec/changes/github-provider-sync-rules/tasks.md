# Tasks
- [x] 1. Add the rules to `lib/Settings/credential-providers.json` with a `$why` each.
- [x] 2. `GithubSyncRulesTest`: every sync call matches; other organisation calls (members, settings, organisation delete, hook rewrite, comment delete) stay refused.
- [x] 3. Narrowed (coordinator decision, 22 Dec 15:27Z): the two organisation-webhook write rules (`POST /orgs/*/hooks`, `DELETE /orgs/*/hooks/*`) are dropped and stay refused; a sync uses an organisation webhook configured by hand. Five rules ship.
