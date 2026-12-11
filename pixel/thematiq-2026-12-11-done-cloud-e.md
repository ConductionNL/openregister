# thematiq DONE pass e, done-thematiq cloud, 11 Dec 2026 (11:38Z-)

Code: thematiq main 9b69c175 (every PR of passes a-d merged), design-system main adbad64, OpenRegister main b50426b3 + the #14827 fix (ObjectTimeline.php from main dea6242e) once it was found.
Stacks: (A) NC 34.0.7 + PostgreSQL 16 + APCu, php -S :8080 (pixel, Newman); (B) a second fresh NC 34.0.7 + PG16 + APCu + imagick (with the SVG coder), php -S :8095, OpenRegister + launchpad + thematiq (e2e); (C) sandbox reference stack: nginx per the admin manual, php-fpm 8.3 static 8, opcache validate_timestamps 0, PG16, Redis distributed + locking, APCu local, compdiff default seed, Zuiddrecht active (speed).

## Check 1 and 5: openspec/changes holds only archive/ on main.

## Check 2: GREEN
- Full Playwright suite on B (one worker, --global-timeout=0): 621 passed, 29 failed, 1 flaky, 15 skipped, 19 did not run (1.4 h).
- Two sandbox causes, neither thematiq:
  1. OpenRegister main before #14827: the NoteService -> ObjectTimeline -> PublicTimeline -> NoteService container cycle made every occ call take 14-20 s CPU (36k-frame recursion, sampled here; already fixed by live-thematiq-1's openregister#14827, merged). first-time-setup's hooks call occ many times and hit the 240 s timeout, so the amsterdam licence confirmation its full run makes never happened, and every later amsterdam spec answered 403 (hide-slogan, nl-design, nextcloud-variable-mapping, theme-preview, token-sets, theming-sync ...).
  2. ImageMagick without its SVG coder (libmagickcore-6.q16-7-extra): the zuiddrecht favicon sync needs it.
- After both: the 12 red files re-run, first-time-setup first: 169 passed, 1 failed (favicon, cause 2), 1 did not run; first-time-setup alone after cause 2: 7/7.
- Result: 670 of 685 green, 15 skipped. The 2 ADR-124 speed tests count from stack C (check 4).
- Newman on A, the four collections: 479 requests, 1190/1190 assertions, 0 failed (181 + 454 + 487 + 68).

## Check 3: pixel, 41 boards measured, 36 with no flagged component, 22 clean
compdiff runall.sh with tests/compdiff/admin-boards.tsv at 1440, admin in en, environment production. TqLog first on the fresh instance after `seed.sh log`; then the default seed; TqPersonal as anouk (--login groupadmin); TqTokenSet between licence/unlicence; TqApplyTokenSet between unfollow/follow; TqFonts between font/unfont. TqPreviewSession not measured (dossiq not installed; accepted 30 Nov).
- Clean (0 flagged, 0 missing, 0 extra), 22: TqAddToken TqAdminNameColourLogo TqAiAssistant TqBackToNextcloud TqBaseTokens TqBrandPerApp TqComponents TqDark TqDeprecateToken TqEnvironmentMarker TqGallery TqGroups TqLog TqMenuTourReplay TqOwnCss TqOwnSets TqOwnTokens TqRestoreVersion TqSaveOverrides TqSwitches TqTokenSet TqUploadOverrides.
- No flagged component, missing/extra only, 14: TqTheming, TqLayout, TqEmailDocuments (1 extra each), TqAdminFonts, TqBundle, TqContrastReport, TqApplyTokenSet (1 missing each), TqMenuTour/-Apps/-More/-Reorder/-New/-Settings (seed: the board's Dossiq page and tile), TqPersonal (10 missing: Nextcloud core's theme and background cards).
- Remaining difference with reason, 5 (decided this pass, as the 10:58Z line asked; every one is seed or the measuring tool, none a style rule of thematiq):
  - TqOwnComponent 2: the code frames' top inset reads 1 vs 13 px; live is the code editor (CodeMirror gutter), frames look the same. Accepted 30 Nov 17:50 CET (tq-rows-tokens).
  - TqMotion 1: the card looks the same (screenshots). Live's base-token switch sits in the lent token editor's role=note box, which the extractor reads as part of the header; with that role taken out (--inject-js) separator and gapBelowTitle pair, and what is left is firstRowInsetLeft 39 vs 64: Nextcloud's .checkbox draws its box as the label's ::before, which the extractor does not see. Tool artefact.
  - TqUploadSet 1: row height 55 vs 68, the board's set line wraps ('uploaded as W3C Design Tokens JSON'), the seed's sets are made from colours. Accepted 30 Nov 15:35 CET (first-row wrap = data).
  - TqMenuTourPin 1: the board draws a drag in progress on the Dossiq page (Decidiq tile lifted, three pins + the dashed slot in the bar); live is the Dashboard's current-app tile. Seed/state, as the other tour rows (accepted 30 Nov, tq-rows-tours).
  - TqFonts 1: the dialog title is in the uploaded font, as `seed.sh font` intends. Accepted 30 Nov 15:40 CET (tq-states).

## Check 4: speed GREEN on medians (1 Dec 07:55 CET rule), stack C, the gate itself (npx playwright test -g ADR-124, nextcloud-vue testing/performance, floors in the same run)
| round | Theming floor / total / over / first content | Files floor / total / over / first content |
|---|---|---|
| 1 | 838 / 1023 / +185 / 307 | 2784 / 2500 / -284 / 1974 |
| 2 | 871 / 977 / +106 / 254 | 2351 / 2153 / -198 / 1710 |
| 3 | 597 / 754 / +157 / 194 | 2599 / 2102 / -497 / 1625 |
| 4 | 624 / 694 / +70 / 207 | 2684 / 1943 / -741 / 1451 |
| 5 | 964 / 728 / -236 / 187 | 2499 / 2422 / -77 / 1823 |
| 6 | 578 / 727 / +149 / 217 | 2124 / 2289 / +165 / 1749 |
| 7 | 824 / 829 / +5 / 239 | 2754 / 2344 / -410 / 1864 |
Theming median +106 (5/7 within +150), first content median 217 (one round 307, right after setup). Files median -284 (6/7). Five earlier rounds taken while the e2e suite ran on the same box (and before #14827) read Theming +180..+192 in 3 of 5: load, not counted. No thematiq API request on either page; Newman's averages as in the 11 Dec speed report.
