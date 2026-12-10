# lp-done rerun (cloud-lptq lane 3) 2026-12-07 ~16:40-17:00Z

Rig: NC 34.0.6 (github.com/nextcloud-releases tarball) + PostgreSQL 16, APCu, Redis, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main 2c8b699b, thematiq development 0289e81 (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development 93e83d5f.
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main c7d663c (>= 5f525f6f, 7c05470f, d272e6ab); all nine boards board_fresh.

| row | before (lanes 2/10) | now |
|---|---|---|
| LpDashboardSettings | 1 | 0 clean |
| LpVersions | 1 | 0 clean |
| LpShare | 2 | 1: tabCount board 5 vs live 6 (LpDashboardSettings board draws 6, clean) -> design |
| LpPublication | 3 | 2: Draft/Published cards (bg #fafbfc vs --color-background-hover #f0f1f3, title 16 vs 15, line-height) |
| LpConfigureWidget | 2 | 2: insets 12 vs 24 (waits nextcloud-vue#3262 + dep bump); CnLanguageSwitch card bg #fafbfc vs #f0f1f3, label line-height 16.8 vs 21 |
| LpConfigureWell | 1 | 2: same two as LpConfigureWidget (the Language card is now drawn and pairs) |
| LpEditAnnouncement | 21 props | 5 comps: side card (title row, border, bg, w 320 vs 355), Language card bg/w |
| LpKioskPlaylist | 3 | 1 after launchpad#3795 (row picks Build): card@424,322 radius 8 vs 12, inset 13 vs 9 |
| LpEditTile | 4 | 4 after #3795 (colour flags gone): View card (w, bg, title 14 vs 16, insets), 3-column Open-in cards 162 vs 171 wide |

The dialog-header flag (header.actions 0>6, separator, gapBelowTitle) is gone on all four settings boards (design-system#1437).
