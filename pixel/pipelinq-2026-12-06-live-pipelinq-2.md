# pipelinq pixel pass, live-pipelinq-2, 2026-12-06

compdiff (design-system main efa639b, the 42 Pq page boards rebuilt locally with `build.py --only <Key>` for each board, because the flattened Pq boards in main are stale against screens-src) against pipelinq development 3270c7f7 + OpenRegister main 476db895 on NC 34 + PostgreSQL 16, php -S, zuiddrecht example set, menu_structure simple, user daan.verbeek (zuiddrecht-kcc), 1440px, Dutch. The recipe from pixel/pipelinq-2026-11-30-live-pipelinq-1.md still holds. One extra step: run SyncRegisterAccessJob (`occ background-job:execute --force-execute <id>`) after installing the set. Until it has run, `crm_group_applied` stays empty and every list is empty.

## Fixed in this run (merged on development)
- pipelinq#4707 PqPipeline: a late card (overdue or stale) gets a 1px border in the error tint, rgb(239,179,179) against the board's #ebb3b0. The 3px stripe is gone: it was drawn in `--color-error`, which on NC34 is the pale #FFE7E7, on a rounded card. An overdue card on the board look now gets the tint too.
- pipelinq#4709 PqLeads: the columns take the board's widths. The table is 1273px against the board's 1270 and scrolls inside its card as drawn. It now pairs with the board's table; before, compdiff reported it missing on live. Win chance, score band and stage pill are no longer cut. The score column is named "Score" (REQ-LSCORE-001 and the board).
- pipelinq#4710 PqContactMoments: the columns take the board's widths (table 1242px, scrolls). The status pill and channel read whole.
- pipelinq#4714 PqProducts + PqOrganisations: barcode/price and legal form/last contact whole (Organisations sized to 1096 in its card).
- pipelinq#4713 PqAppointments + PqTillShifts: widths only on the columns that were cut (status, location, handler; cashier, status, opening float, difference).

## Lesson for whoever takes the other index pages
The board look fits every index table to its card and splits the width evenly (`look-board-index.css`, `table-layout: fixed`), and a declared `columns[].width` wins over that. Where the board's table is wider than its card (PqLeads 1270, PqContactMoments 1305), the board's widths can be copied as they are. Where the board fits (1118), copying every width cut more on live: the board pads cells 10px and wraps its titles, while live pads 12px and keeps one line. There, set widths only on the pill, amount and date columns that are cut, measured from live content.

Live cells still cut at 1440px, text columns with a tooltip left out: BI export Schema and Dataset (161/156), Newsletters "Verstuurd of gepland" (155/130), Services "Geboekt op" (206/111).

## Notes for other lanes
- nextcloud-vue: a board-look head with a sort chevron and a filter button uses about 70px beside its label, so a 90-111px column cuts its head ("Ge…", "Kass", "Leadsc"). The boards draw the same controls in about 40px.
- design lane: board PqPipeline still draws `inset 3px 0 0 #cc0000` on a 10px-radius card. That is an accent stripe on a rounded element, banned on 5 Dec.
- PqContactMoments outcome: the enum label "Terugbelverzoek" breaks mid-word at 126px. The board writes "terugbellen gepland".
- Fleet-wide, as on 30 Nov: house style not installed (Fira Sans -> system-ui, primary colour), Nextcloud header vs DqHeader (title y 96 -> 77, content 16px narrower), card radius 12 -> 8.

## Per board (run 1, before the fixes)
| board | paired | flagged | missing on live | extra on live | not measured |
|---|---|---|---|---|---|
| PqAdvancedHub | 14 | 24 | 3 | 3 | 0 |
| PqAppointments | 4 | 31 | 4 | 2 | 0 |
| PqBiExport | 6 | 26 | 18 | 3 | 0 |
| PqCampaigns | 5 | 26 | 5 | 4 | 0 |
| PqConnectionCheck | 7 | 34 | 10 | 1 | 1 |
| PqContactMoments | 5 | 25 | 18 | 3 | 0 |
| PqContacts | 4 | 19 | 12 | 2 | 0 |
| PqContracts | 8 | 24 | 7 | 2 | 0 |
| PqDashboard | 17 | 32 | 15 | 9 | 1 |
| PqFlows | 2 | 9 | 14 | 6 | 0 |
| PqForecast | 8 | 8 | 29 | 1 | 6 |
| PqJourneys | 5 | 27 | 6 | 7 | 0 |
| PqLeads | 2 | 40 | 22 | 15 | 0 |
| PqLoyalty | 12 | 19 | 7 | 4 | 1 |
| PqModules | 9 | 16 | 2 | 2 | 0 |
| PqMyWork | 7 | 18 | 26 | 17 | 1 |
| PqNewsletterPerformance | 3 | 9 | 8 | 4 | 0 |
| PqNewsletters | 8 | 26 | 6 | 2 | 0 |
| PqOperations | 22 | 36 | 17 | 4 | 5 |
| PqOrganisations | 4 | 26 | 5 | 3 | 0 |
| PqPipeline | 16 | 64 | 42 | 6 | 1 |
| PqPipelines | 5 | 33 | 31 | 10 | 2 |
| PqPointOfSaleAudit | 3 | 12 | 17 | 4 | 1 |
| PqProducts | 4 | 35 | 14 | 3 | 1 |
| PqProspects | 4 | 17 | 41 | 8 | 0 |
| PqQueue | 5 | 39 | 8 | 9 | 0 |
| PqReceipts | 5 | 22 | 6 | 0 | 0 |
| PqReports | 12 | 21 | 34 | 0 | 14 |
| PqRequests | 5 | 26 | 3 | 1 | 0 |
| PqRoadmap | 39 | 118 | 7 | 0 | 0 |
| PqSalesOverview | 17 | 22 | 10 | 4 | 10 |
| PqSearchInsights | 14 | 34 | 15 | 8 | 1 |
| PqServices | 5 | 38 | 2 | 6 | 0 |
| PqSocial | 7 | 31 | 13 | 7 | 0 |
| PqStore | 13 | 33 | 3 | 0 | 0 |
| PqTasks | 8 | 32 | 22 | 11 | 0 |
| PqTemplates | 4 | 37 | 11 | 5 | 0 |
| PqTickets | 4 | 34 | 16 | 4 | 0 |
| PqTillShifts | 5 | 24 | 9 | 3 | 0 |
| PqWalkIn | 5 | 30 | 5 | 4 | 0 |
| PqWeekOverview | 6 | 17 | 1 | 0 | 0 |
| PqZReports | 5 | 25 | 2 | 5 | 0 |

## Detail boards and stored codes (same run, 22:20-23:30Z)
compdiff on PqLead, PqTicket, PqCustomer, PqOrganisation, PqContactPerson and PqProduct. Each URL is resolved by lookup, e.g. `/apps/pipelinq/leads/{object:pipelinq/lead:title=Woonportaal voor huurders}`. PqContract's lookup answers 404: the schema slug is salesContract. Then a scan of every page-board route and the detail pages for text equal to a stored enum code: /tmp scripts, reproducible by walking the text nodes against the enum values of every schema.

Fixed and merged:
- pipelinq#4717 PqLead: expected closing is a long date ("29 december 2026"); a line's discount reads "10%". Prices keep their cents on purpose.
- pipelinq#4719, #4726 ticket.channel: x-enum-labels in the readable-values overlay. The head line reads "Telefoon · ontvangen 2 dec" (was "phone · ..."). The channel is a word in the Tickets list (enumLabel), the queue's second line and the contact-moments list (visit, post -> Letter; the catalogue's "Post" is "Bericht").
- pipelinq#4721 PqTicket: details read "Behandelaar" and "Ontvangen 2 december 2026, 09:24" (new longDateTime cell formatter).
- pipelinq#4722 PqProduct: the side card is "Levering" (key Supply; "Delivery" stays "Verzending" for export and newsletter).
- pipelinq#4723 PqOrganisation: the breadcrumb leads to Organisaties (clients?type=organization), a person's to Inwoners en bedrijven.
- pipelinq#4724, #4727 PqOrganisation: legal form "Vereniging" in the Organisatie card and the KvK card (map onto the schema's labels).
- pipelinq#4725 PqContracts: status pills read Verlengd / Opgezegd / Concept (salesContract.status labels + enumLabel).
- pipelinq#4728 dashboards: Complaints (Operational) and KCC Requests columns use enumLabel. Record lists with {channel} get valueLabels: existing maps keep their words, missing keys are added, no duplicate keys. The per-channel bar's labels gain the missing values.
- pipelinq#4715 + nextcloud-vue#3141 (MERGE PLEASE) PqQueue: list widths 110/170/120/95 and the title wraps. The library fix keeps column widths and the measured actions width on a hidden header row (hideTableHeader). Live with the library fix: Take it on 287px, whole.
- pipelinq#4716 e2e helper: clickHeaderAction waits for the page head (appointment-booking.spec.ts:86 green).
- pipelinq#4729: my own regression from #4710/#4714 (a _columnWidthsNote inside queryPresets, which allow no extra keys) turned simpleContactDashboard's manifest-schema test red. Fixed; full vitest suite 789 files / 5899 tests green.

Open, needs a decision or a build:
- PqLead: head buttons (board: Contact vastleggen / Afsluiten als gewonnen / Afsluiten als verloren; live: Herinnering versturen / Akkoord vastleggen); the client card's contact, phone and e-mail rows; the two-row tab strip; live's extra "Prijs uit" column. "Eerst bellen" is drawn as a quick filter on PqLeads and named in REQ-LSCORE-001; live has the Call-first sort only.
- PqTicket: the board writes how a ticket came in as "telefonisch"; live writes the noun "Telefoon".
- PqCustomer: hermiq summary (not installed here), the health score tile, and the Inwoner card's extra person fields (data).
- PqOrganisation: the type pill shows the legal form on the board ("Vereniging"), "Organisatie" on live.
- PqProduct: "Waarde op deals" reads "—" where the board writes "€ 0"; head pill order.
- PqServices: the board draws "Geboekt op" as one column (type pills plus a matching-resources line); live splits it into two narrow columns.
- PqMyWork: different head buttons and extra filter rows (Prioriteit, Pijplijn).
- Lead source is free text in two languages (telefoon, webformulier, email, Doorverwijzing ...). Labelling it needs new catalogue words: "Tender" is "Betaalwijze" and "Event" is "Gebeurtenis" in the catalogue.
- KCC Requests table: one channel cell still reads "email", although enumLabel and the schema labels are in place. The widget's schema copy probably lacks the labels; not traced.
- e2e contact-moment-draft.spec.ts:131 is flaky on development (1 of 2): the More-menu item detaches while it is clicked.

## After (compdiff run 4, development 60dbb8dc with nextcloud-vue dev.45, same stack, ~23:55Z)
Totals over the 42 page boards: paired -2, flagged -3, missing +1, extra -1. Per board, paired/flagged/missing/extra before -> after:
- PqTickets 4/34/16/4 -> 4/30/16/3
- PqContactMoments 5/25/18/3 -> 5/23/18/3
- PqContacts 4/19/12/2 -> 4/17/12/2
- PqLeads 2/40/22/15 -> 3/40/22/14 (the table now pairs)
- PqContracts 8/24/7/2 -> 8/27/5/1 (the status pills now pair, flagged on house-style colour only)
- PqQueue 5/39/8/9 -> 5/39/8/8
- PqOperations 22/36/17/4 -> 22/42/18/7: six Complaints pills ("In behandeling", "Hoog", "Normaal") now pair with the board by label; before they were raw codes that paired with nothing. Their flags are house-style colour only. The extra rows are e2e residue from tonight's runs.
- PqReceipts, PqTasks, PqTemplates: -1 paired each, from data that tonight's e2e runs added.
The flag counts are dominated by fleet-wide house-style flags (Fira Sans, primary colour, header), so read the per-component reports, not the totals.
