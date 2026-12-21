# Lane release-template-published-1221: app release workflows start betas from a published GitHub release

Repository: ConductionNL/.github (base `main`), template `templates/app-workflows/release.yml` and the app-workflow-sync. Write `Refs #n`, never `Closes`.

## Why
With `branch-model: main` the shared release workflow refuses a beta from `workflow_dispatch` ("a beta release starts from a published GitHub release"; dossiq run 50712757582, integriq earlier on 20 Dec). The generated app `release.yml` still offers only `workflow_dispatch` for beta/rc/stable, so no main-model app can cut a beta. integriq#4955 (merged) and dossiq#10158 (open) fixed their generated file by hand; the next sync reverts them.

## Work
1. Change the template to what integriq#4955 has: `on: push: branches: [main]` plus `release: types: [published]`; the `release` job runs `if: github.event_name == 'release'` and takes `release-type` from the tag (`-beta.` beta, `-rc.` rc, else stable). Keep the unstable job as is. Keep the development-model variant (if the template branches on the model) unchanged.
2. Run the sync for every app with `main-branch` in `fleet-apps.json`, one PR per app, or the sync's own batch mechanism; no other changes in those PRs.
3. Update `docs/WayOfWork/release-process.md` if it still describes dispatch for betas.

## Verify
Lint the template and one generated output with `actionlint` (or `yamllint` if absent); run any template tests in the repo. Do not publish a release in any app.

## Hand back
`READY .github#<pr> release-template-published-1221 <one line>` in COORDINATOR-QUEUE.md, with the list of app sync PRs. Kill processes by PID only.
