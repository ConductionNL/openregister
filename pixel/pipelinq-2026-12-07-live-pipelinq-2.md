# pipelinq pixel pass, live-pipelinq-2, 2026-12-07

compdiff (design-system main efa639b, the 42 Pq page boards rebuilt locally with build.py --only) against pipelinq development ef5be194-era builds + OpenRegister main 04705e1d on NC 34 + PostgreSQL 16, php -S, zuiddrecht set + ci-seed, menu_structure simple, user daan.verbeek, 1440px, nl. Recipe as pixel/pipelinq-2026-11-30-live-pipelinq-1.md. The sweep ran at ~03:20Z, before the fixes below; the many "missing" on PqReports, PqProspects, PqPipeline(s) are mostly side-state panels and dialogs drawn far down the boards.

## Merged this run
- nextcloud-vue#3164, #3165 + pipelinq#4749: My work Priority/Pipeline behind one Filters (N) button (PqMyWork).
- pipelinq#4748: BI export Last run whole; Newsletters Sent or scheduled as the board's short moment, head whole.
- pipelinq#4751: lead source in words on the lead page (leadSource formatter).
- pipelinq#4757: PqForecast trend card and column words as the board.
- nextcloud-vue#3175: float:false dashboards pack (KCC dashboard bands of 106px and 187px gone).
- nextcloud-vue#3176: stacked bar merges groups with the same label (Telefoon once).
- nextcloud-vue#3179: start-card search glyph visible again (Contact starten).
- nextcloud-vue#3181: an empty board actions bar is not drawn (PqWalkIn band -32px).
- pipelinq#4761: Zuiddrecht walk-in visitors carry their queue numbers.
- Closed pipelinq#4746 (duplicate of live-pipelinq-1's #4743).
nextcloud-vue #3175 #3176 #3179 #3181 reach pipelinq with the next @dev bump (no pipelinq change needed).

## Open, needs a build change (no spec change exists)
- PqForecast "Momentopnamen vergelijken" (compare two weekly snapshots).
- PqCustomer "Gezondheid" tile (client-management Client Health Scoring, unbuilt).
- PqWalkIn "Nu aan de beurt" and "Gemiddelde wachttijd" tiles (no source), number pills styled as the board, rows ordered called first.
- PqReports: the board's dashed report panels (KCC-rapport voor publicatie, Onderwerpen, Meest bekeken producten, Contactcentrum vandaag) above the catalogue; live draws the catalogue only. Design question first.

## Sweep (paired / flagged / missing on live / extra on live)
| board | paired | flagged | missing | extra |
|---|---|---|---|---|
| PqAdvancedHub | 14 | 14 | 0 | 0 |
| PqAppointments | 4 | 4 | 0 | 0 |
| PqBiExport | 6 | 6 | 7 | 0 |
| PqCampaigns | 5 | 5 | 0 | 0 |
| PqConnectionCheck | 7 | 7 | 3 | 1 |
| PqContactMoments | 5 | 5 | 5 | 0 |
| PqContacts | 4 | 4 | 2 | 1 |
| PqContracts | 8 | 8 | 0 | 0 |
| PqDashboard | 17 | 17 | 5 | 0 |
| PqFlows | 2 | 2 | 2 | 2 |
| PqForecast | 8 | 5 | 13 | 1 |
| PqJourneys | 5 | 5 | 0 | 0 |
| PqLeads | 3 | 3 | 8 | 1 |
| PqLoyalty | 12 | 12 | 4 | 1 |
| PqModules | 9 | 9 | 0 | 0 |
| PqMyWork | 5 | 5 | 7 | 1 |
| PqNewsletterPerformance | 3 | 3 | 5 | 1 |
| PqNewsletters | 8 | 8 | 0 | 0 |
| PqOperations | 22 | 22 | 5 | 1 |
| PqOrganisations | 4 | 4 | 0 | 0 |
| PqPipeline | 16 | 16 | 12 | 0 |
| PqPipelines | 6 | 6 | 12 | 3 |
| PqPointOfSaleAudit | 3 | 3 | 7 | 1 |
| PqProducts | 4 | 4 | 5 | 0 |
| PqProspects | 4 | 4 | 19 | 3 |
| PqQueue | 5 | 5 | 2 | 1 |
| PqReceipts | 5 | 5 | 0 | 0 |
| PqReports | 12 | 12 | 20 | 0 |
| PqRequests | 5 | 5 | 0 | 0 |
| PqRoadmap | 39 | 39 | 2 | 0 |
| PqSalesOverview | 17 | 17 | 6 | 1 |
| PqSearchInsights | 14 | 14 | 7 | 2 |
| PqServices | 5 | 5 | 0 | 0 |
| PqSocial | 7 | 7 | 3 | 1 |
| PqStore | 13 | 13 | 0 | 0 |
| PqTasks | 8 | 8 | 5 | 1 |
| PqTemplates | 4 | 4 | 4 | 1 |
| PqTickets | 4 | 4 | 3 | 0 |
| PqTillShifts | 5 | 5 | 2 | 0 |
| PqWalkIn | 5 | 5 | 1 | 0 |
| PqWeekOverview | 6 | 6 | 0 | 0 |
| PqZReports | 5 | 5 | 0 | 0 |
