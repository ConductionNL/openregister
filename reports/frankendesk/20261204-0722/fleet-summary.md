# Component diff: fleet summary (9 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| element pill | background | differs | 13 | 5 |  | rgb(227, 227, 253) -> rgb(245, 245, 254) (9); rgb(229, 229, 229) -> rgb(217, 236, 247) (1) | element (not attributed) (13) |
| widget/card (titled) | structure | differs | 13 | 4 |  | deadline / meta deadline / meta / meta deadline / deadline -> deadline / pill pill:deadline (1); title meta / deadline -> title / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (11) |
| element pill | fontSize | larger on live | 5 | 4 | 1 | 12 -> 13 (3); 11 -> 12 (1) | element (not attributed) (5) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 9 | 3 | 9.5 | 25 -> 34.5 (2); 10 -> 18 (1) | library (nextcloud-vue cn-widget-wrapper) (8) |
| chrome | props.fontWeight | smaller on live | 8 | 3 | -100 | 700 -> 600 (4); 700 -> 500 (3) | library (nextcloud-vue cn-look-board) (3) |
| element pill | color | differs | 4 | 3 |  | rgb(58, 58, 58) -> rgb(0, 102, 172) (1); rgb(0, 0, 145) -> rgb(74, 63, 143) (1) | element (not attributed) (4) |
| chrome | props.count.text | differs | 3 | 3 |  | 2 -> 3 (2); 23 -> 1 (1) | dossiq (button-vue.button-vue--size-large) (2) |
| pageHeader | header.lineHeight | smaller on live | 3 | 3 | -2.4 | 36 -> 33.6 (3) | library (nextcloud-vue cn-detail-page__title) (2) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -8 | 321 -> 315 (1); 112 -> 104 (1) | library (nextcloud-vue cn-detail-page__title) (2) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 3 | 3 | 10 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| widget/card (titled) | content.minInsetLeft | larger on live | 3 | 3 | 18 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| element pill | fontWeight | larger on live | 3 | 3 | 100 | 500 -> 600 (3) | element (not attributed) (3) |
| element button | color | differs | 3 | 3 |  | rgb(0, 0, 145) -> rgb(83, 79, 194) (2); rgb(102, 102, 102) -> rgb(58, 58, 58) (1) | element (not attributed) (3) |
| element pill | h | larger on live | 3 | 3 | 6 | 26 -> 32 (1); 18 -> 21 (1) | element (not attributed) (3) |
