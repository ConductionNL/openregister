# Component diff: fleet summary (5 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 11 | 3 | -8 | 23 -> 13 (1); 21 -> 14 (1) | library (nextcloud-vue cn-widget-wrapper) (11) |
| widget/card (titled) | content.minInsetLeft | smaller on live | 6 | 3 | -6 | 25 -> 19 (3); 19 -> 15 (2) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 5 | 3 | -6 | 19 -> 15 (2); 27 -> 19 (1) | library (nextcloud-vue cn-widget-wrapper) (5) |
| pageHeader | header.titleY | larger on live | 3 | 3 | 15.9 | 95 -> 118.9 (1); 103 -> 118.9 (1) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
| pageHeader | btn.*.fontWeight | larger on live | 3 | 3 | 200 | 400 -> 600 (3) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
| element button | fontWeight | larger on live | 3 | 3 | 200 | 400 -> 600 (3) | element (not attributed) (3) |
