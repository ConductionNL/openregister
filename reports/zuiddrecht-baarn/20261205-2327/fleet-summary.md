# Component diff: fleet summary (3 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | smaller on live | 6 | 3 | -4.5 | 23 -> 13 (1); 30 -> 22 (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 3 | 3 | -8 | 27 -> 19 (1); 25 -> 19 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
