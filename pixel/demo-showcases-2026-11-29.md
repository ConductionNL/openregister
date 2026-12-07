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

## Rounds r14 to r17 at 1920 (30 Nov morning, help-launchpad-local-showcase-build, takeover)

The 1440 variants and the narrow frame moved to help-launchpad-local-showcase-1440 (coordinator, 30 Nov); T4 (Deelnemen) moved to the cloud lane (LPTQ-CLOUD-LANE.md task join-button). These rounds run at 1920 only, on the :8078 sandbox with launchpad development (bundle rebuilt) and design-system main.

Already done before this pass: showcase zips carry tiles of gridHeight 2 (build_showcases.py TILE_H = 2, launchpad#2793), and the list-card hairline header stands 8 + rule + 10 as the boards draw it (launchpad#2784).

What changed in this pass:
- design-system#1259: the Lp boards drew a section heading as a 65 px content-sized block, so every card under "Snel naar" sat 13 px lower than on the grid. The heading now fills one 52 px row (accepted by the coordinator under "boards follow the grid").
- design-system#1260: a tile's count badge on the boards is aria-hidden and the tile's name carries the count, as launchpad renders it (accepted as an accessibility rule).
- design-system#1261: compdiff measures the page header of a GridStack title widget as its cell, and a short h1 at the page's left edge is the page's (from the previous holder's working tree, 186/186 extractor tests).
- design-system#1262: compdiff treats a link that fills its card as the card, so the tile badge ("3" on De Linden's Onderzoek) pairs; the badge sat at the same box on both sides and was only unpaired because live nests the link inside the card box.
- nextcloud-vue#2566 (2.269.4) and launchpad#2803 (raise): a header on its own band keeps its text colour; thematiq's `h2 { color: ... !important }` turned the zuiddrecht-kcc band title dark on blue.

Result r17 (all of the above in): 2 of 10 MATCH at 1920 (De Bron, Horizon Labs; r13 had 0). De Linden fails only on Deelnemen (T4), Van der Berg on Deelnemen and its mail card (T5 plus the footer-link call below), Zaakbehandelaar on T5 cards and the header-link call. Drilldown 6 of 14, Kcc 9 of 14, LpIntranet 38 of 40, LpDemoGemeenteDuin 41 of 45, LpManagement 24 of 35 failing.

Left per board, by owner:
- De Linden, Van der Berg: Deelnemen on the online meeting (T4, cloud lane). On the sandbox the event carries its URL and the calendar card shows a Deelnemen link to it, but compdiff does not extract the live link as a button, so the cloud lane should check the rendered element against the board's 87 x 30 button.
- Van der Berg "Cliëntencommunicatie", Zaakbehandelaar "Mail", "Mijn zaken", "My tasks" and both dossiq counters: Mail, dossiq and Tasks are not on the sandbox (T5). The boards also put the card's link in a footer under a rule ("Mail openen", "Alle zaken in dossiq") and a meta line in the header ("Mail · 6 ongelezen"); launchpad puts the headerLink in the header. Same on LpVandaag-style list cards: a design call for the widget host, queued for the coordinator.
- Zaakbehandelaar: the case-handler showcase is English on purpose (DemoShowcasesService: the fleet widgets carry English labels), against a Dutch board. Queued for the coordinator.
- Kcc: the band title is 32 px from thematiq's zuiddrecht override (`.cn-header-widget:not(.cn-header-widget--greeting-line) .cn-header-widget__title { font-size: 32px !important }`) against the board's 22 px, and the band has no border; the live tiles and the clock show a card title row where the board draws a caption line inside ("Wachttijd · live", "Nu · Europe/Amsterdam", HH:MM without seconds): a clock and live-tile board look for launchpad. The live tiles' values need kcc-api (T5).
- Drilldown: the bar lists need the board look in nextcloud-vue (a "Totaal N meldingen" line, 32 px rows, the chosen row in bold with a dark bar, a caption under the list, the meta in the header, Gemeenten limited to 10); the Actieve filters card draws 58 px against the 52 px row, so the cards under it sit 6 px off; the counts differ by data.
- LpIntranet, LpDemoGemeenteDuin, LpManagement: 24 to 41 failing components each, led by the page header (title row with language switch and hidden-widgets line, G10: titleY 148 against 119.9) that shifts every card below, then announcement, news, people and community card looks. Each is its own build item.

## Rounds r-1440-1 to r-1440-4 at 1440, plus the narrow frame (30 Nov ~08:15 CET, help-launchpad-local-showcase-1440)

Own sandbox `demo-showcases-1440` on :8077 (NC 34, Postgres 16, Redis; same seed as :8078: demo load, cwf-perf 50,000, pieter's five events, thematiq/theming config imported, firstrunwizard off, the seed announcement read). Launchpad development d70db8fd and later, measured with `WIDTHS=1440 tools/run.sh` against the `<Board>1440` boards (design-system main 561bccf), top bar masked.

Result: **0 of 10 MATCH at 1440** (verdict.mjs). Style flags per board went down from r-1440-1 to r-1440-4: De Bron 3 → 1 of 7, De Linden 3 → 1 of 6, Horizon Labs 2 → 0 of 6 (all paired), Van der Berg 4 → 2 of 6, Drilldown 3 → 2 of 9, Gemeente Duin 12 → 11 of 20; Kcc 5/12, Zaakbehandelaar 5/9, LpIntranet 10/19 and LpManagement 5/21 unchanged.

Fixed (1440 and narrower only; 1920 unchanged):
- launchpad#2802: start-badge counter captions wrap instead of ending in an ellipsis ("bewoners op ...", the counter title sat 7 px low). The status slot gives back its held 167 px once the loading line is empty, so the title widget's subline ("Goedemorgen, Pieter · maandag 30 ...") is no longer cut at 1440 (More stays at the row end).
- launchpad#2805: a counter caption may take three lines (Horizon Labs "dagen, 21 van 34 punten" beside 6/10).
- launchpad#2809: a horizontal menu bar wraps (LpMenuWidget). At 390 px the Gemeente Duin Intranetmenu ran out of its card.
- Narrow frame (1280, 1024, 768, 390, five showcases): no page-level horizontal scroll anywhere after #2809.

What still blocks the 1440 pass is the same at 1920, so it is not a 1440 fix and is left to the 1920 lane:
- Every card x +8 and y +8 / -5 against the board. That offset is measured from the page header origin, and compdiff does not pair the title widget as the pageHeader.
- The list-card hairline gap 21.2 against 19 (T2).
- Deelnemen / join button (T4; cloud-lptq-1 has it in progress).
- header.actions on dossiq/mail/object-list cards and the external sources (T5). On LpIntranet / LpManagement / Gemeente Duin: G10 and G11.
- Seen at 1280 / 1024 only, data rather than code: an open acknowledgement for pieter puts the 130 px "1 item te bevestigen" pill in the title row, which can still cut a long title ("Demo drill-down: 50.000 meldi..."). The drilldown counter "50.000 meldingen" also overflows the card on the board itself (the board draws it outside the card).

## Rounds r-intra-1 to r-intra-4 at 1920: LpIntranet, LpDemoGemeenteDuin, LpManagement (30 Nov, help-launchpad-local-showcase-intranet)

Same :8078 sandbox, launchpad development 45db079c and later (bundle rebuilt), design-system main 66e7839. pieter had confirmed the maintenance notice on 29 Nov, so LpIntranet and LpDemoGemeenteDuin were measured without the board's notice bar; from r-intra-2 the receipt is reset for those two and LpManagement (no notice on its board) is measured with it confirmed (rounds r-intra-3m, r-intra-4m).

| board | r17 / r-intra-1 | r-intra-4 | of which position only / missing / extra / style |
|---|---|---|---|
| LpIntranet | 38/40 | 37/40 | 12 / 5 / 8 / 12 |
| LpDemoGemeenteDuin | 41/45 | 40/45 | 12 / 6 / 8 / 14 |
| LpManagement | 24/35 | 24/35 | 7 / 8 / 2 / 7 |

Merged (launchpad, --admin on local green):
- #2819 notice bar: line height 1.2, the x outline at 60% white, the check named by its visible "Gelezen", on the warning bar labelled in the bar's colour. Left: the bar's 3 px extra per button (core's button margin) is #2704, open and ready (merge refused for its lane and for this one; it merges cleanly after the conflict in its e2e spec is resolved to development's title/subline lines plus its tile selector).
- #2820 Verlof en rooster and Declaraties in LpIntranet's red and field grey (a seed tile entry may carry its own colour) with the plane and receipt glyphs LpVandaag and LpIntranet both draw; the Gemeente Duin Intranetmenu is a vertical tree (it rendered as a horizontal dropdown bar). Both tile backgrounds pass.
- #2821 reactions bar: padding 14 by 18, question 14px semibold, 34px chips with 12px sides and a 17px radius, core's 3 px button margin dropped. LpIntranet's bar now fails on position only.

G10 is not a live fix: the three boards draw the page header from before the title widget (a 96 px content-sized section with the language switch and the hidden-widgets line; LpManagement with Downloaden and the period buttons in the title row), and none of their cards sit on the 52 + 16 pitch. Queued for the coordinator (COORDINATOR-QUEUE, this lane): redraw on LpTitelWidget's c12 r2 header and on the pitch, and decide the reader language switch, the hidden-widgets line and LpIntranet's compact Nieuws list against REQ-ANN-010. Card looks left that need data the sandbox lacks: video and image media, Talk (communities), people photos and birthdays, the management sources (dossiq, KCC, Power BI, financeq), and the filter card (needs a chosen filter).

## Round r5 at 1920 (30 Nov ~10:30 CET, help-launchpad-local-showcase-rest, handed off to the cloud)

Sandbox demo-showcases-rest on :8074, launchpad development after #2832 (nextcloud-vue 2.270.0), thematiq development after #2367, compdiff with design-system branch fix/compdiff-label-in-name (pushed, no PR yet). Pieter's calendar seeded per board with that board's own agenda rows.

What changed: Deelnemen keeps its white text (thematiq#2367; the link sheet painted it blue on blue) and compdiff pairs a button by its visible text when its name goes on ("Deelnemen aan ..."); list-card links sit in a footer under a rule (nextcloud-vue#2573, launchpad#2832); the Kcc band is the gradient band with a 22px title (nextcloud-vue#2574, thematiq#2367 narrows the 32px override to the ground greeting); the Kcc clock draws its caption "Nu · Europe/Amsterdam" inside the card and HH:MM (launchpad#2826, REQ-CLOCK-004).

| board | r17 failing | r5 failing | left |
|---|---|---|---|
| LpDemoDeLinden | 1 / 12 | MATCH | |
| LpDemoVanDerBerg | 2 / 12 | 1 / 12 | mail card empty state (T5) |
| LpDemoKcc | 9 / 14 | 8 / 14 | clock insetTop 24.9>16.7; live tiles still have a title row (caption look not built); Kennisbank title row (G13); kcc-api (T5) |
| LpDemoDrilldown | 6 / 14 | 6 / 14 | the board's filter card is 58 px (live 52): board fix per decision 30 Nov (1); bar-list look in nextcloud-vue |
| LpDemoZaakbehandelaar | T5 + header link | 7 / 14 | all T5 (dossiq, Tasks, Mail) and Mijn zaken firstRowInsetLeft 29>19; the header action is gone |
| LpDemoDeBron, LpDemoHorizonLabs | MATCH | not rerun | |

3 of 7 LpDemo boards MATCH at 1920 counting De Bron and Horizon Labs from r17. Next steps in the HANDOFF showcase-rest line of COORDINATOR-QUEUE.md.

## Round r-intra-5 at 1920 and 1440: LpIntranet, LpDemoGemeenteDuin, LpManagement on the redrawn boards (30 Nov ~11:00 CET, cloud-lptq-showcase-intranet)

Own cloud sandbox: NC 34.0.6 from github nextcloud/server + 3rdparty (download.nextcloud.com is 403 here), PostgreSQL 16, php -S, OpenRegister main, thematiq development (token set zuiddrecht), launchpad branch cloud/lptq-showcase-intranet-compact-news (launchpad#2840). `occ launchpad:demo:load`, showcases via `demo-showcases:install <id> --force`, pieter (nl). design-system main 3e3e5f2 (boards from #1270). LpIntranet / Gemeente Duin with the maintenance notice open (their boards draw it), LpManagement with it confirmed (its board draws none). `--ignore .launchpad-ack-indicator`.

launchpad#2840: the announcements widget's compact display (openspec announcements-compact-display, REQ-ANN-010, archived), the three zips and the seed's LpIntranet / LpManagement on #1270's grid (explicit title 0,0,12,2 in description mode, every card at the board's row and span, LpManagement's filter card = the active-filters widget), descriptions without the parts launchpad appends itself, Zuiddrecht banner kicker.

| board | r-intra-4 failing / components | r-intra-5 1920: flagged + unpaired / board components | 1440 |
|---|---|---|---|
| LpIntranet | 37/40 | 9 flagged, 2 missing, 2 extra / 26 | 9 flagged, 2+2 / 19 |
| LpDemoGemeenteDuin | 40/45 | 10 flagged, 2 missing, 2 extra / 27 | 10 flagged, 2+2 / 20 |
| LpManagement | 24/35 | 6 flagged, 4 missing / 21 | 6 flagged, 4 missing / 21 |

Every card now has the board's x, y, width and height (rect deltas 0) at both widths. Nieuws pairs with 0 flags. What is left, none of it geometry:
- Welcome banner: compdiff names the board's banner "Welkom" (aria-label) and live by its title, so it reads missing + extra; look otherwise as drawn (skyline art not drawn live).
- The Woo announcement card (board: Aankondiging card with the read row) is a text widget live (G11).
- People cards (photos, birthdays: data), community (Talk), Intranetmenu insets 15 vs 19, notice bar 62 vs 56 high (core button margin, #2704), board notice text "zaterdag 10 oktober" vs seed "zaterdag".
- LpManagement: the period control (Deze maand / Kwartaal / Jaar) only shows when a top-level widget names a periodField on a register source; the showcase's register widgets are dossiq (absent here) and the date field is not known from this repo: needs a dossiq case date field in the zip. Filter card content needs a chosen filter (data). Container: dossiq counts show a dash and the container title repeats inside (T5 / data).

## Round r6 at 1920: LpDemoKcc, LpDemoDrilldown (30 Nov ~12:00 CET, cloud-lptq-showcase-rest)

Own cloud sandbox: NC 34.0.6 from git tag v34.0.6 + 3rdparty submodule (release tarballs 404/403 here), PostgreSQL 16, php -S :8080, OpenRegister main, thematiq development (zuiddrecht, --sync-core), launchpad development + #2838 + #2842 + #2848, nextcloud-vue #2580 built locally into launchpad's node_modules. `occ launchpad:demo:load`, cwf-perf 50,000, pieter (nl), the maintenance notice confirmed as pieter (boards draw none). design-system main + #1274 + #1275. Open a showcase by its slug: `/apps/launchpad/showcase-<id>`; `?dashboard=<uuid>` shows the reader's own dashboard. Drilldown measured with `--steps '[{"click":"text=Utrecht"},{"wait":3000},{"click":"text=Zeist"},{"wait":3000}]'`.

| board | r5 failing | r6 flagged / paired | left |
|---|---|---|---|
| LpDemoKcc | 8 / 14 | 3 / 12 (0 missing, 0 extra) | two live tiles: kcc-api unreachable (T5; caption look #2838 unverified live); Kennisbank gapBelowTitle 102 vs 10.2 (G13 section label) |
| LpDemoDrilldown | 6 / 14 | 5 / 9 (0 missing, 0 extra) | Provincies/Gemeenten/Status gapBelowTitle 8 vs 10.2 and Wijken 32 vs 10.2: the board's grey header meta line ('Grafiek · staaflijst · publiceert provincieCode') is not in any spec, so not built; Actieve filters title line height 16.8 vs 21; Provincies 12 rows overflow r7 (board QUESTION in COORDINATOR-QUEUE 10:27) |

Fixed this round: Kcc clock card 0 flags (launchpad#2848: caption mode 16px lines + 12px top so the block centres; insetTop 24.6 vs 24.9). Drilldown chosen rows: ChartHost now passes the bus's values as `selected` (commit b9a8aba on launchpad#2842), Utrecht and Zeist bold with the darker bar as drawn.

## Round r7 at 1920 and 1440: LpDemoDrilldown (30 Nov ~13:45 CET, cloud-lptq-showcase-drilldown)

Own cloud sandbox: NC 34.0.6 from git tag v34.0.6 + 3rdparty, PostgreSQL 16, Redis, php -S :8080, OpenRegister main, thematiq development (zuiddrecht, --sync-core), launchpad development 918c255 + launchpad#2850, nextcloud-vue main d4322f52 (#2580) + nextcloud-vue#2594 built into launchpad's node_modules (npm still at 2.272.0). `occ launchpad:demo:load`, cwf-perf 50,000, pieter (nl) with the seed notice confirmed and the acknowledgement done, `demo-showcases:install drilldown --force`, design-system main 8b90978 (English board names). Same steps as r6 (click Utrecht, then Zeist), `--ignore .launchpad-ack-indicator`.

| board | r6 flagged / paired | r7 before the fixes | r7 after |
|---|---|---|---|
| LpDemoDrilldown | 5 / 9 | 5 / 9 | 1 / 9 |
| LpDemoDrilldown1440 | not run | 6 / 9 | 2 / 9 |

Fixed this round:
- nextcloud-vue#2594: a `barListFilter` chart takes its card's height, the list scrolls, and the footnote sits at the card's foot as drawn. Before, Status had its footnote halfway up the card, and the footnotes of Provincies (12 rows) and Wijken (30 rows) were clipped out of the card. The total line has a 1.2 line height, so Provincies, Gemeenten and Status gapBelowTitle is 8.2 vs 8.
- launchpad#2850: the Actieve filters heading has a 1.2 line height (16.8 vs 21).

What is left (none of it a live defect):
- Wijken gapBelowTitle 32 vs 8.2 is a compdiff reading artefact. On the board, extract.js reads Wijken's 'Totaal 612 meldingen' as the card's description, because it is a plain line right after the header row. Live reads it as content. Visually the gap is the same as in the other three cards.
- 1440 OpenRegister counter (titleInsetTop, firstRowInsetLeft 73 vs 28): the board draws '50.000 meldingen' running out of the card. Live wraps the caption inside the card, but breaks it mid-word ('meldi / ngen'). Board question, see COORDINATOR-QUEUE.
- The three bar-list cards are 483 px on the board and 460 (r7) live, so Wijken sits 23 px higher live (not flagged). This is the 10:27 board question. Live now scrolls Provincies' 12 rows inside r7, with the footnote at the foot.
- The grey header meta line ('Grafiek · staaflijst · publiceert provincieCode') is drawn on the board, but no spec has it. It is not flagged after the fixes. Board question, see COORDINATOR-QUEUE.
- The data differs from the board (live sums: Utrecht 3.134 and Zeist 738, against 4.231 and 612 drawn): cwf-perf is random. Not compared.

## Round r-vdb-1 to r-vdb-4 at 1920 and 1440: LpDemoVanDerBerg (30 Nov ~13:45 CET, cloud-lptq-showcase-vanderberg)

Own cloud sandbox: NC 34.0.6 from git tag v34.0.6 + 3rdparty submodule, PostgreSQL 16, Redis, php -S :8080, OpenRegister main, thematiq development (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development 918c2557. `occ launchpad:demo:load`, pieter (nl), the seed's maintenance notice confirmed as pieter ("Gelezen"; the board draws none, otherwise it reads as an extra card and moves the page header down 62 px), pieter's personal calendar seeded over CalDAV with the board's five agenda rows (the 16:00 row with a URL, so Deelnemen shows). Measured with `--clock "@monday 08:30" --ignore .launchpad-ack-indicator` against design-system main bf49b0c (boards LpDemoVanDerBerg and LpDemoVanDerBerg1440).

| board | r5 | r-vdb-4 |
|---|---|---|
| LpDemoVanDerBerg (1920) | 1 / 12 | 1 flagged / 8 paired, 0 missing, 0 extra |
| LpDemoVanDerBerg1440 | 2 / 6 (r-1440-4) | 1 flagged / 6 paired, 0 missing, 0 extra |

Fixed: launchpad#2851. The Zittingen calendar card carries `headerLink` "Agenda openen" in the showcase zip and now draws the board's footer link under a rule (it had none; the Mail card already had "Mail openen").

Left at both widths, all accepted:
- Cliëntencommunicatie: Mail is not on the sandbox, so the card shows the nc-widget empty state (T5). This gives the three flags: separator, firstRowInsetLeft, gapBelowTitle.
- The grey header meta lines "Agenda · deze week" and "Mail · 6 ongelezen" are in no launchpad spec, the same call as Drilldown in r6. Not built, and compdiff does not flag them.
- The top-bar brand (VB / Van der Berg Advocaten) is G12. The agenda times are 1 h early on the sandbox (seed without VTIMEZONE). Both are data, not code.

## Round r-ch-1 at 1920 and 1440: LpDemoCaseHandler in Dutch (30 Nov ~14:00 CET, cloud-lptq-showcase-casehandler)

Own cloud sandbox: NC 34.0.6 from git tag v34.0.6 + 3rdparty, PostgreSQL 16 (sqlite cannot hold launchpad's json columns), php -S :8080, OpenRegister main, thematiq development (`thematiq:theme:set zuiddrecht --sync-core`), launchpad branch cloud/lptq-showcase-casehandler, nextcloud-vue 2.272.0 with #2586's object-list declaration patched into node_modules for the measurement only. `occ launchpad:demo:load --lang=nl`, pieter (nl, nl_NL), the maintenance notice confirmed as pieter (the board draws none), pieter's calendar seeded with the board's five agenda rows (09:30 Teamstart Vergunningen ... 14:30 Spreekuur bouwen en wonen, the 11:00 one with a URL so it shows Deelnemen). compdiff from design-system main, Dutch board (coordinator decision 30 Nov (3)), `--ignore .launchpad-ack-indicator`, TZ=Europe/Amsterdam (the cloud browser runs in UTC and shows the agenda an hour early otherwise).

What changed (launchpad cloud/lptq-showcase-casehandler + nextcloud-vue#2586): the case-handler zip carries every reader text as an en/nl language map (title, counters, Mijn zaken with columns / Nieuwe zaak / empty text / Alle zaken in dossiq, Mijn taken / Alle taken, Vandaag with the board's Agenda openen footer link, Mail openen); the manifest names it Zaakbehandelaar in nl and an install writes a manifest's showcaseTranslations as dashboard translation rows (en primary), so the title widget reads Zaakbehandelaar; object-list declares its texts translatable (launchpad lib/widget-text-paths.json, nextcloud-vue registry). nextcloud-vue#2586 also adds the Nextcloud widget card's notices to the nl catalogue ("This widget can only be shown on the Nextcloud dashboard itself." was English for a Dutch reader).

| board | r5 | r-ch-1 1920 | r-ch-1 1440 (LpDemoCaseHandler1440) |
|---|---|---|---|
| LpDemoCaseHandler | 7 / 14 (English live vs Dutch board) | 5 flagged / 8 paired, 0 missing, 0 extra | 5 flagged / 8 paired, 0 missing, 0 extra |

Every flag left is T5 (an app the sandbox does not have): Mijn taken and Mail (Tasks and Mail apps absent: no rows, so firstRowInsetLeft / gapBelowTitle / separator), the two dossiq counters (no value: header.actions counts their hover-only Widgetopties menu, at 1440 also titleInsetTop 36.8 vs 29.6 because the caption is absent) and Mijn zaken (dossiq absent: the error line sits at 19 where the board's table starts at 29). The page header, the Taken counter (static value) and Vandaag pair with 0 flags at both widths.
Note, not a flag: the Mail card's title reads "E-mail" for a Dutch reader because the widget wrapper runs titles through launchpad's catalogue ("Mail" -> "E-mail" in l10n/nl.js); compdiff still pairs it (title~). Changing that catalogue value is an l10n call, left alone.

## Round r-final-1 at 1920 and 1440: every LpDemo board, LpIntranet, LpManagement (1 Dec ~23:00 CET, cloud-lptq-lp-showcase-final)

Own cloud sandbox: NC 34.0.6 release tarball (github.com/nextcloud-releases), PostgreSQL 16, Redis, php -S :8080 with bin/php-s-router.php, OpenRegister main a2538b24, thematiq development d847cfa (`thematiq:theme:set zuiddrecht --sync-core`), calendar 6.5.0, launchpad development b9fce75f (later 140ab09c) + launchpad#3014. `occ launchpad:demo:load`, every showcase via `demo-showcases:install <id> --force`, cwf-perf 50,000, pieter in Dutch (nl, nl_NL, Europe/Amsterdam). compdiff from design-system main 7783270, `--ignore .launchpad-ack-indicator`, top bar not masked. Calendar boards: pieter's personal calendar replaced before each board with that board's own agenda rows (Monday 30 Nov, `wo`/`do`/`vr` rows on later days, the Talk row with a URL so Deelnemen shows), measured with `--clock "@monday 07:00"`. Maintenance notice confirmed as pieter for the LpDemo boards and LpManagement (their boards draw none); open for LpIntranet and LpDemoGemeenteDuin (their boards draw it). Drilldown with the r6 steps (click Utrecht, then Zeist).

| board | 1920 flagged / paired (missing, extra) | 1440 | left |
|---|---|---|---|
| LpDemoDeBron | MATCH 0 / 9 | MATCH 0 / 7 | |
| LpDemoDeLinden | MATCH 0 / 8 | MATCH 0 / 6 | |
| LpDemoHorizonLabs | MATCH 0 / 8 | MATCH 0 / 6 | |
| LpDemoVanDerBerg | 1 / 8 | 1 / 6 | Cliëntencommunicatie: Mail absent (T5) |
| LpDemoCaseHandler | 5 / 8 | 5 / 8 | Mijn taken, Mail, two dossiq counters, Mijn zaken: Tasks, Mail, dossiq absent (T5, as r-ch-1) |
| LpDemoKcc | 2 / 12 | 2 / 12 | the two live tiles: kcc-api unreachable (T5; MATCH on the mock in showcase-kcc) |
| LpDemoDrilldown | 1 / 9 | 2 / 9 | Wijken gapBelowTitle 32 vs 8.2 = compdiff artefact (r7). 1440: Hiërarchie counter, see below |
| LpIntranet | 7 / 23 (2, 2) | 7 / 16 (2, 2) | r-intra-5 leftovers (was 9): Woo announcement card look (G11), community (Talk), people photos/birthdays, Personeelsgids embed (external site), Intranetmenu insets 15 vs 19, expertise table colour |
| LpDemoGemeenteDuin | 10 / 25 (2, 2) | 10 / 18 (2, 2) | as LpIntranet, plus Postvak (Mail, T5) and the notice bar colour (instance token set, G12); r-intra-5 also 10 |
| LpManagement | 6 / 13 (4, 0) | 6 / 13 (4, 0) | r-intra-5 leftovers unchanged: period control and KPI container need dossiq sources, filter card content, external sources (T5) |

Fixed this round: launchpad#3014. A start-badge counter's caption goes under the number when its longest word does not fit beside it (LpDemoDrilldown1440 '50.000 / meldingen'; live broke it as 'meldi / ngen'); the other boards keep captions beside. LpDemoDrilldown1440 3 -> 2 flagged; De Bron, De Linden, Horizon Labs stay 0 at both widths.

Board question (FOR cloud-lptq design): LpDemoDrilldown1440 draws the Hiërarchie caption 'provincies, 342 gemeenten' under the 12 although its first word fits beside it (#1285 made the value row flex-wrap with the caption at max-content), while every other LpDemo board draws such captions beside the number on up to three lines (LpDemoHorizonLabs1440 'dagen, 21 van 34 punten'). Live follows the second rule. Redraw the Hiërarchie caption beside the 12, or make the rule one for all boards.

Board answer (2026-12-07T04:29:26Z, cloud-lptq lane 6 design) to the board question above (LpDemoDrilldown1440 Hiërarchie caption): design-system#1410 (main c6d678a5). One rule for all LpDemo counters, as live since launchpad#3014: caption beside the number, wrapping inside itself; under only when its longest word does not fit beside, never broken inside a word. LpDemoDrilldown's captions take flex: 1 1 0 in the wrapping value row, so the flex line decides beside/under by the longest word. Headless Chrome on the rebuilt boards: 1440 '50.000 / meldingen' under, 'provincies, 342 / gemeenten' beside the 12 on two lines, 'niveaus gekozen' beside; 1920 all beside on one line. Other LpDemo boards unchanged (every caption fits). Rerun LpDemoDrilldown1440 against main >= c6d678a5.
