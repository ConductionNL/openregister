# Tasks

Each group is one story under epic ConductionNL/openregister#20942. Order: 1 first (it removes the audit volume while the sweep still runs), then 2 to 5, then the app groups, then 8.

## 1. Calculation reads are not audited (D-6) (ConductionNL/openregister#22324)
- [ ] 1.1 `ReferenceResolver::resolveRelatedObject()` reads with `ObjectFindOptions(audit: false)`
- [ ] 1.2 The lookup branch and `AggregateReferenceResolver` read without audit rows (check that `findAll()` writes none; fix if it does)
- [ ] 1.3 Unit tests: a reference read passes `audit: false`; a user GET still audits

## 2. One classifier and a movable clock (D-1) (ConductionNL/openregister#22325)
- [ ] 2.1 `TemporalCalculations` moves out of `TemporalSweep/` and classifies stamp, temporal (direct and through another calculation), plain, and the step or continuous shape
- [x] 2.2 `CalculationEvaluator` reads the time from an injectable `EvaluationClock` (the `now` operator, the `"now"` argument and the third `new DateTimeImmutable('now')`)
- [ ] 2.3 Unit tests for every row shape in the inventory (stamp, derived, `"now"` string, `{"now": true}`)

## 3. Read-time temporal values (D-2) (ConductionNL/openregister#22328)
- [ ] 3.1 `RenderObject` evaluates the temporal calculations of the schema on every render, in dependency order, over the stored values, without `_extend=calculations`
- [ ] 3.2 Calculations that read `@ref` or `@aggregate` are left as stored
- [ ] 3.3 Unit tests: single read, list page, stored row untouched, reference-reading calculation skipped

## 4. Filter and sort in the query (D-3) (ConductionNL/openregister#22329)
- [ ] 4.1 Translator from the supported expression shapes to a predicate and an ordering on the date property, `:now` bound once per request
- [ ] 4.2 Wire it into the object list query and the facet counts; untranslatable and not materialised gives 400 naming the calculation
- [ ] 4.3 Unit tests per shape, plus the 400

## 5. Moment timers (D-4) (ConductionNL/openregister#22330)
Reworked onto `FlowTimer` after the decision of 31 Dec 2026; the first version (own table) is replaced.
- [x] 5.1 `FlowTimer::PURPOSE_MOMENT`; `FlowTimerMapper::findDueMoments()` and `findMomentsOf()`; `purpose <> 'moment'` on the reads `FlowTimerService` makes; no new table (the first version's migration is removed)
- [x] 5.2 Next-change search (day steps, then bisection; 400-day horizon; re-check at the horizon)
- [x] 5.3 Arm on save for materialised step temporal calculations and for `calculatedChange` rules on temporal fields, as `moment` rows written through the mapper (no ledger, no calendar, no projection); delete on terminal state and on delete
- [x] 5.4 `CalculationMomentWorker` (300 s): `findDueMoments()`, claim with `claimFired()`, re-save as the system under the `scheduled` cause, or dispatch a rule on a field that is not stored; delete the fired row; re-arm
- [x] 5.5 Unit tests: arming writes one `moment` row and no ledger row, claim once, re-save fires the rule once, terminal deletes, the legal sweep and `cancelForSubject` leave moments alone

## 6. DSAR register on moments (OpenRegister's own register) (ConductionNL/openregister#22331)
- [ ] 6.1 `data_subject_request_register.json`: materialise `reminderAt`, `escalationAt`, `breachAt` from the pack at save; `escalationTier` reads them instead of `@ref.pack`
- [ ] 6.2 `daysRemaining` and `isOverdue` read-time only (`materialise: false`); the AVG list filters through the translator
- [ ] 6.3 Unit tests replacing `TemporalCalculationSweepServiceTest::testRecomputeMatrixIncludingBreachStamp` with moment equivalents

## 7. Fleet apps (one story per app, in the app's repo)
- [ ] 7.1 dossiq (ConductionNL/dossiq#11032): `cumulativeAmount`, `currentDag`, `dailyRate`, `plafondBereikt` read-time; `AccruingAmountSettler`, `PayoutStore`, `TermDashboardFigures` evaluate at use; `MilestoneStallTimer` reads the rendered `daysOverdue`; `validityStanding` and `qualificationStanding` stay materialised steps on moments
- [ ] 7.2 humaniq (ConductionNL/humaniq#2154): the `*DaysLeft`, `daysUntilExpiry`, `daysUntilWarning`, `daysUntilStatutoryLapse`, `remainingStatutoryHours` calculations `materialise: false` (their notification rules fire from moments); `statutoryExpiresSoon` stays a materialised step for the menu filter
- [ ] 7.3 learniq (ConductionNL/learniq#4343): continuous countdowns `materialise: false`; `ReportPeriodLocks`, `CourseDayStatus`, `ComplianceRollupService`, `EmployerCertificateFiles`, `EngagementSignalJob` read the rendered value; step flags stay materialised where a list filters on them (`ragStatus`, `certificateStatus`)
- [ ] 7.4 shillinq (ConductionNL/shillinq#5139): `DepreciationCalculator`, `DepreciationRun`, `DisposalJournalEmitter` evaluate book values at the run date instead of reading the stored column; countdowns `materialise: false`
- [ ] 7.5 pipelinq (ConductionNL/pipelinq#6602): `qualificationScore` and `winProbability` read-time; the lead list sort goes through the translator or sorts on `expectedCloseDate`
- [ ] 7.6 stackiq (ConductionNL/stackiq#3693): `daysUntilExpiry` read-time, `expiresWithin90Days` filter through the translator

## 8. Remove the sweep (D-7) (ConductionNL/openregister#22333)
- [ ] 8.1 Delete `TemporalCalculationSweepJob`, `TemporalCalculationSweepService(Interface)` and `TemporalSweep/*` except the page reader and `LifecycleTerminals`; drop the job from `appinfo/info.xml` and the DI wiring
- [ ] 8.2 Repair step: `IJobList::remove()` the job, delete the three `temporal_calculation_sweep_*` app config keys, queue the one-off arming job
- [ ] 8.3 One-off arming job over existing non-terminal objects, paged, no reference reads
- [ ] 8.4 Update the `@spec` and `@e2e exclude` references that name `TemporalCalculationSweepServiceTest`
