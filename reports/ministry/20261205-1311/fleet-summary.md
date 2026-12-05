# Component diff: fleet summary (6 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 16 | 4 | -6 | 28 -> 22 (3); 4 -> 0 (3) | library (nextcloud-vue cn-widget-wrapper) (10) |
| pageHeader | header.titleX | smaller on live | 4 | 4 | -3 | 321 -> 318 (2); 296 -> 293 (1) | library (nextcloud-vue cn-detail-page__title) (2) |
| pageHeader | header.titleY | smaller on live | 4 | 4 | -11.3 | 198 -> 123 (2); 149 -> 137.7 (1) | library (nextcloud-vue cn-detail-page__title) (2) |
| widget/card (titled) | structure | differs | 10 | 3 |  | title / divider / deadline meta / divider / deadline meta / divider / deadline meta / divider / deadline meta / divider / deadline meta / divider / deadline meta -> title / divider / meta / deadline / divider / meta / deadline / divider / meta / deadline / divider / meta / deadline (1); title meta / divider / meta / deadline / divider / meta / deadline / divider / meta / deadline meta -> title / pill meta (1) | library (nextcloud-vue cn-widget-wrapper) (9) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 9 | 3 | 182 | 23 -> 205 (2); 17 -> 358.3 (2) | library (nextcloud-vue cn-widget-wrapper) (6) |
| element badge | borderRadius | larger on live | 8 | 3 | 14 | 0 -> 14 (4); 0 -> 10.5 (2) | element (not attributed) (8) |
| element badge | fontSize | smaller on live | 8 | 3 | -2 | 14 -> 12 (6); 16 -> 13 (2) | element (not attributed) (8) |
| widget/card (titled) | header.titleInsetTop | larger on live | 7 | 3 | 6 | 20 -> 26 (4); 22 -> 31 (1) | library (nextcloud-vue cn-widget-wrapper) (7) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 7 | 3 | 12 | 26 -> 28.7 (1); 22 -> 35 (1) | library (nextcloud-vue cn-widget-wrapper) (7) |
| element badge | h | smaller on live | 7 | 3 | -6 | 34 -> 28 (4); 28 -> 21 (2) | element (not attributed) (7) |
| widget/card (titled) | content.minInsetLeft | larger on live | 5 | 3 | 283.1 | 17 -> 358.3 (2); 21 -> 25 (1) | library (nextcloud-vue cn-links-widget) (3) |
| element button | h | smaller on live | 4 | 3 | -8 | 48 -> 40 (4) | element (not attributed) (4) |
| element button | fontWeight | smaller on live | 4 | 3 | -100 | 700 -> 600 (4) | element (not attributed) (4) |
| widget/card (titled) | header.separator | border absent on live | 4 | 3 | -1 | 1 -> 0 (4) | library (nextcloud-vue cn-widget-wrapper) (4) |
| page | background | differs | 3 | 3 |  | rgb(248, 250, 252) -> rgb(255, 255, 255) (3) | dossiq (unclassed) (3) |
| element button | color | differs | 3 | 3 |  | rgb(21, 66, 115) -> rgb(15, 23, 42) (3) | element (not attributed) (3) |
