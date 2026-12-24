# Lane widget-lines-1220: one set of edge-to-edge lines in every widget, no side gutter around lists

Repositories:
- ConductionNL/nextcloud-vue (base `development`): CnWidgetWrapper, CnObjectListWidget, CnTasksWidget, CnNcWidgetWidget, CnCalendarWidget and the list/table row styles.
- ConductionNL/launchpad (base `main`) only if a Launchpad wrapper adds its own lines or padding.
- ConductionNL/design-system for the board, if the canon differs.

Write `Refs #n`, never `Closes`.

## Ruben's feedback (20 Dec 2026, cloud.conduction.nl, Launchpad 1.2.0-beta.11, nextcloud-vue 2.312.0-dev.157, Vandaag board, with screenshots)
"All three widgets on the dashboard have a different line under the title: Vandaag has a continuous one, E-mail has a short one, and Mijn taken has both, with a double line, presumably because of overlap with the listing CSS. I would like the line beneath the title and above the footer to be border to border, and the lines in the list also. I also noticed that lists have left and right margins/padding between the list and the widget border; let's remove that, the list already has internal padding and it moves the scrollbar away from the border."

What the screenshots show:
- **Header divider:**
  - Vandaag (calendar): one full-width line under the title. This is the target.
  - E-mail (nc-widget mail-unread): a line inset from both edges.
  - Mijn taken (object-list/tasks): the wrapper's full line plus an inset line from the list's own top border, so a double line.
- **Footer divider:** the line above "Alle taken" / "Agenda" / "Alle mail" is inset, not edge to edge.
- **List rows:** row separators stop short of the card edges.
- **Side gutter:** the list body has horizontal padding inside the card. The E-mail scrollbar sits a gutter away from the right border.
- **Stray text:** every Mijn taken row shows a small "…" right after the checkbox. Find what it is (an empty due cell, a truncated label, a row-action remnant) and remove it.
- **Orange hex:** it shows on all three cards. Confirm each one is a real needs-action state:
  - Mijn taken: a past-due task;
  - E-mail: unread mail;
  - Vandaag: an event starting soon.
  If the rule fires when there is nothing to act on, fix it.

## Rule to implement (one place, every widget)
- The wrapper owns the two dividers: under the header, and above the footer. Both run border to border (the card's inner edge, no inset). The list/table components draw no top or bottom border of their own inside a wrapper.
- A list inside a card has no horizontal padding between itself and the card border. Rows keep their internal padding. Row separators run border to border. The scrollbar sits at the card border.
- Same result for object-list, tasks, mail (nc-widget), calendar, announcements and people widgets. Lists outside a card (full pages) keep their current spacing.

## Verify
- nextcloud-vue: full jest + lint, plus a visual check of the four widgets in a card, signed in as a non-admin member.
- launchpad, if touched: full vitest + lint.
- Do not release. The laptop runs the dev build, Launchpad pin, release and cloud deploy.

## Hand back
`READY nextcloud-vue#<pr> [launchpad#<pr>] widget-lines-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
