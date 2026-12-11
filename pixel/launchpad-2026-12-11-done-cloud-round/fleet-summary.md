# Component diff: fleet summary (58 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| page | background | differs | 28 | 28 |  | rgb(255, 255, 255) -> rgb(245, 246, 248) (8); rgb(152, 153, 153) -> rgb(134, 135, 136) (5) | dossiq (unclassed) (28) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 30 | 16 | 4.2 | 19 -> 21.2 (4); 17.1 -> 23.3 (3) | library (nextcloud-vue cn-widget-wrapper) (18) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 24 | 16 | -8.8 | 44.1 -> 40.1 (2); 44 -> 17.1 (2) | library (nextcloud-vue cn-admin-settings-shell__panel) (15) |
| element button | background | differs | 20 | 15 |  | rgb(54, 105, 165) -> rgb(229, 229, 229) (6); rgb(255, 255, 255) -> rgb(237, 239, 242) (6) | element (not attributed) (20) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 21 | 12 | 12 | 23 -> 32 (4); 15 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (14) |
| widget/card (titled) | props.borderRadius | smaller on live | 40 | 10 | -12 | 12 -> 0 (39); 16 -> 0 (1) | library (nextcloud-vue cn-admin-settings-shell__panel) (27) |
| widget/card (titled) | structure | differs | 38 | 10 |  | title / meta / pill -> title / meta (2); title / divider / meta / pill / divider / meta / divider / meta -> title / meta / divider / meta (2) | library (nextcloud-vue cn-widget-wrapper) (21) |
| element button | color | differs | 10 | 10 |  | rgb(35, 74, 120) -> rgb(27, 28, 29) (4); rgb(163, 0, 0) -> rgb(255, 255, 255) (3) | element (not attributed) (10) |
| element pill | color | differs | 10 | 10 |  | rgb(61, 64, 71) -> rgb(27, 28, 29) (5); rgb(163, 0, 0) -> rgb(138, 0, 0) (2) | element (not attributed) (10) |
| element button | h | smaller on live | 13 | 9 | -6 | 40 -> 34 (13) | element (not attributed) (13) |
| element pill | h | larger on live | 18 | 7 | 4.5 | 19 -> 23.5 (14); 19 -> 22 (2) | element (not attributed) (18) |
| widget/card (titled) | content.minInsetLeft | larger on live | 13 | 7 | 4 | 15 -> 19 (4); 15 -> 40 (3) | library (nextcloud-vue cn-widget-wrapper) (11) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 10 | 7 | -12 | 35 -> 23 (5); 79 -> 19 (3) | library (nextcloud-vue cn-admin-settings-shell__panel) (5) |
| element button | icon | icon extra on live | 9 | 7 |  | false -> true (9) | element (not attributed) (9) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 7 | 7 | -12 | 34 -> 19 (2); 35 -> 23 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| element pill | borderRadius | larger on live | 15 | 6 | 2.3 | 9.5 -> 11.8 (14); 14 -> 19 (1) | element (not attributed) (15) |
| element button | h | larger on live | 10 | 6 | 6 | 28 -> 34 (3); 32 -> 38 (2) | element (not attributed) (10) |
| element button | icon | icon absent on live | 6 | 6 |  | true -> false (6) | element (not attributed) (6) |
| widget/card (titled) | header (title row) | differs | 6 | 6 |  | present -> absent (6) | library (nextcloud-vue cn-widget-wrapper) (4) |
| element pill | background | differs | 6 | 6 |  | rgb(252, 237, 236) -> rgb(255, 255, 255) (2); rgb(231, 243, 234) -> rgb(255, 255, 255) (1) | element (not attributed) (6) |
| widget/card (titled) | header.fontSize | larger on live | 11 | 5 | 1 | 15 -> 16 (10); 16 -> 18 (1) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | rect.w | larger on live | 7 | 5 | 233.3 | 684 -> 917.3 (3); 362.7 -> 552.5 (2) | library (nextcloud-vue cn-widget-wrapper) (5) |
| widget/card (titled) | header.fontSize | smaller on live | 7 | 5 | -2 | 18 -> 16 (5); 20 -> 17 (2) | library (nextcloud-vue cn-widget-wrapper) (7) |
| widget/card (titled) | header.lineHeight | larger on live | 6 | 5 | 4.8 | 19.2 -> 24 (3); 22.1 -> 25.5 (2) | library (nextcloud-vue cn-page-edit-bar) (3) |
| widget/card (titled) | header.titleInsetTop | larger on live | 5 | 5 | 3.5 | 21.5 -> 25 (3); 21 -> 26.9 (1) | library (nextcloud-vue cn-page-edit-bar) (3) |
| pageHeader | header.titleY | larger on live | 5 | 5 | 23.9 | 96 -> 119.9 (2); 186.6 -> 259.4 (1) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| dialog-card | props.background | differs | 26 | 4 |  | rgb(245, 246, 248) -> rgb(240, 241, 243) (22); rgb(255, 255, 255) -> rgb(234, 240, 247) (1) | library (nextcloud-vue cn-widget-miniature) (21) |
| element button | gapNext | larger on live | 11 | 4 | 3 | 12 -> 15 (11) | element (not attributed) (11) |
| widget/card (titled) | header.actions | smaller on live | 10 | 4 | -1 | 1 -> 0 (10) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | rect.w | smaller on live | 8 | 4 | -233.3 | 684 -> 450.7 (5); 596 -> 334 (1) | library (nextcloud-vue cn-widget-wrapper) (8) |
| element button | border | border extra on live | 8 | 4 | 1 | 0 -> 1 (8) | element (not attributed) (8) |
| element toggle | pixels | differs | 6 | 4 |  | - -> 87 (2); - -> 62.3 (1) | element (not attributed) (6) |
| element button | paddingRight | smaller on live | 6 | 4 | -4 | 16 -> 12 (6) | element (not attributed) (6) |
| element button | fontSize | larger on live | 5 | 4 | 1 | 13 -> 14 (3); 8 -> 14 (2) | element (not attributed) (5) |
| element row | color | differs | 4 | 4 |  | rgb(27, 28, 29) -> rgb(94, 97, 104) (1); rgb(35, 74, 120) -> rgb(27, 28, 29) (1) | element (not attributed) (4) |
| dialog | content.gapBelowTitle | smaller on live | 4 | 4 | -11.5 | 129 -> 117.5 (2); 206 -> 22 (1) | library (nextcloud-vue modal-container) (3) |
| pageHeader | subtitle.gapBelowTitle | smaller on live | 4 | 4 | -8.8 | 17.5 -> 4.2 (2); 13 -> 4.2 (1) | library (nextcloud-vue cn-widget-wrapper__content) (4) |
| element button | borderColor | differs | 4 | 4 |  | rgba(255, 255, 255, 0.6) -> rgb(255, 255, 255) (3); rgb(54, 105, 165) -> rgb(130, 138, 149) (1) | element (not attributed) (4) |
| element pill | border | border extra on live | 4 | 4 | 1 | 0 -> 1 (3); 0 -> 2 (1) | element (not attributed) (4) |
| dialog-card | header (title row) | differs | 14 | 3 |  | absent -> present (14) | library (nextcloud-vue cn-widget-miniature) (12) |
| element toggle | h | smaller on live | 13 | 3 | -9.5 | 32 -> 22.5 (10); 32 -> 18 (2) | element (not attributed) (13) |
| element toggle | optionGround | option ground extra on live | 12 | 3 |  | - -> rgb(54, 105, 165) (2); - -> rgb(35, 74, 120) (2) | element (not attributed) (12) |
| element pill | kind | differs | 6 | 3 |  | pill -> badge (4); pill -> row (2) | element (not attributed) (6) |
| element toggle | optionGround | option ground absent on live | 5 | 3 |  | rgb(234, 240, 247) -> - (4); rgb(255, 255, 255) -> - (1) | element (not attributed) (5) |
| element button | pixels | differs | 5 | 3 |  | - -> 87.2 (1); - -> 85.9 (1) | element (not attributed) (5) |
| widget/card (titled) | header.titleInsetTop | smaller on live | 5 | 3 | -8 | 50 -> 17 (2); 23 -> 17 (2) | library (nextcloud-vue cn-widget-wrapper) (5) |
| dialog-card | props.borderRadius | larger on live | 4 | 3 | 4 | 8 -> 12 (3); 0 -> 12 (1) | library (nextcloud-vue cn-widget-picker__list) (2) |
| element toggle | h | larger on live | 4 | 3 | 32.5 | 18 -> 50.5 (2); 14 -> 18 (1) | element (not attributed) (4) |
| element button | paddingLeft | larger on live | 4 | 3 | 12 | 0 -> 12 (2); 12 -> 16 (1) | element (not attributed) (4) |
| element button | paddingRight | larger on live | 4 | 3 | 12 | 0 -> 12 (2); 12 -> 16 (1) | element (not attributed) (4) |
| element pill | borderColor | differs | 4 | 3 |  | rgb(228, 230, 234) -> rgb(130, 138, 149) (2); rgb(54, 105, 165) -> rgb(228, 230, 234) (2) | element (not attributed) (4) |
| widget/card (titled) | header.lineHeight | smaller on live | 4 | 3 | -2.4 | 21.6 -> 19.2 (4) | library (nextcloud-vue cn-widget-wrapper) (4) |
| element row | fontSize | larger on live | 3 | 3 | 1 | 14 -> 15 (2); 13 -> 15 (1) | element (not attributed) (3) |
| widget/card (titled) | props.borderColor | differs | 3 | 3 |  | rgb(228, 230, 234) -> rgb(130, 138, 149) (2); rgb(54, 105, 165) -> rgb(130, 138, 149) (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| widget/card (titled) | header.separator | border extra on live | 3 | 3 | 1 | 0 -> 1 (3) | library (nextcloud-vue cn-widget-wrapper) (3) |
| element button | border | border absent on live | 3 | 3 | -1 | 1 -> 0 (3) | element (not attributed) (3) |
| element button | gapNext | smaller on live | 3 | 3 | -4 | 16 -> 12 (2); 10 -> 2 (1) | element (not attributed) (3) |
| table | cell.color | differs | 3 | 3 |  | rgb(61, 64, 71) -> rgb(27, 28, 29) (3) | library (nextcloud-vue cn-text-widget__content) (3) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -57.3 | 85.3 -> 28 (1); 169.3 -> 85.3 (1) | library (nextcloud-vue cn-widget-wrapper__content) (2) |
| widget/card (titled) | props.background | differs | 3 | 3 |  | rgb(35, 74, 120) -> rgb(54, 105, 165) (2); rgb(245, 246, 248) -> rgb(255, 255, 255) (1) | library (nextcloud-vue cn-page-renderer) (1) |
