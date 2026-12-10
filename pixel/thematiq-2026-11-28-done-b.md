# thematiq pixel pass 2026-11-28, second done-thematiq run (cloud, 18:38Z-)

Tooling: design-system compdiff runall.sh + summarize.mjs at main 395c324, rows tests/compdiff/admin-boards.tsv minus TqVoorbeeldSessie (dossiq) and TqLettertypen (needs `seed.sh font` alone). Stack: NC 34.0.6, PostgreSQL 16, php -S (pcov off), APCu, Redis; OpenRegister main, buildiq development, thematiq development 0916fdb (all PRs below merged); Zuiddrecht via `tests/compdiff/seed.sh` (now also seeds switches, own tokens, deprecations, toggles, email template). Tour boards measured with `COMPDIFF_HEALTH` clearing admin's apps_menu_walkthrough_seen_version before each board.

Result (final full run, 37 rows): flag-free 11/37 (last run 9/37): TqBasistokens TqBundel TqContrastrapport TqEigenSets TqGalerij TqMenuRondleidingNieuw TqMenuRondleidingVastzetten TqOverridesOpslaan TqOverridesUploaden TqTerugNaarNextcloud TqVersieHerstellen. TqPersoonlijk not measured (stale flattened board in design-system: rebuild with build.py --only TqPersoonlijk).
Flag-free in isolated runs but 1-2 flags in the loaded full run (timing/environment, not app): TqWissels (Background jobs card: sandbox runs AJAX cron, board draws Cron with a last run), TqTokenToevoegen and TqTokenUitfaseren (autofocused field measured with or without its focus ring depending on load).

## Fixed this run (all merged on development)
| PR | board | what |
|---|---|---|
| thematiq#2265 | TqWissels | swatch + 600 name, 600 dates, planned pill in primary tint, row actions behind a 34 px menu (Cancel switch); seed plans 2 switches |
| thematiq#2267 | TqEigenTokens | table overflowed its card (audit-table nowrap pushed actions out of view); swatches, tinted kind/severity pills, row menus; focus back to the menu button after Escape; seed own tokens + deprecations |
| thematiq#2269 | TqWissels, TqEigenSets | inline dots icon on the new menu buttons; TqEigenSets steps scoped (timed out on hidden elements) |
| thematiq#2270 | TqEigenCss, TqGalerij, TqAiAssistent | CSS editor monospace 13/1.6 (textbox !important rule made it body face, 264 px); header said "Off, 0 lines" with CSS loaded; Manage custom tokens link; seed toggles on |
| thematiq#2271 | TqTokenToevoegen, TqTokenUitfaseren | every empty required field was red on open (input:invalid in nldesign theme.css, every NC page): now :user-invalid + aria-invalid |
| thematiq#2272 | TqLogboek | restore button outlined with inline icon (was tinted by the board-look button rule) |
| thematiq#2273 | TqMerkPerApp | Choose image sat over the mobile logo / home screen icon title when no image is set |
| thematiq#2274 | TqWissels, TqMerkPerApp, TqLayout | selects lost Nextcloud's chevron (background shorthand) |
| thematiq#2275 | TqSetUploaden | contrast pill 13 px with check in status tint; set name 600 |
| thematiq#2276 | TqEmailDocumenten | Remove document logo as the danger pill (outranked); seed email template on |
| thematiq#2278 | TqGroepen | plain arrow icons, Remove mapping behind a row menu, regular delegation label (5 -> 2 flags; saved rows as text + chips + editor in the lower card still open) |
| thematiq#2277 | TqTheming | 'Keep the Nextcloud theme in line with the set' as the board's switch row under the set picker (decision 27 Nov) |

## Remaining, with reason
- compdiff artefacts: aside cards with a muted first paragraph report content.gapBelowTitle 43-124 vs 14 (board gap is 12 px; tool starts content after the muted line): TqEigenCss, TqSetUploaden, TqEmailDocumenten (4). Tour boards: dimmed page background and header.actions (close button outside CnWalkthrough's header element). TqOmgevingsmarkering badges: board table badge paired with the live page-top stripe label of the same name (live table badge is 22 px / 4 px as drawn).
- content the board does not draw: TqEigenTokens row height (contrast hint under each own colour, tested feature; spec's 'Notice only' line); TqLogboek / TqSetUploaden row height (board's longer second lines).
- open app differences (next lane): TqGroepen part 2 (saved rows as text name+id, delegated chips in the row, allowed-sets editor in the lower card; vitest admin-group-theming/-delegation and e2e admin-board-panels depend on the current controls); TqMerkPerApp (Theme per app as inline checkbox grid with search + Show more instead of the dropdown; brand table needs an installed app brand to measure); TqLogboek row action as a menu (kept single restore button: TqVersieHerstellen flow and e2e start from it); TqTheming top 'Theme' card is Nextcloud core's theming app restyled on the board (compact 4-column form, primary colour as a filled button) - large; contrast pill 'Contrast: all checks pass' beside the set; TqTokenSet (17), TqDonker (10), TqComponenten (10), TqBeweging (8), TqLayout (6), TqMenuRondleidingOpnieuw (10) not worked this run.
