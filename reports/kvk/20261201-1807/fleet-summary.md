# Component diff: fleet summary (7 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| pageHeader | header.titleX | smaller on live | 3 | 3 | -8 | 112 -> 104 (3) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
| pageHeader | header.titleY | larger on live | 3 | 3 | 115.3 | 139 -> 254.3 (1); 135 -> 254.3 (1) | library (nextcloud-vue cn-widget-wrapper__content) (3) |
