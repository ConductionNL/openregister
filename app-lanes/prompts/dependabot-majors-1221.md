# Lane dependabot-majors-1221 (Ruben, 21 Dec 2026: test and merge the parked major dependabot bumps)

Read accounts/WORKER.md first. Repos: decidiq, planninq, thematiq, dossiq, launchpad (open dependabot PRs with a major bump: GitHub Actions checkout/setup-node/docker actions, @nextcloud/dialogs 8, clsx 2, prism-react-renderer 2, @cyclonedx 7).

Per PR: merge main into it (or recreate on a feature/dependabot-<pkg>-<app> branch if the dependabot branch is stale), fix what the major version breaks (API changes, imports, config), run npm ci, the build, vitest and lint for that app; for Actions bumps check the workflow still parses and the job runs. When green, mark it ready / write READY <repo>#<n> so the round merges it. A bump that needs real design work: write one QUESTION line with the reason and leave it.

End heartbeat: `end dependabot-majors-1221 <n> merged-ready, <n> questions`. Create accounts/done/dependabot-majors-1221 when none are left.
