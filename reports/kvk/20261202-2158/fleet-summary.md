# Component diff: fleet summary (7 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| chrome | props.count.text | differs | 4 | 4 |  | 3 -> 5 (3); 3 -> 2 (1) | dossiq (button-vue.button-vue--size-large) (4) |
