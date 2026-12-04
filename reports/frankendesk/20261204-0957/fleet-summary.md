# Component diff: fleet summary (4 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 6 | 3 |  | deadline / meta deadline / meta / meta deadline / deadline -> deadline / pill pill:deadline (1); title meta / deadline -> title / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (6) |
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 3 | 3 | 10 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| widget/card (titled) | content.minInsetLeft | larger on live | 3 | 3 | 18 | 21 -> 25 (1); 15 -> 33 (1) | library (nextcloud-vue cn-widget-wrapper) (3) |
| element pill | background | differs | 3 | 3 |  | rgb(229, 229, 229) -> rgb(217, 236, 247) (1); rgb(227, 227, 253) -> rgb(245, 245, 254) (1) | element (not attributed) (3) |
| element pill | fontSize | larger on live | 3 | 3 | 1 | 12 -> 13 (2); 11 -> 12 (1) | element (not attributed) (3) |
