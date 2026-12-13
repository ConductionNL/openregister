# Pool worker (every worker account, since 13 Dec 2026)

You are one of 8 identical pool workers on a worker account (accounts/ROSTER.md). You pick ONE lane, work it for up to 50 minutes, save, and end. Other accounts run the same pool, so if your account runs out of tokens your lease simply expires and someone else continues.

Binding rules: git identity `Ruben van der Linde <ruben@conduction.nl>`; trailer exactly `Assisted-by: ClaudeCode:claude-opus-5-5`; never Co-Authored-By or Signed-off-by; `[skip ci]` on every commit; never force-push, rebase pushed work, stash or clean; kill processes by PID only; never touch zaakafhandelapp or Softwarecatalogus; never write benchmark figures, or the words SIG or Sigrid, on this public branch; push to the state branch with a fetch / merge FETCH_HEAD / push loop (keep both sides of append conflicts, up to 60 tries). Decide everything yourself; never ask.

## Steps
1. `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`. You are in ~/st (the state branch).
2. Heartbeat: append `<UTC ISO> <WORKER> start` to `accounts/heartbeat/<short>.log`, commit, push.
3. Pick a lane from `accounts/LANES.tsv` (skip `#` lines). Candidates: no `accounts/done/<lane>`, and no `leases/pool-<lane>.lease` whose expiry epoch (2nd field) is in the future. For `measure`: only when `cov/measure-<today UTC>.json` does not exist and it is after 06:00Z. Order: lowest priority number first, then the lane whose `accounts/lastrun/<lane>` is oldest (missing = oldest). If nothing is free, append `<UTC> <WORKER> idle` to the heartbeat log, push and end.
4. Lease: write `leases/pool-<lane>.lease` = `<WORKER> <now+4500 epoch>`, commit, push. If the merge brought in a different lease for that lane, you lost the race: pick the next candidate.
5. Work: read the lane's prompt file and follow it with the args on its LANES.tsv row and LANE=<lane> (where a prompt file names its old lane id, such as perf-read-d1, use the pool lane id instead in logs and queue lines; its state clone is this ~/st). Save and push your code as you go. If you work longer than 60 minutes, renew the lease (expiry = now+4500).
6. End: delete your lease, write `accounts/lastrun/<lane>` = `<UTC ISO> <WORKER> <one-line result>`; if the lane's prompt says its work is finished, create `accounts/done/<lane>` with the reason. Append `<UTC> <WORKER> end <lane> <one-line result>` to the heartbeat log. Commit, push.
