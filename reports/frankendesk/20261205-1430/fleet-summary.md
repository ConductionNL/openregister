# Component diff: fleet summary (4 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | structure | differs | 7 | 3 |  | deadline / meta deadline / meta / meta deadline / deadline -> deadline / pill pill:deadline (1); title meta / deadline -> title / divider / meta (1) | library (nextcloud-vue cn-widget-wrapper) (7) |
