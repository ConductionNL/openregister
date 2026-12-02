# Per board

| board | paired | flagged | missing on live | extra on live | not measured | worst components (flagged deltas) |
|---|---|---|---|---|---|---|
| kvk-AppMenu | 21 | 0 | 0 | 0 | 0 |  |
| kvk-Dashboard | 26 | 5 | 2 | 4 | 0 | **chrome: header: app link Intranet** (props.background rgba(0, 0, 0, 0)→rgb(230, 242, 245), props.fontWeight 400→500, props.color rgb(52, 52, 52)→rgb(0, 82, 110), props.current false→true)<br>**card: Recente bestanden** (content.gapBelowTitle 30.8→23.8)<br>**card: Nieuws van KVK** (content.gapBelowTitle 30.8→25.7) |
| kvk-Header | 20 | 1 | 0 | 0 | 0 | **chrome: header: icon button Meldingen** (props.count.text 3→5) |
| kvk-LpStart | 38 | 14 | 5 | 9 | 0 | **card: card@383,1027** (content.insetTop 145→121, structure meta / deadline→meta)<br>**card: Team registratie Utrecht** (header.titleInsetTop 28.5→48.4)<br>**card: card@112,1027** (content.insetTop 145→121) |
| kvk-LpTeamLead | 28 | 8 | 3 | 6 | 0 | **chrome: header: search** (props.w 363.4→352)<br>**element button: button "Voorrang geven"** (borderColor rgb(190, 190, 190)→rgb(148, 148, 148), color rgb(52, 52, 52)→rgb(0, 82, 110))<br>**element button: button "Volgen"** (borderColor rgb(190, 190, 190)→rgb(148, 148, 148), color rgb(52, 52, 52)→rgb(0, 82, 110)) |
| kvk-Sidebar | 18 | 1 | 0 | 0 | 0 | **chrome: nav: item Werkvoorraad** (props.badge count→absent) |
| kvk-SignIn | 6 | 0 | 0 | 1 | 0 |  |
