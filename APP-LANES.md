# App lanes: who builds what (coordinator, 5 Dec 2026)

Brief: APP-LANE.md. Scope files: app-lanes/<lane>.txt (OpenRegister and integriq are split by open-task load; the other lanes take every open change of their repo). Logs: app-lanes/log/<lane>.md. Account setup: accounts/ACCOUNT-SETUP.md.

| Account | Lanes |
|---|---|
| A (coordinator's current account) | or-01 .. or-06, integriq-1, integriq-2, opencatalogi, hermiq |
| B (new) | or-07, or-08, or-09, keepiq, filinq, thematiq |
| C (new) | or-10, or-11, or-12, shillinq, buildiq, decidiq |
| D (new) | humaniq, stackiq, larpinq, learniq |

Already running and unchanged: helpers dossiq-1..5, pipelinq-1, portaliq-1..4, the demo lanes, the integrator, verify-and-archive (dossiq, pipelinq, portaliq and launchpad work stays with them), the KvK coordinator's lanes.
Measured 5 Dec 07:30Z: openregister 268 changes / 893 open tasks, integriq 40/98, dossiq 25/117, opencatalogi 15/45, hermiq 16/31, keepiq 8/26, thematiq 24/20, filinq 13/19, shillinq 7/19, buildiq 3/16, learniq 4/12, decidiq 4/10, humaniq 3/7, pipelinq 5/6, stackiq 3/5, portaliq 3/4, launchpad 4/2, larpinq 1/1, versioniq and planninq 0.
If an account does not come online, the coordinator moves its lanes to an account that did.

## Added 5 Dec 09:15Z (Ruben): lanes on the 10:00 UTC account
or-x1 .. or-x6 (OpenRegister overflow), dossiq-1 (method-decomposition, 54 tasks), dossiq-2 (procedures-are-configuration, duplication-to-abstractions, case-access-declared-not-guarded; 35), dossiq-3 (the other 24 changes; 41), pipelinq, launchpad, portaliq. List: accounts/NEW-ACCOUNT-LANES.txt. Same day: cross-repo tasks are built in their repo by the lane (APP-LANE.md), and DONE lanes take overflow work (app-lanes/OVERFLOW.md).
