# Recreating the KvK lanes on another account

Routines belong to the account that created them. After an account switch, RemoteTrigger only sees the new account's routines.

1. Live lanes on 5 Dec 08:20 UTC: RHP, BHP, FD, FD3. Each one has `accounts/<LANE>.json` here, with `old_id_on_cody` and a `create_body`.
2. Recreate a lane only when the old one has stopped firing. Check that the newest timestamp in `log/<LANE>.md` is older than 90 minutes, or that the old account is out of tokens. Then do a RemoteTrigger create with `create_body`. If the new account has a different environment, change `environment_id` first.
3. On the new account, list the routines and disable every older KvK routine that names `kvk-demo/state` and duplicates a lane that is still running. Two routines on one lane work the same queue twice.
4. A lane whose log ends with DONE needs no routine.
5. Write the new ids in the coordinator ledger, and in a line in `log/<LANE>.md`.

## Switch of 6 Dec 15:30 UTC: Danny -> acct5 ("Claudia Code", account 33d674c5, environment env_019faZooBidcDpxZqvg8eYGn)
- The Danny routines keep firing on Danny's budget, but the coordinator can no longer run, enable or disable them.
- Standby copies on acct5, created DISABLED: KPB trig_01VFVBYjduMpUf8rfzj3Qxsi (:17) and KCO trig_01RkfFuqesZKrN4hAXCLecP4 (:27). Bodies are in accounts/KPB.json and accounts/KCO.json.
- Takeover rule: when log/KPB.md has no line for 60+ minutes and no RUNNING in the last 60 minutes (Danny out of budget or stopped), enable the acct5 KPB and run it. Enable the acct5 KCO at the same time. Danny's copies cannot be disabled from acct5, so the Lease rule is the guard against a double run.
- BHP: no copy. It is wrapping up (Zuiddrecht and Baarn have no known points left). RHP, FD and FD3 stay paused, with bodies in their own json files.
- acct5 already runs 13 app-lane routines (minutes 03, 04, 19, 23, 24, 28, 29, 33, 39, 43, 45, 54 and 57), so "Too many tasks" is likely: retry once.
- 6 Dec 16:24 UTC: Danny's KPB wrote nothing at 16:17 (most likely out of budget). The acct5 KPB copy trig_01VFVBYjduMpUf8rfzj3Qxsi and the acct5 KCO trig_01RkfFuqesZKrN4hAXCLecP4 are ENABLED (:17 and :27), and KPB was run once at 16:23. The Lease rule guards against a double run if Danny revives.
- 6 Dec 17:24 UTC: KPB DONE. The acct5 KPB trig_01VFVBYjduMpUf8rfzj3Qxsi and KCO trig_01RkfFuqesZKrN4hAXCLecP4 are disabled again.
- 6 Dec 17:46 UTC, backlog round (Ruben): new lane KPS trig_01JpehCwYbmNjkQMFuaeRgFf (:07, acct5, enabled). KPB trig_01VFVBYjduMpUf8rfzj3Qxsi and KCO trig_01RkfFuqesZKrN4hAXCLecP4 re-enabled; KCO now reads log/KPB.md and log/KPS.md and keeps DONE as the last line.
