# Lane vandaag-cloud-polish-1221: three layout bugs on cloud's Vandaag (Launchpad 1.2.0-beta.15)

Repositories: ConductionNL/launchpad (base `main`), ConductionNL/nextcloud-vue (base `development`) if the widget wrapper or CnTable owns the fix. Write `Refs #n`, never `Closes`.

## Measured on cloud.conduction.nl, 21 Dec 2026, 1728x1080, Vandaag group dashboard (id 9)
Layout (12 columns): title (hidden on render) 0,0 12x2; today-first banner 0,2 10x4; weather 10,2 2x2; hours stat 10,4 2x2 (hidden: humaniq not installed); four stats y6 3x2 each; Mijn taken 0,8 4x6, Vandaag (calendar) 4,8 4x6, Mail 8,8 4x6.

1. **Banner clips its own buttons.** The today-first card renders 218 px high; its "Naar mijn zaken" / "Mijn agenda" buttons are cut off at the bottom edge. Ruben asked for a SMALLER header (21 Dec), so the fix is a compact banner layout that fits 4 rows at 1440 and 1728 wide (tighter greeting/date spacing, buttons inline), not a taller card. Nothing inside may clip.
2. **Mijn taken does not fill.** With one task the Mijn taken card ends at 183 px while Vandaag and Mail in the same row stretch to the viewport bottom (427 to 1080). Rule (20 Dec, launchpad-board-fill-1220): cards in one grid row share the row's height whatever their content; the last row fills to the bottom; the footer link sits at the card bottom. The object-list placement has no `fitRows`/`fillHeight`; check why it alone shrinks (sizeToContent?).
3. **Stray "…" next to the task checkbox** is back in Mijn taken: a small ellipsis renders at the bottom right of each row's checkbox (Ruben reported it on 20 Dec; widget-polish-1220 fixed it for beta.13). Find the regression and add a test that fails on it.

Also: when the hours card is hidden (app unavailable), the weather card in the same column should keep its own 2-row height, not grow into the hidden card's rows. Check that hideWhenUnavailable does not hand its rows to the card above.

## Verify
vitest + lint (and Jest if nc-vue changes) with base merged in, plus hydra-gates scope-to-diff. Live in a Nextcloud 35 with the conduction template at 1440x900 and 1728x1080: banner content fully visible, the three bottom cards equal height ending at the viewport bottom with one task or many, no ellipsis beside a checkbox. Screenshots before/after. Do not release; the laptop releases and deploys.

## Hand back
`READY launchpad#<pr> [nextcloud-vue#<pr>] vandaag-cloud-polish-1221 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
