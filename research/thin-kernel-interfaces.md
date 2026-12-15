
## Next family: lib/Db/FlowRunMapperInterface.php (cb-8, 2026-12-15T10:43:33Z, plan only)
Code lines 47 (34 methods), 72 files reference it. Not touched by #16001 (AuditTrailMapperInterface is). Proposed role interfaces (each <=15 code lines, FlowRunMapperInterface extends all, container unchanged), callers from a grep of `->method(` in referencing files:
- FlowRunWriter: update, insert, delete, insertOrUpdate (FlowRunAdvancer, FlowRunSeeds, FlowConsentParking, FlowRunSubjectRecorder, FlowRunMigrationService, Repair/*).
- FlowRunLookup: findByUuid, lockByUuid, findByUuidVisibleTo, findSuspendedByCorrelationKey, findSuspendedBySubject, touch (FlowRunSignalService, FlowTaskBridge, OrganisationHaltCheck, FlowRunGuard, FlowMcpToolProvider).
- FlowRunWorkQueue: findDue, findStale, findAbandonedSignals, findAwaitingConsent, findQueued, expireQueuedBefore, pruneBefore (only BackgroundJob/FlowRunWorker + FlowConsentParking).
- FlowRunRetention: deleteTerminalOlderThan, deleteTerminalOlderThanExcluding, deleteByFlow (FlowRunRetentionJob).
- FlowRunListing: findAllRuns, outcomeOf, findActive, countActive, findCompletedForSubject, countCompletedForSubject, hasActiveRun, countRunsForFlow (FlowRunController, FlowRunMigrationService, PurgePhantomMigratedFlows).
- FlowRunActivity: summarizeByFlow, countSinceByFlow, latestRunsByFlow, countByStatusInWindow, completedRunStartsInWindow, pinUnversionedActive (FlowRunSummaryReader, BackfillFlowVersions; three have no caller outside the mapper).
Easiest first PR: FlowRunWorkQueue + FlowRunRetention (two consumers). Check the fleet (tools/sig/fleet_surface.py) for FlowRunMapperInterface type-hints first; place the thin ones where ComponentDefinitionTest maps them with the mapper (lib/Db).
