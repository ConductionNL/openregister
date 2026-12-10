# thematiq DONE pass 2026-11-29/30 (local tq-done, item 22)

Stack: disposable NC 34.0.6 (nextcloud:34-apache, PHP 8.5), PostgreSQL 16, Redis, port 8197; thematiq development 7d220f9 (after #2353 and #2355) mounted; OpenRegister 2.2.0-dev.66; firstrunwizard off; admin en_GB. This is not the nginx/php-fpm reference stack, and the laptop ran at load 7-38 throughout.

## Verdict: thematiq is NOT DONE

| condition | holds | evidence |
|---|---|---|
| 1 every change built | yes | openspec/changes holds only archive/ on development |
| 2 e2e + Newman green | yes | full Playwright on a fresh stack: 652 passed, 22 skipped, 1 failed; the one failure (prometheus-metrics health) needs OpenRegister, which was not installed yet, and passed 10/10 once it was. Newman 181/181 assertions, 85 requests |
| 3 every change archived | yes | as 1 |
| 4 pixel pass | NO | 4 of 40 Tq rows match with no flags and nothing missing (table below) |
| 5 speed rule | NO (not stable) | gate 124 in 4 runs: Theming settings vs the Sharing floor +126, +207, -231 ms and one more pass (limit +150); first content 784 (limit 826), 996 (limit 914). Files vs Files without thematiq: +467, -196, +99 ms. Each page passed 3 of 4 runs on this loaded laptop; it needs a quiet reference stack before it can count |

## (a) to (c), merged
- thematiq#2353: check:strict green (psalm 13 -> 0: localPath now refuses '..' names, the real cause of the FaviconRasteriser taint; php-cs-fixer 54 files), full PHPUnit 3234/0/0 under the server bootstrap (was 5 failures + 1 error: info.xml read as a string, the wiring allowlist, three goldens re-recorded after the upstream token sync, with the generators unchanged), inactive tab colour, 17 px lettering card titles, 14 px semibold version buttons, 'Save puts them live for everyone ...' in all 37 catalogues plus 8 missing en.json keys.
- design-system#1240: all 53 Tq flattened boards rebuilt (46 were stale, so compdiff refused them), and TqLayout's hint reworded to match.
- thematiq#2355 (found by this pass): the Sets, Tokens, Groups and Log tabs had aria-controls pointing at elements that do not exist (axe critical on 14 panels), and 8 e2e specs still used #2338's #appearance/#more tabs and the head Save/More.

## Pixel pass (compdiff, design-system main bf67c5d, seed.sh after e2e)
| board | paired | flagged | note |
|---|---|---|---|
| TqTheming | 8/15 | 3 | missing on live 7 |
| TqTerugNaarNextcloud | 2/2 | 0 | missing on live 0 |
| TqBasistokens | 2/3 | 0 | missing on live 1 |
| TqOverridesUploaden | 2/2 | 0 | missing on live 0 |
| TqTokenToevoegen | 2/2 | 0 | missing on live 0 |
| TqTokenUitfaseren | 2/2 | 0 | missing on live 0 |
| TqLayout | 17/17 | 4 | missing on live 0 |
| TqDonker | 13/13 | 6 | missing on live 0 |
| TqEigenCss | 7/7 | 3 | missing on live 0 |
| TqLogboek | 2/7 | 1 | missing on live 3 |
| TqContrastrapport | 7/11 | 2 | missing on live 2 |
| TqBundel | 7/9 | 2 | missing on live 2 |
| TqAiAssistent | 10/10 | 2 | missing on live 0 |
| TqWissels | 7/9 | 2 | missing on live 1 |
| TqGalerij | 6/11 | 3 | missing on live 2 |
| TqEigenSets | - | error | step timed out |
| TqGroepen | 3/10 | 1 | missing on live 5 |
| TqMerkPerApp | 5/11 | 2 | missing on live 4 |
| TqEmailDocumenten | 13/13 | 5 | missing on live 0 |
| TqEigenTokens | 8/10 | 2 | missing on live 2 |
| TqOmgevingsmarkering | 13/14 | 5 | missing on live 1 |
| TqTokenSet | 9/13 | 3 | missing on live 4 |
| TqComponenten | 5/27 | 4 | missing on live 15 |
| TqEigenComponent | 3/13 | 2 | missing on live 8 |
| TqBeweging | 3/12 | 2 | missing on live 9 |
| TqPersoonlijk | 0/16 | 0 | missing on live 16 |
| TqMenuRondleiding | 1/4 | 1 | missing on live 3 |
| TqMenuRondleidingApps | 1/4 | 1 | missing on live 3 |
| TqMenuRondleidingMeer | 0/4 | 0 | missing on live 4 |
| TqMenuRondleidingOrdenen | 0/4 | 0 | missing on live 4 |
| TqMenuRondleidingVastzetten | 0/4 | 0 | missing on live 4 |
| TqMenuRondleidingNieuw | 0/3 | 0 | missing on live 3 |
| TqMenuRondleidingInstellingen | 1/5 | 0 | missing on live 4 |
| TqMenuRondleidingOpnieuw | 1/4 | 0 | missing on live 3 |
| TqSetUploaden | 4/17 | 1 | missing on live 8 |
| TqTokensetToepassen | 2/5 | 1 | missing on live 3 |
| TqOverridesOpslaan | 1/2 | 0 | missing on live 1 |
| TqVersieHerstellen | 1/3 | 0 | missing on live 2 |
| TqBeheerNaamKleurLogo | 2/5 | 0 | missing on live 1 |
| TqBeheerLetters | 2/8 | 0 | missing on live 3 |
The recurring flags are not the four of item 22 (those are fixed). They are:
- `subtitle.gapBelowTitle` on 15 panel boards, and the TqLayout row gap. The boards put the panel's lead line in the action row under the strip; live has it under the breadcrumb in the head, plus a sub-tab row the boards do not draw. This is one structural change to the head pattern (admin-panels.js dressHeader + page-header.php), not a CSS value.
- TqComponenten, TqEigenComponent and TqBeweging pair 3-5 of 12-27, and TqPersoonlijk pairs 0/16 (core's Appearance form). This is the REQ-ASET-103 redraw that option (c) of 29 Nov names. It is still outstanding in design-system.
- The menu tour boards pair 0-1 of 3-5 after the tour reset (the CnWalkthrough step frames).
- TqEigenSets: the step 2 click times out, as in the earlier runs.
