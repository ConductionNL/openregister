# thematiq DONE pass b, done-thematiq cloud, 11 Dec 2026 (04:37-06:00Z)

Stack: sandbox reference stack, NC 34.0.7 + PostgreSQL 16 + Redis + APCu behind nginx/php-fpm 8.3 (refstack.sh adapted to pgsql), OpenRegister main b4c3ae8a, thematiq main 59ce351f (#3256 in, #3258 NOT merged), design-system main 129883bb (the Tq redraw of design-system#1471). compdiff runall.sh, admin-boards.tsv + --base, seed.sh default run, 1440 wide.

## Check 3: pixel, against the redrawn boards
37 of 39 rows measured (TqFonts/TqTokenSet/TqApplyTokenSet need their own seed modes; TqPreviewSession: stale board + dossiq not installed).
Clean (0 flags, 0 missing, 0 extra) on compdiff's own count: 11 (was 8 of 39 before the redraw):
TqBackToNextcloud, TqBaseTokens, TqUploadOverrides, TqDeprecateToken, TqAiAssistant, TqGallery, TqOwnSets, TqMenuTourReplay, TqSaveOverrides, TqRestoreVersion, TqAdminNameColourLogo.
Flag counts dropped on every shared-admin-style board (TqLayout 11->0, TqGroups 9->1, TqEnvironmentMarker 9->4, TqSwitches 6->1, TqOwnCss 5->1 ...).

Remaining, per summarize.mjs (11 systematic groups):
- 7 TqMenuTour* boards: walkthrough dialog radius 12 -> 0 (nextcloud-vue cn-walkthrough) and the backdrop grey; library, not board work (design-system#1471 handback).
- card "Also through occ" on TqBundle/TqContrastReport/TqLog: header separator 0->1, inset 25->38, gap 12->23.
- side-card gapBelowTitle 63->14 on 5 boards (TqComponents, TqEmailDocuments, TqOwnCss, TqUploadSet, ...): the 43-63 px flex-wrapper board artefact of the 30 Nov decision is back in the redrawn boards.
- toggles radius 11/12 -> 8 (3 boards), pills 24 -> 21.6 (3), buttons 14 -> 15 px (3), field radius 0->8 / focus border colour (TqAddToken, TqDeprecateToken, TqOwnCss), TqDark card titles 15 -> 20 (board side cards still 15).
- TqPersonal (measured as anouk, groupadmin): the thematiq block "House style of my groups" matches; the 10 missing components are core Nextcloud parts the board draws for another seed (user Pieter Jansen, Launchpad/Mail/Calendar/Dossiq in the app order, a different background set). Seed, not app.
Full per-board table: boards.md of the run (not committed, regenerate with the command above).

## Check 4: speed, interleaved A/B on the seeded instance (5 rounds each)
| variant | Theming over Sharing floor (median, range) | first content | Files over Files-without-thematiq (median, range) |
|---|---|---|---|
| main 59ce351f | +302 (+283..+358) | 186-201 | +386 (+319..+513) |
| main + #3258 | +110 (+102..+116), 5/5 within +150 | 191-206 | +335 (+302..+351) |
A second 4-round run of main+#3258: Theming +104..+136 (4/4 green), Files +265..+550.
Files: the forced style reads are js/app-menu.js namedPageHidesCurrent -> pinsSignature -> bar.ensure, run by the body MutationObserver on every mutation (~340 ms of getPropertyValue per Files load). Tried coalescing the observer's scans to one per animation frame: Files totals unchanged (median ~2377 vs ~2343 ms, floor noise +/-200 ms), so the cost moves to the frame's own recalc; not shipped (it also breaks 14 vitest specs that expect a synchronous scan). Files over the rule on the compdiff seed state is a PERF-HANDOFF item.
