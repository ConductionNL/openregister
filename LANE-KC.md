> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KC: square corners everywhere in the KvK style (Ruben, 5 Dec 2026)

Ruben saw rounded corners in the published KvK movie (https://identity.conduction.nl/movies/media/demo-kvk.mp4) on the Dossiq case page: the "Wat nu? Besluiten" card, the tab panel (Overzicht / Bestanden) and the card "Adres in de BAG". His decision: **everything square in KvK**. Every card, panel, container and tab panel in every app (Dossiq, Launchpad, OpenRegister, Decidiq) gets radius 0 in thematiq's `kvk` set. Buttons, fields and selects keep the set's 4px control radius, and dialogs keep 8px.

Cause found by the coordinator: thematiq `css/token-overrides/kvk.css` already sets `--cn-surface-radius: 0px` and `--cn-detail-header-card-radius: 0px`, but `--nldesign-nc-border-radius-container` and `-container-large` are still 8px, and the Dossiq case page cards use those. Fix it in the kvk set only (`body[data-token-set=kvk]` or the kvk files). Never change the shared defaults or another set.

Steps:
1. A PR on thematiq development for the kvk set. Check that it reaches the Dossiq case page (dossiq DqCase) and the cards named above, plus any other rounded surface you find on the KvK screens (Launchpad widgets, OpenRegister detail, Decidiq).
2. Measure on a GitHub runner: `gh workflow run image.yml -R ConductionNL/workspace-demo --ref main -f demo=kvk -f boards=<the KvK boards> -f push=false -f thematiq_ref=<head sha>`, and look at the DqCase screenshots for square corners. The 8 KvK boards must stay at their exit (0 high, at most 2 explained medium).
3. Merge your own verified PR (`gh pr merge --admin --squash`, subject ending in [skip ci]). If the merge is refused, write NEEDS-COORDINATOR.
4. Write `FOR workspace-demo: #12 kvk THEMATIQ_REF=<merge sha>` (the KvK movie is re-recorded on it), then `DONE` as the last line of log/KC.md.

Rules: BUILD-BRIEF.md applies (Lease rule, runners only, [skip ci], merge development into a pushed branch, never rebase it). Other styles are not yours: Baarn/Zuiddrecht is BHP, Rijkshuisstijl is RHP and Frankendesk is FD3.
