# pipelinq app lane log
- 2026-12-05T11:38:48Z PHASE 1 BUILD (scope: every open change of pipelinq; client-messages-in-the-customer-portal leased by helper-pipelinq-1, skipped)
- 2026-12-05T11:38:48Z START specify-capability-rows (27.1 portal-sign) branch app-lane/pipelinq/specify-capability-rows
- 2026-12-05T11:54:48Z MERGED specify-capability-rows build: pipelinq#4637 (c70171ef) portal-sign: Send for signing (filinq DocumentSigningRequestedEvent) + SigningConcludedEvent listener, salesQuote 1.6.0. 27.1 stays open for the live check (TESTING).
- 2026-12-05T11:54:48Z BUILD other changes: kvk-sanne compdiff, marketing-articles 4.2, website-forms 2.3/4.2b, platform-accessibility 2.1 have no code left (blocked outside the sandbox, NOTE in COORDINATOR-QUEUE); client-messages leased by helper-pipelinq-1.
- 2026-12-05T11:54:48Z PHASE 2 BOARD COMPARISON
- 2026-12-05T12:09:45Z BOARD COMPARISON done: lead page header at 1440x900 unchanged against zuidwaard/PqLead (Laten ondertekenen sits under Meer); no board draws the signing dialog. Live fix merged pipelinq#4639 (befa115b).
- 2026-12-05T12:09:45Z PHASE 3 TESTING
