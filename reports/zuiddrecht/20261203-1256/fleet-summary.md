# Component diff: fleet summary (9 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 14 | 5 | -6.8 | 18 -> 14.2 (2); 19 -> 11.2 (2) | library (nextcloud-vue cn-widget-wrapper) (14) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 9 | 5 | -6 | 19 -> 15 (3); 25 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 11 | 4 | 3.2 | 10 -> 12.2 (2); 8 -> 10.2 (2) | library (nextcloud-vue cn-widget-wrapper) (11) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 10 | 4 | -8 | 19 -> 15 (3); 79 -> 19 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | structure | differs | 20 | 3 |  | title meta / meta -> title / meta (1); title meta / pill / divider / meta / pill number / divider / meta / pill number / divider / meta deadline / pill number / divider / meta deadline / pill number / meta -> title / meta (1) | library (nextcloud-vue cn-widget-wrapper) (20) |
| chrome | props.h | smaller on live | 16 | 3 | -8 | 42 -> 34 (12); 44 -> 40 (3) | library (nextcloud-vue cn-look-board) (11) |
| chrome | props.borderRadius | smaller on live | 16 | 3 | -8 | 8 -> 0 (13); 22 -> 8 (3) | library (nextcloud-vue cn-look-board) (12) |
| widget/card (titled) | header.titleInsetTop | smaller on live | 8 | 3 | -6 | 21.6 -> 17 (3); 23 -> 17 (2) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | header.titleInsetLeft | smaller on live | 8 | 3 | -26 | 25 -> 19 (3); 67 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | header.fontSize | smaller on live | 5 | 3 | -2 | 18 -> 16 (4); 20 -> 17 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| element button | background | differs | 4 | 3 |  | rgb(255, 255, 255) -> rgb(54, 105, 165) (2); rgb(255, 255, 255) -> rgb(94, 97, 104) (1) | element (not attributed) (4) |
| chrome | props.iconSize | smaller on live | 3 | 3 | -4 | 24 -> 20 (2); 20 -> 16 (1) | dossiq (thematiq-app-pins__pin) (2) |
| pageHeader | header.titleY | larger on live | 3 | 3 | 71.9 | 96 -> 175.9 (1); 104 -> 175.9 (1) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
