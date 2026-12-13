> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KRX: fix the dossiq regression that hides a case's header actions (build, Opus; 7 Dec 2026)

**Found by the movie session, 7 Dec.** In the KvK demo, the registration case HR-2026-0412 (Bakkerij De Gouden Korst, stage Beoordeling, with the "Wat nu? Besluiten" panel) no longer shows its header actions "Aanvulling vragen", "Weigeren" and "Inschrijving bevestigen". The header holds only the layers button and "Meer".
- **Good:** dossiq 30dbc5db9a71029358cde47aa6e49a23a820777c.
- **Bad:** 13368b33 and b8f722e4 (both on development).
- **Not the cause:** the nextcloud-vue dev.58 bump; 13368b33 is before it.
- **Suspects in the range:** dossiq #8550 (retire CaseActionProvider; the edge guard refuses a case handled elsewhere) and #8552 (move inputs accepted, not offered on every stage).

Work:
1. Bisect 30dbc5db..13368b33 on dossiq development (`git log --oneline 30dbc5db..13368b33`). Find the commit that removes the header actions for a case in a stage with outgoing decision edges, and read why.
2. Fix it on development, generically. The header must offer the stage's outgoing actions to a user who may take them, as it did at 30dbc5db. Keep the intent of the suspect change: a case handled elsewhere still refuses the edge. Read what #8550 and #8552 meant to do, and keep both behaviours.
3. Add a unit test that fails before the fix and passes after: a case in Beoordeling with three outgoing edges shows three header actions to its handler.
4. Verify on a GitHub runner that the KvK demo shows the three actions on HR-2026-0412. Use workspace-demo's image or measure workflow with `-f dossiq_ref=<fix sha>` (see docs and earlier logs); boards `kvk-DqCase` or the case page row in `.github/compdiff/kvk.tsv`. Also check that the Zuiddrecht case header still shows its actions.
5. Merge your own verified PR ([skip ci]); NEEDS-COORDINATOR if refused. Then write `FOR workspace-demo: kvk DOSSIQ_REF=<full 40-char merged SHA> (header actions back on HR-2026-0412; contains 30dbc5db..development incl. #8733 Behandeld door)`, then `DONE` as the last line.

Rules: BUILD-BRIEF.md applies. Generic code, named by what it does. Never add Co-Authored-By or Signed-off-by. Kill processes by PID only. The Lease rule applies.

## Item 2 (7 Dec ~10:40, from the movie session): Sanne cannot finish Fenna's move case, so the film's ending is false
Take 47794157458 (dossiq 24745a57, openregister 8979f3cd; artifact movies-kvk, record.log lines 59-156) shows this, and so does the take online now:
- Sanne handles Fenna's "Verhuizing doorgeven" case (2026-4833, id f71e975b-...). Every call to GET /apps/dossiq/api/case/<id>/lifecycle returns 403 {"detail":"Not authorized"}, from 10:25 to 10:31 in the log. GET /apps/openregister/api/v1/objects/dossiq/case/<id>/grants and GET /apps/portaliq/api/proposals also return 403.
- Her "Verhuizing inschrijven" (result Verhuisd) never takes. The case page shows a loading icon for 20+ s at a time.
- Fenna's Mijn KVK status page still shows Ontvangen, 0 van 1 stappen klaar, Dag 1 van 14, under the caption "En Fenna ziet dat haar verhuizing is ingeschreven".

Suspect: the edge guard ("refuses a case handled elsewhere", dossiq #8550). The case comes in from the portal intake with no handler or team that includes Sanne, so she may not move it. HR-2026-0412 works because it has its team.

Fix rules:
- Procedures are configuration (Ruben, dec 182). The intake of a case type must hand the case to the team its case type names (or to its handling team), in config or the kvk example set, not in a kvk special case in code. If dossiq lacks a generic 'intake assigns the case type's team' option, build that generically and switch it on in the kvk example set.
- Keep the guard's intent: a case truly handled elsewhere still refuses. Find why the portaliq proposals and openregister grants calls also return 403 for her, and fix those the same way (rights through the team, not an exception).
- Test: a portal-intake case of a type with a team can be moved by a member of that team; a non-member still gets 403.
- Verify on a runner with the kvk movie flow (step 'register' plus the move): Sanne's "Verhuizing inschrijven" takes, there are no 403s in the record log, and Fenna's status page shows the move as registered (Ingeschreven or Verhuisd, steps done). Check Zuiddrecht's case flow is unchanged.
- Then write `FOR workspace-demo: kvk DOSSIQ_REF=<sha> OPENREGISTER_REF=<sha> [PORTALIQ_REF=<sha>]` with full SHAs, then DONE as the LAST line.

### Item 2, Ruben's decision (7 Dec ~11:45): Sanne CLAIMS the case in the film. No access-rule change.
dossiq#8876 (teamHandlesUnclaimed) is CLOSED unmerged. REQ-ACC-10 'claim before acting' stays as it is. portaliq#3964 (the proposals 403, the kvk review-proposal config) stays merged.
Do now:
1. In workspace-demo `movies/kvk/movie.js` (and captions.nl/en.json), Sanne picks up Fenna's move case 2026-4833 from her work queue with the product's own claim control (a visible click: "Oppakken" or whatever dossiq's claim action is called in her queue or on the case header), then registers the move. Calm pacing, visible mouse travel, no URL jump. Add a short caption for the claim, in the house style: sentence case, no full stop, no em-dash.
2. If dossiq has no claim control a team member can use on an unclaimed portal case, say so in your log as NEEDS-COORDINATOR (decision). Do not build an access change.
3. Verify on a runner (movie kvk): no 403 on case f71e... after the claim, the move registers, Fenna's status page shows it registered, and the header actions on HR-2026-0412 still show.
4. Then write `FOR workspace-demo: kvk WORKSPACE_DEMO_REF=<sha> DOSSIQ_REF=24745a57d4affc6acfa89feafb099ca45cbf407b OPENREGISTER_REF=8979f3cde6cbda5286da1493c30e8c406e4bdc52 PORTALIQ_REF=<sha with #3964>` (full SHAs), then DONE as the LAST line.
