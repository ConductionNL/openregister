# Component diff: fleet summary (3 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 9 | 3 | -8 | 23 -> 13 (1); 30 -> 21 (1) | library (nextcloud-vue cn-widget-wrapper) (9) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 5 | 3 | 10 | 19 -> 22 (1); 25 -> 115 (1) | library (nextcloud-vue cn-widget-wrapper) (4) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 4 | 3 | -6 | 27 -> 19 (1); 25 -> 19 (1) | library (nextcloud-vue cn-widget-wrapper) (4) |
