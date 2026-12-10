# launchpad pixel pass 2026-11-28, done-launchpad (cloud, late run 22:08Z-)

Stack: sandbox reference stack (nginx :8095, php-fpm 8.3 static 12 + opcache revalidate 0, MariaDB 10.11, APCu local, Redis distributed+locking), NC 34.0.6 (/opt tarball), OR main dc43417a, launchpad development 91b58557 -> 2158b03c, demo seed `occ launchpad:demo:load --retire-showcases` + tests/e2e/seed.sh. design-system main 395c324 compdiff (admin boards) and element measurement + screenshots (menu boards). Fonts (Fira vs system-ui) are sandbox, not counted.

Tips for the next lane:
- Load the demo seed while the server default language is nl (or pass --lang nl): with default en it writes English board names and demo-seed-boards.spec.ts:99 fails ('Today' vs 'Vandaag').
- php-fpm runs with opcache.validate_timestamps=0: after copying PHP into the app, `kill -USR2 <fpm master pid>` or the old code keeps serving.
- compdiff on /settings/admin/launchpad (General) needs `--click '[class*=cn-walkthrough] button[aria-label*=lose]'`: the admin tour covers the page in a fresh browser. Other tabs have no tour (the click times out there).
- LpMeer/LpMeerAlle are the 600 px menu panel alone: render the board at a 1920 viewport (its 960 px media query stacks the columns at 600) and measure `[role=menu]` on both sides.

| board | route / state | result | fixed this run | remaining (reason) |
|---|---|---|---|---|
| LpMeer | pieter, More open | fixed | launchpad#2523: open dashboard's tint runs under its star (star inside the row as drawn), gold Conduction wordmark in the footer | rows keep Nextcloud's 8 px element radius (board 6); seed has no starred dashboards (the drawn short list holds 4); Settings drawn expanded |
| LpMeerAlle | pieter, More > More | fixed (same rows) | launchpad#2523 | seed content: no dashboard details (no 'Filter by detail'), no parent/child dashboards (no tree) |
| LpBeheerAlgemeen | admin, General | 4/9 -> 5/9 | launchpad#2523: duplicate 'Run setup wizard again' above the card removed (REQ-WIZ-011 names the card's Restart setup); launchpad#2533: compact version card (Nextcloud row, support row, Restart setup / Admin tour / Documentation, restart line); the card now pairs (h 286 vs 290, crop 3.8%) | Default settings: board draws Save per section, a separate 'Launchpad as default app' section, hints under fields; REQ-ASET-008 says save at once, no Save button -> SPEC vs BOARD queued; live has two extra settings the board omits (filter-usage recording, default grid columns, both specced); allowed websites drawn as a list with Remove per row; settings column 1067 vs 1120 and title x +45 (Nextcloud settings chrome) |
| LpBeheerSjablonen | admin, #templates | 2/8 (not reviewed by eye) | - | seed: no templates table rows (board draws 4 templates); tab count pills (Announcements 4, Templates 4, Roles 4) not built |
| LpBeheerRollen | admin, #roles-permissions | 7/9 by compdiff, NOT matched by eye | - | the live tab predates the board: board = 'Who may do what' action x role checkbox matrix with Save, 'Start layout per role' as a list (role, template/own layout, widget count, Edit), 'Allowed widgets per group' as group select + widget search + allowed/not-allowed lines with Save, 'Dashboard administrators' (delegated, Revoke). Live = chip lists of widget ids per group, a grid-position list per group/widget, then the action matrix lower down. Needs a rebuild to the board (builder work, check specs first) |
| LpBeheerDelen | admin, #sharing | 2/6 (not reviewed by eye) | - | seed: no shares; layout pairs on the section cards |
| LpBeheerOnderhoud | admin, #operations | 2/9 (not reviewed by eye) | - | seed: no maintenance data |
| LpBeheerAnalyse | admin, #versioning-audit | 2/9 (not reviewed by eye) | - | seed: no view analytics (board draws three filled tables) |
| LpBeheerNavigatie | admin, #org-navigation | 2/7 (not reviewed by eye) | - | seed: empty organisation menu (board draws 'Werken bij Zuiddrecht' tree) |

Header 'buildiq' icon button on every LpBeheer* board: another app (not in the sandbox).

Also this run: launchpad#2534 (not a board item): the org-nav active item matched only literal URLs, so on the nginx reference stack (pretty URLs) navigation-editor-org-active-item was 5/5 red; both sides now compare without /index.php.

