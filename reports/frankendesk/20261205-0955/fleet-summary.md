# Component diff: fleet summary (4 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.gapBelowTitle | larger on live | 7 | 3 | 8.7 | 10 -> 18 (1); 12 -> 18.7 (1) | library (nextcloud-vue cn-widget-wrapper) (7) |
| widget/card (titled) | structure | differs | 6 | 3 |  | deadline / meta deadline / meta / meta deadline / deadline -> deadline / pill pill:deadline (1); title meta / deadline -> title / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 3 | 3 | 10 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
