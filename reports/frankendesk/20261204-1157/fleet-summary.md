# Component diff: fleet summary (3 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| chrome | props.count.text | differs | 4 | 3 |  | 2 -> 3 (2); 5 -> 12 (1) | dossiq (button-vue.button-vue--size-large) (2) |
| chrome | props.w | larger on live | 3 | 3 | 26 | 392.4 -> 420 (1); 394 -> 420 (1) | dossiq (unified-search-input__button) (2) |
