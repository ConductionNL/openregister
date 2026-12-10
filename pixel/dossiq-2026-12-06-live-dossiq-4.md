# dossiq pixel pass (first measurement), live-dossiq-4, 2026-12-06T23:27:15Z

compdiff (design-system main efa639b, the 13 Dq boards below rebuilt locally with build.py --only: all 13 flattened boards in main were stale) against dossiq development dd45a3c8 + OpenRegister main 3527ec10 on NC 34.0.6 + PostgreSQL 16, php -S, zuiddrecht example set, user pieter (Pieter Jansen, the boards' header), lang nl, 1440px, --ds zuiddrecht, --skip-first-run dossiq. No house style (thematiq not installed): every paired component flags colour/font, read those as fleet noise.

## Recipe notes
- occ config:app:set dossiq menu_structure --value=simple first. ci-seed sets full: then /cases shows a 300px case-type list beside the table and 13 columns crushed to one character each; with simple, DqCases pairs closely (table crop mismatch 7.5%, colour-only flags).
- The zuiddrecht set does not install with portaliq and decidiq enabled: portaliq's fragment changes a portal slug 'zuiddrecht' nothing creates (that portal is OUT per PORTAL SCOPE), and decidiq's fragment looks up case MZ-ZDR-2026-0412 that only portaliq's fragment makes. Installed here with portaliq disabled and decidiq disabled during the install. Needs opencatalogi enabled (dossiq's woo besluit looks up a publication).
- Next run: --exempt 'banner|side-states' (many 'missing' are the boards' side-state panels: lege stand, Niet aangemaakt, Hersteld) and a controller/beheerder user for DqProcessAnalysis, DqLeadTime, DqDeadlines, DqReports.

## Per board (paired / board components, missing on live)
- DqCases 5/25, 11 missing (Weergaven, Nog 18 filters, zaaktype columns and side-state sheets below the list). Status pill 'In behandeling' and 'Behandelaar' head clip at their column edge (board wraps the pill).
- DqDashboard 17/35, 10; DqMyWork 14/25, 7; DqCaseTypes 4/15, 6 (state cards); DqContacts 4/7, 2 ('Filteren op relatie' card); DqOrganisations 4/4, 0; DqReports 8/20, 5; DqCloseDay 7/7, 0; DqLeadTime 5/24, 13; DqProcessAnalysis 1/28, 15; DqFeatures 6/6, 0; DqDeadlines 6/29, 14; DqMarketplace 7/10, 0.
- APP RED (not fixed, product call on the empty state): DqProcessAnalysis as pieter draws only its title and toolbar, nothing else: /api/reports/process-mining and /api/complaints/patterns answer 403 (controller/beheerder only) and the page shows no sentence saying so. The board draws Pieter seeing the report.
