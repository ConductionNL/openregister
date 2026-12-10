# lp-done pixel (cloud-lptq lane 23, run 5) 2026-12-08 ~11:25-12:10Z

Rig: NC 34.0.6 + PostgreSQL 16 + Redis, php -S :8080 with bin/php-s-router.php; firstrunwizard and notifications disabled.
OpenRegister main 25a7ddc5, thematiq development 0289e81 (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development e58bd45.
`launchpad:demo:load --seed zuiddrecht-boards --retire-showcases`, every account en. compdiff from design-system main e8ccb2b; every Lp board fresh (board_fresh.py).

## Merged

launchpad#3866 (0d02bf82, [skip ci]): rows LpIntranet, LpManagement and LpKiosk pass `--width 1920`. Their boards draw a 1920 px page
(`$preview` width 1920) but the rows ran at compdiff's 1440 default, so every card read 160-480 px narrow.

| row | at 1440 (before) | at 1920 (after) |
|---|---|---|
| LpIntranet | 12 flagged / 13 paired | 8 / 18 |
| LpManagement | 11 / 11 | 6 / 12 |
| LpKiosk | 1 / 1 | 2 / 2 (seed decision stands) |

Every other row's width matches its board (LpToday runs 1920 on a 1440 board: left as is; LpMore* boards are 600 px popovers).

## What is left, and why it is not a launchpad fix

- LpIntranet tiles (4 flags, card@185..655,552): the board draws Talk, Calendar, Files, Office, Contacts, Notes tiles; the sandbox has none of those apps, so the seeded tiles that show are other ones. T5.
- LpIntranet "New way of working for Woo requests" (2 flags): the seed places it as a text widget with requiresAcknowledgement on the group_shared dashboard demo-intranet. Two gaps, both decisions:
  (a) AcknowledgementService::getPending only reads the user's own dashboards and personal dashboards shared with them, and resolveAudience only routes admin_template groups, so a read confirmation on a group_shared dashboard is never pending for anyone (pending count 0 for communicatie and pieter on the rig);
  (b) even when pending, AcknowledgementPrompt is a blocking overlay ("Acknowledgement required"), while the board draws the announcement card inline: Announcement / Required pills, author and time, 20 px title, "I have read this" + an X "Read, don't show again" that counts as read, the confirmed count, Open announcement, Manage. REQ-ACK-002 says the gate MUST NOT offer a dismiss. FOR coordinator.
- LpIntranet New colleagues (3 flags): avatars square and single-colour live vs round with per-person colour on the board (square-radius question), initials YE vs YA (Nextcloud's initials from the display name), 3 people vs 4 (start-date window of the seed).
- LpManagement Filter (4 flags): the board draws a chosen filter (Case type: Environmental permit, shareable address). Live "Open cases per case type" is an nc-dashboard chart; clicking a bar sets no filter on the rig, so the state cannot be reached by steps or the `f` parameter. Needs the chart wired to the filter bus or a board redraw.
