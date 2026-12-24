# Lane launchpad-board-fill-1220: no "Mijn werkplek" heading, and a board whose cards share a height and fill to the bottom

Repositories:
- ConductionNL/launchpad (base `main`): grid layout, the conduction templates and seed.
- ConductionNL/nextcloud-vue (base `development`), if the widget wrapper sizing lives there.
- ConductionNL/design-system: boards LpToday and LpSales/LpService/LpDevelopment.

Write `Refs #n`, never `Closes`.

## Ruben's feedback (20 Dec 2026, cloud.conduction.nl, Launchpad 1.2.0-beta.13, the Vandaag board, with a screenshot)
"Let's drop the Mijn werkplek line, and make all widgets equal height and fill to the bottom on normal configuration."
- **The heading.** The laptop already removed the "Mijn werkplek" section heading from cloud's live Vandaag by hand. Remove it from the shipped `conduction` template and the demo seed too.
- **Equal height.** In the bottom row, Mijn taken (5 rows) ends lower than Vandaag ("Geen afspraken vandaag") and E-mail. Cards in one grid row must share the row's height, whatever their content.
- **Fill to the bottom.** Below that row the page has a large empty band. In the normal configuration (a board that does not scroll by design), the last row stretches to the bottom of the viewport. The lists inside scroll within their card, and the footer link stays at the card bottom.

## Rule
- One row, one height: a card's height follows its grid row, not its content.
- The last row fills the remaining viewport height on desktop widths. On phone widths the cards stack and keep their natural height.
- Per-dashboard and per-placement configuration may opt out (a fixed height still wins). Default on for the shipped templates.
- No repair step or migration (Ruben's rule): templates and seed only. The laptop adjusts cloud's live dashboards by hand if a stored setting is needed.

## Verify
Full PHPUnit + vitest + lint (and jest if nc-vue changes) with main/development merged in, plus hydra-gates scope-to-diff. Live in a Nextcloud 35 at 1440×900 and 1920×1080: the three bottom cards are equal in height and end at the viewport bottom, the lists scroll inside, the footers sit at the bottom. At 390 wide the cards stack naturally. Do not release; the laptop releases and deploys.

## Hand back
`READY launchpad#<pr> [nextcloud-vue#<pr>] [design-system#<pr>] launchpad-board-fill-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
