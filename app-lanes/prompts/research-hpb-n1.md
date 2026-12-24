> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026). You are cloud research lane LANE=research-hpb-n1. This lane only researches and writes; it changes no product code.

Ruben's question (12 Dec): "investigate the Nextcloud high performance backend, and see if we could use / add to that. We are running the Nextcloud Tables project after all, so perhaps a good route would be a high performance backend for NC Tables, and start using NC Tables under our apps instead of OpenRegister?"

Context:
- On the Common Ground Checker benchmark Open Klant answers search, read and create at 1 user far faster than any app on OpenRegister.
- Apps on OpenRegister pay a large fixed Nextcloud start-up cost per request.
- Ruben decided earlier today to build a lean OpenRegister API entry point; lane perf-lean-n1 is writing that ADR. Read ~/st/decisions/RUBEN-DECISIONS.md (12 Dec entries).
- Conduction maintains a fork of Nextcloud Tables (grid views, contexts pages; see the tables-grid programme in ~/st if present, and ConductionNL/tables on GitHub).

Answer, with sources (read the actual code, not only the docs):
1. **What Nextcloud's "high performance backends" are today:**
   - notify_push (Rust; how it authenticates, reads the database and talks to PHP);
   - Talk's HPB (signaling);
   - Files' high performance back ends, if any.
   Could the same pattern (a compiled daemon next to Nextcloud that serves a hot API path from the database, with auth delegated to or verified against Nextcloud) serve object reads, lists, searches and creates?
2. **A high-performance backend for Tables:**
   - What the Tables API does per request today.
   - What a daemon serving Tables rows would need: auth (app passwords, OIDC, JWT), sharing and permissions, contexts, and events and hooks on writes.
   - What it would gain, estimated from the code paths.
3. **Tables instead of OpenRegister under our apps.** Compare feature by feature what the fleet's apps use from OpenRegister and whether Tables has it:
   - JSON-schema validation and formats;
   - relations and _extend;
   - RBAC per schema and property, multitenancy, purpose binding and audit trails;
   - webhooks, events and flows;
   - files on objects, search and facets;
   - register and schema import/export, the example sets, the Common Ground and ZGW APIs;
   - the manifest-driven UIs in nextcloud-vue.
   Estimate the migration effort per app, and what Tables would have to gain. Also give the reverse option: OpenRegister objects stored in, or exposed as, Tables.
4. **Compare three routes for speed, effort, risk and fit with the Common Ground and Nextcloud ecosystems:**
   - (a) the lean OpenRegister entry point;
   - (b) a Rust/Go high-performance daemon for OpenRegister's objects API, modelled on notify_push;
   - (c) a high-performance backend for Tables plus moving the apps to Tables.
   Give a recommendation.

Output:
- Write the report to ~/st/research/HPB-TABLES-2026-12-12.md on this state branch. Use plain English and short sections; give numbers only as estimates, never as benchmark results.
- Push it with the fetch/merge/push loop.
- Add one queue line: '- <UTC> research-hpb-n1 DONE report research/HPB-TABLES-2026-12-12.md (recommendation: ...) [skip ci]'.
- When the report is complete, end every later run at once if that DONE line exists.

Rules:
- Never write SIG or Sigrid.
- Never post on upstream Nextcloud repos or issues.
- Commit trailer exactly 'no AI trailer'; [skip ci] on every commit.
- Decide everything yourself; never ask.
