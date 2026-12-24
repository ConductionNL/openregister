# Moving or restarting a lane on another account

Every app lane's routine is in `accounts/ALL-LANES/<lane>.json` (environment `__ENV__`). A lane's whole memory is on this branch (`app-lanes/log/<lane>.md`, START lines with their pushed branches, leases), so a lane can run on ANY account and resumes exactly where the last run stopped.

When to restart a lane on your account:
- `bash briefs/lane-health.sh` (or the coordinator) lists it as STALLED: no new line in its log for more than 90 minutes while its last line is not DONE. That happens when its account ran out of tokens or was switched off.
- Then: RemoteTrigger create from `accounts/ALL-LANES/<lane>.json` with `__ENV__` replaced by this account's environment id, run it once, and append `- <UTC> <account> TAKEOVER <lane>: <trigger id> (old account stalled) [skip ci]` to COORDINATOR-QUEUE.md. Never restart a lane that is not stalled (two copies would work the same list; leases limit the damage but waste the run).

The OpenRegister overflow lanes `or-x1` .. `or-x6` are for a second account with spare capacity: scope `app-lanes/or-x<n>.txt`.
