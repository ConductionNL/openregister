# shillinq maintainability floor worklist (rc-3, 2026-12-18)

PHP interfacing: 30376 of 150049 unit lines sit in units with 3+ parameters (0.202; five stars need <= 0.154). About 7268 lines must leave that bucket (parameter object / DTO, or split the unit under 3 params). Measure: python3 hydra-gates/scripts/lib/floor_check.py against-floor <shillinq clone> (needs lizard==1.24.3). Floor now: unit_interfacing 2.77, measured 2.61; component_independence 5.50 vs 4.96 is the estimator (.github#1116), not code.

Files by unit lines in 3+ param units (top 40):
- 422 lib/Service/InventoryMobileScannerService.php
- 421 lib/Service/DunningRunService.php
- 263 lib/Service/Bank/ManualMatchService.php
- 261 lib/Service/VATReturnService.php
- 259 lib/Repair/InitializeSettings.php
- 200 lib/Service/SlotService.php
- 191 lib/Service/Webshop/WebshopOrderInvoicer.php
- 188 lib/Service/PurchaseOrderService.php
- 179 lib/Service/BookingNotificationService.php
- 176 lib/Service/PaymentReconciliationService.php
- 170 lib/Integration/PaymentRequestLeafProvider.php
- 168 lib/Service/InvoiceGenerationService.php
- 158 lib/Repair/RetireCostProjectStep.php
- 157 lib/BackgroundJob/FxRateImportJob.php
- 156 lib/Repair/FoldExpensesAndHoursIntoProject.php
- 156 lib/Reporting/StatementCalculator.php
- 151 lib/Service/ReorderProposalService.php
- 148 lib/Service/IntercompanyMatchingService.php
- 145 lib/BackgroundJob/PipelinqTimelineRetryJob.php
- 145 lib/Service/WithdrawalService.php
- 140 lib/Repair/InitializeBbvAdministration.php
- 137 lib/Lifecycle/Action/MaterialiseGlTransactionAction.php
- 136 lib/Service/Booking/ConfirmationTokenService.php
- 136 lib/Service/SettingsService.php
- 135 lib/Reporting/Schedule/ReportScheduleService.php
- 133 lib/Service/SupplierInvoiceService.php
- 132 lib/Service/ConsolidationRunService.php
- 128 lib/Reporting/ReportGenerationService.php
- 128 lib/Service/ViesService.php
- 126 lib/PaymentPlan/PaymentPlanService.php
- 126 lib/Repair/UnifyAnalyticalDimensions.php
- 126 lib/Service/PeriodCloseService.php
- 126 lib/Service/SoftCloseExecutor.php
- 125 lib/Repair/StampJournalTypeOnGlTransactions.php
- 122 lib/Service/CrossSubsidyDetector.php
- 122 lib/Service/FluxService.php
- 121 lib/Budget/BudgetEditingService.php
- 121 lib/Service/LeaseReassessmentService.php
- 119 lib/Service/Cbcr/CbcXmlDocument.php
- 119 lib/Service/PayrollService.php

Largest single units with 3+ params (top 40: nloc params file:line unit):
- 106 6 lib/Service/InventoryMobileScannerService.php:709 InventoryMobileScannerService::applyMutation
- 90 3 lib/Reporting/CashFlowCalculator.php:155 CashFlowCalculator::between
- 86 4 lib/Service/DunningRunService.php:1029 DunningRunService::transferToIncasso
- 86 7 lib/Service/InventoryMobileScannerService.php:305 InventoryMobileScannerService::processOperation
- 73 3 lib/Service/VATReturnService.php:439 VATReturnService::scanRubrieken
- 72 3 lib/Service/Cbcr/GirXmlBuilder.php:396 GirXmlBuilder::overallComputation
- 69 6 lib/Service/ContributionRaiseService.php:189 ContributionRaiseService::raiseOne
- 57 3 lib/Lifecycle/Action/MaterialiseGlTransactionAction.php:1174 MaterialiseGlTransactionAction::write
- 56 5 lib/Service/DunningRunService.php:708 DunningRunService::materialiseWriteOffGl
- 56 3 lib/Service/InvoiceGenerationService.php:766 InvoiceGenerationService::hourRate
- 54 5 lib/BackgroundJob/PipelinqTimelineRetryJob.php:333 PipelinqTimelineRetryJob::handleFailure
- 54 6 lib/Service/ContributionInvoiceBuilder.php:409 ContributionInvoiceBuilder::buildInvoice
- 54 3 lib/Service/PublicSector/CommercialActivityCostScan.php:113 CommercialActivityCostScan::signals
- 53 4 lib/Reporting/Generator/AnnualAccountsReportGenerator.php:278 AnnualAccountsReportGenerator::buildCashFlow
- 53 4 lib/Service/PensionValuationPostingService.php:220 PensionValuationPostingService::post
- 52 6 lib/BackgroundJob/FxRateImportJob.php:331 FxRateImportJob::upsertRate
- 52 4 lib/PaymentRun/PaymentBlockService.php:95 PaymentBlockService::setBlock
- 52 4 lib/Service/LeaseReassessmentService.php:522 LeaseReassessmentService::save
- 51 3 lib/Repair/InitializeBbvAdministration.php:297 InitializeBbvAdministration::ensureReserveTaskField
- 51 5 lib/Service/VATReturnService.php:135 VATReturnService::createReturn
- 50 5 lib/Repair/RematerialiseConvertedCalculations.php:264 RematerialiseConvertedCalculations::resaveSchema
- 50 9 lib/Service/FluxService.php:685 FluxService::persistRun
- 50 3 lib/Service/PublicSector/ActivityCostPriceCalculation.php:179 ActivityCostPriceCalculation::ledgerLines
- 49 3 lib/Repair/InitializeBbvAdministration.php:233 InitializeBbvAdministration::ensureAlgemeneReserve
- 49 4 lib/Service/DualGaapDerivationService.php:300 DualGaapDerivationService::write
- 49 3 lib/Service/Ledger/OpenItemClearingService.php:200 OpenItemClearingService::clear
- 49 3 lib/Service/ReorderProposalService.php:219 ReorderProposalService::raiseProposal
- 48 4 lib/Service/ObjectRequestInvoiceService.php:159 ObjectRequestInvoiceService::buildInvoice
- 48 3 lib/Service/PublicSector/EuDeclarationBuilder.php:99 EuDeclarationBuilder::propose
- 48 10 lib/Service/Treasury/FxRevaluationService.php:400 FxRevaluationService::persistRevaluationPosting
- 47 3 lib/Service/SoftCloseExecutor.php:803 SoftCloseExecutor::markSoftClosed
- 47 3 lib/Service/TrialBalanceService.php:115 TrialBalanceService::compute
- 46 4 lib/PaymentPlan/PaymentPlanAllocator.php:89 PaymentPlanAllocator::allocate
- 46 10 lib/Service/BIKStaffelCalculator.php:559 BIKStaffelCalculator::compose
- 46 3 lib/Service/Billing/ProjectBillableHours.php:173 ProjectBillableHours::row
- 45 7 lib/Repair/FoldIntoOrder.php:230 FoldIntoOrder::foldRows
- 45 4 lib/Reporting/Schedule/ReportScheduleService.php:158 ReportScheduleService::update
- 45 4 lib/Reporting/Schedule/ReportScheduleService.php:224 ReportScheduleService::validated
- 45 3 lib/Service/WithdrawalService.php:422 WithdrawalService::isWithdrawable
- 44 7 lib/BackgroundJob/LotExpiryAlertJob.php:285 LotExpiryAlertJob::ensureAlert

## jc-3 2026-12-18T11:08:31Z (shillinq PR from feature/fix-main-green-shillinq-20261218-11)
InventoryMobileScannerService done with a ScannerBatchScope value object (processOperation/applyMutation/... now 2 params): interfacing 2.61 -> 2.63 (floor 2.77). Pattern for the next ones: one readonly scope/context object per service run (object service, register, tenant, user, timestamp), and an array{...} shape for the one remaining argument. Next: DunningRunService (421 lines, transferToIncasso 4 params, materialiseWriteOffGl 5), ManualMatchService, VATReturnService (scanRubrieken, createReturn 5).

## jc-8 2026-12-18T11:51:12Z (pushed onto shillinq#4030, branch feature/fix-main-green-shillinq-20261218-11, head after merge of jc-3's fee32f1a)
Parameter objects (array shapes) for the private 3+ parameter units of InitializeSettings, PaymentReconciliationService, SlotService, RetireCostProjectStep, FoldExpensesAndHoursIntoProject (index resolvers), VATReturnService (period spec, scan window), FxRateImportJob, ReorderProposalService, DunningRunService (write-off helpers), PaymentRequestLeafProvider (host + ask), BookingNotificationService. Local floor_check against-floor: unit_interfacing 2.63 -> 2.75 (floor 2.77); about 300-400 more unit lines out of the 3+ bucket closes it. Local gate-122 ratchet vs origin/main: 0 findings; full PHPUnit unit suite green before the last ratchet trims, touched-class tests green after; phpcs/phpmd/psalm clean on touched files.
Trap: gate-122 flags any touched unit already over 15 NLOC whose NLOC grows by even 1 (a destructuring line counts), and McCabe counts a named argument called match. Inline the array reads instead of destructuring, keep call sites as short as before.
Next candidates (private, 3+ params): InvoiceGenerationService (hourRate 56, rateMeterReading 35, loadExpenses, loadMeterReadings, findScoped), WebshopOrderInvoicer::createCustomer, ManualMatchService (invoiceRemainder, invoiceMatchExtra, writeConfirmedMatch, readInvoices), MaterialiseGlTransactionAction::write, InitializeBbvAdministration ensure*.
- 2026-12-18T11:55:13Z jc-8 second pass on #4030 (head a111bed9): InvoiceGenerationService key/context/scope arrays. floor_check against-floor: unit_interfacing 2.76 vs 2.77 floor, now within the 0.01 tolerance (no longer in the FAIL line); only component_independence 5.50->4.96 (.github#1116, estimator) remains. gate-122 ratchet vs origin/main: 0 findings on 121 changed units. Touched-class unit tests green; phpcs/phpmd/psalm clean on touched files.
