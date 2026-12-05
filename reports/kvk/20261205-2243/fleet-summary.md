# Component diff: fleet summary (3 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| pageHeader | header.lineHeight | larger on live | 3 | 3 | 8.8 | 43.2 -> 52 (2); 43.2 -> 48 (1) | dossiq (unclassed) (3) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -24 | 138 -> 114 (2); 138 -> 72 (1) | dossiq (unclassed) (3) |
