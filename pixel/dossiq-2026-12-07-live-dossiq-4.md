# dossiq pixel, live-dossiq-4, 2026-12-07T01:40Z

NC 34.0.6 + PostgreSQL 16, php -S, OpenRegister main aeca38f9, dossiq development 45ab065b -> 76ac3cf9 (#8678), opencatalogi development, zuiddrecht set (Collectives absent), menu_structure simple, lang nl, 1440px, --ds zuiddrecht, --exempt side-states. Boards DqProcessAnalysis, DqLeadTime, DqDeadlines, DqReports rebuilt locally (build.py --only; stale in main). No house style: colour/font flags are fleet noise; header titleX/Y (+8/-19) and the 16px narrower content are the Nextcloud header vs DqHeader, as before.

| board | user | paired / board | missing | extra | was |
|---|---|---|---|---|---|
| DqProcessAnalysis | pieter | 19/28 | 5 | 1 | 1/28 (6 Dec, before #8660) |
| DqLeadTime | admin | 15/19 | 1 | 1 | not measured as controller |
| DqDeadlines | admin | 18/22 | 2 | 1 | 6/29 as pieter |
| DqReports | admin | 9/18 | 3 | 0 | 8/20 as pieter |

- DqProcessAnalysis: the 5 missing are the complaint half (KPI tile, the 'Twee categorieën meer dan verdubbeld' finding, two tables). APP RED, builder-size, NOTE in COORDINATOR-QUEUE: GET /api/complaints/patterns reads the legacy `complaint` schema; complaints are klacht-behandeling cases since 3 Dec and the carry-over drops category and department, so the complaint cards are empty on every instance.
- DqLeadTime as pieter: MERGED dossiq#8678 (refusal sentence, Download only for the audience) + nextcloud-vue#3161 (MERGE PLEASE; KPI tiles refused by their audience leave the row). As admin the one missing/extra pair is the breakdown table placed at another y/width (746 vs 569 wide), layout only.
- DqDeadlines: missing = a '27' count chip and a toolbar that live draws 115px lower (paired as extra); table rows 40 vs 53 and no row borders on one table: library table style, not taken.
- DqReports: the KCC-volume card (pipelinq) and Kosten per taakveld (shillinq) say 'not installed' = SANDBOX; Contactvolume per kanaal is pipelinq data.

## Run 2 (02:10Z, same stack, zuiddrecht set re-installed)
| board | user | paired / board | missing | note |
|---|---|---|---|---|
| DqDepartments | admin | 5/5 | 0 | only the 16px content width and header noise |
| DqCatalogue | admin | 3/8 | 3 | the 3 missing are the legacy-link banner (shown only when arriving by an old catalogue link) and the board's second frame (Templates with folders, another page drawn on the same board); the page's own frame pairs whole |
| DqYourQueue | pieter | 1/1 | 0 | measured with steps [{"click":"button:has-text(\"Iets inplannen\")"},{"waitFor":"[role=dialog]"}]: the dialog pairs, font only (was 0/1 without the click) |

## Run 3 (04:40Z, live-dossiq-4 session 333500c7; NC34+PG16, OR main bd2df127, dossiq development d6a621ee, opencatalogi development, zuiddrecht set, admin nl, --ds zuiddrecht --exempt 'banner|side-states')
- DqProcessAnalysis as admin: complaint half now filled (#8725 seed, #8748 archive). 19/28 -> MERGED dossiq#8752 (units, red off target, three-column breakdowns, month + table side by side) -> 20/28, 4 missing: four separate KPI cards vs one stat-grid, yellow system notice, heading subtitle + filters, per-category red bars (overflow lease). Heatmap week labels wrap letter by letter at 28 columns: next.
- 06:10Z DqContact (pieter, Sanne de Vries) 11/25: structure as the board (header pills, tabs, Contact card, Zaken, Documenten, Contactmomenten, Notities); the missing are data and side states: the Zuiddrecht set links Sanne to 1 case where the board draws 8 (Woo 2026-0110 'Verlichting fietspad Lindelaan' names her as requester on the board), Tickets need pipelinq (SANDBOX), no documents or contact moments seeded for her, plus the board's state cards (Sjablonen voor een notitie, Contact verwijderen, BRP niet bereikbaar). DqOrganisation (pieter, Buurtvereniging Oost) 9/12, 1 missing/1 extra. Example-set gap, not an app red.
- 06:20Z DqNewCase (pieter, /cases + Nieuwe zaak, menu_structure simple) 1/2: the dialog pairs (Nieuwe zaak, two columns, Zaaktype/Titel, Aanvrager tabs Persoon/Organisatie/Contact, Intakekanaal, ... Bijzondere persoonsgegevens); the missing listbox is the requester typeahead the board draws open for 'Visser' (needs typing). NOTE: measure with menu_structure simple; with full the dialog and nav differ (as noted 6 Dec).
- 07:10Z DqProcessAnalysis as admin: 19/28 at run start -> 24/28 (dossiq#8752 #8762 #8797 #8806 + nextcloud-vue#3197 #3198); left: the board's yellow Systeemmelding (record-list notice drops the detail line, needs a library option), team/channel filters under the heading, the per-employee threshold note. DqLeadTime 15/19 -> 19/19 (nextcloud-vue#3193, in dossiq via #8777 dev.59).

## Run 3 (08:53Z-, live-dossiq-4 session 7fa4029f; NC 34.0.6 + PG16 :5433, php -S :8080/:8095, OR main 8979f3cd, dossiq development, portaliq + opencatalogi development, Zuiddrecht set, menu_structure simple, pieter/admin nl, 1440px, --ds zuiddrecht --exempt 'banner|side-states'; boards rebuilt with build.py --only)
| board | user | paired / board | result |
|---|---|---|---|
| DqCaseDecisions | pieter | 14/23 | MERGED nextcloud-vue#3210 + dossiq#8869: decision-table advice and LHS sections only on case types that fill them (Besluiten card 664->262px); rest is decidiq content (SANDBOX, no decidiq) and post-decision cards |
| DqCaseArchiving | pieter | 14/15 | MERGED dossiq#8851: Bewaring names teams and people (was zuiddrecht-kcc / daan.verbeek / marloes.bakker); missing = Archiefmarkering 'Deze zaak' sub-card (layout, not taken) |
| DqCaseContact | pieter | 21/26 | MERGED dossiq#8859: organisation portal messages read 'Gemeente Zuiddrecht' (was 'gemeente-zuiddrecht'); missing = KCC incoming-call card + reply composer state (side states) |
| DqCaseEmail | pieter | 12/16 | close; NOT TAKEN: 'Geplande e-mails op deze zaak' card (scheduled send) absent live, feature-size |
| DqCaseCollaborate | pieter | 4/4 | dialog matches; 'bewerkt door Anouk' banner = presence state |
| DqDecision | pieter | 6/7 | MERGED dossiq#8872: refusal-ground chips named from the wooRefusalGround catalogue; missing = decision-letter row (needs a generated letter, data) |
| DqCasePurpose | pieter (Melding Jeugdwet, not handler) | 1/1 | NOT TAKEN (design): board preselects 'Behandeling van de zaak' and spaces options 24px, live none preselected, 16px |
| DqNextcloudDashboard | pieter (layout set to the 4 dossiq widgets) | 4/4 | MERGED nextcloud-vue#3213 (library words registered: '2 days overdue'/'View all' read English on 2 of 3 loads) + dossiq#8860 (Stalled cases by lastActivityAt + daysSinceActivity, was every case with a dash). NOTE: the Zuiddrecht set gives the cast no dashboard layout, so a demo user sees Nextcloud's default (Recommended files) |
| DqSetup | admin | 4/4 (step 2) | MERGED nextcloud-vue#3215: stepper labels no longer cut ('Welko...', 'Organis...'); 5 steps live vs 6 on the board = Huisstijl needs thematiq (SANDBOX) |
| DqAdminAdvanced | admin | 35/39 | 3 missing/3 extra are table/toolbar position pairs (layout shift), not analysed further |
| DqSetupDone | admin | not measurable | step 2 saves; compdiff is read-only |
| DqCasesBulkAction | pieter | not measurable | list rows do not render under compdiff (row checkbox never appears); no finding |
| DqCasePowers | - | not measurable | no 2026-0206 Kapvergunning Molenweg 4 case in the Zuiddrecht set; mandate matrix needs decidiq |
| DqDocumentVersions, DqEnforcement | - | not measured | need a versioned case file / an LHS recommendation, neither seeded |
Also: portaliq's Zuiddrecht fragment flows refused by OR's publish preflight (NOTE in COORDINATOR-QUEUE).
