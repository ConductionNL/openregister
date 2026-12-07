# dossiq pixel pass, live-dossiq-2, 2026-12-06 22:54Z - 2026-12-07 01:35Z

compdiff (design-system main efa639b; the Dq page boards rebuilt locally with `build.py --only <Key>`, because the flattened boards in main were stale against screens-src) against dossiq development (37e23ed1 ->) + OpenRegister main + opencatalogi development on NC 34.0.6 + PostgreSQL 16, php -S, Zuiddrecht example set, user `pieter` (Pieter Jansen, the boards' header user), Dutch, 1440px.

## Recipe
1. NC 34 on PostgreSQL. dossiq does not enable on sqlite: a migration asks for the json column type.
2. Enable opencatalogi before `openregister:example-set:install zuiddrecht --password-from-env`. Without it the set is refused: object woo-zaaksysteem-besluit looks up a publication.
3. `occ user:setting pieter core lang nl`. Run compdiff with `COMPDIFF_USER=pieter COMPDIFF_SKIP_FIRST_RUN=dossiq`; no walkthrough showed with the skip.
4. specs.tsv: board<TAB>route for the 21 page boards without a record id, listed under "Per board".

## Fixed and merged in this run
- dossiq#8648: the team queue reads Wachtrij (DqSidebar, DqTeamQueue). Before, the menu and title read Werkvoorraad, which work-navigation already lists as a retired label.
- nextcloud-vue#3149 + dossiq#8657 (bump to 2.312.0-dev.46): CnDashboardGrid re-fits a size-to-content cell when its widget swaps its root element. My work's "Vandaag eerst" banner (DqMyWork) was clipped to a 78px cell over 133px of content, cutting off the case line and all four buttons.
- dossiq#8651: Tasks quick filters read Niet geclaimd, Afgesloten and Te laat (DqTasks).
- dossiq#8653: Reports panel title Rapporten; the deadlines card reads Termijnen, which the nl catalogue had left as "Deadlines" (DqReports).
- dossiq#8654: the Dashboard and My team overdue tile reads Te laat; the header link reads Open mijn werk (DqDashboard, DqMyTeam).
- nextcloud-vue#3152: the users list (DqDepartments, measured as admin) takes the board's widths for name and address: 172/233px, where the even split gave 139/189. Names, addresses and the Medewerker head are no longer cut. dossiq picks it up with the next @dev bump.
- nextcloud-vue#3153: a dashboard page whose every widget is hidden for the reader shows "Niets om te tonen / Je ziet alleen de onderdelen voor jouw groepen" instead of a blank page. This settles the blank half of the DqProcessAnalysis/DqLeadTime finding below; the audience question stays open. dossiq picks it up with the next @dev bump.
- dossiq#8661: the Zuiddrecht supervision plan names its categories in Dutch: Horeca, Bouw, Milieu, and the plan Toezichtplan 2026 (DqSupervisionPlan). It was the one English fragment of the set.
- dossiq#8663: the Zuiddrecht set sets email_intake_role = dossiq-coordinators, so the Postvak (DqInbox, 17 seeded messages) opens for the Woo coordinator instead of answering Not authorized. The subtitle now has its nl entry.
- dossiq#8664: the Contracts columns take DqContracts' widths (contract 297, supplier 225, end date 150, status 175). Names, the status pill and the heads no longer cut.
- dossiq#8666: the case type list fits its card. The board widths summed to 1117 in a 1102px table; the name column now takes 423px.
- dossiq#8669: bump to nextcloud-vue 2.312.0-dev.49, which carries #3152 and #3153.
- nextcloud-vue#3157: the work queue reads an ISO due date as a day: "Vandaag, ma 7 dec", "do 10 dec". dossiq's Uw wachtrij (DqYourQueue) printed "2026-12-05T00:00:00+00:00" under every task, and pipelinq's flat list printed its dueDate raw too. dossiq picks it up with the next @dev bump (RELEASE PLEASE queued).
- dossiq#8677: bump to nextcloud-vue 2.312.0-dev.51, which carries #3157. Live, Uw wachtrij reads "za 5 dec", "Vandaag, ma 7 dec". Playwright one-personal-queue: 10/10.
- dossiq#8680: nl "Open cases" now reads Open zaken. Every board pairs Open cases with Open zaken and Ongoing cases with Lopende zaken. The Dashboard tile reads Open zaken; the Organisations column and the organisation side card take Ongoing cases (Lopende zaken).
- Seen meanwhile: dossiq#8660, by another lane, settled the Procesanalyse audience (coordinators read the reports, and a refused reader is told why).
- NOTE for the owner of dossiq#8650: tests/vitest/publicStatusLoadGolden.spec.js "reads the access link first" has been red on development since #8650 (in builders-idle).
- Run 3 (after the fixes): DqTasks 3 -> 4 paired with 0 missing (the quick-filter toolbar now pairs); DqReports 8 -> 9 paired (the Rapporten panel pairs); DqDepartments 5 of 5 paired as admin.

## Fleet-wide, not dossiq's (as in the pipelinq passes)
House style not installed (Fira Sans -> system-ui, primary colour), Nextcloud header vs DqHeader (title y 96 -> 77, x 292 -> 300, content 16px narrower), card radius 12 -> 8, page ground #f5f6f8 -> white.

## Open, for a builder or a decision
- DqProcessAnalysis and DqLeadTime (blank page fixed by nextcloud-vue#3153; the audience question stays open): for pieter (dossiq-coordinators) the pages render only their header, with no empty state. Every widget declares `roles: [controllers, beheerders, admin]`, and /api/dashboard/widget-visibility answers false for all of them. The boards show these pages to the Woo coordinator. Two ways to settle it: widen the audience, or have the page say that the reports are for controllers (a whole blank page reads as broken). As admin the page is complete.
- DqDashboard first tile, Lopende zaken vs Open zaken: fixed by dossiq#8680.
- DqCaseTypes: live groups the case types per package (case-types spec, from the KvK DqCaseTypes board). The Zuiddrecht DqCaseTypes board draws a flat list. The two boards disagree, and the design lane should settle it. The group line reads "1 zaaktypen" (metaTemplate has no singular). The table is a few px wider than its card, so the row menu button touches the card edge and the Versie head is cut.
- DqDepartments (/settings/departments) and DqCatalogue (/settings/object-types) redirect a non-admin to My work. Measure them as admin next time.
- The DqYourQueue spec needs `--click` for its "Iets inplannen" dialog: the board is that dialog.
- Most "missing on live" on DqCases, DqInbox, DqInspection, DqDeadlines and DqContracts are the boards' side-state sheets (empty and error states drawn under the page), not page gaps.

## More open items (found later in this run)
- DqLeadTime (Doorlooptijd): for pieter every processing-time widget stays hidden and /api/doorlooptijd/metrics answers 403. The page now says "Niets om te tonen" (#3153), but its KPI row still draws "—" tiles above that message. Decision 2026-12-06T23:35:28Z (dossiq#8660) opened only Procesanalyse to coordinators ("every other report keeps the reporting audience"), so this is left as decided. Two follow-ups if wanted: hide the KPI row for a refused reader, or extend the decision.
- DqMyWork "Termijnen deze week" on a weekend: the 5-day strip shows the past Mon-Fri (all empty), while the KPI beside it counts deadlines in the coming days. The spec says "Monday to Friday of the current week" (nextcloud-vue workplace-dashboard-primitives). Showing the coming week on Saturday and Sunday would be a spec change.
- DqYourQueue: the "Iets inplannen" dialog pairs (1/1, measured with a click step). The page behind it differs in structure from the board. The board groups by source (Adviesaanvragen aan uw team, Goedkeuringen, Zaken op uw naam) under a "Groeperen op" select, and its rows carry a subline with case, requester and term. Live groups Je openstaande taken / Zaken die aan jou zijn toegewezen, and its case rows have no subline. This is a build item.

## Run 4 (dossiq development b59adc71 + nextcloud-vue 2.312.0-dev.49, same stack): run 1 -> run 4
| board | paired | missing on live | extra on live | flagged |
|---|---|---|---|---|
| DqMyWork | 14 -> 14 | 7 -> 7 | 0 -> 0 | 14 -> 14 |
| DqDashboard | 17 -> 17 | 10 -> 11 | 0 -> 0 | 17 -> 17 |
| DqYourQueue | 0 -> 0 | 1 -> 1 | 4 -> 4 | 0 -> 0 |
| DqCases | 5 -> 5 | 11 -> 11 | 1 -> 1 | 5 -> 5 |
| DqTasks | 3 -> 4 | 1 -> 0 | 0 -> 0 | 3 -> 4 |
| DqCaseTypes | 4 -> 4 | 6 -> 6 | 0 -> 0 | 4 -> 4 |
| DqContacts | 4 -> 4 | 2 -> 2 | 0 -> 0 | 4 -> 4 |
| DqOrganisations | 4 -> 4 | 0 -> 0 | 0 -> 0 | 4 -> 4 |
| DqReports | 8 -> 9 | 5 -> 4 | 1 -> 0 | 8 -> 9 |
| DqProcessAnalysis | 1 -> 19 | 15 -> 5 | 0 -> 1 | 1 -> 19 |
| DqLeadTime | 5 -> 5 | 13 -> 13 | 0 -> 0 | 5 -> 5 |
| DqDeadlines | 6 -> 6 | 14 -> 14 | 0 -> 0 | 6 -> 6 |
| DqCloseDay | 7 -> 7 | 0 -> 0 | 0 -> 0 | 7 -> 7 |
| DqCatalogue | 1 -> 3 | 6 -> 3 | 8 -> 0 | 1 -> 3 |
| DqFeatures | 6 -> 6 | 0 -> 0 | 0 -> 0 | 6 -> 6 |
| DqMarketplace | 7 -> 7 | 0 -> 0 | 0 -> 0 | 7 -> 7 |
| DqSupervisionPlan | 11 -> 11 | 3 -> 3 | 2 -> 2 | 11 -> 11 |
| DqContracts | 6 -> 6 | 4 -> 4 | 1 -> 1 | 6 -> 6 |
| DqDepartments | 1 -> 5 | 4 -> 0 | 6 -> 0 | 1 -> 4 |
| DqInbox | 3 -> 4 | 11 -> 10 | 1 -> 0 | 3 -> 4 |
| DqInspection | 14 -> 18 | 18 -> 18 | 1 -> 1 | 12 -> 15 |

DqDepartments and DqCatalogue are measured as admin in run 4. They are admin pages, and in run 1 pieter was sent to My work.

## Per board (run 1, before the fixes)
| board | route | board comps | paired | missing on live | extra on live | flagged |
|---|---|---|---|---|---|---|
| DqMyWork | `/apps/dossiq/` | 25 | 14 | 7 | 0 | 14 |
| DqDashboard | `/apps/dossiq/dashboard` | 35 | 17 | 10 | 0 | 17 |
| DqYourQueue | `/apps/dossiq/my-queue` | 1 | 0 | 1 | 4 | 0 |
| DqCases | `/apps/dossiq/cases` | 25 | 5 | 11 | 1 | 5 |
| DqTasks | `/apps/dossiq/tasks` | 4 | 3 | 1 | 0 | 3 |
| DqCaseTypes | `/apps/dossiq/settings/case-types` | 15 | 4 | 6 | 0 | 4 |
| DqContacts | `/apps/dossiq/contacts` | 7 | 4 | 2 | 0 | 4 |
| DqOrganisations | `/apps/dossiq/organisations` | 4 | 4 | 0 | 0 | 4 |
| DqReports | `/apps/dossiq/reports` | 20 | 8 | 5 | 1 | 8 |
| DqProcessAnalysis | `/apps/dossiq/process-mining` | 28 | 1 | 15 | 0 | 1 |
| DqLeadTime | `/apps/dossiq/doorlooptijd` | 24 | 5 | 13 | 0 | 5 |
| DqDeadlines | `/apps/dossiq/termijn-dashboard` | 29 | 6 | 14 | 0 | 6 |
| DqCloseDay | `/apps/dossiq/end-of-day` | 7 | 7 | 0 | 0 | 7 |
| DqCatalogue | `/apps/dossiq/settings/object-types` | 9 | 1 | 6 | 8 | 1 |
| DqFeatures | `/apps/dossiq/features-roadmap` | 6 | 6 | 0 | 0 | 6 |
| DqMarketplace | `/apps/dossiq/store` | 10 | 7 | 0 | 0 | 7 |
| DqSupervisionPlan | `/apps/dossiq/inspection-plan` | 16 | 11 | 3 | 2 | 11 |
| DqContracts | `/apps/dossiq/procurement/contracts` | 17 | 6 | 4 | 1 | 6 |
| DqDepartments | `/apps/dossiq/settings/departments` | 5 | 1 | 4 | 6 | 1 |
| DqInbox | `/apps/dossiq/postvak` | 15 | 3 | 11 | 1 | 3 |
| DqInspection | `/apps/dossiq/field-inspection` | 44 | 14 | 18 | 1 | 12 |
