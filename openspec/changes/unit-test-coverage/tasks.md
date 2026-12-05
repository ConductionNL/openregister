# Tasks: Unit Test Coverage

- [ ] Implement: Coverage Gate Enforcement at 75% Line and Method Coverage
- [ ] Implement: All Unit Tests SHALL Use PHPUnit\Framework\TestCase with Comprehensive Mocking
- [ ] Implement: Test All Code Paths Including Error Branches and Edge Cases
- [ ] Implement: Use Real Entity Instances, Never Mock Nextcloud Entities
- [ ] Implement: Use Data Providers for Parameterized Scenarios
- [ ] Implement: Verify Side Effects with Mock Expectations
- [ ] Implement: Test All Service Classes with Full Branch Coverage (~175 source files)
  - Progress 5 Dec (integriq-2): `Credential\DeclarationNarrowing` (27 tests: catalogue refusals and pattern inclusion incl. traversal and glob syntax) and `Credential\DeclarationDigest` (5 tests: canonical key order, list order, value and float changes); break-checked (dropping the `..` guard or the `ksort` fails 3).
  - Progress 5 Dec (or-08): `Search\Service\Aggregation\TimeseriesDateRangeFilter` (17 tests, from draft #11132, break-checked there; green on main 5 Dec).
  - Progress 5 Dec (or-04, overflow): `Oas\OasByKeyPaths` (9 tests: no identity / report-only / non-identity constraint answer no path item, only get/put/patch/delete carried over, key properties replace the id path parameter in declared order and typed integer/number/string, operation id + summary + description name the identity, 400/409 added and 404 reworded on the 404's body or the Error schema, a declared 400 kept); break-checked (untyped key parameters fail 1, dropping the 404 rewrite fails 2).
  - Progress 5 Dec (or-04, overflow): `Integration\ActivityFeedRowScope` (5 tests: actor and visibility filters alone and together, an empty or non-string actor and an unknown visibility filter nothing, only a declared `public` (trimmed, any case) reads as public); break-checked (case-sensitive visibility fails 1, an empty actor filtering fails 1).
  - Progress 5 Dec (or-04, overflow): `Form\JourneyListField` (5 tests: list type or widget holds items, column options read via value then id, item enum fallback, values distinct non-empty strings, unknown field empty); break-checked (no dedup fails 1, no id fallback fails 1).
  - Progress 5 Dec (or-04, overflow): `Search\Service\Quality\DedupRuleResolver` (6 tests: the schema's rules, blocking keys and threshold apply, the request's rules and threshold win, default cut-off for a missing or non-numeric threshold, malformed rules dropped while a text rule needs no field, no usable rule means no run, an unresolvable schema or non-object annotation reads as none); break-checked (ignoring the request's rules fails 1, refusing field-less text rules fails 1).
  - Progress 5 Dec (or-04, overflow): `Search\Service\Aggregation\TimeseriesDateBucketValidator` (14 tests incl. a data provider over the seven intervals: no interval no bucket, any-case interval maps to its gap, unknown interval refused listing the known ones, sub-day on a date or unformatted field refused, sub-day allowed on date-time and the three metadata timestamps, missing or unparseable bound refused); break-checked (metadata fields not date-time fails 1, case-sensitive interval fails 4).
  - Progress 5 Dec (or-04, overflow): `Support\FleetApp\FleetAppNames` (6 tests: the path uses the installed id newest first, a suffix joins with one slash, not installed or a failing probe answers null, the class name uses the installed id's namespace, a not-installed app falls back to the newest namespace, an app without read namespaces answers null rather than a guess); break-checked (no ltrim fails 1, no newest-namespace fallback fails 1).
  - Progress 5 Dec (or-04, overflow): `Notifications\Service\Notification\ThresholdOperators` (20 cases: eq/ne numeric across types and as text, lt/lte/gt/gte at and around the bound, ordering on text never holds, unknown operator never holds, ranges); break-checked (text equality for numbers fails 1, lte as lt fails 1). `Case\ZaaktypeRoleMapper` (4 tests: no roltypen leaves the draft untouched, the first behandelaar role becomes the behandelaar and every named role a candidate, unnamed and non-object roles reported unmapped, an existing behandelaar kept); break-checked (overwriting the behandelaar fails 2, untrimmed names fail 2).
  - Progress 5 Dec (or-04, overflow): `Object\SaveObject\ReferenceStrictness` (13 cases: validateReference true/strict/block/warn in any case, unknown or non-bool values check nothing, validationStrictness lowers, raises or (any-case `off`) turns off a configured check, an unknown strictness keeps the configured level, strictness alone checks nothing); break-checked (case-sensitive off fails 1, ignoring the strictness fails 2).
  - Progress 5 Dec (or-04, overflow): `Lifecycle\LifecycleMessageValidator` (6 tests: a string and a filled per-locale map with a declared default pass; an empty string, a non-string non-map, a map without a locale (defaultLocale and numeric keys are not locales), every empty locale text and an undeclared or non-string default are refused with their messages); break-checked (numeric keys as locales fails 1, empty locale text accepted fails 1).
  - Progress 5 Dec (or-04, overflow, batch 2): `Flow\Nodes\TagStepConfig` (11 tests: well-formed add/remove pass; 8 malformed configurations refused with their sentence; colour normalised to lower-case six hex digits without hash, none is null, short/long/non-hex/non-string refused; createIfMissing defaults on and only false/0/'0'/'false' switch it off); break-checked (no lower-casing fails 1, only false as off fails 1).
  - Progress (not complete): direct tests for `DependentValuePairCheck`, `RuleFlag`, `ValidationVerdict`, `Dmn\RuleMatch`, `DeploymentOrigin`, `Flow\Nodes\DecisionTablePlan`, `ShippedBaseline\LeafReset`, `AnnotatedProperties`, `Aggregation\JoinedColumnProjection`, `File\FolderAccessDenial`, `Integration\Providers\EmailListPaging` (37 tests, each file break-checked).
  - Progress (not complete): `Notifications\NotificationDigestValidator`, `Mcp\Chat\RetrievedSource`, `Integration\PropertyReferenceValidationTrait`, `Files\File\ChunkMatchRun`, `Notifications\Controller\Support\QueryText`, `Import\MappingErrorRow`, `Archival\RetentionScanCriteria`, `RegisterSlugProbe`, `ObjectSource\DefensiveGetters`, `Notifications\Controller\Support\NotificationRequestTrait` (38 tests, each file break-checked).
- [ ] Implement: Test All Controller Classes with CRUD and Error Handling (~46 root + 12 Settings)
- [ ] Implement: Test All Db Entities and Mapper Handlers with Full Field Coverage (~65 source files)
  - Progress 5 Dec (or-04, overflow): `SchemaMapper\AdministeredValidationCheck` (5 tests on real Schema entities: no or non-object annotation passes, a well-formed validation passes, an undeclared property and a missing message are refused with the annotation name in front, no declared properties skips the property check); break-checked (dropping the declared properties fails 1, dropping the annotation prefix fails 2).
  - Progress 5 Dec (or-04, overflow): `Schema\PropertyAuthorization` (5 tests: hasAny over written blocks and non-blank scopes, a written block wins over a scope, a scope compiles to read+update for the trimmed group, unprotected/unknown/malformed answer null, all() lists only protected properties in order); break-checked (untrimmed scope fails 2, a blank scope counting fails 2).
  - Progress 5 Dec (or-04, overflow, batch 2): `SchemaMapper\ProcessDeclarationRefusals` (5 tests on real Schema entities: no declarations and sound declarations pass all three checks; an unsound dependent-value table, a reversible destroy and an unknown review ownership each throw their own exception carrying the validator's errors); break-checked (a review refusal not thrown fails 1, the dependent-value validator skipped fails 1).
  - Progress (not complete): `MagicMapper\StatisticsPairFilter` (5 tests).
  - Progress (not complete): `ManagedByConfigurationTrait`, `HydrateKnownFieldsTrait`, `IsoTimestampsTrait` (5 tests, break-checked).
- [ ] Implement: Test All Event Classes via DataProvider Grouping (~39 source files)
- [ ] Implement: Test All BackgroundJob, Command, Cron, and Listener Classes
- [ ] Implement: Test All Exception and Format Classes
  - Progress: `DatabaseErrorChainTest`, `FlowSignalRefusedTest`, `GrantExceedsGranterExceptionTest`, `MigrationPackRequestExceptionTest` (with its abstract parent), `TextDisclosureNotRecordedExceptionTest`, `ChunkMatcherExceptionTest`: the exceptions with logic that no test covered directly. Every Format class already has a test. Still open: many exceptions are exercised only through their callers' tests, not by a test of their own.
- [x] Implement: Test Organisation Service Multi-Tenancy Paths
  - Done: `OrganisationServiceMembershipTest` covers joining (membership added, the cached organisation list dropped; another user must exist; a missing organisation keeps the cache) and leaving (the last organisation refused, the active organisation cleared only when it is the one left, removing another user skipping the last-organisation guard). The cache expiry and default-organisation fallback scenarios were already covered by `ActiveOrganisationCachingTest` and `DefaultOrganisationManagementTest`.
- [x] Implement: Test Webhook Service Delivery and Retry Logic
  - Done: `WebhookServiceTest` (delivery, retry scheduling, logging) and `WebhookInterceptionFastPathTest` resolve hosts through a fixed offline address guard instead of DNS, so their delivery paths run and assert on every machine; before, 14 + 3 of them failed without DNS.
- [ ] Implement: Test Import and Export Service Handlers
- [ ] Implement: CI Integration with composer check:strict
- [ ] Implement: Test Naming Convention and File Organization
- [ ] Implement: Use Reflection for Private Methods and Final Classes
- [ ] Implement: Resolve phpunit-unit.xml Db Exclusion for Accurate Coverage

> **Decision 5 Dec 2026 (lane or-08, app-lane phase BUILD).** This change is a
> standing coverage programme over the whole of `lib/` (~175 services, ~58
> controllers, ~65 Db classes, ~39 events), not a bounded build. No single lane
> run closes it, and ticking its convention rows (naming, TestCase, data
> providers, real entities) would claim a review of the whole suite that nobody
> did. It stays open: each run lands direct tests for classes without one, as
> above, and the convention rows are ticked only after a measured sweep. It is
> left out of the lane's ARCHIVE phase.

