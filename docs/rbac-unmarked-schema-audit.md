# RBAC audit: schemas that declare no authorization

Task 1 of `openspec/changes/archive/2026-12-11-rbac-default-authenticated`. Before the
absent-authorization default can flip from public to authenticated, every
unmarked schema needs a stated intent — **by name, not by count**, because a
count cannot be reviewed and the review is the whole point.

**Surveyed 2026-08-15.** Re-run this survey at review time rather than quoting
it; the denominator moves as apps ship schemas, and a stale denominator makes
an audit read as complete when it is not.

## Re-run 2026-11-29 on every app's `development` head (current)

Re-run with `docs/scripts/rbac-public-endpoint-survey.py <workspace>` over a
sparse checkout of `lib/` per app, every app read from `origin/development`
(openregister from `origin/main`, abdb1d7d8). The fleet renamed most apps
since August; the old name is given where it differs.

| app (was) | ref | marked | UNMARKED |
| --- | --- | --- | --- |
| dossiq (procest) | a4fe519 | 1 | **144** |
| learniq (scholiq) | 1a89622 | 170 | **10** |
| integriq (openconnector) | 37e5f14 | 9 | **48** |
| humaniq | a841a63 | 64 | **39** |
| openregister | abdb1d7 | 20 | **33** |
| pipelinq | 4d37df1 | 1 | **25** |
| larpinq (larpingapp) | 41e427a | 1 | **9** |
| launchpad | a9a7d5f | 0 | **5** |
| shillinq | 94cdfc3 | 108 | **4** |
| stackiq (softwarecatalog) | 406b7de | 28 | **2** |
| decidiq (decidesk) | 87439c6 | 39 | 0 |
| filinq (docudesk) | eab4c05 | 82 | 0 |
| hermiq | 8626e71 | 51 | 0 |
| portaliq | 08f1b7e | 65 | 0 |
| planninq | a3d9cac | 23 | 0 |
| buildiq (openbuild) | f392858 | 6 | 0 |
| opencatalogi | 130f215 | 6 | 0 |
| petstore | cfc5899 | 3 | 0 |
| nextcloud-app-template | d42dfce | 1 | 0 |
| keepiq (doriath) · thematiq · versioniq | 6e0b2b7 · 3272384 · 0a63be4 | 0 | 0 |
| **total** | | **678** | **319** |

**319 of 997 declared schemas (32%) are governed by no authorization block**,
neither their own nor their register's, down from 504 of 571 (88%). shillinq,
hermiq, portaliq, filinq and planninq marked their schemas since August;
decidiq and most of learniq are covered by a register-level block; dossiq grew
to 144 unmarked.

**A third way the survey goes wrong, found in this re-run:** apps now ship a
generated `*_mock_register.json` beside their own register, and it repeats the
schemas WITHOUT their authorization blocks. Read in glob order into a
name-keyed map, `decidiq_mock_register.json` overwrote `decidesk_register.json`
and reported decidiq's marked `Decision` as unmarked. The script now reads the
app's own register first and never lets a mock or example register overwrite
a schema it already declared.

**A fourth way, also found in this re-run: the cascade is schema -> register ->
default.** A schema without a block of its own is governed by its register's
block. The first pass of this re-run counted only the schema's own block and
reported decidiq's eight ORI schemas as unmarked, while the `decidiq` register
declares `read: ["authenticated", "public"]`. Confirmed live (NC 34, MariaDB):
an anonymous `GET /apps/decidiq/api/ori/v1/memberships` lists an org-less
membership on main AND under the flip, because the register's rule decides.
The script now counts a schema as marked when a register in the same file that
lists it declares authorization.

### The public-endpoint instrument, re-run

**19 unmarked schemas across 6 apps are named in a `#[PublicPage]` controller**
(26 before the register cascade was counted; decidiq's row is kept below
because it is the case that taught it).
Each was read at its call site.

| app | schema | what the public endpoint does with it | intent |
| --- | --- | --- | --- |
| decidiq | `Person` `Membership` `GovernanceBody` `Meeting` `AgendaItem` `VotingRound` `Vote` `Minutes` | `OriController` (ORI 1.4 open council data) reads them through `ObjectService` with RBAC on, as an anonymous caller | **already public**: the `decidiq` register grants `public` read; nothing to add |
| dossiq | `case` `caseType` `document` `informatieobject` `subsidieAanvraag` `zaakinformatieobject` | ZGW ZRC/BRC/Subsidieregister controllers; the caller authenticates with a JWT, no Nextcloud session (several hits are request-body keys) | **authenticated**: the ADR-091 population, never `public` |
| integriq | `consumer` `endpoint` `event_subscription` `notificaties_abonnement` `rule` `source` | gateway, IdP broker and subscriber endpoints that authenticate the consumer themselves; most hits are request parameters | **authenticated**: the ADR-091 population |
| openregister | `form` `journey` | `PublicFormDefinition` and `JourneyRunService` read with `_rbac: false`: the form's own `access` decides who opens it | **authenticated**: the flip does not reach these reads |
| openregister | `tree` | a `?tree=` query parameter of `VocabularyController`, not the schema | **authenticated** (false positive) |
| larpinq | `character` `player` | `saveObjectWithAppAuthority('character', ...)`; `player` is an audience constant | **authenticated** (app authority, false positive) |
| launchpad | `Dashboard` | public share and kiosk pages, gated by their own token | **authenticated** (cloud lanes do not take launchpad work; its local agents confirm) |
| pipelinq | `client` | an audience constant and a request parameter | **authenticated** (false positive) |

## Decision on Task 1 (29 Nov 2026)

Delegated by Ruben to the coordinator, option (a): **the keyword first pass in
this document is the fleet's statement**, with the public set narrowed to the
schemas a `#[PublicPage]` controller actually reads. `contact` and
`ContactDetail` stay authenticated. An app's builder can mark a schema public
or restricted later in its own PR; the decision is reversible.

Applied to the re-run above, **the intended-public set among the unmarked
schemas is empty**: the one genuinely anonymous surface (decidiq ORI) is
already opened by its register. Every unmarked schema takes the new
authenticated default, and Task 2 has nothing left to mark.

**Task 3 landed (7 Dec 2026).** An unmarked schema now requires a signed-in
caller on both planes; an anonymous caller gets nothing and the refusal is
logged once per schema with `cause: absent-default` and the remedy (declare
authorization with the `public` group). The gates below were cleared by
integriq#4381/#4382/#4380 and dossiq#8505. Before upgrading, link a Nextcloud
user to every API consumer the "Dossiq API consumers" and "Integriq: API
consumers" setup checks name, and mark public each schema "Integriq: public
endpoints" names.

**What gated Task 3 (the flip), for the record:** dossiq's ZGW surfaces and integriq's
self-authenticating endpoints read
OpenRegister with no Nextcloud user. Under the flip they get nothing, so
ADR-091's migration path (or an app-authority read on those paths) has to land
first. dossiq is the current app in the finish order, so landing the flip
before this would be an outage on the app the fleet is finishing.

**How wide the flip is in practice, measured live (NC 34, MariaDB, decidiq's
register block removed so membership is truly unmarked):** with organisation
multitenancy on (the default) an anonymous in-process read of an unmarked
schema already returns nothing on main: the organisation filter and row
visibility refuse it before the RBAC default is consulted. The default decides
only where those layers do not narrow (org-less rows read with multitenancy off
or `_multitenancy: false`), which is the shape of the portaliq measurement in
the proposal. The flip makes that last rung refuse too.

## The numbers (2026-08-15, superseded by the re-run above)

**504 of 571 declared schemas (88%) carry no authorization block**, across 15
apps.

| app | marked | UNMARKED |
| --- | --- | --- |
| scholiq | 0 | **118** |
| shillinq | 0 | **114** |
| procest | 6 | **85** |
| openconnector | 0 | **39** |
| decidesk | 5 | **34** |
| hermiq | 1 | **28** |
| pipelinq | 1 | **26** |
| docudesk | 1 | **20** |
| openregister | 15 | **16** |
| larpingapp | 1 | **9** |
| portaliq | 0 | **9** |
| petstore | 0 | **3** |
| doriath · launchpad · nextcloud-app-template | 0 | **3** |
| openbuild | 6 | 0 |
| opencatalogi | 10 | 0 |
| softwarecatalog | 21 | 0 |
| **total** | **67** | **504** |

## Two ways an earlier version of this survey was WRONG

Both are recorded because they are the ways the next re-run will go wrong too.

**1. It read one register file per app.** The first pass globbed
`lib/Settings/*register*.json | head -1` and reported **321 of 368 across 6
apps**. openregister alone ships **14** register files; procest ships 2. The
undercount hid 183 schemas and nine entire apps — including openconnector (39)
and hermiq (28), which had appeared to have none. **Iterate every register
file.**

**2. It reads whichever branch each checkout is on.** These are shared
checkouts and other workstreams move them. At survey time `portaliq` sat on
`fix/local-lib-guard-semver`, which predates its CMS work — so `page`, `menu`,
`glossaryTerm` and `portal` are absent from its nine rows below. **Record the
branch each app was read from, or re-read from a known ref.**

## How to read the proposed intent

The intent column is a **first pass by keyword**, not a decision. It is
deliberately biased toward refusal: anything naming a session, account, token,
secret, audit record, salary, invoice, submission or person is proposed
`restricted`, and only four schemas in 504 are proposed as public candidates at
all.

**Each app's maintainers decide their own rows.** This document collects and
records; it does not decide on anyone's behalf. A row is settled when a
maintainer has said so — an unreviewed `authenticated` here is a default, not
an answer.

Distribution of the first pass: **432 authenticated · 68 restricted · 4 public
candidates** (`ContactDetail`, `PublicationRecord`, `contact`, `portalPage`).
Note that `ContactDetail` and `contact` were flagged only because their names
begin with "contact"; both plainly hold personal data and are the clearest
example of why this column needs a human.

## A second instrument: which schemas does a PUBLIC endpoint actually name?

The keyword pass above proposes four public candidates out of 504. That number
is not trustworthy on its own, because it asks what a schema is *called*
rather than who *reads* it. So this asks the other question: for each app,
which schema names appear in a controller file that declares `#[PublicPage]`
or `@PublicPage`?

**Measured 2026-08-15: 24 unmarked schemas across 9 apps are named by a public
endpoint.** These — not the four keyword hits — are the rows that go blank the
moment the default flips.

| app | unmarked schemas named by a public endpoint |
| --- | --- |
| decidesk | `AgendaItem` `Decision` `Meeting` `Membership` `Minutes` `Person` `Report` `Vote` |
| procest | `case` `caseType` `decision` `document` `location` `result` `resultType` `statusType` |
| scholiq | `Credential` `Order` |
| openconnector | `endpoint` `notificaties_abonnement` |
| hermiq | `Message` |
| shillinq | `Location` |
| petstore | `pet` |
| launchpad | `Dashboard` |

Note what this does NOT say. It does not say these 24 *should* be public — it
says a public endpoint mentions them, so each one is either an intended public
surface or an existing hole, and both readings demand a decision. `Person` and
`Credential` are on the list; if those are genuinely reachable anonymously
today, the flip is a fix rather than an outage, and that is worth knowing
before rather than after.

Three apps whose public surfaces are already fully declared — opencatalogi
(`catalog`, `page`), softwarecatalog (`module`, `service`, `usage`) and
pipelinq (`lead`) — appear in the measurement with **zero** unmarked hits.
That is the shape the other nine are being asked to reach.

### This number is a FLOOR, and here is exactly where it is blind

* **It sees one file.** A controller that reaches a schema through a service
  two frames down, or names it in a variable, is invisible. procest is the
  proof that cross-register reads are real: its public endpoints name
  `agendapunt`, `raadsdocument` and `vergadering`, which live in
  `ori_register.json`, not in `procest_register.json`.
* **An app can read a register it does not ship.** Only registers found under
  each app's own `lib/Settings/` were considered.
* **It matches case-insensitively but not by plural.** shillinq's public
  controllers quote `'slots'`, `'services'` and `'appointment'`; its register
  declares no such schemas, so those strings are something else. Checked
  rather than assumed — an unexplained gap between two instruments is where
  one of them is wrong.

### `#[PublicPage]` DOES NOT MEAN "intended anonymous" — there is a THIRD population

Reading the endpoints behind the 24 rows splits them into two opposite kinds,
and the split does not follow the attribute:

**Genuinely anonymous — decidesk (8).** `OriController` serves ORI 1.4
JSON-LD at `/api/ori/v1/{resource}` for *council information transparency*.
`Meeting`, `AgendaItem`, `Decision`, `Minutes`, `Vote` and `Report` are the
standard's published entities — the same open-government family as the WOO
publication schemas. `Person` and `Membership` are council members and their
party membership, which ORI also publishes; they still deserve an explicit
maintainer nod, because "public by standard" and "public by accident" look
identical in a register file.

**NOT anonymous — procest (8).** Its public controllers are the ZGW statutory
APIs: ZRC (Zaken), BRC (Besluiten), AC (Autorisaties), Subsidieregister. Every
method opens with `$this->zgwService->validateJwtAuth($this->request)`. They
are `#[PublicPage]` because they carry **no Nextcloud session**, not because
they are open — they authenticate themselves, per the standard, with a JWT.

That distinction is load-bearing in both directions:

* Marking `case`, `decision`, `document`, `result` and friends `public` would
  hand statutory case data to genuinely anonymous callers. It is the WRONG fix
  and it would be filed as a security improvement.
* **The flip breaks them anyway.** A JWT-authenticated request has no NC user,
  so an unmarked schema resolved as "authenticated" refuses it. The endpoint
  is authorized and still gets nothing.

So Task 2's population is not two-valued. There is a third kind — *an endpoint
that authenticates itself and then reads OpenRegister with no Nextcloud
identity* — and neither `public` nor `authenticated` describes it. Task 3
cannot land safely until that kind has an answer, and deciding it per-app,
twelve times, is how twelve different answers happen.

### That answer now exists: ADR-091

**hydra ADR-091 — "Externally-Authenticated API Surface Belongs to
OpenConnector"** (amends ADR-081 §2) resolves this, and it resolves it by
removing the population rather than by giving it an RBAC value:

> An HTTP surface that authenticates its caller by any scheme other than a
> Nextcloud session belongs to OpenConnector. The logic behind it becomes an
> OpenRegister flow the endpoint triggers; what stays in the app is a
> register, a schema and configuration — no controller.

Under it, an OpenConnector endpoint resolves a real identity *before* touching
OpenRegister. Every schema is then `public` or `authenticated` and nothing
falls between them, which is exactly the precondition Task 3 needs.

The deciding argument in that ADR is not code duplication — it is that ZGW,
StUF, DSO, Notificaties, iWmo/iJw and Berichtenbox are **national** standards.
A leaf app that implements one only works in one country.

⚠️ **Sequencing, therefore:** Task 3 waits on ADR-091's population having a
migration path, not merely on ADR-091 being accepted. The fleet-wide census
behind it — 44 controllers, 210 public methods across 10 apps — is in
`hydra/scripts/adr-091-self-auth-endpoint-census.py`.

## Before the default flips

Every row marked public must carry an explicit `"group": "public"` read rule
**first**. Flipping the default before that turns those surfaces blank — which
is the safe direction, but it is an outage, and calling an outage a security
fix is how the next one gets reverted.

The 24 rows above are the concrete work-list for that "first". Task 2 is not
done when 504 rows have an opinion typed next to them; it is done when those
24 have either an explicit `public` rule or a maintainer saying the endpoint
was never meant to reach them.

---

## Unmarked schemas, by app

### scholiq — 118 unmarked

| schema | proposed intent |
| --- | --- |
| `AccessibilityFeedback` | authenticated |
| `AccessibilityLimitation` | authenticated |
| `AccessibilityStatement` | authenticated |
| `AdmissionsRound` | authenticated |
| `AiFeature` | authenticated |
| `Application` | authenticated |
| `Assessment` | authenticated |
| `AssessmentReliability` | authenticated |
| `AssessmentResult` | authenticated |
| `Assignment` | authenticated |
| `AttendanceFlag` | authenticated |
| `AttendanceRecord` | authenticated |
| `AttendanceThreshold` | authenticated |
| `Attestation` | authenticated |
| `BehaviourIncident` | authenticated |
| `BpvPlacement` | authenticated |
| `BpvVisitReport` | authenticated |
| `BsaDecision` | authenticated |
| `BsaProgressFlag` | authenticated |
| `BsaTrajectory` | authenticated |
| `BsaWarning` | authenticated |
| `Cohort` | authenticated |
| `Competency` | authenticated |
| `CompetencyAttainment` | authenticated |
| `CompetencyFramework` | authenticated |
| `ConferenceReport` | authenticated |
| `ConferenceRound` | authenticated |
| `ConferenceSignup` | authenticated |
| `ConferenceSlot` | authenticated |
| `Course` | authenticated |
| `CourseEvaluationResponse` | authenticated |
| `CoursePackageImportReport` | authenticated |
| `CourseQualityScore` | authenticated |
| `CourseTemplate` | authenticated |
| `Credential` | restricted |
| `CurriculumPlan` | authenticated |
| `DataExchangeJob` | authenticated |
| `DataMappingProfile` | authenticated |
| `DeliberationRecord` | authenticated |
| `DossierNote` | authenticated |
| `EngagementLevel` | authenticated |
| `EngagementRiskFlag` | authenticated |
| `EngagementRiskThreshold` | authenticated |
| `EngagementScore` | authenticated |
| `Enrolment` | authenticated |
| `Entitlement` | authenticated |
| `EvaluationCampaign` | authenticated |
| `EvaluationInvitation` | authenticated |
| `ExamAccommodation` | authenticated |
| `ExchangeErrorCode` | authenticated |
| `ExchangeRejection` | authenticated |
| `ExcuseRequest` | restricted |
| `ExemptionCase` | authenticated |
| `ExternalAssessor` | authenticated |
| `ExternalTrainingRecord` | authenticated |
| `FeeItem` | authenticated |
| `FinalGrade` | authenticated |
| `FraudCase` | authenticated |
| `GradeEntry` | authenticated |
| `GradeNotification` | restricted |
| `GradeScale` | authenticated |
| `GroupPlan` | authenticated |
| `GroupPlanEvaluation` | authenticated |
| `GroupPlanSubgroup` | authenticated |
| `ImprovementAction` | authenticated |
| `Item` | authenticated |
| `ItemBank` | authenticated |
| `ItemRevisionFlag` | authenticated |
| `ItemStatistics` | authenticated |
| `Leaderboard` | authenticated |
| `LearnerEngagement` | authenticated |
| `LearnerProfile` | authenticated |
| `LearningPlan` | authenticated |
| `LearningPlanEvaluation` | authenticated |
| `LearningPlanTemplate` | authenticated |
| `LearningRecordExport` | authenticated |
| `LearningRecordImport` | authenticated |
| `LearningRecordShare` | authenticated |
| `Lesson` | authenticated |
| `LessonCompletion` | authenticated |
| `LtiToolPlacement` | authenticated |
| `Material` | authenticated |
| `Order` | authenticated |
| `OrderLine` | authenticated |
| `PaymentTransaction` | restricted |
| `PeerFeedbackSummary` | authenticated |
| `PeerReview` | authenticated |
| `PointAward` | authenticated |
| `PointRule` | authenticated |
| `PokSignature` | authenticated |
| `Portfolio` | authenticated |
| `PortfolioEntry` | authenticated |
| `PortfolioShare` | authenticated |
| `PortfolioTemplate` | authenticated |
| `Praktijkopleider` | authenticated |
| `Praktijkovereenkomst` | authenticated |
| `ProctoringSession` | restricted |
| `Programme` | authenticated |
| `Regulation` | authenticated |
| `ReportCard` | authenticated |
| `ReportCardParentNotification` | restricted |
| `ReportPeriod` | authenticated |
| `RolloverPlan` | authenticated |
| `Room` | authenticated |
| `Rubric` | authenticated |
| `SelfAssessment` | authenticated |
| `Session` | restricted |
| `Signature` | authenticated |
| `SovereigntyPolicy` | authenticated |
| `SubjectChoice` | authenticated |
| `Submission` | restricted |
| `SupportRequest` | authenticated |
| `TeacherAvailability` | authenticated |
| `TimetableConflict` | authenticated |
| `TlvApplication` | authenticated |
| `WellbeingCheckIn` | authenticated |
| `WerkprocesAssessment` | authenticated |
| `XapiStatement` | authenticated |

### shillinq — 114 unmarked

| schema | proposed intent |
| --- | --- |
| `APInvoice` | restricted |
| `Account` | restricted |
| `AllocationRule` | authenticated |
| `AnalyticalDimension` | authenticated |
| `AuditDocument` | restricted |
| `BBVProgramma` | authenticated |
| `BalanceSheet` | authenticated |
| `BankAccount` | restricted |
| `BankConnection` | authenticated |
| `BankStatement` | authenticated |
| `BankStatementLine` | authenticated |
| `BankingRule` | authenticated |
| `BbvAccountMapping` | restricted |
| `BbvTaakveld` | authenticated |
| `Begrotingswijziging` | authenticated |
| `BeleidsIndicator` | authenticated |
| `CashflowAPSchedule` | authenticated |
| `CashflowARProjection` | authenticated |
| `CashflowBufferPolicy` | authenticated |
| `CashflowCalibrationReport` | authenticated |
| `CashflowForecastHorizon` | authenticated |
| `CashflowRecurring` | authenticated |
| `CashflowScenario` | authenticated |
| `CashflowWeek` | authenticated |
| `ClosingAccount` | restricted |
| `ClosingEntry` | authenticated |
| `ClosingEntryTemplate` | authenticated |
| `ComplianceAuditTrail` | restricted |
| `ComplianceReport` | authenticated |
| `ConsolidatedReport` | authenticated |
| `ConsolidationGroup` | authenticated |
| `CurrencyBalance` | authenticated |
| `DepreciationSchedule` | authenticated |
| `EconomischeCategorie` | authenticated |
| `ExpenseClaimEntry` | authenticated |
| `FiscalYear` | authenticated |
| `FixedAsset` | authenticated |
| `FxRate` | authenticated |
| `GLLine` | authenticated |
| `GLTransaction` | authenticated |
| `GRDeelnemer` | authenticated |
| `GRVerdeelsleutel` | authenticated |
| `Grant` | authenticated |
| `IPAssetValuation` | authenticated |
| `IbAangifteExport` | authenticated |
| `IcpStatement` | authenticated |
| `InnovatieboxElection` | authenticated |
| `InnovatieboxTariff` | authenticated |
| `InventoryReorderRule` | authenticated |
| `InventoryStockTransfer` | authenticated |
| `Iv3Export` | authenticated |
| `KorRegime` | authenticated |
| `KorThreshold` | authenticated |
| `Kostenpost` | authenticated |
| `Location` | authenticated |
| `ManagementLetter` | authenticated |
| `MatchingRule` | authenticated |
| `MaterieleVasteActiva` | authenticated |
| `MeerjarenBudget` | authenticated |
| `MileageEntry` | authenticated |
| `MileageRate` | authenticated |
| `Paragraaf` | authenticated |
| `PerDiem` | authenticated |
| `PerDiemRate` | authenticated |
| `Programma` | authenticated |
| `Project` | authenticated |
| `ProjectAssignment` | authenticated |
| `ProjectBudget` | authenticated |
| `ProvincialeFondsPosting` | authenticated |
| `RateCard` | authenticated |
| `RateCardTemplate` | authenticated |
| `RateCardVersion` | authenticated |
| `RateRecord` | authenticated |
| `RateSchedule` | authenticated |
| `Receipt` | authenticated |
| `ReconciliationMatch` | authenticated |
| `RepaymentInstallment` | restricted |
| `Reserve` | authenticated |
| `RetainedEarnings` | authenticated |
| `RetentionRule` | authenticated |
| `SBRDocumentType` | authenticated |
| `SalesOrder` | authenticated |
| `SalesOrderLine` | authenticated |
| `ServiceCategoryOverride` | authenticated |
| `SisaRegelingIndicator` | authenticated |
| `SisaReport` | authenticated |
| `SoProject` | authenticated |
| `SoUrenStaat` | authenticated |
| `Subsidie` | authenticated |
| `Taakveld` | authenticated |
| `TaxEstimate` | authenticated |
| `TaxRegimeConfiguration` | authenticated |
| `TaxSummaryReport` | authenticated |
| `TreasuryAccount` | restricted |
| `TrialBalance` | authenticated |
| `UrenRegistratie` | authenticated |
| `VATAuditRecord` | restricted |
| `VATGLAccounts` | restricted |
| `VatCorrection` | authenticated |
| `VatReturn` | authenticated |
| `VatTariff` | authenticated |
| `Voorziening` | authenticated |
| `WBSOActivityCode` | authenticated |
| `WBSOExportLog` | restricted |
| `WBSOTag` | authenticated |
| `WaterschapHeffingPosting` | authenticated |
| `WinstToerekening` | authenticated |
| `WipBalance` | authenticated |
| `XBRLMapping` | authenticated |
| `XBRLTaxonomy` | authenticated |
| `ZzpDeduction` | authenticated |
| `ZzpDeductionAmounts` | authenticated |
| `example` | authenticated |
| `kernGegevensConfig` | authenticated |

### procest — 85 unmarked

| schema | proposed intent |
| --- | --- |
| `abonnement` | authenticated |
| `adviceRequest` | authenticated |
| `adviceResponse` | authenticated |
| `adviesAanvraag` | authenticated |
| `advisoryBody` | authenticated |
| `advisoryReport` | authenticated |
| `aiAuditEntry` | restricted |
| `appealDecision` | authenticated |
| `automaticAction` | authenticated |
| `bacAdviceRequest` | authenticated |
| `beroep` | authenticated |
| `bezwaar` | authenticated |
| `bezwaarDecision` | authenticated |
| `bezwaaradviescommissie` | authenticated |
| `case` | authenticated |
| `caseDocument` | authenticated |
| `caseFederatedActivity` | authenticated |
| `caseFederatedShare` | authenticated |
| `caseObject` | authenticated |
| `caseProperty` | authenticated |
| `caseShare` | authenticated |
| `caseType` | authenticated |
| `casetransfer` | authenticated |
| `catalogus` | restricted |
| `checklistItem` | authenticated |
| `complaint` | authenticated |
| `complaintCategory` | authenticated |
| `complaintDisposition` | authenticated |
| `consultation` | authenticated |
| `customerContact` | authenticated |
| `decision` | authenticated |
| `decisionDocument` | authenticated |
| `decisionType` | authenticated |
| `dispatch` | authenticated |
| `document` | authenticated |
| `documentLink` | authenticated |
| `documentType` | authenticated |
| `emailTemplate` | authenticated |
| `handhavingsactie` | authenticated |
| `hearing` | authenticated |
| `hearingSession` | restricted |
| `inspectieChecklist` | authenticated |
| `inspectieRapport` | authenticated |
| `inspectionChecklist` | authenticated |
| `inspectionChecklistRun` | authenticated |
| `inspectionChecklistTemplate` | authenticated |
| `inspectionResult` | authenticated |
| `kanaal` | authenticated |
| `lhsMatrix` | authenticated |
| `lhsMatrixCell` | authenticated |
| `lhsRecommendation` | authenticated |
| `location` | authenticated |
| `mapLayer` | authenticated |
| `objection` | authenticated |
| `parafeeractie` | authenticated |
| `parafeerroute` | authenticated |
| `paraferingAuditEntry` | restricted |
| `partnerOrganization` | authenticated |
| `propertyDefinition` | authenticated |
| `result` | authenticated |
| `resultType` | authenticated |
| `role` | authenticated |
| `roleType` | authenticated |
| `statusRecord` | authenticated |
| `statusType` | authenticated |
| `supplier` | authenticated |
| `supplierContract` | authenticated |
| `supplierInvoice` | restricted |
| `supplierKpi` | authenticated |
| `supplierMessage` | restricted |
| `supplierTender` | authenticated |
| `supplierUser` | restricted |
| `task` | authenticated |
| `tenant` | authenticated |
| `tenantBillingEvent` | authenticated |
| `tenantConfiguration` | authenticated |
| `tenantMandate` | authenticated |
| `tenantOnboardingTask` | authenticated |
| `tenantQuota` | authenticated |
| `tenantUser` | restricted |
| `usageRights` | authenticated |
| `voorstel` | authenticated |
| `wmsLayer` | authenticated |
| `workflowTemplate` | authenticated |
| `zaaktypeInformatieobjecttype` | authenticated |

### openconnector — 39 unmarked

| schema | proposed intent |
| --- | --- |
| `bankfeed_batch` | authenticated |
| `bankfeed_connection` | authenticated |
| `call_log` | restricted |
| `cardfeed_account` | restricted |
| `cardfeed_batch` | authenticated |
| `consumer` | authenticated |
| `dso_message` | restricted |
| `dso_verzoek` | authenticated |
| `endpoint` | authenticated |
| `event` | authenticated |
| `event_message` | restricted |
| `event_subscription` | authenticated |
| `fsc_call` | authenticated |
| `fsc_service` | authenticated |
| `iwmo_ijw_message` | restricted |
| `job` | authenticated |
| `job_log` | restricted |
| `kiss_klantcontact` | authenticated |
| `lti_deployment` | authenticated |
| `lti_identity_link` | authenticated |
| `lti_platform` | authenticated |
| `lti_tool` | authenticated |
| `mapping` | authenticated |
| `notificaties_abonnement` | authenticated |
| `openformulieren_form_mapping` | authenticated |
| `openformulieren_submission` | restricted |
| `payment_intent` | restricted |
| `peppol_transmission` | authenticated |
| `ris_sync_record` | authenticated |
| `rule` | authenticated |
| `sms_message` | restricted |
| `source` | authenticated |
| `stuf_message` | restricted |
| `sync_item_dead_letter` | authenticated |
| `synchronization` | authenticated |
| `synchronization_contract` | authenticated |
| `synchronization_contract_log` | restricted |
| `synchronization_log` | restricted |
| `zgw_version_translation_log` | restricted |

### decidesk — 34 unmarked

| schema | proposed intent |
| --- | --- |
| `ActionItem` | authenticated |
| `AgendaItem` | authenticated |
| `BoardProxy` | authenticated |
| `BudgetProposal` | authenticated |
| `CitizenPanel` | authenticated |
| `CitizenVote` | authenticated |
| `ConflictOfInterest` | authenticated |
| `ContactDetail` | **public?** — confirm |
| `Decision` | authenticated |
| `DecisionStage` | authenticated |
| `Deliberation` | authenticated |
| `DigitalDocument` | authenticated |
| `EngagementRecord` | authenticated |
| `EvaluationResponse` | authenticated |
| `EvaluationTemplate` | authenticated |
| `GovernanceBody` | authenticated |
| `GovernanceReport` | authenticated |
| `Meeting` | authenticated |
| `Membership` | restricted |
| `Minutes` | authenticated |
| `MonetaryAmount` | authenticated |
| `Notification` | restricted |
| `NotificationPreference` | restricted |
| `Offer` | authenticated |
| `Order` | authenticated |
| `Participant` | authenticated |
| `Person` | restricted |
| `Post` | authenticated |
| `Product` | authenticated |
| `PublicationRecord` | **public?** — confirm |
| `Report` | authenticated |
| `Transcript` | authenticated |
| `Vote` | authenticated |
| `VotingRound` | authenticated |

### hermiq — 28 unmarked

| schema | proposed intent |
| --- | --- |
| `AgentFlow` | authenticated |
| `AgentFlowRun` | authenticated |
| `AgentTemplate` | authenticated |
| `AgentWebhook` | authenticated |
| `AiFeature` | authenticated |
| `Approval` | authenticated |
| `Budget` | authenticated |
| `Context` | authenticated |
| `Control` | authenticated |
| `ControlFramework` | authenticated |
| `Conversation` | authenticated |
| `CourseRecommendation` | authenticated |
| `EvalDataset` | authenticated |
| `EvalRun` | authenticated |
| `Feedback` | authenticated |
| `GuardrailPolicy` | authenticated |
| `Incident` | authenticated |
| `Memory` | authenticated |
| `Message` | restricted |
| `ModelPolicy` | authenticated |
| `Schedule` | authenticated |
| `Session` | restricted |
| `SessionTurn` | restricted |
| `Skill` | authenticated |
| `SkillDraft` | authenticated |
| `SkillSource` | authenticated |
| `TenantControl` | authenticated |
| `UserProfile` | restricted |

### pipelinq — 26 unmarked

| schema | proposed intent |
| --- | --- |
| `agentProfile` | authenticated |
| `brpLookupVerzoek` | authenticated |
| `brpPersoon` | authenticated |
| `bsnAuditRecord` | restricted |
| `bsnValidatie` | restricted |
| `client` | authenticated |
| `contact` | **public?** — confirm |
| `leadProduct` | authenticated |
| `optOutVlag` | authenticated |
| `paymentProvider` | restricted |
| `pipeline` | authenticated |
| `posRefund` | authenticated |
| `posRefundLine` | authenticated |
| `posRole` | authenticated |
| `posStaff` | authenticated |
| `posTransaction` | authenticated |
| `posTransactionLine` | authenticated |
| `product` | authenticated |
| `productCategory` | authenticated |
| `queue` | authenticated |
| `receiptPrintLog` | restricted |
| `receiptTemplate` | authenticated |
| `refundReason` | authenticated |
| `relationship` | authenticated |
| `skill` | authenticated |
| `task` | authenticated |

### docudesk — 20 unmarked

| schema | proposed intent |
| --- | --- |
| `anonymizationLink` | authenticated |
| `base` | authenticated |
| `batchCorrespondenceJob` | authenticated |
| `correspondence` | authenticated |
| `customDictionary` | authenticated |
| `customDictionaryTerm` | authenticated |
| `dossier` | authenticated |
| `financialExtraction` | authenticated |
| `generatedDocument` | authenticated |
| `glAccountBooking` | restricted |
| `glAccountMappingRule` | restricted |
| `huisstijl` | authenticated |
| `prohibitionOverrideAudit` | restricted |
| `publicationConsent` | restricted |
| `signerRecord` | authenticated |
| `signingAuditEntry` | restricted |
| `signingRequest` | authenticated |
| `signingSession` | restricted |
| `template` | authenticated |
| `templateVersion` | authenticated |

### openregister — 30 unmarked (re-read 2 Jan 2027, `main`)

Every unmarked schema of `lib/Settings/*register*.json` is listed by name, and
`tests/Unit/Settings/UnmarkedSchemaAuditTest.php` fails when this table and the register
files disagree. `notification`, `schedule`, `trigger`, `webhook` and `workflow` carry a rule
now and are gone from the table. `form` and `journey` are named by a `#[PublicPage]` endpoint
but are read with `_rbac: false` behind the form's own `access` field, so the schema rule
stays authenticated. No schema here is intended public: the public-space schemas (`tree`,
`street-light`, `play-equipment`, `market-pitch`, `road-section`) and the three external
registers (`bag-adres`, `brk-perceel`, `woz-waarde`) become public only by adding an explicit
`public` read rule and changing their row.

| schema | proposed intent |
| --- | --- |
| `activiteit` | authenticated |
| `bag-adres` | authenticated |
| `brk-perceel` | authenticated |
| `brokeredcredential` | restricted |
| `credentialproviderapproval` | restricted |
| `dataSubjectRequest` | authenticated |
| `decision-table` | authenticated |
| `detectionPattern` | authenticated |
| `dismissedPair` | authenticated |
| `dsarPolicyPack` | authenticated |
| `edepotTransfer` | authenticated |
| `edepotTransferProof` | authenticated |
| `form` | authenticated |
| `journey` | authenticated |
| `locatie` | authenticated |
| `market-pitch` | authenticated |
| `mergeOperation` | authenticated |
| `omgevingsdocument` | authenticated |
| `play-equipment` | authenticated |
| `redactionProfile` | authenticated |
| `road-section` | authenticated |
| `street-light` | authenticated |
| `survey` | authenticated |
| `surveyInvitation` | restricted |
| `surveyQuestion` | authenticated |
| `termRule` | authenticated |
| `tree` | authenticated |
| `trustConfiguration` | authenticated |
| `vergunningaanvraag` | authenticated |
| `woz-waarde` | authenticated |

### larpingapp — 9 unmarked

| schema | proposed intent |
| --- | --- |
| `ability` | authenticated |
| `character` | authenticated |
| `condition` | authenticated |
| `effect` | authenticated |
| `event` | authenticated |
| `item` | authenticated |
| `player` | authenticated |
| `setting` | authenticated |
| `skill` | authenticated |

### portaliq — 9 unmarked

| schema | proposed intent |
| --- | --- |
| `exampleDocument` | authenticated |
| `portalAccount` | restricted |
| `portalAuditEntry` | restricted |
| `portalMessage` | restricted |
| `portalNotification` | restricted |
| `portalOidcState` | restricted |
| `portalPage` | **public?** — confirm |
| `portalSession` | restricted |
| `portalSubmission` | restricted |

### petstore — 3 unmarked

| schema | proposed intent |
| --- | --- |
| `category` | authenticated |
| `order` | authenticated |
| `pet` | authenticated |

### doriath — 1 unmarked

| schema | proposed intent |
| --- | --- |
| `example` | authenticated |

### launchpad — 1 unmarked

| schema | proposed intent |
| --- | --- |
| `Dashboard` | authenticated |

### nextcloud-app-template — 1 unmarked

| schema | proposed intent |
| --- | --- |
| `example` | authenticated |
