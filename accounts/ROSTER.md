# Account roster (Ruben, 13 Dec 2026)

- **Coordination runs in the cloud since 24 Dec 2026 (Ruben):** gm routines "coordinator round A" (:13) and "coordinator round B" (:43) run app-lanes/prompts/coordinator-round.md: merges into main and the workstream branches, promotions, CI prune, branch check, questions, round log in accounts/coord/round-log.md. The laptop round is off; the laptop session only steps in when Ruben asks.
One coordinator account, the rest are workers. Workers run a POOL: every worker routine picks the next ready story (accounts/WORKER.md; until 24 Dec 2026 the next free lane from accounts/LANES.tsv), so no story belongs to an account and an account that runs out of tokens costs nothing but capacity.

Reset = weekly usage reset, Europe/Amsterdam. Which account is which short id is kept off this public branch.

| short | role | weekly reset | environment | status |
|---|---|---|---|---|
| gm | COORDINATOR (main laptop profile; back since 2026-12-21T06:27:07Z) | Mon 05:00 |  | coordinating again since 2026-12-21T06:27:07Z (week reset Mon 21 Dec 05:00); cb coordinated 20 Dec 20:24Z to 2026-12-21T06:27:07Z |
| dd | worker | Sat 19:00 | env_01HbHFeemLQ4fW6LujbcA5tj | OUT since 2026-12-21T10:56:47Z (last heartbeat dd-2 run-end; week 100% on the 11:07Z usage), back Sat 26 Dec 19:00 |
| ag | worker | Tue 06:00 | env_019SSJUysNgTxqYoFhLBzNSK | active (BACK 2026-12-22T06:22:24Z: heartbeats since 04:49Z after the Tue 22 Dec 06:00 reset; week 1%) |
| jc | worker | Tue 13:00 | env_01YLHY8C83yhz6Fypux5C1nU | active (BACK 2026-12-22T11:1xZ: heartbeat jc-7 start 11:06Z) |
| rc | worker (coordinated 19 Dec 21:35Z to 2026-12-20T20:24:43Z) | Thu 22:00 | env_018TBEg7Eda5WJKWsRiQLpfM | OUT since 2026-12-20T20:41:04Z (last heartbeat rc-3; week at 100% on the 23:08Z usage), back Thu 24 Dec 22:00 |
| cx | worker | Sat 04:00 | env_01WK6ZPKD9iWuGcFBHgpKmeN | OUT since 2026-12-20T18:31:12Z (last heartbeat cx-7; week at 97% on the 17:07Z usage), back Sat 26 Dec 04:00 |
| rn | worker | Sat 10:00 | env_015GVpFusEhMrUFoCFYmFFV7 | OUT since 2026-12-21T21:30:43Z (last heartbeat rn-6 19:10Z, week at 99-100%), back Sat 26 Dec 10:00 |
| cb | worker (coordinated 20 Dec 20:24Z to 2026-12-21T06:27:07Z) | Sun 20:00 | env_01UJ7URiLvaWidXMWnqqSWK9 | active worker (normal 98% week stop; no coordinating reserve since 2026-12-21T06:27:07Z) |
| cc | worker | Sun 15:00 | env_019faZooBidcDpxZqvg8eYGn | active (BACK 2026-12-20T14:02:52Z: heartbeat cc-5 after the Sun 20 Dec 15:00 reset) |
| bb | worker (new 25 Dec 2026; GitHub user bobdebouwer-conduction) | Wed 06:00 | env_01VDAXKcTa9LihK9NbKXmopB | active since 2026-12-25T21:19:05Z (setup session: 8 pool routines, test run bb-1 heartbeat start 21:19:05Z); 16 workers until the 30 Dec 06:00 reset (temporary pool bb-9..bb-16: 4 Opus, 4 Sonnet; one-off 'bb extra workers off' at 06:15; Ruben 29 Dec) |

The laptop runs the setup of each worker headless after its reset (systemd user timers `worker-setup-<short>.timer`, script ~/.local/bin/worker-setup.sh, logs ~/.local/state/worker-setup/).

## Rules
- The coordinator account runs ONLY coordinator, merge and departed-prs, plus the laptop relays. No building, testing or measuring there: its tokens are for coordination.
- Workers run 8 pool routines each, named `pool <short>-<n>` (n = 1..8). Each pool routine gets these 27 git sources, all under https://github.com/ConductionNL/ (a routine can only clone and push its sources; cb and cc idled for a week on openregister + .github only): .github, openregister, buildiq, decidiq, design-system, dossiq, filinq, hermiq, humaniq, hydra, integriq, jira-migration, keepiq, larpinq, launchpad, learniq, nextcloud-vue, opencatalogi, pipelinq, planninq, portaliq, shillinq, stackiq, thematiq, versioniq, workspace-demo, and the fork tables (for the kind:tables stories; 30 Dec 2026: routines without it cannot build them).
- Health: every worker run appends a heartbeat to accounts/heartbeat/<short>.log. The coordinator marks an account OUT when its last heartbeat is older than 2 hours, with its expected return (the reset above), and BACK when heartbeats resume. Its lanes need no action: their leases expire after 75 minutes and other accounts' workers take them over.
- A new session on any account reads this file first. Only the coordinator account creates coordinator routines; a worker account only creates `pool` routines.

## How any session delegates work (binding for every session; since 24 Dec 2026 work is stories, not lanes)
- New work is a **story** (or an **epic** with stories) as a GitHub issue, never a lane (the lane file was removed on 24 Dec 2026). Format and labels: accounts/WORKER.md. An app's work goes in the app's repo, fleet-wide work in ConductionNL/.github, private work in ConductionNL/hydra. Add the story as a sub-issue of its epic (`POST /repos/ConductionNL/<epic repo>/issues/<epic>/sub_issues`, `sub_issue_id` = the story's issue id). Label it `status:ready` when it meets INVEST and is at most 8 points, otherwise `status:draft` and an Opus worker refines it.
- A story that changes behaviour gets an OpenSpec change whose plan.json carries `tracking_issue: <story number>`.
- The pool picks ready stories by `priority:N` within the hour on whichever account has tokens. Questions come back as `QUESTION:` comments with `status:needs-ruben`; answers are `DECIDED:` comments.
- Since 24 Dec 2026 nothing goes through a shared queue file: holding a PR is the `hold` label (with a one-line reason comment), questions for Ruben are `status:needs-ruben` issues, lessons for memory are `memory:` issues in ConductionNL/hydra (label `memory`), the merge log is accounts/coord/merges.log and red promotions are comments and `kind:fix` stories on the app's epic. The old queue, coord/hold.txt and accounts/FOR-RUBEN.md are frozen in accounts/archive/.
- Local work is only for what needs this laptop (the local Nextcloud, the Windows folders, upstream submissions by Ruben).
- Routines are created only by account setup (pool workers). The coordinator round runs on gm (app-lanes/prompts/coordinator-round.md).
- The migration from lanes to stories: bin/stories-migrate.py, ledger accounts/coord/stories-ledger.tsv (source -> repo#number).
