# Lane fix-hex-fade (Ruben, 14 Dec 2026, visual feedback)

On the Conduction dashboard (launchpad, the blue band behind the "Vandaag eerst" / attention card, "Nothing needs you first today"), the hexagon grid background is cut off hard: a vertical edge where the grid simply stops, with a flat blue area on the left. Ruben wants: every hexagon that is drawn is evenly visible (same stroke and opacity, no fading of individual lines), and the transition from full grid to no grid is a gradual flow made by *leaving hexagons out*: dense full grid on one side, then progressively more hexagons omitted (scattered, not a straight edge) until there is no grid. No hard edge anywhere.

1. Find where the band and its hexagon pattern are drawn: launchpad (the dashboard band / hero), thematiq's conduction theme, nextcloud-vue, or the design-system assets (ConductionNL/design-system: brand/assets/hexes/, docusaurus-preset/static/lib/hex-rain.css, preview/components/hex-card.css). Also look at the drawn board (screens-src/conduction/LpToday.dc.html in design-system) and make the board match the same treatment.
2. Implement it generically (a reusable pattern or component with a configurable density falloff, not a one-off picture), deterministic (the same hexagons are omitted on every render, e.g. a seeded pattern), CSS-variable colours (NL Design System theming, dark mode), no impact on text contrast (WCAG AA), and no layout shift.
3. Follow accounts/BRANCH-MODEL.md: a `feature/fix-hex-fade` branch per repo, PR to main without [skip ci], MERGE PLEASE. Include before/after screenshots (Playwright on the cloud stack recipe in app-lanes/prompts/cov-lane.md) in the PR body.
4. Say the lane is finished when the change is in every repo that draws this band.
Rules: accounts/WORKER.md.
