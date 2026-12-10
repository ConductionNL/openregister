# Component diff: fleet summary (69 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | larger on live | 42 | 20 | 8.2 | 19 -> 27.2 (5); 19 -> 178.3 (4) | library (nextcloud-vue cn-widget-wrapper) (30) |
| page | background | differs | 19 | 19 |  | rgb(255, 255, 255) -> rgb(245, 246, 248) (8); rgb(152, 153, 153) -> rgb(146, 148, 149) (4) | dossiq (unclassed) (19) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 34 | 18 | -8.9 | 19 -> 11.2 (4); 44.1 -> 40.1 (2) | library (nextcloud-vue cn-admin-settings-shell__panel) (17) |
| pageHeader | header.titleY | larger on live | 18 | 18 | 22 | 96 -> 118 (14); 96 -> 119.9 (2) | library (nextcloud-vue cn-admin-settings-shell__title) (13) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 31 | 16 | 93 | 23 -> 32 (4); 19 -> 241.7 (3) | library (nextcloud-vue cn-widget-wrapper) (24) |
| element button | background | differs | 16 | 15 |  | rgb(54, 105, 165) -> rgb(229, 229, 229) (7); rgb(255, 255, 255) -> rgb(237, 239, 242) (3) | element (not attributed) (16) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 17 | 14 | -12 | 35 -> 23 (5); 79 -> 19 (3) | library (nextcloud-vue cn-admin-settings-shell__panel) (8) |
| widget/card (titled) | structure | differs | 41 | 11 |  | title / meta / pill -> title / meta (2); title / divider / meta / pill / divider / meta / divider / meta -> title / meta / divider / meta (2) | library (nextcloud-vue cn-widget-wrapper) (23) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 10 | 10 | -12 | 34 -> 19 (2); 40 -> 23 (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | header.actions | smaller on live | 14 | 9 | -1 | 1 -> 0 (10); 3 -> 0 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | content.minInsetLeft | larger on live | 14 | 8 | 4 | 15 -> 19 (4); 15 -> 40 (2) | library (nextcloud-vue cn-widget-wrapper) (11) |
| element button | h | smaller on live | 12 | 8 | -6 | 40 -> 34 (12) | element (not attributed) (12) |
| element button | color | differs | 10 | 8 |  | rgb(35, 74, 120) -> rgb(54, 105, 165) (3); rgb(35, 74, 120) -> rgb(27, 28, 29) (3) | element (not attributed) (10) |
| dialog | content.gapBelowTitle | larger on live | 8 | 8 | 57.5 | 20 -> 24 (3); 21.5 -> 81 (3) | library (nextcloud-vue modal-container) (8) |
| widget/card (titled) | header.separator | border absent on live | 9 | 7 | -1 | 1 -> 0 (9) | library (nextcloud-vue cn-widget-wrapper) (9) |
| widget/card (titled) | header.fontSize | smaller on live | 9 | 7 | -2 | 18 -> 16 (5); 20 -> 17 (4) | library (nextcloud-vue cn-widget-wrapper) (9) |
| widget/card (titled) | header.titleInsetTop | larger on live | 7 | 7 | 5.9 | 21.5 -> 25 (2); 39 -> 50.6 (2) | library (nextcloud-vue cn-widget-wrapper) (2) |
| widget/card (titled) | header.titleInsetTop | smaller on live | 10 | 6 | -7.3 | 50 -> 17 (4); 23.5 -> 17 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | rect.w | smaller on live | 30 | 5 | -233.3 | 610.7 -> 450.7 (13); 1237.3 -> 917.3 (6) | library (nextcloud-vue cn-widget-wrapper) (27) |
| element pill | color | differs | 8 | 5 |  | rgb(61, 64, 71) -> rgb(27, 28, 29) (5); rgb(163, 0, 0) -> rgb(138, 0, 0) (2) | element (not attributed) (8) |
| element button | icon | icon extra on live | 7 | 5 |  | false -> true (7) | element (not attributed) (7) |
| widget/card (titled) | header.titleInsetLeft | smaller on live | 7 | 5 | -26 | 45 -> 19 (4); 25 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (7) |
| element pill | borderColor | differs | 6 | 5 |  | rgb(2, 119, 189) -> rgb(228, 230, 234) (2); rgb(228, 230, 234) -> rgb(130, 138, 149) (2) | element (not attributed) (6) |
| dialog | content.firstRowInsetLeft | smaller on live | 5 | 5 | -14 | 38 -> 24 (4); 24 -> 12 (1) | library (nextcloud-vue modal-container) (5) |
| pageHeader | header.titleY | smaller on live | 5 | 5 | -56 | 175.9 -> 119.9 (1); 179.9 -> 119.9 (1) | library (nextcloud-vue cn-widget-wrapper__content) (4) |
| widget/card (titled) | props.borderRadius | larger on live | 5 | 5 | 12 | 0 -> 12 (5) | library (nextcloud-vue cn-widget-wrapper) (5) |
| element pill | h | larger on live | 5 | 5 | 3 | 19 -> 22 (3); 28 -> 38 (1) | element (not attributed) (5) |
| element pill | border | border extra on live | 5 | 5 | 1 | 0 -> 1 (4); 0 -> 2 (1) | element (not attributed) (5) |
| pageHeader | subtitle.gapBelowTitle | smaller on live | 5 | 5 | -8.8 | 17.5 -> 4.2 (2); 13 -> 4.2 (1) | library (nextcloud-vue cn-widget-wrapper__content) (4) |
| widget/card (titled) | header (title row) | differs | 5 | 5 |  | present -> absent (5) | library (nextcloud-vue cn-widget-wrapper) (3) |
| dialog-card | props.background | differs | 26 | 4 |  | rgb(245, 246, 248) -> rgb(240, 241, 243) (21); rgb(250, 251, 252) -> rgb(240, 241, 243) (2) | library (dialog__content) (24) |
| element button | paddingRight | smaller on live | 7 | 4 | -4 | 16 -> 12 (6); 18 -> 14 (1) | element (not attributed) (7) |
| widget/card (titled) | header.titleInsetLeft | larger on live | 7 | 4 | 4 | 15 -> 19 (5); 71 -> 79 (2) | library (nextcloud-vue cn-widget-wrapper) (3) |
| widget/card (titled) | header.separator | border extra on live | 6 | 4 | 1 | 0 -> 1 (6) | library (nextcloud-vue cn-widget-wrapper) (6) |
| dialog | header.actions | larger on live | 4 | 4 | 6 | 0 -> 6 (4) | library (nextcloud-vue modal-container) (4) |
| dialog | header.separator | border extra on live | 4 | 4 | 1 | 0 -> 1 (4) | library (nextcloud-vue modal-container) (4) |
| element pill | icon | icon absent on live | 4 | 4 |  | true -> false (4) | element (not attributed) (4) |
| element pill | background | differs | 4 | 4 |  | rgb(252, 237, 236) -> rgb(255, 255, 255) (2); rgb(231, 243, 234) -> rgb(255, 255, 255) (1) | element (not attributed) (4) |
| element button | gapNext | larger on live | 9 | 3 | 3 | 12 -> 15 (9) | element (not attributed) (9) |
| dialog-card | header.lineHeight | larger on live | 6 | 3 | 4.5 | 18 -> 22.5 (3); 19.2 -> 22.5 (2) | library (nextcloud-vue cn-menu-form) (3) |
| element button | pixels | differs | 5 | 3 |  | - -> 86.8 (1); - -> 85.8 (1) | element (not attributed) (5) |
| element toggle | pixels | differs | 5 | 3 |  | - -> 62.3 (1); - -> 62 (1) | element (not attributed) (5) |
| widget/card (titled) | header.actions | larger on live | 5 | 3 | 1 | 0 -> 1 (5) | library (nextcloud-vue cn-widget-wrapper) (4) |
| card/tile (untitled) | content.firstRowInsetLeft | larger on live | 5 | 3 | 113.7 | 19 -> 132.7 (3); 19 -> 92.7 (2) | library (nextcloud-vue cn-widget-wrapper) (5) |
| card/tile (untitled) | content.minInsetLeft | larger on live | 5 | 3 | 17.1 | 19 -> 33 (2); 19 -> 36.1 (2) | library (nextcloud-vue cn-widget-wrapper) (5) |
| element button | border | border extra on live | 5 | 3 | 1 | 0 -> 1 (5) | element (not attributed) (5) |
| dialog-card | header.titleInsetTop | larger on live | 4 | 3 | 3.5 | 13 -> 20.8 (1); 23.5 -> 26.5 (1) | library (dialog__content) (2) |
| widget/card (titled) | header.lineHeight | larger on live | 4 | 3 | 4.8 | 19.2 -> 24 (2); 22.1 -> 25.5 (2) | library (nextcloud-vue cn-page-renderer) (2) |
| widget/card (titled) | rect.w | larger on live | 4 | 3 | 233.3 | 684 -> 917.3 (2); 362.7 -> 552.5 (2) | library (nextcloud-vue cn-widget-wrapper) (2) |
| widget/card (titled) | header.lineHeight | smaller on live | 4 | 3 | -2.4 | 21.6 -> 19.2 (4) | library (nextcloud-vue cn-widget-wrapper) (4) |
| table | cell.fontWeight | smaller on live | 3 | 3 | -200 | 600 -> 400 (2); 600 -> 500 (1) | library (nextcloud-vue cn-settings-section__content) (3) |
| element button | h | larger on live | 3 | 3 | 6 | 28 -> 34 (2); 190.4 -> 217.1 (1) | element (not attributed) (3) |
| element button | fontSize | larger on live | 3 | 3 | 1 | 13 -> 14 (2); 8 -> 14 (1) | element (not attributed) (3) |
| dialog | rect.w | larger on live | 3 | 3 | 160 | 480 -> 640 (2); 520 -> 640 (1) | library (nextcloud-vue modal-container) (3) |
| element pill | fontSize | smaller on live | 3 | 3 | -1.7 | 13 -> 11.25 (3) | element (not attributed) (3) |
| element button | borderColor | differs | 3 | 3 |  | rgba(255, 255, 255, 0.6) -> rgb(255, 255, 255) (2); rgb(54, 105, 165) -> rgb(130, 138, 149) (1) | element (not attributed) (3) |
| element button | gapNext | smaller on live | 3 | 3 | -4 | 16 -> 12 (2); 10 -> 2 (1) | element (not attributed) (3) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -57.3 | 85.3 -> 28 (1); 169.3 -> 85.3 (1) | library (nextcloud-vue cn-widget-wrapper__content) (2) |
| pageHeader | buttons | smaller on live | 3 | 3 | -3 | 4 -> 1 (2); 1 -> 0 (1) | library (nextcloud-vue cn-widget-wrapper__content) (2) |
