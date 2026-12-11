# launchpad pixel fixes, done-launchpad (cloud) 11 Dec 2026 07:10-09:00Z

Rig: NC 34.0.7 + PostgreSQL 16, php -S :8080, no memcache, NO OpenRegister/Talk/Mail/Deck (their tiles and lists are sandbox gaps);
thematiq main (theme:set zuiddrecht --sync-core); launchpad main at each PR; seed launchpad:demo:load --seed zuiddrecht-boards --lang en
(reload with --lang en after any e2e spec that loads the seed), accounts en. Boards: design-system main, each checked fresh
(board_fresh.py). Rows from launchpad tests/compdiff/zuiddrecht.tsv.

Merged (all [skip ci], base main):
- launchpad#4061 archive dashboard-create-action (openspec/changes on main: only archive/)
- launchpad#4064 announcements display 'single' (LpIntranet Woo card) + change archived
- launchpad#4065 LpEditTile Delete tile = tertiary red with bin
- thematiq#3263 zuiddrecht people initials/status dots round again (boards + Ruben 27 Nov)
- launchpad#4067 seed: Ruud Hoekstra 4th New colleague on the intranet
- launchpad#4068 text card table cells in the boards' soft text
- launchpad#4071 Today's announcement = small single card; its read row was cut off (functional fix) + change archived
- launchpad#4073 recent-work rows as LpToday
- launchpad#4076 board look people search = boards' field, no refresh button
- launchpad#4078 seed: My workspace title row (description subline + kind chip), lifted
- launchpad#4079 phone install banner: Install label was white on white; deep brand colour + set radius
- launchpad#4081 welcome banner plain look (REQ-DWB-009) on Today: LpToday banner 0 flags (was 8-9), crop 67.9% -> 1.7%

Flagged components on this rig, start of run (11 Dec round or first measurement here) -> end:
| board | start | end | note |
|---|---|---|---|
| LpIntranet | 8 | 6 | Woo card 0 (was 2), table 0; left: New colleagues initials insets, Find a colleague gap, 4 sandbox tiles |
| LpIntranet1440 | 8 | 3 | Woo card 0 |
| LpToday | 11 | 8 | announcement 0 (was 3), Continue 0, welcome banner 0 (was 9); left: New colleagues initials, sandbox data |
| LpWorkspace | 9 | 9 | pageHeader 4 -> 2 (titleY 96.5 vs 96); left: board draws More open, Assistant/Weather sandbox |
| LpEditTile | 9 | 0 | |
| LpDepartment | 11 | 5 | avatar shape flags gone; left: sandbox data |
| LpMobile | 7 | 7 | banner 5 -> 3 flags, crop 87.6% -> 4.5%; left: banner/notice above the title (board: below), sandbox cards |

Not done: edit-mode boards (LpEdit, LpDragWidget, LpTitleWidget) draw 12px card corners and other column widths than the seed;
dialog boards' scrim/page-ground systematic; button height 40 vs 34 systematic (library/theme level).
