# Component diff: fleet summary (5 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| widget/card (titled) | content.firstRowInsetLeft | larger on live | 5 | 5 | 452 | 114 -> 566 (5) | dossiq (pq-footer__band.pq-footer__band--content) (5) |
| tabs | gap | smaller on live | 5 | 5 | -4 | 4 -> 0 (5) | dossiq (unclassed) (5) |
| tabs | active.lineHeight | larger on live | 5 | 5 | 4.8 | 19.2 -> 24 (5) | dossiq (unclassed) (5) |
| tabs | active.padding.top | larger on live | 5 | 5 | 15 | 0 -> 15 (5) | dossiq (unclassed) (5) |
| tabs | active.padding.bottom | larger on live | 5 | 5 | 15 | 0 -> 15 (5) | dossiq (unclassed) (5) |
| tabs | active.indicator | border extra on live | 5 | 5 | 4 | 0 -> 4 (5) | dossiq (unclassed) (5) |
| tabs | inactive.lineHeight | larger on live | 5 | 5 | 4.8 | 19.2 -> 24 (5) | dossiq (unclassed) (5) |
| tabs | inactive.padding.top | larger on live | 5 | 5 | 15 | 0 -> 15 (5) | dossiq (unclassed) (5) |
| tabs | inactive.padding.bottom | larger on live | 5 | 5 | 15 | 0 -> 15 (5) | dossiq (unclassed) (5) |
| card (nested) | header (title row) | differs | 4 | 4 |  | absent -> present (4) | dossiq (utrecht-button-link.utrecht-button-link--html-a) (4) |
