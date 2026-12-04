# Component diff: fleet summary (6 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| chrome | props.w | larger on live | 11 | 4 | 36 | 235 -> 271 (6); 24 -> 36 (3) | library (nextcloud-vue cn-look-board) (6) |
| chrome | props.color | differs | 5 | 4 |  | rgb(255, 255, 255) -> rgb(51, 65, 85) (3); rgb(15, 23, 42) -> rgb(1, 104, 155) (1) | dossiq (thematiq-user-chip__role) (3) |
| chrome | props.fontSize | smaller on live | 4 | 4 | -1 | 14 -> 13 (3); 20 -> 15 (1) | dossiq (thematiq-user-chip__role) (3) |
| chrome | props.fontWeight | smaller on live | 4 | 4 | -300 | 700 -> 400 (4) | dossiq (thematiq-user-chip__role) (3) |
| chrome | props.borderBottom | border extra on live | 3 | 3 | 2 | 0 -> 2 (3) | dossiq (header) (3) |
| chrome | props.h | larger on live | 3 | 3 | 12 | 24 -> 36 (3) | dossiq (thematiq-user-chip__avatar) (3) |
| chrome | props.background | differs | 3 | 3 |  | rgb(213, 43, 30) -> rgb(21, 66, 115) (3) | dossiq (thematiq-user-chip__avatar) (3) |
| chrome | props.middle | larger on live | 3 | 3 | 11 | -11 -> 0 (3) | dossiq (thematiq-user-chip__avatar) (3) |
| chrome | props.gapFromAvatar | smaller on live | 3 | 3 | -90.7 | 100.7 -> 10 (2); 96.2 -> 10 (1) | dossiq (thematiq-user-chip__name) (3) |
| chrome | props.w | smaller on live | 3 | 3 | -30.6 | 277.6 -> 247 (2); 246.8 -> 195.7 (1) | dossiq (unified-search-input__button) (3) |
| pageHeader | header.titleY | smaller on live | 3 | 3 | -25 | 149 -> 106.6 (1); 149 -> 143.1 (1) | library (nextcloud-vue cn-dashboard-grid) (1) |
