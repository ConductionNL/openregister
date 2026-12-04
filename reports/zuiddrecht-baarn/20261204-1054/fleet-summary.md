# Component diff: fleet summary (6 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 16 | 5 | -7 | 17 -> 14 (2); 24 -> 14 (2) | library (nextcloud-vue cn-widget-wrapper) (16) |
| element button | fontWeight | larger on live | 8 | 5 | 200 | 400 -> 600 (8) | element (not attributed) (8) |
| pageHeader | header.titleY | larger on live | 5 | 5 | 58.2 | 95 -> 174.9 (1); 172.7 -> 174.9 (1) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| pageHeader | btn.*.fontWeight | larger on live | 5 | 5 | 200 | 400 -> 600 (5) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 10 | 4 | -8 | 19 -> 15 (3); 79 -> 19 (2) | library (nextcloud-vue cn-widget-wrapper) (10) |
| widget/card (titled) | header.lineHeight | smaller on live | 9 | 4 | -4.2 | 27 -> 24 (3); 21 -> 16.8 (2) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 8 | 4 | -6 | 19 -> 15 (3); 25 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | structure | differs | 20 | 3 |  | meta / pill / divider / title meta / pill number / divider / title meta / pill number / divider / title deadline / pill number / divider / title deadline / pill number / title -> meta (1); meta / divider / title meta / pill meta / divider / deadline meta / pill meta / divider / title deadline / pill meta / divider / title deadline / pill meta / title -> meta (1) | library (nextcloud-vue cn-widget-wrapper) (20) |
| widget/card (titled) | header.titleInsetTop | smaller on live | 9 | 3 | -6 | 21.6 -> 19 (3); 25 -> 19 (2) | library (nextcloud-vue cn-widget-wrapper) (9) |
| widget/card (titled) | header.titleInsetLeft | smaller on live | 8 | 3 | -26 | 25 -> 19 (3); 67 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 7 | 3 | 5 | 11 -> 14 (2); 0.2 -> 13 (1) | library (nextcloud-vue cn-widget-wrapper) (7) |
| widget/card (titled) | header.fontSize | smaller on live | 5 | 3 | -2 | 18 -> 16 (4); 20 -> 17 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| element button | borderRadius | larger on live | 5 | 3 | 8 | 0 -> 8 (5) | element (not attributed) (5) |
| widget/card (titled) | header.fontWeight | larger on live | 3 | 3 | 400 | 300 -> 700 (2); 600 -> 700 (1) | library (nextcloud-vue cn-widget-wrapper) (2) |
