# computed-fields

## MODIFIED Requirements

### Requirement: The length operator counts characters or items
The `CalculationEvaluator` SHALL support the operator `length` with one operand, evaluated as a sub-expression. It SHALL return the number of characters of a text (counted per character, not per byte), the number of items of a list, the number of characters of the text form of a number or boolean, and 0 when the operand is missing or null. It SHALL be listed in the operator catalogue (`CalculationEvaluator::operators()`, read from `lib/Service/Calculation/calculation-operators.json`; category `string`, result `integer`), so a schema that uses it passes annotation validation. It MUST be additive: no existing operator's name, arity or behaviour changes.

#### Scenario: length counts the characters of a text
- **WHEN** `{ "length": [ { "prop": "description" } ] }` is evaluated against an object where `description = "Café"`
- **THEN** the result MUST be `4`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testLengthCountsTheCharactersOfAText

#### Scenario: length of a missing text is 0
- **WHEN** `{ "gt": [ { "length": [ { "prop": "description" } ] }, 100 ] }` is evaluated against an object without `description`
- **THEN** the result MUST be `false`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testLengthOfAMissingTextIsZero

#### Scenario: length counts the items of a list
- **WHEN** `{ "length": [ { "prop": "tags" } ] }` is evaluated against an object where `tags = ["a", "b", "c"]`
- **THEN** the result MUST be `3`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testLengthCountsTheItemsOfAList

#### Scenario: a schema using length validates
- **WHEN** a schema declares a calculation whose expression uses `length`
- **THEN** the annotation validator reports no unknown-operator error
- @e2e exclude covered by tests/Unit/Service/Calculation/CalculationAnnotationValidatorTest.php::testLengthOpAccepted (phpunit)

## Current Implementation Status
- **Implemented:**
  - `ComputedFieldHandler` (`lib/Service/Object/SaveObject/ComputedFieldHandler.php`) provides Twig-based expression evaluation with sandbox security policy
  - Save-time evaluation integrated into SaveObject pipeline (line ~3551)
  - Read-time evaluation integrated into RenderObject pipeline (line ~1041)
  - Cross-reference resolution via `_ref` namespace with MAX_REF_DEPTH=3
  - Sandboxed Twig environment with SecurityPolicy restricting allowed tags, filters, and functions
  - Graceful error handling (catch all Throwable, log warning, return null)
  - Result type casting (numeric strings to int/float)
  - `hasComputedProperties()` and `getComputedPropertyNames()` utility methods
- **NOT implemented:**
  - `evaluateOn: demand` mode (on-demand evaluation via API parameter)
  - Circular dependency detection between computed fields
  - Dependency-ordered evaluation (topological sort)
  - Aggregation functions for collections of related objects (`_ref_list`)
  - APCu memoization for read-time computed values via ICacheFactory
  - Batch recalculation background job when formula changes
  - Audit trail entries marked as `computed` source
  - Import/export awareness of computed fields
  - UI rendering as read-only with visual distinction
  - `dependsOn` metadata on computed attribute

## Standards & References
- **JSON Schema** -- Property definitions extended with `computed` attribute (vendor extension)
- **Twig 3.x** -- Template engine for expression evaluation with SandboxExtension for security
- **OpenAPI 3.0** -- `readOnly` property attribute for computed fields in API spec
- **JSON Schema `readOnly`** -- Standard way to mark fields as not user-writable
- **ADR-001** -- All data via OpenRegister; computed fields are part of the schema-driven data layer
- **ADR-006** -- Schema standards; computed attribute extends property definitions consistently
- **ADR-008** -- Backend layering; ComputedFieldHandler is a Service-layer component called by SaveObject and RenderObject
- **Related specs:** schema-hooks (hook execution order relative to computed fields), event-driven-architecture (CloudEvents include computed values)

## Specificity Assessment
- The spec is well-defined with clear scenarios for each evaluation mode and edge case.
- The ComputedFieldHandler implementation already covers the core save/read evaluation, cross-reference resolution, sandbox security, and error handling.
- Missing: circular dependency detection, topological sort for evaluation order, demand-mode evaluation, aggregation over collections, batch recalculation jobs, import/export awareness, UI rendering.
- Open questions:
  - Should the `_ref_list` syntax for collection aggregation be a distinct resolver or share the existing `resolveReferences()` method?
  - What is the maximum number of computed fields per schema before performance degrades?
  - Should computed field expressions be validated at schema-save time (pre-compilation check)?

## Nextcloud Integration Analysis

**Status**: PARTIALLY IMPLEMENTED

**What Exists**: ComputedFieldHandler is fully integrated into both SaveObject (save-time evaluation) and RenderObject (read-time evaluation). The Twig sandbox uses SecurityPolicy to restrict allowed filters and functions. Cross-reference resolution uses MagicMapper for related object lookups with depth limiting. Error handling catches all Throwable exceptions and logs warnings. The existing MappingExtension provides custom Twig filters (b64enc, json_decode, zgw_enum, etc.) and functions (generateUuid, executeMapping) that are available in computed expressions.

**Gap Analysis**: No demand-mode evaluation, no circular dependency detection, no dependency-ordered evaluation, no collection aggregation (_ref_list), no ICacheFactory memoization for read-time fields, no background batch recalculation when formulas change, no audit trail awareness of computed changes, no import/export handling, and no UI read-only rendering.

**Nextcloud Core Integration Points**:
- **IJobList (Background Jobs)**: Register a `QueuedJob` for batch recalculation when a computed field expression changes. Process objects in configurable batch sizes to avoid memory exhaustion.
- **ICacheFactory**: Use `createDistributed('openregister_computed')` for memoizing read-time computed values. Cache key: `{objectUuid}_{expressionHash}_{dataHash}`. TTL configurable per schema.
- **IEventDispatcher**: Listen to schema update events to detect computed field expression changes and trigger recalculation jobs.
- **Twig SandboxExtension**: Already integrated in ComputedFieldHandler with a curated SecurityPolicy.

**Recommendation**: The core evaluation engine is solid. Next priorities should be: (1) circular dependency detection and topological sort for evaluation order, (2) `_ref_list` collection resolution for aggregation use cases, (3) ICacheFactory memoization for read-time fields, (4) batch recalculation background job. The demand-mode and UI rendering are lower priority since the save/read modes cover most use cases.
