# Per board

| board | paired | flagged | missing on live | extra on live | not measured | worst components (flagged deltas) |
|---|---|---|---|---|---|---|
| kvk-AppMenu | 20 | 0 | 1 | 0 | 0 |  |
| kvk-Dashboard | 7 | 1 | 2 | 5 | 0 | **card: Agenda** (content.firstRowInsetLeft 23→81) |
| kvk-Header | 19 | 2 | 1 | 0 | 0 | **chrome: header: app link Dossiq** (props.background rgba(0, 0, 0, 0)→rgb(230, 242, 245), props.fontWeight 400→500, props.color rgb(52, 52, 52)→rgb(0, 82, 110), props.current false→true)<br>**chrome: header: icon button Meldingen** (props.badge count→absent) |
| kvk-LpStart | 6 | 4 | 7 | 17 | 0 | **card: Vandaag eerst** (content.firstRowInsetLeft 81→21, content.gapBelowTitle 25→36)<br>**pageHeader: Goedemorgen, Sanne ~ Goedemiddag, Sanne** (header.titleX 112→104, header.titleY 135→141.2)<br>**card: card@929,1027** (header (title row) absent→present) |
| kvk-LpTeamLead | 8 | 2 | 4 | 7 | 0 | **card: card@936,1438** (header (title row) absent→present, props.border.bottom 4→1, props.borderRadius 0→8)<br>**pageHeader: Goedemorgen, Ruud ~ Goedemiddag, Ruud** (header.titleX 112→104, header.titleY 135→125.2) |
| kvk-Sidebar | 16 | 0 | 2 | 0 | 0 |  |
| kvk-SignIn | 6 | 0 | 0 | 1 | 0 |  |
