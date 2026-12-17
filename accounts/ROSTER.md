# Account roster (Ruben, 13 Dec 2026)

One coordinator account, the rest are workers. Workers run a POOL: every worker routine picks the next free lane from accounts/LANES.tsv (accounts/WORKER.md), so no lane belongs to an account and an account that runs out of tokens costs nothing but capacity.

Reset = weekly usage reset, Europe/Amsterdam. Which account is which short id is kept off this public branch.

| short | role | weekly reset | environment | status |
|---|---|---|---|---|
| gm | COORDINATOR (since Mon 14 Dec, main laptop profile) | Mon 05:00 |  | coordinating |
| dd | worker from Sat 19 Dec | Sat 19:00 | env_01HbHFeemLQ4fW6LujbcA5tj | OUT until Sat 19 Dec 19:00 (94% of its week); pool dd-1..8 exist DISABLED, enable after the reset in a ~/.claude-dd window |
| ag | worker | Tue 06:00 | env_019SSJUysNgTxqYoFhLBzNSK | OUT since 2026-12-17T18:28:10Z (last heartbeat; week at 96% on the 15:37Z usage), back Tue 22 Dec 06:00 |
| jc | worker | Tue 13:00 | env_01YLHY8C83yhz6Fypux5C1nU | active (pool jc-1..8 created 15 Dec 17:44-17:46Z); env has no setup script, but workers run accounts/ENV-INSTALL.sh themselves (~10 min, playwright step fails, /opt/pw-browsers works), so stack lanes run |
| rc | worker | Thu 22:00 | env_018TBEg7Eda5WJKWsRiQLpfM | active (pool rc-1..8 created 17 Dec 21:02-21:04Z; first heartbeat 21:07Z); env runs its setup script |
| cx | worker | Sat 04:00 | env_01WK6ZPKD9iWuGcFBHgpKmeN | OUT since 2026-12-14T04:15:28Z (budget-stop, week at the 95% cap), back Sat 19 Dec 04:00 |
| rn | worker | Sat 10:00 | env_015GVpFusEhMrUFoCFYmFFV7 | OUT until Sat 19 Dec 10:00, setup timer 10:05 |
| cb | worker | Sun 20:00 | env_01UJ7URiLvaWidXMWnqqSWK9 | OUT since 2026-12-16T03:59:57Z (budget-stop, week at 96%), back Sun 20 Dec 20:00 |
| cc | worker | Sun 15:00 | env_019faZooBidcDpxZqvg8eYGn | OUT since 2026-12-16T04:56:07Z (budget-stop, week at 96%), back Sun 20 Dec 15:00 |

The laptop runs the setup of each worker headless after its reset (systemd user timers `worker-setup-<short>.timer`, script ~/.local/bin/worker-setup.sh, logs ~/.local/state/worker-setup/).

## Rules
- The coordinator account runs ONLY coordinator, merge and departed-prs, plus the laptop relays. No building, testing or measuring there: its tokens are for coordination.
- Workers run 8 pool routines each, named `pool <short>-<n>` (n = 1..8).
- Health: every worker run appends a heartbeat to accounts/heartbeat/<short>.log. The coordinator marks an account OUT when its last heartbeat is older than 2 hours, with its expected return (the reset above), and BACK when heartbeats resume. Its lanes need no action: their leases expire after 75 minutes and other accounts' workers take them over.
- A new session on any account reads this file first. Only the coordinator account creates coordinator routines; a worker account only creates `pool` routines.

## How any session delegates work (binding for every session, 13 Dec 2026)
- Code, tests, measuring, merging lanes: never as local agents and never as new routines. Write a prompt file (`app-lanes/prompts/<lane>.md`, self-contained, ends by saying when the lane is finished) and add ONE row to `accounts/LANES.tsv` (lane, priority, prompt, args). The pool picks it up within the hour on whichever account has tokens.
- A one-off task is a lane too: its prompt says "when done, say finished", and the worker creates `accounts/done/<lane>`.
- Local work is only for what needs this laptop (the local Nextcloud, the Windows folders, upstream submissions by Ruben).
- Routines are created only by account setup (pool workers). Coordinator, merge and departed-prs are pool lanes (priority 1, every ~55 min) since 13 Dec; Ruben is not in the loop except for accounts/FOR-RUBEN.md.
