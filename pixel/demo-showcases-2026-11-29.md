# Demo showcases against their boards, 29 Nov 2026 (REVIEW-LAUNCHPAD 67, help-launchpad-local-demo-showcases)

Stack: local sandbox `demo-showcases-lp` on :8078 (nextcloud:34-apache, Postgres 16, Redis), launchpad branch fast/demo-showcases-2026-11-29, OpenRegister / calendar / thematiq copied from the :8076 build, thematiq and theming config copied from :8076 (token set zuiddrecht, workplace shell). Seed: `occ launchpad:demo:load`, cwf-perf 50,000 objects (tests/e2e/support/cwfPerfSeed.cli.mts), five calendar events for pieter today. Showcases installed with `occ launchpad:demo-showcases:install <id> --force`, measured as pieter (nl) with design-system main 5a2b374 compdiff (boards from design-system main, LpIntranet and LpManagement with --allow-stale-board), `--ignore .launchpad-ack-indicator` (seed acknowledgement pill). Drill-down measured after clicking PV26 and GM0355.

Result: 0 of 10 boards MATCH by verdict.mjs at either width. Failing components went down from 12/12 (first run, old zips, De Bron) to the counts below; what is left is not showcase data, see "Blocking gaps".

| showcase | board | 1920 failing / components | 1440 failing / components | left after the data fix |
|---|---|---|---|---|
| case-handler | LpDemoZaakbehandelaar | 9/14 | 9/13 | G1 G2 G3 G4; dossiq, Tasks and Mail not on the sandbox (empty cases, Tasks and Mail cards say "only on the Nextcloud dashboard") |
| de-bron | LpDemoDeBron | 9/12 | 10/10 | G1 G2 G3 G4 G5; recent files show the reader's own files |
| de-linden | LpDemoDeLinden | 10/12 | 11/10 | G1 G2 G3 G4 G5 G6 |
| drilldown (new) | LpDemoDrilldown | 11/14 | 12/12 | G1 G2 G3 G7 G8 |
| gemeente-duin | LpDemoGemeenteDuin (design-system#1239) | 35/44 | 34/45 | G9 G10 G11 G12; Mail not on the sandbox |
| horizon-labs | LpDemoHorizonLabs | 8/11 | 9/9 | G1 G2 G3 G4 G5 |
| van-der-berg | LpDemoVanDerBerg | 9/12 | 10/10 | G1 G2 G3 G4 G5; Mail not on the sandbox |
| zuiddrecht-kcc | LpDemoKcc | 14/14 | 14/11 | G1 G2 G3; G13 (links as card links); kcc-api.zuiddrecht.nl does not exist, live tiles empty |
| zuiddrecht-intranet | LpIntranet | 31/40 | 33/41 | G9 G10 G11 G12 |
| zuiddrecht-management | LpManagement | 29/36 | 28/36 | G9 G10; external sources (Power BI, KCC api, PDOK) not reachable from the sandbox |

## What the showcase data now carries (launchpad PR, see COORDINATOR-QUEUE)
- Every LpDemo* zip: title as a ground header widget (greeting, date, week) beside three counters, a section heading over one-cell icon-only tiles with the board's colour and glyph (svg path from the board), pin and count, then the board's cards with the board's titles and texts (calendar on the reader's default calendar, recent work, activity, mail, text from the team lead).
- zuiddrecht-intranet and zuiddrecht-management: the demo seed's LpIntranet / LpManagement dashboards; intranet add_only with reactions, plus the Personeelsgids embed and the community widget.
- gemeente-duin: LpIntranet's layout with Gemeente Duin's texts and tiles (banner, Samenwerken tiles, Kustvisie notice, word from the town clerk, meeting calendar and inbox, news / video / image, colleagues, menu, Personeelsgids, working in the town hall, community).
- New showcase `drilldown`: three counters and four bar lists (provincie, gemeente, status, wijk) over cwf-perf that filter each other, with the nl-administrative hierarchy (install code now carries `hierarchies`).
- Thumbnails img/showcases/*.png regenerated from the installs (800x370); de-bron, de-linden, gemeente-duin, horizon-labs and van-der-berg were 1x1 placeholders.

## Blocking gaps (not demo data; each needs a builder or design item)
- G1 counters: CnStatWidget in the board look has no 40 px icon chip left of label and number (boards draw it; library only has an 18 px glyph before the label, or top/end badges). Every counter fails titleInsetLeft 73>65 and contentInset. nextcloud-vue.
- G2 counters have no static value: the boards' 14 bewoners, 3 rondes, 62 dossiers etc. need a data source; without one the counter shows a dash. Needs either a static value option or showcase sample registers.
- G3 the ground header widget is not seen as the page header (board h1 with Meer beside it): "pageHeader missing on live" on every LpDemo board; launchpad grid rows are about 44 px against the board's 52 px, so every row below sits about 18 px higher (y -18.3) and the tile row 41 px higher.
- G4 widgets show their "..." action menu in view mode (REVIEW-LAUNCHPAD 21 says view mode shows none); header.actions 0>1 on calendar, mail and object-list cards.
- G5 calendar card: the board's time column (79 px inset, 18 px below the title, Deelnemen button) against the live agenda list (time range column, 197 px inset). CalendarWidget agenda look.
- G6 tile count badges: the tile's static `count` is not drawn (pill "3" missing on live); a count needs a live countSource.
- G7 bar labels are codes (PV26, GM0355, WK...) where the board shows names (Utrecht, Zeist, Zeist-Centrum); cwf-perf objects carry only codes. Needs a label lookup or names in the data set.
- G8 the active filters panel renders above the page header as a bar, the board draws it as a card under the counters with "Hiërarchie nl-administrative: Utrecht › Zeist" and Filters wissen as an outlined button.
- G9 LpIntranet / LpManagement / LpDemoGemeenteDuin are drawn at a 1440 content width inside a 1920 page; live fills the page, so every card is x +8 and 160 px wider at 1920. At 1440 positions agree closer.
- G10 the page header: board title at y 152 with the language switch (Nederlands / English) and "2 widgets verborgen voor u · Herstellen"; live title at y 92 without those.
- G11 widgets launchpad cannot render yet (reported, not faked): SharePoint news and SharePoint documents (LpIntranet "Nieuws van het oude intranet", "Laatste documenten"), the announcement card's acknowledgement row inside a text widget (showcase install does not carry requiresAcknowledgement; the hydrator drops it), communities need Talk.
- G12 brand: the top bar mark and organisation name come from thematiq per instance (DB De Bron, UL De Linden, GD Gemeente Duin...); a showcase cannot set them.
- G13 LpDemoKcc draws the Kennisbank links as cards with a title row; the links widget renders rows without a title row.

## 1440 note
The LpDemo* boards are drawn at 1920 and do not reflow at 1440 (the board page is cut at the right edge), so the 1440 numbers compare live 1440 against the 1920 drawing: widths 928>684 and counters "missing on live" are that, not a live defect. Boards need a 1440 variant to measure this width.

## Round r8/r9 at 1920, after REVIEW-LAUNCHPAD 71 (29 Nov ~19:30 CET, help-launchpad-local-showcase-gaps)

Same sandbox (:8078), launchpad branch fast/showcase-gaps-2026-11-29 with development merged in (includes the title widget, launchpad#2729/#2732) and nextcloud-vue 2.263.0 (nextcloud-vue#2506). Measured at 1920 only, top bar masked (`--ignore '.launchpad-ack-indicator|header[data-sc-header]|#header'`, G12 accepted). Drill-down steps now click Utrecht and Zeist (names, not codes).

Result: 0 of 10 MATCH. The counts barely move, because every card below the title row now sits 91 to 128 px lower: since the title widget landed, a showcase shows the new title widget at the top AND its ground header (two titles), and grid rows are still 44 px against 52 (G3). That is item 70 / G3, not item 71; until the title widget agent converts the showcase ground headers, no showcase can pass.

| board | 1920 failing / components (r6 → r8) | what changed |
|---|---|---|
| LpDemoZaakbehandelaar | 9/14 → 9/14 | counters with the board glyph square; header.actions left only on dossiq-backed cards (dossiq not on the sandbox) |
| LpDemoDeBron | 9/12 → 9/12 | G1 icon square (title inset 73 = board), G2 14/3/6, G4 no menus at rest, G5 start-time day plan, G6 pill 2; left: y offsets (G3), titleInsetTop 35.8>29 (row height, G3) |
| LpDemoDeLinden | 10/12 → 10/12 | as De Bron; pill 3 shows (compdiff pairs it as missing), Deelnemen button missing (see below) |
| LpDemoDrilldown | 11/14 → 11/14 | G7 names (provinces, Utrecht's 26 gemeenten, Zeist's wijken; status words), G8 the active filters as a grid card under the counters with chips, path and outlined Filters wissen; compdiff still does not pair the card ("Actieve filters missing") |
| LpDemoGemeenteDuin | 35/44 → 35/44 | G11 the announcement's read receipt now installs (requiresAcknowledgement 1, deadline +5 days); G9 / G10 open |
| LpDemoHorizonLabs | 8/11 → 8/11 | counters 6/10, 3, 7 with glyph squares |
| LpDemoKcc | 14/14 → 15/12 | G13 Kennisbank links are cards with a 32 px icon square, bold label and address; only label line height and colour left before r9's fix; KCC api tiles still empty (no kcc-api) |
| LpDemoVanDerBerg | 9/12 → 9/12 | counters 4/62/6; Deelnemen missing |
| LpIntranet | 31/40 → 31/40 | G9 / G10 (board and title widget) |
| LpManagement | 29/36 → 29/36 | G9 / G10, external sources |

Built for 71: G1, G2, G4, G5 (start-time list), G6, G7, G8, G11, G13 (launchpad PR and nextcloud-vue#2506).
Not built: the board's "Deelnemen" button on an online event (G5 detail). The calendar source carries no join link (CalendarWidgetService maps no URL), so it needs an event URL in the source and in the demo events first.
Still blocking 67: G3/G10 (title widget, item 70), G9 (boards), the Deelnemen detail.

## Rounds r10/r11 at 1920 and 1440, after REVIEW-LAUNCHPAD 72 (29 Nov ~22:50 CET, help-launchpad-local-grid-pitch)

Same sandbox (:8078). Launchpad mount moved to development (2ce9ddc1, includes the 68 px grid pitch of launchpad#2759 and the title widget); `occ upgrade` said no upgrade required, `occ maintenance:repair` ran MoveTitleIntoGrid (0 dashboards to convert: every showcase install already calls TitlePlacementService::ensure, which turns the ground header into the title widget, so there are no double titles any more). tools/run.sh now measures 1440 against the `<Board>1440` variants. Top bar masked as before.

Result: 0 of 10 MATCH at 1920 and at 1440. What changed:
- G3 row pitch is fixed: every card height now equals the board (De Bron counters 120 = 120, cards 460 = 460, widths equal to the pixel).
- G9 / page margin: the seven LpDemo boards drew 24 px page sides against LpVandaag's 28; boards redrawn to 28 (design-system#1248). Raw card x on De Bron now equals the board for every card (28, 654.7, 1281.3, 968...).
- What compdiff still flags as `x +8` and `y +8..+42` on nearly every card is relative to the page header, not the cards: the title widget's text sits 24 px further in (titleX 52 against 28, the card padding of the title widget) and the whole grid sits 52 to 60 px lower because More stands in its own row above the grid (titleY 177.7 against 119.9, `buttons 1>0`). That is item 74 (More into the title widget, lease help-launchpad-local-title-more), not built here per the coordinator.

Left after item 74, per gap:
- T1 tiles: the boards draw one-cell tiles as 141 px squares on an auto row; the live grid has no content-sized rows outside a fill dashboard (nc-vue's `sizeToContent` is not wired in launchpad), so a tile is 2 rows (120) or 3 rows (188). Needs a decision: boards draw tiles on the pitch, or launchpad passes sizeToContent for tile rows.
- T2 list cards (calendar, files): the LpDemo boards draw the title, 6 px, then rows with a border-top (title to first text 18 px); launchpad draws the LpAfdeling/LpIntranet hairline header (padding 8, border, margin 8: 29 px). The two board families disagree; a design call.
- T3 text card title gap 10 (board) against 14 (live), Kcc "Vandaag" and De Bron "Van de teamleider".
- T4 'Deelnemen' join button (De Linden, Van der Berg, Gemeente Duin): not built. The calendar list is nextcloud-vue's cn-calendar-widget, CalendarWidgetService maps no URL or conference property, and the demo events carry none: three repos and a release, not small.
- T5 data the sandbox cannot give: dossiq, Mail, Tasks (Zaakbehandelaar extra 'Tasks'/'My tasks', 'New case'), kcc-api (Kcc 'Opnieuw proberen'), recent files show the reader's own files, external sources on LpManagement.
- G10 (language switch, hidden-widgets line) and G11 (SharePoint widgets) as before; LpIntranet / LpManagement / LpDemoGemeenteDuin keep 24 to 40 failing components each.

## Boards redrawn (30 Nov ~00:15 CET, help-launchpad-local-showcase-boards)

Ruben's decisions of 29 Nov ~23:20 CET, drawn in design-system #1253 (eight LpDemo boards and their 1440 variants), #1254 (LpTitelWidget source) and #1255 (LpIntranet):

- T1 tiles: one column wide, two rows high, 120 px on the 52 + 16 px pitch (141 x 120 at 1920, 100 x 120 at 1440); the same height as the counters beside the title. The showcase zips carry gridHeight 3 (188 px) and move to 2.
- T2 list cards: the three board families already agreed within 2 px (LpAfdeling 8 + rule + 8, LpIntranet 8 + rule + 10, LpDemo 8 + rule + 9); the 29 px was launchpad's hairline header (workspace.css `launchpad-widget--list-head`: padding 8, rule, margin 8, then a 10 px row). The LpDemo rows now use LpIntranet's 10 px, so the board reads 20 px under the title; launchpad drops the hairline header to the boards' 8 + rule. Recent-work (no hairline on live) already measured 19.2 against 18.
- T3 text cards: LpIntranet draws gap 10 (measured 12 to 13 under the title, live 14.2), so the LpDemo text cards draw LpIntranet's card: padding 16px 18px 16px, gap 10, meta on the title row. The 2 px left is launchpad's.
- Title widget: title and subline at the left, More at the right of the same c6 r2 cell, as LpTitelWidget #1247 draws it. LpTitelWidget's source was stale (#1247 edited the flattened board only); #1254 brings the source in line, byte for byte.
- LpDemoGemeenteDuin keeps LpIntranet's header (title row, language switch, hidden-widgets line); only its tiles moved to the pitch. LpAfdeling followed in #1256 (coordinator, 30 Nov: every board follows the pitch), its nested tile grid at 120 px high.

Next: launchpad aligns the zips and the header, then rounds r12/r13 at 1920 and 1440 against these boards.
