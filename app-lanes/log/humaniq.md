# humaniq app lane
- 2026-12-05T08:51:47Z run 1 start. Scope: every open change of humaniq development @ a705ed8: education-staff-deployment-and-count (3.1-3.3 open), filings-pension-upa-message (2.1, 2.3, 2.4, 3.1 open), example-set-zuidwaard (all tasks ticked).
- 2026-12-05T08:51:47Z BUILD: nothing buildable. education-staff-deployment-and-count 3.1-3.3 wait on the IPTO file specification from DUO/OCW (not public); filings-pension-upa-message 2.1/2.3/2.4/3.1 wait on SIVI's UPA XSD and APG's ABP delivery format (third-party, licensed). Blocking lines already under each task; BLOCKED notes queued.
PHASE 1 BUILD
- 2026-12-05T09:00:25Z stack up: NC34 + PG16.16 (embedded, :55432), OpenRegister main f6ad5171, humaniq development a705ed8, php -S :8080.
- 2026-12-05T09:01:44Z BOARD COMPARISON: design-system main 98b48b4 has no board for the screens these changes touched (TaakbeleidScholen, Taakbeleid, DeploymentPlans, DeploymentPlanDetail, PensionSchemes, PensionSchemeDetail); HuTaxReturns only shows the pension-filings tab of an earlier change. Rendered all live at 1440: load with seed data (2 plans, 4 units, 2 schemes), no console errors. Nothing to fix.
PHASE 2 BOARD COMPARISON
