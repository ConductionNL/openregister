# lp-done rerun (cloud-lptq lane 23, run 4) 2026-12-08 ~10:00-10:40Z

Rig: NC 34.0.6 + PostgreSQL 16 + Redis, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main, thematiq development (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development 616137f, then + launchpad#3851.
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases` (with #3834: setup demo-data step answered), every account en. compdiff from design-system main ed63a48.

| row | before | after | note |
|---|---|---|---|
| LpStore | 2 (pieter) | 1 (admin) | launchpad#3851: row logs in as admin (Publish is admin-only, REQ-STORE-013). The setup dialog no longer opens for beheer (#3834 confirmed live). Page header 0 flags; left: the register banner card, T5 (no register in the sandbox) |
| LpTitleWidget | 1 (wrong state) | 0 paired / 0 flagged | launchpad#3851: row now opens My workspace in edit mode + the title's Configure window, as the board draws it (it loaded Havenpark planning in view mode). Title registered noChrome: the window drops Appearance (REQ-TTL-005: the subline is the only setting). Left: board draws 'Configure title' as a 360 px window beside the widget with Cancel/Apply; live opens the shared 640 px 'Set up widget: Title' modal, so nothing pairs (FOR coordinator) |
| LpKiosk | 1 | 1 | not a code fix: the board draws a 'Today' dashboard (dossiq counters, Today first, Unread mail, emblem) but the seed's LpKiosk dashboard (demo-kiosk, 'Today in Zuiddrecht') holds Lunch menu/News/Weather/Waiting time, and the playlist starts with Public start page. Tried both 0009 and 0001 first on the rig: no better (2 and 9+ flags). Seed decision (FOR coordinator) |
| LpEditAnnouncement | 1 | 1 | preview card radius 12 vs 0 + title row (square-radius question) |
| LpConfigureWidget / LpConfigureWell | 2 / 2 | 2 / 2 | wait on nextcloud-vue#3262 (development, still unmerged) |
| LpPersonal | 2 | 2 | dialog content inset 4 vs 14; Summary by email gapBelowTitle 45.5 vs 11; live radios are tighter than the board's (option rows 24/40 px apart vs 31/48) |
| LpMenuWidget | 2 | 2 | seed gap unchanged |
