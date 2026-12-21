# Lane widget-title-lines-1221: one title line per card, edge to edge, on every list widget

Repositories: ConductionNL/nextcloud-vue (base `development`) for the widget wrapper and CnTable, ConductionNL/launchpad (base `main`) for the nc-widget (Nextcloud dashboard widget) rendering. Write `Refs #n`, never `Closes`.

## Ruben's feedback (21 Dec 2026, cloud.conduction.nl, Launchpad 1.2.0-beta.14, Vandaag, with a screenshot)
"The title lines are still wrong." The rule from 20 Dec (widget-lines-1220): the line under a card title and above its footer runs border to border, list rows run border to border, and there is ONE line under the title.

## Measured on cloud (1728 wide, card 547 px)
- **Mijn taken** (object-list): `.cn-widget-wrapper__header` draws its bottom border edge to edge (left 1, right 1, y45, rgb(182,194,221)). Directly under it, the first table row's cells draw a TOP border (`TD.cn-table-col--title` left 63 / right 251, `TD.cn-table-col--end` left 295 / right 19, y46), so the reader sees a second, inset line under the title.
- **Vandaag** (calendar): one header line, edge to edge. Correct; use it as the reference.
- **Mail** (`nc-widget`, `mail-unread`, `showHeader: false`): no `.cn-widget-wrapper__header` border at all; the visible line comes from inside the Nextcloud dashboard widget content and is inset and lighter.

## Work
1. CnTable inside a widget wrapper: no top border on the first row (the header line is the separator); row separators edge to edge (no inset from the checkbox/title columns).
2. nc-widget: the wrapper header and its line render like the other cards (title "Mail" / "E-mail" with one edge-to-edge line), and the inner Nextcloud widget's own top line/margin is suppressed inside the wrapper.
3. Check every list-type widget in the conduction templates (Vandaag, Sales, Service, Development): object-list, calendar, nc-widget, any feed or list widget. One line under the title, edge to edge, same colour.

## Verify
Jest + lint in nextcloud-vue, vitest + lint in launchpad, with base merged in. Live on a Nextcloud 35 with the conduction templates at 1440 and 1728 wide: per card, exactly one element draws a line between the header and the first row, spanning the card's inner width (left/right inset at most 1 px). Screenshot before/after. Do not release; the laptop releases nextcloud-vue → launchpad and deploys.

## Hand back
`READY nextcloud-vue#<pr> launchpad#<pr> widget-title-lines-1221 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
