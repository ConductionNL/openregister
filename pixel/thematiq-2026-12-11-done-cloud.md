# thematiq pixel pass, done-thematiq cloud, 11 Dec 2026 (01:40-01:55Z)

Sandbox: NC 34.0.7 + PostgreSQL 16 + Redis + APCu behind nginx/php-fpm 8.3, OpenRegister main f458e6de, thematiq main 34153da7, design-system main b45840d (compdiff runall.sh, admin-boards.tsv with --base, seed.sh default run, 1440 wide). Rows measured: 39 of 42 (TqFonts, TqTokenSet, TqApplyTokenSet need their own seed modes and were not run; TqLog was measured without the fresh-instance log seed).

Result: 8 boards match (0 flags, nothing missing or extra): TqBackToNextcloud, TqBaseTokens, TqUploadOverrides, TqDeprecateToken, TqOwnSets, TqMenuTourReplay, TqSaveOverrides, TqRestoreVersion.

## Why the rest does not match: the 9-10 Dec shared admin style
`summarize.mjs` fleet summary: the same differences on 12-21 boards, all from thematiq main commits by a developer on 9-10 Dec, closing human-filed issues:
- thematiq#3235 (closes #2549, "Remko's answer on #2549: every card and dropdown on the Theming page shares one style built from theme variables"): card radius 12 -> 16 (101 cards on 21 boards), card title 17 -> 20 px (70 on 20), title inset 21 -> 25, fields 40 -> 34 high (34 on 11), pills 21 -> 24.
- thematiq#3234 (closes #2510): a sticky band the height of Nextcloud's navigation toggle across the top of the Theming page: page title y 96 -> 120 (21 boards).
- Also: the page title reads "General" where the boards draw "Theming: general", and the breadcrumb gains "Thematiq".
The boards (design-system Tq*) still draw the old card style. Fixing the app to the boards would revert those two human-decided changes, so this lane did not do that. It is a QUESTION for the coordinator: redraw the Tq boards to the shared admin style, or revert.

## Per board
| board | board/live/paired | missing/extra | flagged | verdict |
|---|---|---|---|---|
| TqTheming | 15/16/12 | 3/2 | 5 | shared admin style (#3234/#3235), see above |
| TqBackToNextcloud | 2/2/2 | 0/0 | 0 | matched |
| TqBaseTokens | 3/3/3 | 0/0 | 0 | matched |
| TqUploadOverrides | 2/2/2 | 0/0 | 0 | matched |
| TqAddToken | 2/3/2 | 0/1 | 0 | extra component only |
| TqDeprecateToken | 2/2/2 | 0/0 | 0 | matched |
| TqLayout | 19/21/19 | 0/1 | 11 | shared admin style (#3234/#3235), see above |
| TqDark | 13/14/13 | 0/0 | 6 | shared admin style (#3234/#3235), see above |
| TqOwnCss | 7/7/7 | 0/0 | 5 | shared admin style (#3234/#3235), see above |
| TqLog | 7/6/6 | 1/0 | 5 | shared admin style (#3234/#3235), see above |
| TqContrastReport | 11/11/11 | 0/0 | 8 | shared admin style (#3234/#3235), see above |
| TqBundle | 8/7/7 | 1/0 | 5 | shared admin style (#3234/#3235), see above |
| TqAiAssistant | 10/10/10 | 0/0 | 5 | shared admin style (#3234/#3235), see above |
| TqSwitches | 9/9/9 | 0/0 | 6 | shared admin style (#3234/#3235), see above |
| TqGallery | 11/11/11 | 0/0 | 6 | shared admin style (#3234/#3235), see above |
| TqOwnSets | 1/1/1 | 0/0 | 0 | matched |
| TqGroups | 12/12/12 | 0/0 | 9 | shared admin style (#3234/#3235), see above |
| TqBrandPerApp | 11/9/9 | 2/0 | 7 | shared admin style (#3234/#3235), see above |
| TqEmailDocuments | 13/16/13 | 0/2 | 12 | shared admin style (#3234/#3235), see above |
| TqOwnTokens | 10/12/10 | 0/2 | 7 | shared admin style (#3234/#3235), see above |
| TqEnvironmentMarker | 14/14/14 | 0/0 | 9 | shared admin style (#3234/#3235), see above |
| TqComponents | 14/16/12 | 2/3 | 6 | shared admin style (#3234/#3235), see above |
| TqOwnComponent | 16/16/15 | 1/1 | 8 | shared admin style (#3234/#3235), see above |
| TqMotion | 11/12/11 | 0/1 | 6 | shared admin style (#3234/#3235), see above |
| TqPreviewSession | - | - | - | not measured: stale board TqPreviewSession.html (rebuild with build.py) and dossiq not installed |
| TqPersonal | 12/2/2 | 10/0 | 0 | live shows core Appearance page, 10 of 12 board parts missing: route or groupadmin state, to check |
| TqMenuTour | 3/4/2 | 1/2 | 1 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourApps | 3/4/2 | 1/2 | 1 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourMore | 3/4/2 | 1/2 | 1 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourReorder | 3/4/2 | 1/2 | 1 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourPin | 4/4/3 | 1/1 | 2 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourNew | 3/4/2 | 1/2 | 1 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourSettings | 4/5/3 | 1/2 | 1 | walkthrough card radius 12 -> 0 (nextcloud-vue cn-walkthrough) + 1 missing/extra |
| TqMenuTourReplay | 4/4/4 | 0/0 | 0 | matched |
| TqUploadSet | 13/13/13 | 0/0 | 9 | shared admin style (#3234/#3235), see above |
| TqSaveOverrides | 2/2/2 | 0/0 | 0 | matched |
| TqRestoreVersion | 2/2/2 | 0/0 | 0 | matched |
| TqAdminNameColourLogo | 5/11/5 | 0/0 | 4 | shared admin style (#3234/#3235), see above |
| TqAdminFonts | 8/7/7 | 1/0 | 5 | shared admin style (#3234/#3235), see above |
