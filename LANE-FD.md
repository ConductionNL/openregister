> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane FD: La Frankendesk pixel comparison (ConductionNL/frankendesk main; write "La Frankendesk" in prose)
Ruben, 1 Dec 2026 10:55: the same board-versus-live comparison as KvK and Zuiddrecht, for La Frankendesk.
1. Wire compdiff into frankendesk's Image workflow exactly as zuiddrecht does (read zuiddrecht's .github/workflows and
   .github/compdiff/; design-system scripts/screens/compdiff with `--ds frankendesk` against screens-src/frankendesk
   boards; map each board to its live URL and the user the board shows; dismiss first-run tours; upload artifact
   compdiff-frankendesk). Report-only in the first PR; merge on green.
2. After the first main run: commit .github/compdiff/baseline.json from that run and turn on the guard in a second PR,
   so La Frankendesk is protected like Zuiddrecht.
3. Log the main run id and the counts per board in log/FD.md, then write `READY-FOR-ARTIFACT <run id>`; the
   coordinator builds the comparison page from that artifact.
4. Then: for each board, fix differences that are La Frankendesk configuration (seed, frankendesk token set) per the
   configuration rule in BUILD-BRIEF; anything in shared code goes behind an option with the old default.
Note: cloud runs cannot download Actions artifacts (blob host blocked); read the counts from the job log (kvk-demo#5
made compdiff print each report in the log). DONE when 1-3 are merged and the coordinator confirms the page.

## Reactivated 2 Dec 2026 ~13:35: pins, seed and data for the v2 build in workspace-demo
The frankendesk repo is frozen; work in ConductionNL/workspace-demo demos/frankendesk (apps.env pins, seed, data:
Ines's 9 cases, agenda, contacts, documents per the v2 boards). Carry FD2/FD3 pin needs. Write MEASURE-REQUEST
frankendesk when FD2 and FD3 report their boards built.
