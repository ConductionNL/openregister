# Component diff: fleet summary (3 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 20 | 3 |  | meta / pill / divider / title meta / pill number / divider / title meta / pill number / divider / title deadline / pill number / divider / title deadline / pill number / title -> meta (1); meta / divider / title meta / pill meta / divider / deadline meta / pill meta / divider / title deadline / pill meta / divider / title deadline / pill meta / title -> meta (1) | library (nextcloud-vue cn-widget-wrapper) (19) |
| widget/card (titled) | content.firstRowInsetLeft | smaller on live | 6 | 3 | -46 | 67 -> 21 (4); 27 -> 19 (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | content.gapBelowTitle | smaller on live | 4 | 3 | -4 | 23 -> 13 (1); 30 -> 27 (1) | library (nextcloud-vue cn-widget-wrapper) (4) |
| element button | fontWeight | larger on live | 3 | 3 | 200 | 400 -> 600 (3) | element (not attributed) (3) |
