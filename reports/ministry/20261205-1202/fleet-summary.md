# Component diff: fleet summary (6 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 19 | 4 |  | title -> meta (7); title / deadline -> meta / deadline (2) | library (nextcloud-vue cn-links-widget) (11) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 13 | 4 | -6 | 28 -> 22 (3); 22 -> 9 (2) | library (nextcloud-vue cn-widget-wrapper) (12) |
| widget/card (titled) | header.separator | border absent on live | 8 | 4 | -1 | 1 -> 0 (8) | library (nextcloud-vue cn-widget-wrapper) (8) |
| pageHeader | header.titleX | smaller on live | 4 | 4 | -8 | 321 -> 293 (2); 296 -> 293 (1) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.titleY | smaller on live | 4 | 4 | -11.3 | 198 -> 102 (2); 149 -> 137.7 (1) | library (nextcloud-vue cn-look-board) (2) |
| element badge | fontSize | smaller on live | 9 | 3 | -2 | 14 -> 12 (7); 16 -> 13 (2) | element (not attributed) (9) |
| element badge | borderRadius | larger on live | 8 | 3 | 14 | 0 -> 14 (4); 0 -> 10.5 (2) | element (not attributed) (8) |
| element badge | h | smaller on live | 7 | 3 | -6 | 34 -> 28 (4); 28 -> 21 (2) | element (not attributed) (7) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 6 | 3 | 22 | 23 -> 205 (2); 21 -> 25 (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| chrome | props.iconColor | differs | 6 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (6) | dossiq (button-vue.button-vue--size-large) (3) |
| element button | h | smaller on live | 4 | 3 | -8 | 48 -> 40 (4) | element (not attributed) (4) |
| element button | fontWeight | smaller on live | 4 | 3 | -100 | 700 -> 600 (4) | element (not attributed) (4) |
| page | background | differs | 3 | 3 |  | rgb(248, 250, 252) -> rgb(255, 255, 255) (3) | dossiq (unclassed) (3) |
| element button | color | differs | 3 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (3) | element (not attributed) (3) |
