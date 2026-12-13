> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KX: KvK demo data and setup fixes (openregister main: example sets; dossiq/pipelinq development: their kvk fragments;
# ConductionNL/kvk-demo main: seed and image)
Read BUILD-BRIEF and compare-report.json. Fix the data and configuration gaps the comparison found:
1. Groenwerk Van Dijk B.V. (90733105) shows Polderweg 5, Zwolle instead of Veenbloemweg 5, Amersfoort (cast.md): find which
   source the page reads (mock KVK register row vs the cast/kvkCompany) and make them agree; the company's cases must link to it.
2. The KvK environment shows 52 case types: only the KvK packages (+ bezwaar-beroep) belong in the KvK stack; stop installing the
   municipal/English demo types there (kvk-demo seed), and say how in the README.
3. Hide service accounts ("admin", "openregister") from "Vind een collega"/people pickers for demo users; no first-run
   walkthroughs for the demo users (Nextcloud firstrunwizard off, app walkthroughs marked seen by the seed).
4. Fill the start pages' data: agenda items for the staff (Calendar events with offsets: afspraken with ondernemers, team
   overleg), a few intranet news items, recent files (werkinstructies as files), so "Vandaag", agenda and news are not empty.
5. KVK-account sign-in on the login page: configure the kvk-demo's Keycloak (realm kvk) as an OpenID Connect provider named
   "KVK-account" so TQ's login shows the button (local demo stacks use Keycloak, never OpenConext).
6. Mail: once lane TQ item 1 (thematiq amp scoping) is merged and released, install Mail in the seed and add demo mailboxes only
   if a local mail service exists in the stack (zuiddrecht has greenmail?); otherwise keep Mail installed without accounts.
Merge on green (authorised; kvk-demo merges when its Actions image + smoke + PX job pass). Log in log/KX.md; DONE when all merged.
