# Component diff: fleet summary (8 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| element pill | background | differs | 9 | 4 |  | rgb(227, 227, 253) -> rgb(245, 245, 254) (7); rgb(229, 229, 229) -> rgb(217, 236, 247) (1) | element (not attributed) (9) |
| chrome | props.fontWeight | smaller on live | 10 | 3 | -100 | 700 -> 600 (6); 700 -> 500 (3) | library (nextcloud-vue cn-look-board) (3) |
| chrome | props.color | differs | 7 | 3 |  | rgb(22, 22, 22) -> rgb(58, 58, 58) (4); rgb(58, 58, 58) -> rgb(0, 0, 145) (2) | dossiq (thematiq-brand__name) (2) |
| widget/card (titled) | structure | differs | 6 | 3 |  | deadline / meta deadline / meta / meta deadline / deadline -> deadline / pill pill:deadline (1); title meta / deadline -> title / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| chrome | props.background | differs | 4 | 3 |  | rgba(0, 0, 0, 0) -> rgb(245, 245, 254) (3); rgb(245, 245, 254) -> rgba(0, 0, 0, 0) (1) | dossiq (thematiq-app-pins__pin) (2) |
| chrome | props.count.text | differs | 3 | 3 |  | 2 -> 3 (2); 23 -> 1 (1) | dossiq (button-vue.button-vue--size-large) (2) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -8 | 112 -> 104 (2); 321 -> 315 (1) | library (nextcloud-vue cn-widget-wrapper__content) (2) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 3 | 3 | 10 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| widget/card (titled) | content.minInsetLeft | larger on live | 3 | 3 | 18 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| element pill | fontSize | larger on live | 3 | 3 | 1 | 12 -> 13 (2); 11 -> 12 (1) | element (not attributed) (3) |
| pageHeader | header.fontWeight | smaller on live | 3 | 3 | -100 | 700 -> 600 (3) | library (nextcloud-vue cn-widget-wrapper__content) (2) |
