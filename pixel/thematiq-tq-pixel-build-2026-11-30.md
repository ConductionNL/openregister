# thematiq item 23 compdiff re-run 2026-11-30 (local tq-pixel-build)

Stack: disposable NC 34.0.6 (nextcloud:34-apache), PostgreSQL 16, Redis, port 8199, admin language `en` (en_GB loads no thematiq catalogue and measured Dutch pages; set `lang en`); thematiq development after #2360, #2361, #2362, #2365; design-system main 66e7839 (after #1263, #1264); seed = tests/compdiff/seed.sh of development. Load 25-35 throughout.

Result: 7 of 40 rows clean. The eight menu tour rows error (the walkthrough card never shows on this stack; cloud lane tq-tours owns them).

| board | paired | flagged | missing on live |
|---|---|---|---|
| TqTheming | 11/15 | 1 | 4 |
| TqTerugNaarNextcloud | 2/2 | 0 | 0 |
| TqBasistokens | 3/3 | 0 | 0 |
| TqOverridesUploaden | 2/2 | 0 | 0 |
| TqTokenToevoegen | 2/2 | 0 | 0 |
| TqTokenUitfaseren | 2/2 | 0 | 0 |
| TqLayout | 19/19 | 3 | 0 |
| TqDonker | 13/13 | 5 | 0 |
| TqEigenCss | 7/7 | 1 | 0 |
| TqLogboek | 6/7 | 1 | 1 |
| TqContrastrapport | 11/11 | 1 | 0 |
| TqBundel | 7/9 | 0 | 2 |
| TqAiAssistent | 10/10 | 1 | 0 |
| TqWissels | 9/9 | 1 | 0 |
| TqGalerij | 7/11 | 0 | 1 |
| TqEigenSets | 1/1 | 0 | 0 |
| TqGroepen | 10/12 | 1 | 1 |
| TqMerkPerApp | 8/11 | 2 | 3 |
| TqEmailDocumenten | 13/13 | 4 | 0 |
| TqEigenTokens | 10/10 | 2 | 0 |
| TqOmgevingsmarkering | 14/14 | 1 | 0 |
| TqTokenSet | 10/13 | 2 | 3 |
| TqComponenten | 14/19 | 7 | 5 |
| TqEigenComponent | 10/17 | 7 | 5 |
| TqBeweging | 9/11 | 6 | 2 |
| TqPersoonlijk | 1/12 | 1 | 11 |
| TqMenuRondleiding | error | - | - |
| TqMenuRondleidingApps | error | - | - |
| TqMenuRondleidingMeer | error | - | - |
| TqMenuRondleidingOrdenen | error | - | - |
| TqMenuRondleidingVastzetten | error | - | - |
| TqMenuRondleidingNieuw | error | - | - |
| TqMenuRondleidingInstellingen | error | - | - |
| TqMenuRondleidingOpnieuw | error | - | - |
| TqSetUploaden | 11/19 | 2 | 5 |
| TqTokensetToepassen | 2/5 | 1 | 3 |
| TqOverridesOpslaan | 2/2 | 0 | 0 |
| TqVersieHerstellen | 1/3 | 0 | 2 |
| TqBeheerNaamKleurLogo | 2/5 | 0 | 1 |
| TqBeheerLetters | 6/8 | 4 | 1 |

## Merged in this pass
- thematiq#2361: the server sends the set's dark value of every colour token nobody overrode (dark variant of the mapped --nldesign token); the dark line draws swatch + hex. TqComponenten preview ground follows the set's workspace surface (grey).
- thematiq#2360: seed adds groups (two delegated) and subadmin Anouk Bakker; TqPersoonlijk row logs in as `groupadmin` (COMPDIFF_GROUPADMIN_USER=anouk, password in seed.sh). The block now shows and pairs; TqGroepen 10/12.
- thematiq#2362: entry points as design-system#1264 draws them, panel-link row removed. Also: Contrast report card (Open report) on Lettering and dark variant, as TqBeheerLetters draws it; Own tokens and Custom CSS joined Components and tokens' More menu (no board draws a way in for them: board follow-up).
- thematiq#2365: seed switches "Keep the Nextcloud theme in line with the set" on and names Nextcloud "Municipality of Zuiddrecht", as the boards' head shows.

## What is left, and why
- TqTheming: the version card (board "Version information" with rows Configured version, Nextcloud, Support) conflicts with admin-settings spec line 329 ("Thematiq" title and the token-set hint, "as TqBeheerKop draws it"): decision needed; the board's login-page drawing under the swatches and the toolbar left of Token sets are not built.
- Side cards whose header wrapper is `flex: 1 1 280px` in a column card (In the log, Also in the bundle, Email and documents) measure gapBelowTitle 43-63 on the board against 14 live: board artefact, not live.
- TqComponenten / TqEigenComponent / TqBeweging: instrument structure differs (chip toolbars, tab row, preview frame, token rows with a dark reset button); redesign-sized.
- TqPersoonlijk 1/12: the missing components are Nextcloud's own theme and background tiles, which compdiff does not see as cards on live.
- Data and state: TqLayout "Changes in this session" (3 lines on the board), TqContrastrapport "Own adjustments" row (report metadata has no override count), TqWissels "Now active" deadline, TqSetUploaden upload-result states, TqTokensetToepassen and TqVersieHerstellen dialogs.
- Menu tours: out of scope (tq-tours).
