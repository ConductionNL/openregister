> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane RHY: redesign the Rijkshuisstijl style and boards (design-system main + thematiq; DESIGN work, Fable)
Ruben, 2 Dec 2026 ~13:35: "Rijkshuisstijl looks horrible today. Start a Fable design session to redesign it based on
rijksoverheid.nl, mijn.overheid.nl and the MinBZK mijn-bureau GitHub and screenshots", pointing at
https://identity.conduction.nl/screens/board?id=launchpad/LpToday&ds=rijkshuisstijl (a generic launchpad board
rendered in the rijkshuisstijl token set). So the TOKEN SET is the main problem; it styles every board shown with
ds=rijkshuisstijl, including lane RHX's 12 boards (screens-src/rijkshuisstijl, merged this morning).

1. Study the real thing first, write findings to log/RHY.md before changing anything:
   - rijksoverheid.nl and mijn.overheid.nl (fetch the pages and their CSS; if a site is not reachable from the cloud,
     say so and use the other sources): colours (lintblauw #01689B / the Rijksoverheid palette and its tints),
     typography (RO Sans/RO Serif are licensed: use the open fallback the token set already names, and match their
     metrics: sizes, weights, line heights), spacing, the white header with the beeldmerk, link and button styles,
     cards, lists, focus rings, form fields. Note what makes it look "Rijksoverheid" and calm.
   - MinBZK mijn-bureau: github.com/MinBZK/mijn-bureau-infra (docs/, docs/static/img, README screenshots, any
     theme/branding files) and its published docs site minbzk.github.io/mijn-bureau-infra: the Dutch government's own
     workplace look built on the same open-source parts. Follow it where it applies.
   - Render the current board (design-system preview, ds=rijkshuisstijl, launchpad/LpToday and the RHX boards) and
     list concretely what looks wrong.
2. Redesign the rijkshuisstijl token set in design-system (the ds=rijkshuisstijl set) AND thematiq's rijkshuisstijl
   token set so they agree: light and dark, AA contrast, calm Rijksoverheid look, the logo per the official logo rules.
3. Re-render and fix: launchpad/LpToday with ds=rijkshuisstijl must look right, and every rijkshuisstijl board from
   RHX (Header, AppMenu, Sidebar, SignIn, LpToday, LpTeamLead, policy dossier, memo route, Kamervragen queue,
   organisation page, memo in Office). Rebuild previews/thumbs (scripts/screens/build.py) so no board is stale.
4. Keep it a mock-up: the screens overview's legal note stays (production use of the Rijkshuisstijl needs the
   Rijksoverheid's permission). Fictional people and data, Dutch copy + English i18n, sentence case, no em-dashes.
5. Small PRs, [skip ci] on every commit and squash merge (BUILD-BRIEF), merge on local green (screens build + unittest).
   Shared-code changes behind options with the old default; the kvk, zuiddrecht and frankendesk sets must not change.
   Write `DONE` when merged; the coordinator redeploys identity.conduction.nl.
