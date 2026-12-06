# Component diff: fleet summary (5 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 5 | 5 | 452 | 114 -> 566 (5) | dossiq (pq-footer__band.pq-footer__band--content) (5) |
| card (nested) | header (title row) | differs | 4 | 4 |  | absent -> present (4) | dossiq (utrecht-button-link.utrecht-button-link--html-a) (4) |
| pageHeader | header.lineHeight | larger on live | 3 | 3 | 8.8 | 43.2 -> 52 (3) | dossiq (unclassed) (3) |
| pageHeader | header.titleX | smaller on live | 3 | 3 | -24 | 138 -> 114 (3) | dossiq (unclassed) (3) |
| pageHeader | header.titleY | smaller on live | 3 | 3 | -23 | 242 -> 196 (1); 242 -> 219 (1) | dossiq (unclassed) (3) |
