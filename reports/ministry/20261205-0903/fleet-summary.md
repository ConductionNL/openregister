# Component diff: fleet summary (6 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 19 | 4 |  | title -> meta (7); title / deadline -> meta / deadline (2) | library (nextcloud-vue cn-links-widget) (11) |
| widget/card (titled) | header.separator | border absent on live | 8 | 4 | -1 | 1 -> 0 (8) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 8 | 4 | 12 | 25 -> 32 (2); 23 -> 205 (2) | library (nextcloud-vue cn-widget-wrapper) (8) |
| pageHeader | header.titleY | smaller on live | 4 | 4 | -10.8 | 198 -> 102 (2); 149 -> 138.2 (1) | library (nextcloud-vue cn-look-board) (2) |
| element badge | fontSize | smaller on live | 14 | 3 | -2 | 16 -> 13 (7); 14 -> 12 (7) | element (not attributed) (14) |
| element badge | borderRadius | larger on live | 13 | 3 | 10.5 | 0 -> 10.5 (7); 0 -> 14 (4) | element (not attributed) (13) |
| element badge | h | smaller on live | 12 | 3 | -7 | 28 -> 21 (7); 34 -> 28 (4) | element (not attributed) (12) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 11 | 3 | -7 | 28 -> 22 (3); 22 -> 9 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| element badge | background | differs | 10 | 3 |  | rgb(226, 232, 240) -> rgb(241, 245, 249) (4); rgb(220, 227, 234) -> rgb(241, 245, 249) (2) | element (not attributed) (10) |
| chrome | props.iconColor | differs | 6 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (6) | dossiq (button-vue.button-vue--size-large) (3) |
| widget/card (titled) | content.minInsetLeft | larger on live | 4 | 3 | 7 | 25 -> 32 (2); 21 -> 25 (1) | library (nextcloud-vue cn-widget-wrapper) (4) |
| element button | h | smaller on live | 4 | 3 | -8 | 48 -> 40 (4) | element (not attributed) (4) |
| element button | fontWeight | smaller on live | 4 | 3 | -100 | 700 -> 600 (4) | element (not attributed) (4) |
| pageHeader | header.fontSize | smaller on live | 3 | 3 | -2 | 30 -> 28 (3) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.lineHeight | smaller on live | 3 | 3 | -3.9 | 37.5 -> 33.6 (3) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.color | differs | 3 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (3) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -28 | 321 -> 293 (2); 296 -> 293 (1) | library (nextcloud-vue cn-look-board) (3) |
| page | background | differs | 3 | 3 |  | rgb(248, 250, 252) -> rgb(255, 255, 255) (3) | dossiq (unclassed) (3) |
| element button | color | differs | 3 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (3) | element (not attributed) (3) |
