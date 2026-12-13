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

## Switch of 7 Dec 07:57 UTC: acct5 -> prive ("Ruben van der Linde (prive)", account 346312e8, environment env_01XHYQn1Nge2LkTzXffmFNBc)
- Old lanes on prive DISABLED: KD trig_01JJ1QD5TmBBmRzCBYz1GRBm and TQ trig_013ksqWTU9bYYwiovESdAMR1 (both DONE); ZR trig_019wWpsK97BDYShjTtpGy277 and KS trig_01MXvc861J5mAx8GdsGmUbEU (no log line since 30 Nov / 1 Dec, work long done); LFD trig_019rpwPwjTpqbcDSfvhLzZZq (the La Frankendesk film is final). All five still fired every hour.
- acct5 keeps running CB, KPS and KCO on its own budget, and they cannot be controlled from prive.
- Standby copies on prive, DISABLED: CB trig_012LYgppCZ7z2WuU1SDqc3Zw (:51) and KCO trig_01GrRkFRMrma2SnG3hSDwdyG (:27). No KPS copy: it is product work and no film waits on it.
- Takeover rule: if log/CB.md is silent for 60+ minutes, enable both prive copies (the Lease rule guards a double run).
- 7 Dec 08:54 UTC: TAKEOVER. acct5 is out of budget (CB silent 61 min since its 07:52 lease, KPS missed its 08:07 slot). The prive CB trig_012LYgppCZ7z2WuU1SDqc3Zw and KCO trig_01GrRkFRMrma2SnG3hSDwdyG are ENABLED, and CB ran at 08:53. KPS's product work is paused (no copy).

## Switch of 8 Dec 05:30 UTC: prive -> acct3 ("al gorithm", account 6d641f06, environment env_019SSJUysNgTxqYoFhLBzNSK)
- 12 old routines on acct3 DISABLED, all finished or paused, each fire only reading DONE or PAUSED: TQC x3, FD x3, FD2 x3, FD3 x3 (ids in the 8 Dec ledger line).
- The prive account was silent: PG had no line since 7 Dec 18:37. Taken over on acct3: PG trig_01VDm2KhcDobjogdZm4g3VXZ (:11) and KCO trig_01798fjgiCQVgvPoPDU7h2p3 (:27, PG only), both ENABLED. The prive PG and KCO cannot be disabled from here; the Lease rule guards against a double run if prive revives. CB, KRX and KPS need no copy (done, handed off, or paused).

## Switch of 8 Dec 17:48 UTC: acct3 -> acct4 ("juan.claude", account 58ad9354, environment env_01YLHY8C83yhz6Fypux5C1nU)
- acct3 hit its WEEKLY limit (resets 15 Dec 05:00 Europe/Amsterdam), so the acct3 PG trig_01VDm2KhcDobjogdZm4g3VXZ and KCO trig_01798fjgiCQVgvPoPDU7h2p3 stop firing on their own and cannot be controlled from acct4.
- acct4 lists 20 old routines (KMB/KMC/KMD, RHX/RHY/RHZ, LFX, app helper lanes, one-off check-ins), ALL already disabled. Nothing to disable.
- PG is NOT recreated on acct4: all PG code is merged, and the only open items need the live :8080 instance (site e2e 6/7, launchpad 5, mijn task 8 live run), which the laptop agent owns. When those are done, the coordinator closes log/PG.md with DONE.

## 13 Dec 08:25 UTC: work moved to the cloud on Danny Deploy (29d88f6b, env env_01HbHFeemLQ4fW6LujbcA5tj)
WSL on the laptop crashed repeatedly overnight (it took ~/kvk-demo and the local agents with it). Ruben: put all work in cloud lanes. New hourly lanes, ENABLED:
- FRK trig_01XEem1L5w8ca7gahkas5mM6 (:13): review + publish the re-recorded La Frankendesk film, ministry loose ends, queue line.
- CIP trig_016n9pHWZVCUdLWKuQfKgLbf (:23): read the caller proof for .github #1048-#1054, update their proof lines, delete proof branches. NEVER merges .github.
- WSP trig_01LokKCmeiqyi1ZPqENYXJFh (:43): launchpad Workspace ADR-124 budget (mount cost), proven in CI, merges its own verified PRs.
Each stops when its log ends with DONE; disable the routine then.
