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
