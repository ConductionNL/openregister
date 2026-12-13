> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane G6: KCC call screen (pipelinq + nextcloud-vue)
Gap #6 in feasibility.md. Board: kvk/PqContact (English name after ADR-007: check board-aliases.json in design-system),
design-system branch feat/kvk-screens.
Today pipelinq's TicketDetail has no side column, the knowledge base does not search on the call's subjects, and there
are no quick actions that write into Dossiq. Build generically (no KVK in code):
1. a detail page layout with a configurable side column (manifest config over nextcloud-vue widgets) for a contact
   moment / ticket: the person (phone masked), their organisation, running cases in Dossiq (linked via the case
   reference), earlier contact moments;
2. knowledge base suggestions driven by the ticket's subjects/topics (configurable source and match field);
3. quick actions that create things in another app through its API (e.g. a note on a Dossiq case, a task for a
   colleague, a request of a given type), declared in configuration, with permission checks before the write.
pipelinq demo data with KC-2026-nnnn references is on pipelinq branch feat/kvk-demo-example-set (PR #4435) and the
cast on openregister PR #11528: use them to check the page. Repos: pipelinq (development), nextcloud-vue (development).

## Extra task (coordinator, 30 Nov 13:00 UTC)
The pipelinq kvk example set (merged in #4435) mentions dossiq case numbers HR-2026-0nnn only in text; its tickets carry no `caseReference`. Dossiq #7577 (example set with those identifiers) is merged now: add lookups so the KC tickets link to their dossiq cases (e.g. KC-2026-2231 to HR-2026-0388 and HR-2026-0393), as a small separate pipelinq PR, keeping KvkExampleSetTest and validate_example_set.py green.

## Correction (coordinator, 30 Nov 14:35 UTC)
nextcloud-vue #2584 and #2585 target `development`, which is never released (nextcloud-vue develops on main). Recreate both on branches from origin/main (cherry-pick the feature commits, not development merges), PR `--base main`, close #2584/#2585 with a pointer to the new PRs, then merge on local green (Ruben authorised lanes to merge) and do the pipelinq lock bump once a release contains them.
