> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane RHX: Rijkshuisstijl boards for a policy official (design-system main; DESIGN work, Fable)
Ruben, 2 Dec 2026 ~11:10: "Design screens (with Fable) for the rijkshuisstijl for a policy official." There are no
rijkshuisstijl boards yet (design-system has only screens-src/rijkshuisstijl/logos/ and thematiq has a rijkshuisstijl
token set: read both first).
Use case: a beleidsmedewerker at a ministry (pick one fictional-but-plausible directorate, e.g. a policy team at a
ministry working on a wetsvoorstel), working in Nextcloud with our apps. Their day: notes and dossiers, drafting a nota
with colleagues, parafering/approval route to the DG and minister, Kamervragen with deadlines, stakeholder contacts,
agenda, team. Boards to design (screens-src/rijkshuisstijl, a canvas.json with rows like the kvk set): Header, AppMenu,
Sidebar, SignIn, LpToday (Vandaag for the policy official), LpTeamLead (team lead / afdelingshoofd), a dossier page
(beleidsdossier with documents, notes, timeline), a nota in its approval route (parafering steps), a Kamervragen work
queue with legal deadlines, a contact/organisation page, and a document page (Office/Docs) if it adds something.
Map every screen to our apps (launchpad, dossiq for dossiers/routes, pipelinq for contacts, openregister) and name the
app per screen; no invented capabilities: if the boards need a capability we lack, write it as a NOTE for later.
Style: the real Rijkshuisstijl (lintblauw and the Rijksoverheid palette, logo with the beeldmerk; check the official
rijkshuisstijl.nl guidance for exact colours, typography (RO Sans/Serif are licensed: use the token set's fallback
unless a licence allows), spacing and logo use). Light and dark, AA contrast, Dutch copy + English i18n, sentence case,
no em-dashes, fictional people and data. Mark the set as a mock-up: production use of the Rijkshuisstijl needs
permission from the Rijksoverheid (the screens overview already has a legal note: keep it accurate).
Header pattern as KvK: logo, small org line above the app name (the ministry), divider right of the label, apps button
before the pins, search field. Small PRs, [skip ci] (BUILD-BRIEF), merge on local green. DONE when the set is on main
and visible in the screens overview.
