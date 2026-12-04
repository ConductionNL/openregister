# Component diff: fleet summary (9 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 17 | 6 | -8 | 17 -> 14 (2); 24 -> 14 (2) | library (nextcloud-vue cn-widget-wrapper) (16) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 9 | 5 | -6 | 19 -> 15 (3); 25 -> 19 (3) | library (nextcloud-vue cn-widget-wrapper) (8) |
| element button | fontWeight | larger on live | 8 | 5 | 200 | 400 -> 600 (8) | element (not attributed) (8) |
| pageHeader | header.titleY | larger on live | 5 | 5 | 58.2 | 95 -> 174.9 (1); 172.7 -> 174.9 (1) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| pageHeader | btn.*.fontWeight | larger on live | 5 | 5 | 200 | 400 -> 600 (5) | library (nextcloud-vue cn-widget-wrapper__content) (5) |
| widget/card (titled) | header.lineHeight | smaller on live | 9 | 4 | -4.2 | 27 -> 24 (4); 21 -> 16.8 (2) | library (nextcloud-vue cn-widget-wrapper) (5) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 7 | 4 | -6 | 19 -> 15 (3); 79 -> 19 (2) | library (nextcloud-vue cn-widget-wrapper) (7) |
| widget/card (titled) | header.titleInsetTop | smaller on live | 6 | 4 | -6 | 25 -> 19 (2); 57.5 -> 18 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| widget/card (titled) | header.fontSize | smaller on live | 5 | 3 | -2 | 18 -> 16 (4); 20 -> 17 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| widget/card (titled) | header.titleInsetLeft | smaller on live | 5 | 3 | -6 | 25 -> 19 (3); 45 -> 19 (2) | library (nextcloud-vue cn-widget-wrapper) (5) |
| widget/card (titled) | props.borderRadius | larger on live | 3 | 3 | 12 | 0 -> 12 (2); 12 -> 16 (1) | library (nextcloud-vue cn-widget-wrapper__content) (1) |
