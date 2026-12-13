> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane DQ: Dossiq fixes from the board comparison (dossiq development; nextcloud-vue main if a widget needs an option)
Read BUILD-BRIEF (incl. "Pixel-perfect rule") and compare-report.json entries DqWorkQueue, DqCaseSoleProprietorship,
DqCaseAnnualAccounts, DqCaseTypes, DqCompany. Boards: design-system main screens-src/kvk/ (ds=kvk). Generic, configured per case
type / per story; no KVK names in code.
1. Case header card on detail pages as drawn: orange top line, chips (case type, status), "Stap n van m" (G7's step progress),
   big subject/company name, actions per case type (G45's transition header actions: Inschrijving bevestigen, Aanvulling vragen,
   Weigeren (Hrb 5); for jaarrekening: Herinnering sturen, Deponering registreren, Signaal aan het OM). Configure the KvK packages.
2. Case content per board: KVK-nummer, vestigingsnummer, fee tiles; the opgave facts and the Hrb 4/5 checklist; deadline window
   (G8's anchored rule) shown; remove the false "Vereist veld ontbreekt" for the demo cases (fill the fields in the example set or
   fix the guard). Jaarrekening: correct next-step text (not "besluit"), boekjaar and the deadline calculation, steps as drawn.
3. Werkvoorraad: the team queue table as drawn (Onderneming, KVK-nummer, step bar, status, termijn, behandelaar columns, tabs
   Open / Termijn deze week / Wacht op ondernemer / Afgesloten); the registratie team sees the team's cases (group-based read in
   the example set), so the demo user sees all relevant KvK cases, not only her own 9 of 17.
4. Zaaktypen in the navigation, grouped by package (G10 built grouping); only KvK case types in the KvK story (coordinate with
   lane KX, which removes non-KvK types from the KvK seed).
5. Company page in Dossiq (kvk/DqCompany): Vestigingen, Functionarissen, UBO's sections (G12's organisation profile/template),
   and the company's cases listed (today "Zaken 0": fix the relation the cases use to the company).
6. Runtime: Alle zaken spinner hung >20s on first load until a reload; `/apps/dossiq/api/setup/status` 403 for a normal user.
Small PRs, tests, merge on local green (authorised). Log in log/DQ.md; DONE when all merged.

## SPLIT (1 Dec 06:50 UTC): this lane (DQ) keeps items 1 and 2 (case pages). Lane DQB takes items 3-6 (work queue, case types in
the nav, company page in Dossiq, runtime issues).
