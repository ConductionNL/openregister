# lp-done rerun (cloud-lptq lane 4) 2026-12-07 ~17:30-18:40Z

Rig: NC 34.0.6 (github.com/nextcloud-releases tarball) + PostgreSQL 16, Redis, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main 8cf75fd9, thematiq development 0289e81 (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development 1d7654d2 (#3796 #3797 in).
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main c7d663c; boards fresh.

| row | before (lane 3) | on 1d7654d2 | with branch fix/tile-preview-pin-to-board |
|---|---|---|---|
| LpPublication | 2 | 2: Draft card tint (sandbox has no draft, T5) + Published card fill #fafbfc vs --color-background-hover (17:02Z design ask) | 2 (untouched) |
| LpEditTile | 4 | 1 + 2: card fill (design ask) + firstRowInsetLeft 25 vs 43, gapBelowTitle 20 vs 38.8 | 1: card fill only |
| LpKioskPlaylist | 1 | 1: order list radius 8 vs 12, inset 13 vs 9 | 0 CLEAN |

LpEditTile: the two spacing flags were the board's pin icon (6/6 inside the preview tile): live drew no pin (the row's tile is not pinned) and a bullet when pinned. Preview pin is now the tile's Pin icon at 6/6; the row switches Show the name and Pin on (not saved).
LpKioskPlaylist: order list = one bordered list (radius 8) with divided rows, padding 8 10 8 12, gap 10, 22 px round position badge, heading 16/700.

## After launchpad#3802 and #3804 (merged)

| row | lane 3 | now |
|---|---|---|
| LpEditAnnouncement | 5 comps | 3: preview card header row + radius (the real AnnouncementCard), Language card fill (design ask) + its label line-height, dialog firstRowInsetLeft (board draws a "Published Monday 12 October 08:00 by Information team." line above the form; no spec asks for it) |

#3804: preview side a plain 320 px column with a 16/700 heading (was a grey rounded panel at 2/5 width); width flags on the side, the Language card and both Kind cards gone.
