# Component diff: fleet summary (3 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 17 | 3 |  | meta / pill / divider / title meta / pill number / divider / title meta / pill number / divider / title deadline / pill number / divider / title deadline / pill number / title -> meta (1); meta / divider / title meta / pill meta / divider / deadline meta / pill meta / divider / title deadline / pill meta / divider / title deadline / pill meta / title -> meta / divider / title meta / pill meta / title meta / pill meta / title meta / pill meta / title meta / pill meta / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (17) |
| widget/card (titled) | content.gapBelowTitle | larger on live | 8 | 3 | 26.2 | 0.2 -> 26.4 (4); 23 -> 26 (2) | library (nextcloud-vue cn-widget-wrapper) (8) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 6 | 3 | -46 | 67 -> 21 (4); 27 -> 19 (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
