# Temporal values without a sweep

## Why

`TemporalCalculationSweepJob` runs every hour. On cloud.conduction.nl (2 cores, measured 30 Dec 2026) one run takes about 20 minutes. It pages through up to 50 × 200 open objects of every schema that has a materialised calculation reading the clock, rebuilds each object's payload through `CalculationPayloadBuilder`, resolves its `caseType`, `statusType` and `result` references one by one through the audited read path, and then rewrites the few objects whose value changed. One run wrote 35,252 audit `read` rows from a single request (09:04 to 09:24), about 380,000 system read rows a day. Cron runs jobs one after another, so 138 other jobs ran more than an hour late.

The sweep exists because a value such as "days open" or "overdue" was stored, and a stored value that depends on the clock is wrong a moment later. Ruben decided (30 Dec 2026) to remove the need for the sweep instead of making it faster:

1. A value that depends on the clock is derived when the object is read, on the server, so the API, exports, reports, flows and the frontend all get the same value.
2. Filtering and sorting on such a value happen in the query (overdue is `deadline < now`, days open is `now - created`), without a stored column.
3. Something that must happen when a moment passes (notify, escalate, stamp a breach) uses a timer armed for that moment, not an hourly scan.
4. A value that is meant to be frozen (a close date, a breach date) is stored once, at the transition that sets it.
5. Reads that a calculation or background job makes for itself are not user-facing reads and are not written to the audit trail.

## What changes

- OpenRegister classifies every declared calculation as **temporal** (it reads `now`, directly or through another calculation), a **stamp** (it keeps its own stored value once set, `coalesce(<itself>, now)`), or neither. A stamp is not temporal, and neither is a calculation that only reads a stamp.
- A temporal calculation is evaluated in the render pipeline on every read, whether it is declared `materialise: true` or not. The value from the clock replaces whatever is stored. A temporal calculation that reads `@ref` or `@aggregate` keeps its stored value, kept current by a moment timer (below), until its schema is changed to read local values only.
- A list filter or sort on a temporal calculation is translated into a predicate on the date property it compares with `now` (`isOverdue=true` becomes `dueDate < :now`, sorting on `daysRemaining` becomes sorting on `dueDate`). A temporal calculation the translator cannot express is filtered on its stored value when it has one and is refused with a 400 naming the calculation when it has none.
- **Moment timers** replace the sweep. When an object is saved, OpenRegister computes, in memory, the next instant at which each materialised step-shaped temporal calculation (a boolean or an enum, such as `isOverdue` or `escalationTier`) changes value, and the next instant at which each `calculatedChange` rule on a temporal field starts to hold. It stores that instant as a `FlowTimer` row with purpose `moment`, one per object and calculation or rule (Ruben, 31 Dec 2026: one timer mechanism for flows and temporal crossings). A moment writes no ledger row, uses no calendar and is never read by the legal timer sweep. A worker every five minutes reads the rows that are due through an index, re-saves the object as the system (so the stored step value and every `calculatedChange` rule behave exactly as after a user edit), or dispatches the rule directly for a field that is not stored, and arms the next moment.
- A stamp is written once on the save that makes its transition. A stamp whose transition is driven by the clock (DSAR `breachedAt`) is written by the re-save that its moment timer makes.
- Reads made to compute a calculation (reference and aggregate lookups), to rematerialise, or to fire a moment are not written to the audit trail as `read` rows.
- `TemporalCalculationSweepJob`, `TemporalCalculationSweepService` and `lib/Service/Calculation/TemporalSweep/*` are removed. A repair step removes the job from the job list and deletes its app config keys (`temporal_calculation_sweep_enabled`, `temporal_calculation_sweep_interval`, `temporal_calculation_sweep_cursor`), and queues a one-off paged job that arms the moments of existing objects. Stored values of temporal calculations are left in place, not dropped: the value from the clock wins in every response, and an app stops writing the column by declaring the calculation `materialise: false`.

## Impact

- OpenRegister: `CalculationEvaluator` (an injectable clock), `TemporalSweep/TemporalCalculations` (classification, moved), `Service/Object/RenderObject` and `VirtualCalculations` (read-time overlay), the object list query builder (filter and sort translation), `FlowTimer` and `FlowTimerMapper` (a `moment` purpose and its reads, no new table), a moment worker, `ReferenceResolver` and `AggregateReferenceResolver` (unaudited reads), a repair step.
- Fleet apps (inventory below): 85 temporal calculations in 8 apps, 71 of them materialised. Apps that read a stored temporal value in PHP (dossiq penalty settlement, shillinq depreciation, learniq report period locks, pipelinq lead service and others) move to the read-time value. Nothing breaks if an app does not change: its stored values stay and are overridden at read time.
- Specs: `computed-fields` (added requirements), `audit-trail-immutable` (added requirement), `dsar-deadline-escalation` (sweep requirements removed, breach requirement modified), `notificatie-engine` (sweep requirement modified).

## Inventory of temporal calculations (30 Dec 2026)

Read from the `main` branch of every fleet app and of OpenRegister, all `lib/Settings/*.json` and `lib/Settings/register.d/*.json` except mock registers. A calculation is listed when its expression reads `now` (the `now` operator or the `"now"` argument of `dateDiff`), or reads another listed calculation of the same schema. "Shape" is continuous when the value changes every day (a count of days, an amount), step when it changes a few times in an object's life (a boolean or an enum).

Classes: **display** (shown only), **filter-sort** (a list filters or sorts on it), **trigger** (a `calculatedChange` notification watches it), **frozen at transition** (a stamp).

Totals: 85 calculations, 71 materialised; 59 display, 8 filter-sort, 14 trigger, 4 frozen at transition; 38 continuous, 41 step, 4 stamps, 2 that only read a stamp.

| App | Schema | Calculation | Stored now | Shape | Class | Who reads it | Target |
|---|---|---|---|---|---|---|---|
| dossiq | case | startDate | yes | stamp | frozen at transition | display | stamped once on the save that makes the transition |
| dossiq | case | deadline | yes | not temporal | display | list filter/sort | derived from the startDate stamp, so not temporal; stays materialised |
| dossiq | case | daysUntilDeadline | no (virtual) | continuous | filter-sort | list filter/sort | read time value; filter and sort translated to the date column |
| dossiq | case | daysOverdue | no (virtual) | step | display | PHP: MilestoneStallTimer | read time value, not materialised; app code reads it at use time |
| dossiq | case | daysSinceActivity | no (virtual) | continuous | display | display | read time value, not materialised |
| dossiq | objectionProceeding | penaltyPayment | no (virtual) | continuous | display | display | read time value, not materialised |
| dossiq | penaltyPaymentCalculation | currentDag | yes | continuous | display | PHP: TermDashboardFigures | read time value, not materialised; app code reads it at use time |
| dossiq | penaltyPaymentCalculation | cumulativeAmount | yes | continuous | display | PHP: AccruingAmountSettler, PayoutStore | read time value, not materialised; app code reads it at use time |
| dossiq | penaltyPaymentCalculation | dailyRate | yes | continuous | display | display | read time value, not materialised |
| dossiq | penaltyPaymentCalculation | plafondBereikt | yes | step | display | display | read time value, not materialised |
| dossiq | interimReport | receivedAt | yes | stamp | frozen at transition | display | stamped once on the save that makes the transition |
| dossiq | supplier | qualificationStanding | yes | step | display | display | read time value, not materialised |
| dossiq | procurementSupplierQualification | validityStanding | yes | step | filter-sort | list filter/sort | materialised step kept exact by a moment timer |
| humaniq | PersonnelDocument | daysUntilExpiry | yes | continuous | trigger | notification: document expired | read time value; moment timer at the crossing dispatches the rule |
| humaniq | PersonnelDocument | daysUntilWarning | yes | step | trigger | notification: expiring-soon | read time value; moment timer at the crossing dispatches the rule |
| humaniq | LeaveBalance | remainingStatutoryHours | yes | continuous | display | display | read time value, not materialised |
| humaniq | LeaveBalance | daysUntilStatutoryLapse | yes | continuous | trigger | notification: lapses-soon | read time value; moment timer at the crossing dispatches the rule |
| humaniq | LeaveBalance | statutoryExpiresSoon | yes | step | filter-sort | list filter/sort | materialised step kept exact by a moment timer |
| humaniq | SickLeaveCase | probleemanalyseDaysLeft | yes | continuous | trigger | notification: due-soon, overdue | read time value; moment timer at the crossing dispatches the rule |
| humaniq | SickLeaveCase | planVanAanpakDaysLeft | yes | continuous | trigger | notification: due-soon, overdue | read time value; moment timer at the crossing dispatches the rule |
| humaniq | SickLeaveCase | uwv42WeekMeldingDaysLeft | yes | continuous | trigger | notification: due-soon, overdue | read time value; moment timer at the crossing dispatches the rule |
| humaniq | SickLeaveCase | eerstejaarsevaluatieDaysLeft | yes | continuous | trigger | notification: due-soon, overdue | read time value; moment timer at the crossing dispatches the rule |
| learniq | Credential | daysUntilExpiry | yes | continuous | trigger | notification: expiring in 90/60/30 days | read time value; moment timer at the crossing dispatches the rule |
| learniq | Credential | expiryStatus | yes | step | display | PHP: EmployerCertificateFiles | read time value, not materialised; app code reads it at use time |
| learniq | Credential | isExpiringIn90Days | yes | step | display | display | read time value, not materialised |
| learniq | Credential | isExpiringIn30Days | yes | step | display | display | read time value, not materialised |
| learniq | Credential | isExpired | yes | step | display | PHP: ComplianceRollupService | read time value, not materialised; app code reads it at use time |
| learniq | Credential | weeksUntilExpiry | yes | continuous | display | display | read time value, not materialised |
| learniq | Credential | expiryLabel | yes | step | display | display | read time value, not materialised |
| learniq | Enrolment | isOverdue | yes | step | display | display | read time value, not materialised |
| learniq | Enrolment | daysRemaining | yes | continuous | display | display | read time value, not materialised |
| learniq | Enrolment | ragStatus | yes | step | filter-sort | list filter/sort | materialised step kept exact by a moment timer |
| learniq | Enrolment | certificateDaysLeft | yes | continuous | display | display | read time value, not materialised |
| learniq | Enrolment | certificateStatus | yes | step | filter-sort | list filter/sort | materialised step kept exact by a moment timer |
| learniq | Session | isPast | yes | step | display | PHP: CourseDayStatus | read time value, not materialised; app code reads it at use time |
| learniq | Assignment | isOverdue | yes | step | display | display | read time value, not materialised |
| learniq | Assessment | isAvailable | no (virtual) | step | display | display | read time value, not materialised |
| learniq | ReportPeriod | isLocked | yes | step | display | PHP: ReportPeriodLocks | read time value, not materialised; app code reads it at use time |
| learniq | LearningPlan | nextReviewDue | yes | step | trigger | notification: quarterly review | materialised step; moment timer re-saves at the crossing, the save fires the rule |
| learniq | LearningPlan | daysUntilSixWeekDeadline | yes | continuous | display | display | read time value, not materialised |
| learniq | LearningPlan | isOverdueForActivation | yes | step | display | display | read time value, not materialised |
| learniq | LearningPlan | sixWeekDeadlineApproaching | yes | step | trigger | notification: six-week deadline | materialised step; moment timer re-saves at the crossing, the save fires the rule |
| learniq | GroupPlan | periodEndDue | no (virtual) | step | trigger | notification: period end | materialised step; moment timer re-saves at the crossing, the save fires the rule |
| learniq | TlvApplication | daysUntilValidUntil | yes | continuous | display | display | read time value, not materialised |
| learniq | TlvApplication | tlvExpiringSoon | yes | step | trigger | notification: TLV expiring | materialised step; moment timer re-saves at the crossing, the save fires the rule |
| learniq | AttendanceFlag | daysSinceFlag | yes | continuous | display | display | read time value, not materialised |
| learniq | EngagementScore | recencyDays | yes | continuous | display | PHP: EngagementSignalJob | read time value, not materialised; app code reads it at use time |
| learniq | ConferenceRound | isBookingClosed | yes | step | display | display | read time value, not materialised |
| learniq | LearningRecordShare | isExpired | yes | step | display | PHP: ComplianceRollupService | read time value, not materialised; app code reads it at use time |
| learniq | AccessibilityStatement | reviewOverdue | yes | step | trigger | notification: review overdue | materialised step; moment timer re-saves at the crossing, the save fires the rule |
| learniq | SchoolAdvies | daysUntilVoorlopigDeadline | yes | continuous | display | display | read time value, not materialised |
| learniq | SchoolAdvies | isVoorlopigOverdue | yes | step | display | display | read time value, not materialised |
| learniq | SchoolAdvies | daysUntilDefinitiefDeadline | yes | continuous | display | display | read time value, not materialised |
| learniq | SchoolAdvies | isDefinitiefOverdue | yes | step | display | display | read time value, not materialised |
| pipelinq | lead | daysSinceActivity | no (virtual) | continuous | display | display | read time value, not materialised |
| pipelinq | lead | daysInStage | no (virtual) | continuous | display | PHP: LeadService | read time value, not materialised; app code reads it at use time |
| pipelinq | lead | winProbability | no (virtual) | continuous | display | PHP: LeadService | read time value, not materialised; app code reads it at use time |
| pipelinq | lead | qualificationScore | yes | continuous | filter-sort | list filter/sort | read time value; filter and sort translated to the date column |
| shillinq | DepositPayment | isOverdue | no (virtual) | step | display | PHP: DunningRunService | read time value, not materialised; app code reads it at use time |
| shillinq | ARInvoice | isOverdue | no (virtual) | step | display | PHP: DunningRunService | read time value, not materialised; app code reads it at use time |
| shillinq | RepaymentInstallment | isOverdue | yes | step | display | PHP: DunningRunService | read time value, not materialised; app code reads it at use time |
| shillinq | FixedAsset | yearsElapsed | no (virtual) | continuous | display | PHP: DepreciationCalculator | read time value, not materialised; app code reads it at use time |
| shillinq | SBRDocumentType | daysUntilFilingDeadline | yes | continuous | display | display | read time value, not materialised |
| shillinq | SBRDocumentType | deadlineApproaching | yes | step | display | display | read time value, not materialised |
| shillinq | SubsidieVerantwoording | daysSinceAward | yes | continuous | display | display | read time value, not materialised |
| shillinq | SubsidieVerantwoording | isOverdue | yes | step | display | PHP: DunningRunService | read time value, not materialised; app code reads it at use time |
| shillinq | RecurringInvoiceProfile | isDue | no (virtual) | step | display | display | read time value, not materialised |
| shillinq | RecurringInvoiceProfile | isEndingSoon | yes | step | display | display | read time value, not materialised |
| shillinq | ARInvoice | isOverdue | no (virtual) | step | display | PHP: DunningRunService | read time value, not materialised; app code reads it at use time |
| shillinq | BankConnection | consentRemainingDays | yes | continuous | display | display | read time value, not materialised |
| shillinq | RetentionRule | daysUntilRetention | yes | continuous | display | display | read time value, not materialised |
| shillinq | kernGegevensConfig | denominatorStaleWarning | yes | step | display | display | read time value, not materialised |
| shillinq | FixedAsset | monthlyDepreciation | yes | continuous | display | PHP: DepreciationRun | read time value, not materialised; app code reads it at use time |
| shillinq | FixedAsset | currentBookValue | yes | continuous | display | PHP: DepreciationCalculator, DepreciationRun | read time value, not materialised; app code reads it at use time |
| shillinq | FixedAsset | commercialBookValue | yes | continuous | display | PHP: DepreciationCalculator | read time value, not materialised; app code reads it at use time |
| shillinq | FixedAsset | fiscalBookValue | yes | continuous | display | PHP: DepreciationCalculator | read time value, not materialised; app code reads it at use time |
| shillinq | RateSchedule | isCurrentlyEffective | yes | step | display | display | read time value, not materialised |
| stackiq | complianceDocument | daysUntilExpiry | yes | continuous | display | display | read time value, not materialised |
| stackiq | complianceDocument | expiresWithin90Days | yes | step | filter-sort | list filter/sort | materialised step kept exact by a moment timer |
| openregister | dataSubjectRequest | closedAt | yes | stamp | frozen at transition | display | stamped once on the save that makes the transition |
| openregister | dataSubjectRequest | retainUntil | yes | not temporal | display | PHP: DsarRetentionSweep | derived from the closedAt stamp, so not temporal; stays materialised |
| openregister | dataSubjectRequest | daysRemaining | yes | continuous | display | display | read time value, not materialised |
| openregister | dataSubjectRequest | isOverdue | yes | step | filter-sort | list filter/sort | materialised step kept exact by a moment timer |
| openregister | dataSubjectRequest | escalationTier | yes | step | trigger | notification: DSAR reminder/escalation/breach; list filter/sort | materialised step; moment timer re-saves at the crossing, the save fires the rule |
| openregister | dataSubjectRequest | breachedAt | yes | stamp | frozen at transition | display | stamped once on the save that makes the transition ; the breach transition is time driven, so a moment timer re-saves the case |
