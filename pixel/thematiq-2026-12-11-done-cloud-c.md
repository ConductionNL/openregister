# thematiq DONE pass c, done-thematiq cloud, 11 Dec 2026 (07:37-09:40Z)

Stack: sandbox reference stack (nginx per the admin manual, php-fpm 8.3 static, opcache validate_timestamps 0, PostgreSQL 16, Redis distributed + locking, APCu), NC 34 latest, OpenRegister main 75da9eb1, thematiq main 2d4c8ab0 (#3258 + #3262 in), Zuiddrecht, tests/compdiff/seed.sh default run. design-system main 88e0af3 (#1471 redraw + #1473 side-card fix).

## Check 4, speed: GREEN on main 2d4c8ab0
The gate itself (`npx playwright test -g ADR-124`, nextcloud-vue testing/performance, floors in the same run per the 28 Nov decisions), 7 rounds on the seeded instance, all 7 passed:
| round | Theming floor / total / over (rule +150) / first content | Files floor / total / over / first content |
|---|---|---|
| 1 | 845 / 797 / -48 / 284 (first attempt +177, retried) | 2244 / 2161 / -83 / 1670 |
| 2 | 789 / 840 / +51 / 225 (first attempt +266, retried) | 2745 / 2472 / -273 / 1920 |
| 3 | 706 / 725 / +19 / 200 | 2735 / 2526 / -209 / 1838 |
| 4 | 878 / 897 / +19 / 232 | 2517 / 2343 / -174 / 1759 |
| 5 | 782 / 854 / +72 / 239 | 2333 / 1923 / -410 / 1431 |
| 6 | 903 / 996 / +93 / 275 | 2709 / 2279 / -430 / 1614 |
| 7 | 823 / 866 / +43 / 222 | 2686 / 2410 / -276 / 1903 |
Theming median +43 (all 9 attempts: median +51, 7/9 within +150; the two over were the first two attempts after the seed, slowest requests the static token sheets); first content 200-284 ms (rule 300). Files median -273 vs Files without thematiq; its first content is Nextcloud's own DAV listing (limit = floor's first content + 150, met in every round). No thematiq API request on either page.
Worst page: Theming round 6, floor 903 / total 996 (+93) / first content 275.

## Check 3, pixel: 13 of 38 boards clean (was 11/37 at 05:32Z, 8/39 at 02:48Z), 24 of 38 with no flagged component
Measured on main + this run's PRs (thematiq #3264-#3269, design-system #1476 #1477), compdiff runall.sh with admin-boards.tsv + --base, 1440. TqPreviewSession not measured (dossiq not installed).
Seed-mode rows, measured apart: TqFonts (seed.sh font) 1 flagged: the dialog title is in the uploaded font, as the seed intends; TqTokenSet (seed.sh licence) 3 -> 0 flagged components with thematiq#3270 + design-system#1480; TqApplyTokenSet (seed.sh unfollow) 0 flagged components, 1 missing; its Token/Current/New headers are sortable buttons live (22px) where the board draws plain 15px text: a behaviour, not a style rule, left.
Clean (0 flagged, 0 missing, 0 extra): TqBackToNextcloud, TqBaseTokens, TqUploadOverrides, TqAddToken, TqDeprecateToken, TqDark, TqOwnCss, TqAiAssistant, TqGallery, TqOwnSets, TqMenuTourReplay, TqSaveOverrides, TqAdminNameColourLogo.
No flagged component, only missing/extra: TqLayout (1 extra), TqContrastReport, TqBundle, TqRestoreVersion (1 missing each), TqMenuTour/-Apps/-More/-Reorder/-New/-Settings (seed: the board's Dossiq tile, a dashboard widget behind the dialog), TqPersonal (seed: core parts of another demo user).

Fixed this run:
- thematiq#3264: the menu walkthrough card keeps 12px under Zuiddrecht/Baarn (was the one flag on all 7 TqMenuTour* boards).
- thematiq#3265: the Theming page's own switches keep their pill corner (NL Design `input {border-radius ... !important}` squared them): TqTheming, TqAdminFonts, TqAdminNameColourLogo.
- thematiq#3266: joined fields keep their corners (own token name after its prefix, custom CSS textarea in its frame): TqAddToken, TqOwnCss.
- thematiq#3267: gallery Install 14px with its glyph: TqGallery clean.
- thematiq#3268: own token type pills 24px (#3235 missed them): TqOwnTokens.
- thematiq#3269: panel primary buttons 14/600, secondary 40px, paste field 160: TqUploadSet 5->2, TqBrandPerApp Show more.
- design-system#1476: code blocks drawn as thematiq#2588 (a person's issue) built them: 'Also via occ' cards, Environment marker, TqEmailDocuments, TqOwnTokens, TqAddToken.
- design-system#1477: TqDark side card titles in the shared admin style.
- design-system#1480: TqTokenSet side card titles likewise.
- thematiq#3270: an accent that passes on white keeps its text measure (#3261 from this morning made Zuiddrecht's red read 'Ink on it, 2.9 : 1' and its summary '1 colour falls short'; zuidwaard keeps 'Ink on it, 7.0 : 1').

Remaining (compdiff flagged components on the combined tree):
- TqOwnComponent 5, TqMotion 3: toolbar control counts/gaps and the Motion card gap (layout of the editor rows differs from the drawing).
- TqEnvironmentMarker 2: 'Environment of this server' inset 37->25, table head row 38.5->33.3.
- TqComponents 2: preview pill 'Dashboard' (h 20->17, icon), the two editor cards 800/780 wide vs 1121 live.
- TqTheming 1: Version information card (live has a meta line above the title).
- TqLog, TqOwnTokens, TqUploadSet, TqBrandPerApp 1 each: table row heights (55-80 vs drawn 40-68; seeded rows wrap differently) and BrandPerApp's table cell type.
- TqSwitches 1: Background jobs card structure (pill/deadline order). TqGroups 1: the focused group field (board 38/2px, live 34/1px focus). TqEmailDocuments 1: 'If there is already another template' gap 124->108. TqAdminFonts 1: contrast report card structure. TqMenuTourPin 1: tile state of the seed.
None of these is a style rule shared across boards any more; each needs a per-board look (app or board).

## Check 2 (not re-run in full): GREEN as of 02:48Z on 34153da7 (e2e 670/0/15, Newman 1190/1190)
This run, the e2e specs that touch this run's changes, on main + #3264-#3269 (seeded instance): 80 passed, 3 failed; the same 3 fail on plain main in the seeded state (upstream check switched on by seed.sh, seeded token overrides, apps menu 'More' with the seed's external apps): seed, not app. vitest 3505/3505.

## Check 1 and 5: clear (main openspec/changes holds archive/ only).
