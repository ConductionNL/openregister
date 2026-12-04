# Component diff: fleet summary (9 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 25 | 5 |  | title -> meta (7); number / meta -> meta / number (3) | library (nextcloud-vue cn-widget-wrapper) (14) |
| pageHeader | header.titleY | smaller on live | 5 | 5 | -25 | 198 -> 102 (2); 149 -> 140.6 (1) | library (nextcloud-vue cn-look-board) (2) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 14 | 4 | -7 | 28 -> 22 (3); 22 -> 9 (2) | library (nextcloud-vue cn-widget-wrapper) (14) |
| chrome | props.h | smaller on live | 9 | 4 | -4 | 48 -> 44 (6); 144.5 -> 127 (3) | dossiq (app-item) (3) |
| chrome | props.iconColor | differs | 8 | 4 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (6); rgb(15, 23, 42) -> rgb(1, 104, 155) (1) | dossiq (button-vue.button-vue--size-large) (3) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 6 | 4 | 12 | 21 -> 25 (2); 23 -> 205 (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | header.separator | border absent on live | 7 | 3 | -1 | 1 -> 0 (7) | library (nextcloud-vue cn-widget-wrapper) (7) |
| pageHeader | header.fontSize | smaller on live | 3 | 3 | -2 | 30 -> 28 (3) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.lineHeight | smaller on live | 3 | 3 | -3.9 | 37.5 -> 33.6 (3) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.color | differs | 3 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (3) | library (nextcloud-vue cn-look-board) (3) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -28 | 321 -> 293 (2); 296 -> 293 (1) | library (nextcloud-vue cn-look-board) (3) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 3 | 3 | -19 | 42 -> 23 (2); 85 -> 81 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| widget/card (titled) | content.minInsetLeft | larger on live | 3 | 3 | 4 | 21 -> 25 (2); 13 -> 35 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| page | background | differs | 3 | 3 |  | rgb(248, 250, 252) -> rgb(255, 255, 255) (3) | dossiq (unclassed) (3) |
| pageHeader | subtitle.fontSize | smaller on live | 3 | 3 | -4 | 20 -> 16 (2); 16 -> 15 (1) | library (nextcloud-vue cn-widget-wrapper__content) (2) |
| chrome | props.borderBottom | border extra on live | 3 | 3 | 2 | 0 -> 2 (3) | dossiq (header) (3) |
| chrome | props.w | smaller on live | 3 | 3 | -30.6 | 277.6 -> 247 (2); 246.8 -> 195.8 (1) | dossiq (unified-search-input__button) (3) |
