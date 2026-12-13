> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane RHZ: Rijkshuisstijl copied CLOSELY from NL Design System (design-system main + thematiq; DESIGN work, Fable)
Ruben, 2 Dec 2026 ~14:20, after RHY: "These designs don't look like the Rijkshuisstijl from NL Design System
(https://identity.conduction.nl/screens/board?id=launchpad/LpToday&ds=rijkshuisstijl). We should NOT have the Rijks
logo in a blue bar any more; the Rijkshuisstijl does NOT use rounded corners. This looks like the old design. Do more
research into the branding of the Rijksoverheid and copy it very closely."
RHY's ribbon (design-system #1318) and palette mapping (thematiq #2647) are therefore WRONG where they differ from the
source below: replace them.

THE SOURCE OF TRUTH: github.com/nl-design-system/rijkshuisstijl-community (site rijkshuisstijl-community.nl, its
Storybook, npm @rijkshuisstijl-community/design-tokens 18.1.1 and @rijkshuisstijl-community/components-css):
- proprietary/design-tokens: take the real token values (colours incl. lintblauw and the full palette, typography,
  font sizes/line heights/weights, spacing, BORDER RADIUS (expect 0: square corners everywhere), borders, focus,
  shadows). Copy values, do not approximate.
- proprietary/assets: the official logo files and how the logo is placed (NOT in a blue bar/ribbon: follow the source's
  header/page-header component and logo usage exactly).
- packages/components-css + storybook: how header, navigation, buttons, links, cards, lists, form fields, tables,
  badges, alerts, footer look. Our boards must look like those components.
- Also check rijksoverheid.nl only as a sanity check of the CURRENT live branding; where it differs from the NL Design
  System source, follow the NL Design System source and note it in log/RHZ.md.
Licence: the proprietary/ folder is owned by the Rijksoverheid (read its LICENSE.md and log what it allows). Our use is
a mock-up; keep the screens-overview legal note; do not ship these assets in any production default. Fonts: RO Sans is
licensed: use the open fallback the source names (or the closest open font), matching metrics.

Do:
1. Study and write findings to log/RHZ.md FIRST: token values, header/logo rules, radius, palette, typography, a list
   of what in our current rijkshuisstijl set and boards differs.
2. Rewrite the rijkshuisstijl token set in design-system (ds=rijkshuisstijl) and thematiq (token set + overrides) to the
   source values; remove the RHY ribbon (headerStyle=lint path) for rijkshuisstijl; radius 0; logo per the source.
3. Re-render: launchpad/LpToday with ds=rijkshuisstijl must look like the NL DS Rijkshuisstijl; then all 12
   rijkshuisstijl boards. Rebuild previews/thumbs (no stale boards). Compare your renders side by side with the
   Storybook components and fix until they match.
4. kvk, zuiddrecht and frankendesk sets must not change. Small PRs, [skip ci] on every commit and squash merge, merge on
   local green (screens build + unittest + thematiq vitest). Write DONE when merged; the coordinator redeploys identity.
