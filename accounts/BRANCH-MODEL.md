# Branch model (Ruben, 14 Dec 2026)

Main stays green: work lands on a feature branch first. Main accepts pull requests only from `feature/*`, `hotfix/*`, `dependabot/*` and `release/v*`; the shared Branch Protection check enforces it and is required on every fleet app's main (ConductionNL/.github#1057). `development` and `beta` are read-only everywhere (only nextcloud-vue keeps development).

## Where your work goes
| Work | Branch you cut from | PR target | Who merges |
|---|---|---|---|
| Performance lanes (perf-*, bench, measure follow-ups) | `feature/performance` | `feature/performance` | you, after your own checks |
| Refactoring (OpenRegister restructuring: unit-lane-*, modularity-*) | `feature/refactoring` | `feature/refactoring` | you, after your own checks |
| Test coverage (cov-*, audit-excl-*) | `feature/test-coverage` | `feature/test-coverage` | you, after your own checks |
| A build change (build-<app>, one openspec change) | `main` | `main`, from a branch named `feature/<change>` | the coordinator, when CI is green |
| A fix (live, ovf, fix lists) | `main` | `main`, from `feature/fix-<short-name>` | the coordinator, when CI is green |
| An urgent fix | `main` | `main`, from `hotfix/<short-name>` | the coordinator |

- **Merging into a workstream branch yourself:** feature branches carry no ruleset, so `gh pr merge <n> --merge` works from the sandbox. Use a merge commit, never squash (Ruben, 14 Dec). Verify first exactly as your lane says; a red you introduce on a feature branch reaches nobody but blocks the daily promotion.
- **PRs to main** (build changes, fixes): do NOT put `[skip ci]` in the title or the head commit, so the required checks run; write `MERGE PLEASE` and the coordinator merges when CI is green.
- **Promotion:** once a day the coordinator merges main into each workstream branch and opens or updates its PR to main; the PR stays ready (Ruben, 20 Dec 2026). Every round merges it (merge commit) when the full CI is green. A red promotion goes to the app lane as goal 1 (a DECIDED line names the red): fix it on the workstream branch, CI reruns on that push.
- Branch from `origin/feature/<stream>` and merge its latest state into your branch just before you open the PR; the coordinator keeps the workstream branch current with main.
- No `[skip ci]` anywhere (14 Dec): the workflows of every fleet app react only to main and stable*, so feature branches and the state branch start no runners on their own.
