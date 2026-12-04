# Component diff: fleet summary (5 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| chrome | props.w | larger on live | 15 | 4 | 49 | 235 -> 284 (5); 117.3 -> 163.5 (3) | library (nextcloud-vue cn-look-board) (6) |
| chrome | props.fontSize | smaller on live | 15 | 4 | -5 | 20 -> 14 (6); 14 -> 13 (2) | library (nextcloud-vue cn-look-board) (7) |
| chrome | props.color | differs | 12 | 4 |  | rgb(1, 104, 155) -> rgb(15, 23, 42) (5); rgb(255, 255, 255) -> rgb(22, 47, 80) (2) | library (nextcloud-vue cn-look-board) (6) |
| chrome | props.h | smaller on live | 11 | 3 | -20 | 54 -> 34 (5); 144.5 -> 68 (3) | library (nextcloud-vue cn-look-board) (5) |
| chrome | props.fontWeight | smaller on live | 7 | 3 | -100 | 700 -> 600 (4); 700 -> 400 (3) | library (nextcloud-vue cn-look-board) (3) |
| chrome | props.textInsetLeft | larger on live | 7 | 3 | 6 | 38 -> 44 (5); 40 -> 43 (2) | library (nextcloud-vue cn-look-board) (4) |
| chrome | props.background | differs | 5 | 3 |  | rgb(255, 255, 255) -> rgba(0, 0, 0, 0) (3); rgb(213, 43, 30) -> rgb(220, 227, 234) (2) | dossiq (app-item) (3) |
