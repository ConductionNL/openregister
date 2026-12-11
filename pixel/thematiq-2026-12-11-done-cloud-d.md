# thematiq DONE pass d, done-thematiq cloud, 11 Dec 2026 (09:38Z-)

Stack: NC 34.0.7 + PostgreSQL 16 + APCu, php -S (pixel pass; speed was measured in pass c on the reference stack), OpenRegister main a4c7d6b8, thematiq main ee44f158, design-system main d2d6220. tests/compdiff/seed.sh default run; TqLog on a second fresh instance after `seed.sh log`; TqTokenSet between `seed.sh licence`/`unlicence`; TqApplyTokenSet between `unfollow`/`follow`; TqFonts between `font`/`unfont`. 1440 wide, admin in `en`.
"Combined" = main + this run's and pass c's open PRs: thematiq #3269 #3270 #3271-#3277, design-system #1480-#1484. Both trees merge without conflicts.

## Check 3, pixel, on the combined trees
41 rows measured (TqPreviewSession not: dossiq not installed, and its board is stale against its source).
- No flagged component: 35 of 41 (was 24 of 38 in pass c)
- Clean (0 flagged, 0 missing, 0 extra): 20 of 41 (was 13 of 38). That is the 18 of the default run plus TqTokenSet (licence mode) and TqLog (fresh instance + log seed).

Fixed this run:
- thematiq#3271: TqTheming row exempts the board's sign-in preview side state (`--exempt banner|side-states`), 12/15 paired, 1 flagged -> 13/13, 0 flagged. The seed brands Log Reader and Monitoring where Learniq/Portaliq are absent, so TqBrandPerApp goes 1 -> 0 flagged.
- design-system#1481: the Tq action row draws Open token set / Download token overview as outlined icon buttons (thematiq#2523, a colleague's issue, which thematiq built).
- design-system#1482: TqEnvironmentMarker's reference table loses its sort/filter controls (REQ-ASET-103 (c)), 1 -> 0 flagged.
- thematiq#3272 + design-system#1483: Components and tokens keeps the selector and the token list in the instrument column. TqComponents 2 -> 0 flagged.
- thematiq#3273: the own token sets table keeps to its card (it was 867 px wide in a 731 px card, and its actions were out of view; the name cell was a flex td). TqUploadSet 2 -> 1 flagged.
- thematiq#3274: a deprecation's removal date sits under the replacement, and the notice is in muted ink. TqOwnTokens 1 -> 0 flagged.
- thematiq#3275: the contrast report follows a var() fallback. On Zuiddrecht, 3 of 18 pairs read 'Cannot be assessed'; now 18/18 are measured, at 7.88:1 as drawn. It also refreshes the parser golden that fails on main.
- thematiq#3276: a 3:1 part pair's example is a bordered box + bar, as TqContrastReport draws.
- thematiq#3277: TqLog shows the stored action code under its label and token names in monospace; the filter still works by label. TqLog 1 -> 0 flagged.
- design-system#1484: TqMotion draws the base tokens checkbox its own notice names. TqMotion 3 -> 1 flagged.
- design-system#1485 (stacked on #1483): TqComponents/TqOwnComponent hold the base tokens switch in a note above the rows, as the admin-settings spec and live have it. TqOwnComponent 5 -> 2 flagged.
- Already open from pass c: #3269 #3270 #1480. With them, TqTokenSet is 0 flagged in licence mode.

Remaining (6 boards with a flag; TqOwnComponent's count includes #1485):
- TqOwnComponent 2 with #1485 (5 without): the code frames' top inset reads 1 vs 13 px. The frames look the same; live is the code editor with syntax highlighting. #1485 follows the admin-settings spec over the earlier drawing for the base-token switch (decision line in COORDINATOR-QUEUE).
- TqMotion 1: the cards look the same, but the extractor starts live's content at the first token row (gapBelowTitle 108 vs 165).
- TqEmailDocuments 1: the board's notice names an installed other template (4 lines); the seed has none, so live shows the generic hint (3 lines).
- TqUploadSet 1: row height 55 vs 68, because the board's set line ('v3, uploaded as W3C Design Tokens JSON') wraps and the seed's sets are made from colours.
- TqMenuTourPin 1 + the tour rows missing a tile: the board's Dossiq tile (dossiq not installed).
- TqFonts 1: the dialog title is in the uploaded font, as seed.sh font intends.
Missing-only rows: TqPersonal (Nextcloud core's theme cards for a non-admin user), TqBundle ('Theme as code' needs thematiq.config_source pointing at a package directory/ZIP in config.php; the HTTP-only seed cannot set it), TqContrastReport (the colour pairs card as a whole), TqApplyTokenSet (its table heads are sortable buttons: behaviour), TqRestoreVersion (version list state after this run's extra seed cycles; clean earlier in this run), TqLog in the default run (it needs its own mode).

## Check 2 on the combined code (second fresh instance)
- e2e, the 11 specs touching this run's areas (admin-settings, token-sets, motion-panel, evidence-download, admin-board-panels, admin-feature-panels, admin-board-dialogs, admin-settings-tabs, custom-token-set-upload, admin-audit-and-downloads, admin-page-axe): 174 passed, 3 failed. The same 3 (admin-settings-tabs 'strip wraps, no tab moves' at 1024/1440/1920) also fail on plain main on this instance.
- Newman, the four collections: 1190/1190 assertions, 0 failed (181 + 454 + 68 + 487).
- vitest 3504/3504 on each PR. PHPUnit: the same 4 failures as plain main (root sandbox, stale zuidwaard CssInjection golden).

## Checks 1, 4, 5
1/5 clear (main openspec/changes holds only archive/). 4 GREEN in pass c on main 2d4c8ab0; this run's PRs touch the admin settings CSS/JS only.
