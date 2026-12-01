# Component diff: fleet summary (9 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 12 | 4 |  | deadline / meta deadline / meta / meta deadline / deadline -> deadline / pill pill:deadline (1); title meta / deadline -> title / meta / divider / meta / divider / meta / divider / meta / divider / meta / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (11) |
| pageHeader | header.titleX | smaller on live | 4 | 4 | -8 | 112 -> 104 (2); 321 -> 315 (1) | library (nextcloud-vue cn-detail-page__title) (2) |
| chrome | props.insetLeft | smaller on live | 18 | 3 | -6 | 14 -> 8 (9); 189 -> 183 (4) | library (nextcloud-vue cn-look-board) (10) |
| chrome | props.color | differs | 13 | 3 |  | rgb(117, 117, 138) -> rgb(105, 105, 125) (6); rgb(117, 117, 138) -> rgb(93, 93, 112) (4) | library (nextcloud-vue cn-look-board) (4) |
| chrome | props.background | differs | 13 | 3 |  | rgb(255, 255, 255) -> rgba(0, 0, 0, 0) (10); rgba(0, 0, 0, 0) -> rgb(238, 241, 250) (2) | dossiq (app-item) (6) |
| chrome | props.iconColor | differs | 8 | 3 |  | rgb(48, 48, 64) -> rgb(27, 27, 35) (4); rgb(48, 48, 64) -> rgb(94, 92, 208) (2) | dossiq (app-item.thematiq-app-menu__external) (4) |
| element pill | fontSize | larger on live | 5 | 3 | 1 | 12 -> 13 (4); 12 -> 14 (1) | element (not attributed) (5) |
| element pill | fontWeight | larger on live | 5 | 3 | 100 | 500 -> 600 (5) | element (not attributed) (5) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 5 | 3 | -11.3 | 25.5 -> 8 (1); 22 -> 10.7 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| chrome | props.badge | differs | 4 | 3 |  | count -> absent (4) | dossiq (button-vue.button-vue--size-large) (2) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 4 | 3 | 14.7 | 10 -> 18 (1); 12 -> 48.9 (1) | library (nextcloud-vue cn-widget-wrapper) (4) |
