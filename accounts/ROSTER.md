# Account roster (Ruben, 13 Dec 2026)

One coordinator account, the rest are workers. Workers run a POOL: every worker routine picks the next free lane from accounts/LANES.tsv (accounts/WORKER.md), so no lane belongs to an account and an account that runs out of tokens costs nothing but capacity.

Reset = weekly usage reset, Europe/Amsterdam. Which account is which short id is kept off this public branch.

| short | role | weekly reset | environment | status |
|---|---|---|---|---|
| gm | COORDINATOR from Mon 15 Dec 05:00 | Mon 05:00 |  | waiting for tokens |
| dd | coordinator until gm has tokens, then worker | Sat 19:00 | env_01HbHFeemLQ4fW6LujbcA5tj | coordinating; pool dd-1..8 created DISABLED, enable on Monday |
| ag | worker | Tue 06:00 |  | to set up |
| jc | worker | Tue 13:00 |  | to set up |
| rc | worker | Thu 22:00 |  | to set up |
| cx | worker | Sat 04:00 |  env_01WK6ZPKD9iWuGcFBHgpKmeN | to set up |
| rn | worker | Sat 10:00 | env_015GVpFusEhMrUFoCFYmFFV7 | to set up |
| cb | worker | Sun 20:00 |  | to set up |
| cc | worker | Sun 15:00 |  | to set up |

## Rules
- The coordinator account runs ONLY coordinator, merge and departed-prs, plus the laptop relays. No building, testing or measuring there: its tokens are for coordination.
- Workers run 8 pool routines each, named `pool <short>-<n>` (n = 1..8).
- Health: every worker run appends a heartbeat to accounts/heartbeat/<short>.log. The coordinator marks an account OUT when its last heartbeat is older than 2 hours, with its expected return (the reset above), and BACK when heartbeats resume. Its lanes need no action: their leases expire after 75 minutes and other accounts' workers take them over.
- A new session on any account reads this file first. Only the coordinator account creates coordinator routines; a worker account only creates `pool` routines.
