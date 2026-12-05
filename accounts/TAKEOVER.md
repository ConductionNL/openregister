# Recreating the KvK lanes on another account

Routines belong to the account that created them. After an account switch, RemoteTrigger only sees the new account's routines.

1. Live lanes on 5 Dec 08:20 UTC: RHP, BHP, FD, FD3. Each one has `accounts/<LANE>.json` here, with `old_id_on_cody` and a `create_body`.
2. Recreate a lane only when the old one has stopped firing. Check that the newest timestamp in `log/<LANE>.md` is older than 90 minutes, or that the old account is out of tokens. Then do a RemoteTrigger create with `create_body`. If the new account has a different environment, change `environment_id` first.
3. On the new account, list the routines and disable every older KvK routine that names `kvk-demo/state` and duplicates a lane that is still running. Two routines on one lane work the same queue twice.
4. A lane whose log ends with DONE needs no routine.
5. Write the new ids in the coordinator ledger, and in a line in `log/<LANE>.md`.
