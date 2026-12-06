# Component diff: fleet summary (7 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 5 | 5 | 452 | 114 -> 566 (5) | dossiq (pq-footer__band.pq-footer__band--content) (5) |
