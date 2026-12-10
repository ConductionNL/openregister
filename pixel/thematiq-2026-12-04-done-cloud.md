# thematiq pixel pass, done-thematiq cloud, 4 Dec 2026 (06:38-10:30Z)

Sandbox: NC 34.0.6 and NC 35.0.3 on PostgreSQL 16 (php -S), OpenRegister main 17108599, thematiq development 448c51e,
dossiq development 95671964 + cloud/b-dossiq-help-kvk-header-meta-line 5bcfa8af, nextcloud-vue development fd1453bb packed into dossiq.
Tool: design-system scripts/screens/compdiff (main), boards from preview/screens/boards, 1440 wide.

| board | route | before | after | PR | remaining, with reason |
|---|---|---|---|---|---|
| kvk/DqCaseSoleProprietorship | case HR-2026-0412 | header titleY 214/213.5 (two errors cancelling: card 11px high, name 16px under a 19.5px meta line) | 214/214 | thematiq#2850 | pageHeader 'buttons 3 vs 0' = extractor reads header-left only; cards: data and dossiq layout |
| kvk/DqCaseAnnualAccounts | case HR-2026-0349 | titleY 189/186 (flagged) | 189/189, pageHeader 0 flags | thematiq#2850 | cards: data and dossiq layout |
| kvk/DqCompany | company Groenwerk Van Dijk B.V. | titleY 214/244 | 214/229; 214/214 without dossiq's Meer menu (inject-css proof) | thematiq#2850 | dossiq draws Meer beside the board's three actions: the company line wraps (BLOCKED line for a dossiq lane) |
| (all kvk record pages) | | navigation fold button over the breadcrumb's first letters | hidden at >=1024px | thematiq#2850 | |
| rijkshuisstijl/Header | /apps/dossiq/ | no map, 1px grey rule, search 15px at 43px | map 40x48 0 flags, 2px #738eab, search 17px at 40px 0 flags (width aside) | thematiq#2857 | demo data: organisation, pinned apps, role, field width beside pins |
| rijkshuisstijl/SignIn | /login | second lint strip over the card heading | gone | thematiq#2854 | the aside layout needs the ministry demo's login copy |
| rijkshuisstijl/SignInDark | /login, dark | not measured | | | needs the ministry demo |
| header pair, 5 sets x NC 34/35 | /apps/dossiq/ | NC 35: pair at the bar's start, field 160px | centred as on 34 | thematiq#2853 | NC 35 field look unstyled by the sets (FINDING for b-thematiq) |
