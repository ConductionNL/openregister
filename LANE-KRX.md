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
