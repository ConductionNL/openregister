# Component diff: fleet summary (6 boards)

Systematic differences: the same property differing the same way on 3+ boards. Look and feel only; insets and gaps are measured from the card edge to rendered text, so they hold whatever DOM element carries the padding.

| component | property | direction | components | boards | median delta | most common board -> live | likely source |
|---|---|---|---|---|---|---|---|
| chrome | props.h | smaller on live | 25 | 5 | -24 | 72 -> 48 (14); 144.5 -> 68 (9) | dossiq (thematiq-app-pins__pin) (14) |
| chrome | props.w | larger on live | 22 | 5 | 46.2 | 117.3 -> 163.5 (10); 235 -> 271 (6) | dossiq (app-item) (8) |
| chrome | props.fontSize | smaller on live | 8 | 5 | -2 | 14 -> 13 (3); 17 -> 15 (3) | dossiq (thematiq-user-chip__role) (3) |
| chrome | props.color | differs | 6 | 5 |  | rgb(255, 255, 255) -> rgb(51, 65, 85) (3); rgb(21, 66, 115) -> rgb(15, 23, 42) (1) | dossiq (thematiq-user-chip__role) (3) |
| chrome | props.background | differs | 12 | 4 |  | rgb(255, 255, 255) -> rgba(0, 0, 0, 0) (9); rgb(213, 43, 30) -> rgb(21, 66, 115) (3) | dossiq (app-item) (8) |
| chrome | props.fontWeight | smaller on live | 4 | 4 | -300 | 700 -> 400 (4) | dossiq (thematiq-user-chip__role) (3) |
| chrome | props.middle | larger on live | 17 | 3 | 5 | -1 -> 4 (14); -11 -> 0 (3) | dossiq (thematiq-app-pins__pin) (14) |
| chrome | props.w | smaller on live | 3 | 3 | -70.1 | 800 -> 720 (1); 246.8 -> 176.7 (1) | dossiq (unified-search-input__button) (2) |
| chrome | props.borderBottom | border extra on live | 3 | 3 | 1 | 0 -> 1 (3) | dossiq (header) (3) |
| chrome | props.h | larger on live | 3 | 3 | 12 | 24 -> 36 (3) | dossiq (thematiq-user-chip__avatar) (3) |
| chrome | props.gapFromAvatar | smaller on live | 3 | 3 | -90.7 | 100.7 -> 10 (2); 96.2 -> 10 (1) | dossiq (thematiq-user-chip__name) (3) |
| pageHeader | header.titleY | smaller on live | 3 | 3 | -25 | 149 -> 106.6 (1); 149 -> 143.1 (1) | library (nextcloud-vue cn-dashboard-grid) (1) |
