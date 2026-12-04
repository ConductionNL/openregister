# Component diff: fleet summary (9 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | header.lineHeight | smaller on live | 50 | 6 | -4.8 | 24 -> 19.2 (40); 27 -> 19.2 (3) | library (nextcloud-vue cn-widget-wrapper) (46) |
| widget/card (titled) | header.fontWeight | larger on live | 49 | 6 | 400 | 300 -> 700 (48); 600 -> 700 (1) | library (nextcloud-vue cn-widget-wrapper) (47) |
| widget/card (titled) | props.borderRadius | larger on live | 37 | 6 | 12 | 0 -> 12 (36); 12 -> 16 (1) | library (nextcloud-vue cn-widget-wrapper) (35) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 30 | 6 | -5.8 | 24 -> 19.2 (3); 14 -> 10.2 (2) | library (nextcloud-vue cn-widget-wrapper) (29) |
| widget/card (titled) | header.color | differs | 47 | 5 |  | rgb(26, 122, 191) -> rgb(51, 51, 51) (47) | library (nextcloud-vue cn-widget-wrapper) (47) |
| widget/card (titled) | rect.w | smaller on live | 15 | 5 | -10.6 | 917.3 -> 906.7 (7); 1384 -> 1368 (3) | library (nextcloud-vue cn-widget-wrapper) (12) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 9 | 5 | -6 | 19 -> 15 (3); 25 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| element button | fontWeight | larger on live | 8 | 5 | 200 | 400 -> 600 (8) | element (not attributed) (8) |
| pageHeader | header.fontWeight | larger on live | 5 | 5 | 400 | 300 -> 700 (5) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| pageHeader | header.color | differs | 5 | 5 |  | rgb(26, 122, 191) -> rgb(51, 51, 51) (5) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| pageHeader | header.titleY | larger on live | 5 | 5 | 58.2 | 95 -> 174.9 (1); 172.7 -> 174.9 (1) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| pageHeader | btn.*.fontWeight | larger on live | 5 | 5 | 200 | 400 -> 600 (5) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| widget/card (titled) | header.titleInsetTop | smaller on live | 11 | 4 | -4.6 | 21.6 -> 17 (3); 25 -> 17 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 10 | 4 | -8 | 19 -> 15 (3); 79 -> 19 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | structure | differs | 24 | 3 |  | meta / title / meta / title / meta / title / meta -> title / meta (2); meta / divider / title meta / pill meta / divider / deadline meta / pill meta / divider / title deadline / pill meta / divider / title deadline / pill meta / title -> title / meta (1) | library (nextcloud-vue cn-widget-wrapper) (24) |
| chrome | props.h | smaller on live | 16 | 3 | -8 | 42 -> 34 (12); 44 -> 40 (3) | library (nextcloud-vue cn-look-board) (11) |
| chrome | props.borderRadius | larger on live | 12 | 3 | 16 | 0 -> 22 (5); 0 -> 10 (5) | dossiq (app-item) (4) |
| widget/card (titled) | header.titleInsetLeft | smaller on live | 8 | 3 | -26 | 25 -> 19 (3); 67 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | header.fontSize | smaller on live | 5 | 3 | -2 | 18 -> 16 (4); 20 -> 17 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| element button | borderRadius | larger on live | 5 | 3 | 8 | 0 -> 8 (5) | element (not attributed) (5) |
| chrome | props.background | differs | 4 | 3 |  | rgba(0, 0, 0, 0) -> rgb(232, 242, 249) (2); rgb(252, 237, 236) -> rgb(250, 243, 219) (2) | dossiq (thematiq-quick-add__button) (1) |
| element button | background | differs | 4 | 3 |  | rgb(255, 255, 255) -> rgb(94, 97, 104) (1); rgb(255, 255, 255) -> rgb(54, 105, 165) (1) | element (not attributed) (4) |
| chrome | props.iconSize | smaller on live | 3 | 3 | -4 | 24 -> 20 (2); 20 -> 16 (1) | dossiq (thematiq-app-pins__pin) (2) |
| pageHeader | header.titleX | larger on live | 3 | 3 | 8 | 28 -> 36 (3) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
