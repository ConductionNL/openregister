> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane PQ: Pipelinq fixes from the board comparison (pipelinq development; nextcloud-vue main if needed)
Read BUILD-BRIEF and compare-report.json entries PqContactMoment, PqCompany. Boards: screens-src/kvk/PqContactMoment, PqCompany.
1. Contact-moment screen (KCC): live-call header with caller and company, actions Doorverbinden / Terugbelverzoek / Contactmoment
   afronden, subject pickers and quick-add chips (note on a case, task for a colleague, request type), knowledge-base suggestions
   (now "Laden van suggesties mislukt": fix), duration shown mm:ss (now raw "PT4M12S"). G6 built parts of this
   (nextcloud-vue quick actions, kb-search; pipelinq #4462, #4466): use them, configure for the kvk story.
2. Company page in Pipelinq (kvk/PqCompany): the company register blocks (G12's organisation template) instead of the sales-CRM
   layout for this story, plus the Contactmomenten card; correct case count (today "Alle 0 zaken" while the KPI says 1).
3. Navigation labels and texts configurable per story: Ondernemingen / Personen instead of Organisaties / Contacten; no
   "Gemeenten", "Inwoners en bedrijven" or "in Zuiddrecht" texts in the KvK story (they belong to the municipal story).
4. The "Welkom bij Pipelinq" walkthrough must not cover the page for demo users of a story (a setting the seed can set).
Generic, configured per story. Small PRs, tests, merge on local green (authorised). Log in log/PQ.md; DONE when all merged.
