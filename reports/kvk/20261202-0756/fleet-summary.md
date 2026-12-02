# Component diff: fleet summary (7 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| pageHeader | header.titleY | larger on live | 3 | 3 | 40.1 | 139 -> 227.6 (1); 135 -> 165.6 (1) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
