# thematiq pixel pass 2026-11-29 (live2), live-thematiq-2 cloud (08:40Z-)

Stack: sandbox reference stack (nginx admin-manual + gzip, php-fpm 8.3 static 12 + opcache, MariaDB 10.11, APCu, Redis), NC 34.0.6, OpenRegister main 9654da79, thematiq development (after #2321 #2323 #2325). Zuiddrecht via tests/compdiff/seed.sh, admin en. Buildiq not installed (every board's orange header square = 'buttons -1', env). compdiff from design-system main af8f0a8.

Purpose: the three boards earlier runs listed as 'seed/env' (TqGroepen, TqMerkPerApp, TqOmgevingsmarkering) measured WITH their seed. Result: all three hide real gaps, not seed.

## Seed used (not in tests/compdiff/seed.sh yet)
- `occ config:system:set thematiq.environment --value=test` (unset again after: the environment-marker e2e expects none)
- groups wilgenboom / vaartveld-docenten / participatie / hoog-contrast, POST /settings/group-theming with 4 rows, first two delegated (allowed sets koningsdag+hoog-contrast, elections). Restricted sets (rijkshuisstijl, provincie-zuid-holland) are refused without licence confirmation: use zuiddrecht.
- POST /settings/app-brands/activity {tokenSet: custom-zuiddrecht-koningsdag}, /photos {custom-zuiddrecht-elections}

## TqOmgevingsmarkering: FIXED (13/13 paired, flags 3 -> 1 = Buildiq env)
- thematiq#2323: server-side t() left {environment}/{marker} literal (chip, header line, note; plus preview banner, foreign mail notice, 5 refusal messages). Static guard test added.
- thematiq#2325: chip = board caution pill (status-badge warning tokens, server icon, 32 px), emblem in the three previews (nldesign.logos.emblem), box on the content surface, foot note 14 px body text.

## TqGroepen: FIXED thematiq#2326 (paired 7/9, flags -> 1 = Buildiq env); left: new-row group search with result list, 'Last change' aside
(was: REAL GAPS 7/9 paired, 3 flags + structure)
1. Existing rows show the group as a select ('Team Wilge...' truncated); the board draws text: display name bold, id muted below. Only the new row (Add connection) has the group search picker with its result list and '4 of 133 groups' footer.
2. Delegated column: live = native multi-select listbox under the checkbox (4 visible options, the (EXAMPLE) sets first, selection invisible); board = pills of the allowed sets under 'Sub-admins choose'.
3. 'Delegated to sub-admins' card: board has Group select + 'Allowed token sets' checkboxes (where the allowed sets are edited); live has only the text and the info note.
4. Row height 124 vs 93, cell 14 px main text vs 13 px #3d4047 (follow from 1-2). Info note background color-mix vs #F0F1F3 (small).
Aside 'Last change' card (board) missing live.

## TqMerkPerApp: items 1+2 FIXED thematiq#2327 (Brand per app card + table flag-free); item 3 FIXED thematiq#2329 (Theme per app open list, flag-free); left 4 Example aside (missing component), 5 seeded images
(was: REAL GAPS 7/10 paired, 5 flags)
1. Brand rows: live row = inline 'Large logo / Choose image / No file chosen' + 'Small logo' upload forms and a 'Remove brand' button, row 181 px; board row 55 px: app name + id, colour swatch + token set name, logo file pills ('groot.svg', 'klein.svg' or 'no small logo'), contrast pill, '...' row menu (uploads/remove behind it).
2. Add brand form: board has 'Large logo (optional)' / 'Small logo (optional)' pickers under App/Token set; live has App + Token set only.
3. Theme per app card: board = 'Search apps' field + 3-column checkbox grid + '16 of 73 apps shown, 71 of 73 follow the house style' + Show more + Save; live = a collapsed '48 of 48 apps themed' toggle + Save.
4. Aside 'Example: Learniq' (brand preview card) missing live.
5. Mobile logo / home screen icon rows: board draws thumbnail + filename pill + Remove (seeded images); not seeded here.

## Full admin-board run on development 71377dfc (after #2321-#2330), 09:4xZ
Seeds: tests/compdiff/seed.sh + the three above (environment=test during the run, unset after), group mappings, two app brands, mobile logo + touch icon; tour reset per board with `occ user:setting admin thematiq apps_menu_walkthrough_seen_version --delete`.
Flag-free (Buildiq env square ignored): 19/38 (this morning done-c: 12/37).
- flag-free: TqTerugNaarNextcloud, TqBasistokens, TqOverridesUploaden, TqTokenToevoegen, TqTokenUitfaseren, TqBundel, TqGalerij, TqEigenSets, TqGroepen, TqOmgevingsmarkering, TqPersoonlijk (0/16 paired, option (c) redraw), TqOverridesOpslaan, TqVersieHerstellen, tours Meer/Ordenen/Vastzetten/Nieuw/Instellingen/Opnieuw
- still flagged: TqTheming 2 (separator, gap), TqLayout 3, TqDonker 6 / TqTokenSet 3 / TqComponenten / TqEigenComponent / TqBeweging (REQ-ASET-103 leave-outs -> option (c) redraw, not on design-system main at af8f0a8), TqEigenCss 1, TqLogboek 1 (rowHeight), TqContrastrapport 1 (structure), TqAiAssistent 1, TqWissels 1 (Now active: needs a running switch), TqMerkPerApp mobile-logo card (file-name pill: API stores no name), TqEmailDocumenten 4 (gapBelowTitle), TqEigenTokens 2 (rowHeight), TqSetUploaden 2, TqTokensetToepassen 1, TqMenuRondleiding/Apps 1 each (CnWalkthrough close-button artefact)
- TqEmailDocumenten: thematiq#2334 (example mail logo hidden by NL Design's [class*='panel'] rule + read core logo -> set logo; profile heading font null -> body font; Remove only for uploaded images, plain-cover text, colour swatches, warning notice); paired 11 -> 12/12; left: gap flags that follow seed content (statement links, extra footer line)
