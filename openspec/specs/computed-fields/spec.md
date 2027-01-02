---
status: in-progress
retrofit_extensions:
  - REQ-001
---

# Computed Fields

**OpenSpec changes**
- `calc-engine-scalar-functions` (active) — adds seven pure per-object scalar operators (`max`, `min`, `coalesce`, `abs`, `round`, `year`, `monthsElapsed`) to the `CalculationEvaluator` JSON-AST engine; additive and backward-compatible. Cross-object folding stays out of scope (aggregations).

## Purpose

Computed fields enable schema properties whose values are derived automatically from expressions evaluated against object data, cross-referenced objects, and aggregation functions. This capability eliminates redundant data entry, ensures consistency of derived values (full names, totals, expiry dates), and brings spreadsheet-like formula power to OpenRegister without requiring external workflow engines for simple calculations. Computed fields use Twig expressions evaluated server-side, leveraging the existing Twig infrastructure already integrated into OpenRegister for mapping and transformation.

## Requirements

### Requirement: Schema Property Computed Attribute Definition
Schema property definitions MUST support a `computed` object attribute that defines the expression, evaluation mode, and metadata for deriving field values. The `computed` attribute MUST contain an `expression` key (Twig template string) and MAY contain `evaluateOn` (default `save`), `description`, and `dependsOn` keys. The `computed` attribute MUST be stored as part of the schema property definition in the standard JSON Schema `properties` object, using a vendor extension pattern consistent with ADR-006.

#### Scenario: Define a computed property with string concatenation
@e2e exclude a Twig `computed` attribute is authored only in schema JSON; the schema editor offers the JSON-AST calculation, not Twig
- **GIVEN** a schema `personen` with properties `voornaam` (string) and `achternaam` (string)
- **WHEN** a property `volledigeNaam` is defined with `computed.expression` set to `{{ voornaam }} {{ achternaam }}`
- **THEN** the schema MUST store the computed attribute alongside the property type definition
- **AND** the property MUST be treated as read-only by ValidationHandler during input validation

#### Scenario: Define a computed property with numeric calculation
@e2e exclude a Twig `computed` attribute is authored only in schema JSON; the schema editor offers the JSON-AST calculation, not Twig; castResult() typing is internal
- **GIVEN** a schema `subsidies` with properties `bedrag` (number) and `btw_percentage` (number)
- **WHEN** a property `bedrag_incl_btw` is defined with `computed.expression` set to `{{ bedrag * (1 + btw_percentage / 100) }}`
- **THEN** the schema MUST accept the expression without validation errors
- **AND** ComputedFieldHandler MUST cast the result to a numeric type via `castResult()`

#### Scenario: Define a computed property with date calculation
@e2e exclude a Twig `computed` attribute is authored only in schema JSON; the schema editor offers the JSON-AST calculation, not Twig
- **GIVEN** a schema `vergunningen` with property `ingangsdatum` (date)
- **WHEN** a property `vervaldatum` is defined with `computed.expression` set to `{{ ingangsdatum|date_modify('+1 year')|date('Y-m-d') }}`
- **THEN** the computed value MUST be evaluated using the allowed `date` and `date_modify` filters in the sandbox policy

#### Scenario: Reject a computed attribute without an expression
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property defines `computed: {}` with no `expression` key
- **WHEN** ComputedFieldHandler iterates schema properties
- **THEN** the property MUST be skipped (not evaluated) because `expression` is empty

#### Scenario: Computed attribute with explicit dependsOn declaration
@e2e exclude a Twig `computed` attribute is authored only in schema JSON; the schema editor offers the JSON-AST calculation, not Twig; dependsOn is stored config no screen shows
- **GIVEN** a computed property `totaal` with `computed.dependsOn` set to `["bedrag", "korting"]`
- **WHEN** the schema is saved
- **THEN** the dependency list MUST be stored for use by circular dependency detection and cache invalidation

### Requirement: Save-Time Evaluation
Computed fields configured with `evaluateOn: save` (the default) MUST be evaluated by ComputedFieldHandler during the SaveObject pipeline, and the resulting value MUST be persisted to the database. This ensures computed values are available for search indexing, filtering, and sorting without runtime overhead.

#### Scenario: Compute and persist value on object creation
- **GIVEN** a computed field `volledigeNaam` with `evaluateOn: save`
- **WHEN** an object is created with `voornaam: "Jan"` and `achternaam: "de Vries"`
- **THEN** SaveObject MUST invoke `ComputedFieldHandler.evaluateComputedFields(data, schema, 'save')` before persistence
- **AND** the value `Jan de Vries` MUST be stored in the database
- **AND** subsequent reads MUST return the stored value without re-evaluation

#### Scenario: Recompute value on object update
- **GIVEN** an existing object with computed `volledigeNaam` = `Jan de Vries`
- **WHEN** `achternaam` is updated to `van Dijk`
- **THEN** ComputedFieldHandler MUST re-evaluate the expression during the save pipeline
- **AND** `volledigeNaam` MUST be updated to `Jan van Dijk`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\ComputedFieldPassScenarioTest::testRecomputeValueOnObjectUpdate

#### Scenario: User-provided value for save-time computed field is overwritten
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a computed field `bedrag_incl_btw` with `evaluateOn: save`
- **WHEN** the API request includes `bedrag_incl_btw: 99999` alongside `bedrag: 10000` and `btw_percentage: 21`
- **THEN** the user-provided value MUST be overwritten by the computed result `12100`

#### Scenario: Save-time computed field is indexed by Solr
@e2e exclude asserts the content of the Solr document; no screen shows the index payload
- **GIVEN** a schema with Solr indexing enabled and a computed field `volledigeNaam` with `evaluateOn: save`
- **WHEN** an object is saved
- **THEN** the computed value MUST be included in the Solr document because it is persisted to the database before indexing

### Requirement: Read-Time Evaluation
Computed fields configured with `evaluateOn: read` MUST be evaluated by ComputedFieldHandler during the RenderObject pipeline. The computed value MUST NOT be stored in the database and MUST be calculated fresh on every API response. This mode is appropriate for volatile expressions such as `NOW()` or values that depend on frequently-changing referenced objects.

#### Scenario: Compute value at read time
- **GIVEN** a computed field `dagen_resterend` with expression `{{ ((vervaldatum|date('U')) - ("now"|date('U'))) / 86400 }}` and `evaluateOn: read`
- **WHEN** an object is fetched via the API
- **THEN** RenderObject MUST invoke `ComputedFieldHandler.evaluateComputedFields(data, schema, 'read')` during rendering
- **AND** the API response MUST include the freshly computed value
- @e2e exclude render-path contract, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\RenderObjectReadTimeStepsTest::testComputedFieldsAreEvaluatedOnReadAndWrittenToTheEntity and phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\ComputedFieldPassScenarioTest::testComputeValueAtReadTime

#### Scenario: Read-time computed field is NOT stored in the database
@e2e exclude asserts the persisted row; the object view always shows the rendered value
- **GIVEN** a computed field with `evaluateOn: read`
- **WHEN** an object is saved
- **THEN** the computed field MUST NOT appear in the persisted object data
- **AND** only when the object is rendered for API output MUST the value be calculated

#### Scenario: Read-time computed field in bulk listing
- **GIVEN** a schema with a read-time computed field and 500 objects
- **WHEN** a list endpoint returns 50 objects per page
- **THEN** ComputedFieldHandler MUST evaluate expressions for all 50 objects in the response
- **AND** total evaluation time for the page SHOULD remain under 200ms
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testReadTimeComputedFieldInBulkListing

#### Scenario: Read-time computed field is absent from search indexes
@e2e exclude asserts Solr/facet index contents; no screen shows the index payload
- **GIVEN** a computed field with `evaluateOn: read`
- **WHEN** objects are indexed to Solr or the database facet system
- **THEN** the read-time computed field MUST NOT be included in the index because it has no persisted value

### Requirement: On-Demand Evaluation Mode
Computed fields configured with `evaluateOn: demand` MUST only be evaluated when explicitly requested via an API query parameter (e.g., `_computed=true` or `_fields=computedFieldName`). This mode is intended for expensive computations such as cross-register aggregations.

#### Scenario: Demand-mode field excluded by default
@e2e exclude _computed is an API query parameter the object view never sends
- **GIVEN** a computed field `gemiddelde_score` with `evaluateOn: demand`
- **WHEN** an object is fetched via the API without `_computed=true`
- **THEN** the computed field MUST NOT appear in the response

#### Scenario: Demand-mode field included when requested
@e2e exclude _computed=true is an API query parameter the object view never sends
- **GIVEN** a computed field `gemiddelde_score` with `evaluateOn: demand`
- **WHEN** an object is fetched with query parameter `_computed=true`
- **THEN** ComputedFieldHandler MUST evaluate the expression and include it in the response

#### Scenario: Demand-mode field requested via _fields parameter
@e2e exclude _fields is an API query parameter the object view never sends
- **GIVEN** a computed field `gemiddelde_score` with `evaluateOn: demand`
- **WHEN** an object is fetched with `_fields=naam,gemiddelde_score`
- **THEN** only `naam` and the evaluated `gemiddelde_score` MUST appear in the response

### Requirement: Cross-Field References Within the Same Object
Computed expressions MUST be able to reference any property of the same object by name. All non-computed properties of the object MUST be available as Twig variables in the expression context. Computed fields MUST be evaluated in dependency order so that a computed field MAY reference another computed field that has already been evaluated.

#### Scenario: Reference multiple fields in one expression
- **GIVEN** a schema `facturen` with properties `aantal` (integer), `prijs_per_stuk` (number), and `korting` (number)
- **WHEN** a computed field `totaal` has expression `{{ (aantal * prijs_per_stuk) - korting }}`
- **THEN** all three source fields MUST be available in the Twig context
- **AND** the expression MUST evaluate correctly
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\ComputedFieldPassScenarioTest::testReferenceMultipleFieldsInOneExpression

#### Scenario: Computed field references another computed field
- **GIVEN** computed field `subtotaal` with expression `{{ aantal * prijs_per_stuk }}` (order 1)
- **AND** computed field `totaal` with expression `{{ subtotaal - korting }}` (order 2)
- **WHEN** the object is saved with `aantal: 5`, `prijs_per_stuk: 100`, `korting: 50`
- **THEN** `subtotaal` MUST be evaluated first, yielding `500`
- **AND** `totaal` MUST be evaluated second, yielding `450`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\ComputedFieldPassScenarioTest::testComputedFieldReferencesAnotherComputedField

#### Scenario: Missing source property defaults to null
- **GIVEN** a computed expression `{{ optionele_toeslag|default(0) + bedrag }}`
- **WHEN** the object has no `optionele_toeslag` property set
- **THEN** the Twig `default` filter MUST provide `0` and the expression MUST evaluate without error
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testTheDefaultFilterFillsAMissingSourceProperty (phpunit)

### Requirement: Cross-Object Reference Lookups
Computed expressions MUST support referencing properties of related objects via the `_ref` namespace. When a schema property holds a UUID reference to another object, ComputedFieldHandler MUST resolve that reference and make the referenced object's data available under `_ref.propertyName` in the Twig context. Resolution is one level deep: a referenced object's own references are not followed, so a nested value is readable only when the referenced object stores it itself.

#### Scenario: Lookup a property from a referenced object
- **GIVEN** schema `orders` with property `klant` (UUID reference to schema `klanten`)
- **AND** a computed property `klant_naam` with expression `{{ _ref.klant.naam }}`
- **WHEN** the order references a klant object with `naam: "Gemeente Utrecht"`
- **THEN** ComputedFieldHandler MUST resolve the klant UUID via MagicMapper.find()
- **AND** `klant_naam` MUST be computed as `Gemeente Utrecht`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testLookupAPropertyFromAReferencedObject

#### Scenario: Null reference returns empty data
- **GIVEN** a computed field referencing `{{ _ref.klant.naam }}`
- **WHEN** the `klant` property is null (no reference set)
- **THEN** `_ref.klant` MUST resolve to an empty array
- **AND** the expression MUST evaluate to an empty string (not throw an error)
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testNullReferenceReturnsEmptyData

#### Scenario: Nested cross-reference within depth limit
- **GIVEN** an order references a customer, and the customer stores `organisation_name` itself
- **AND** a computed field uses `{{ _ref.customer.organisation_name }}`
- **WHEN** the order is saved
- **THEN** the customer is looked up once and the stored `organisation_name` is the computed value
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testANestedValueIsReadFromTheReferencedObjectItself

#### Scenario: Cross-reference exceeding MAX_REF_DEPTH
- **GIVEN** an order references a customer, and the customer holds a reference to an organisation
- **AND** a computed field uses `{{ _ref.customer.organisation.name }}`
- **WHEN** ComputedFieldHandler resolves the references
- **THEN** only the customer is looked up (one level); the organisation is not followed
- **AND** the expression renders an empty value instead of throwing an error
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testAReferenceOfAReferencedObjectIsNotFollowed

#### Scenario: Referenced object does not exist
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a computed field references `{{ _ref.klant.naam }}`
- **AND** the klant UUID points to a deleted or non-existent object
- **WHEN** MagicMapper.find() throws DoesNotExistException
- **THEN** `_ref.klant` MUST resolve to an empty array
- **AND** the error MUST be logged at debug level

### Requirement: Aggregation Functions Across Related Objects
Computed expressions MUST support aggregation over collections of related objects. When a property references an array of UUIDs (one-to-many relation), the system MUST resolve all referenced objects and provide aggregation functions (SUM, COUNT, AVG, MIN, MAX) as Twig functions or filters.

#### Scenario: COUNT of related objects
- **GIVEN** schema `projecten` with property `taken` (array of UUID references to schema `taken`)
- **AND** a computed field `aantal_taken` with expression `{{ taken|length }}`
- **WHEN** `taken` contains 5 UUIDs
- **THEN** `aantal_taken` MUST be computed as `5`
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testCountOfRelatedObjects

#### Scenario: SUM of a property across related objects
- **GIVEN** schema `projects` with property `tasks` (array of references to schema `tasks`)
- **AND** a computed field `total_hours` with expression `{{ _ref_list.tasks|map(t => t.hours)|reduce((carry, v) => carry + v, 0) }}`
- **WHEN** the referenced tasks have hours values `[8, 4, 6, 2]`
- **THEN** `total_hours` MUST be computed as `20`
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldReferenceScenarioTest.php::testSumAndAverageAcrossRelatedObjects (phpunit)

#### Scenario: AVG of a property across related objects
- **GIVEN** a computed field `average_score` with expression `{{ _ref_list.reviews|map(r => r.score)|reduce((c, v) => c + v, 0) / (_ref_list.reviews|length) }}`
- **WHEN** scores are `[8, 7, 9]`
- **THEN** `average_score` MUST be computed as `8`
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldReferenceScenarioTest.php::testSumAndAverageAcrossRelatedObjects (phpunit)

#### Scenario: Empty collection returns zero for aggregation
- **GIVEN** a computed field aggregating over `_ref_list.tasks`, the AVG expression guarded with `(_ref_list.tasks|length) > 0 ? ... : 0`
- **WHEN** the `tasks` array is empty
- **THEN** `_ref_list.tasks` MUST be an empty list
- **AND** COUNT MUST return `0`
- **AND** SUM MUST return `0`
- **AND** the guarded AVG MUST return `0` (an unguarded division by zero is a failed evaluation and leaves the field null)
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldReferenceScenarioTest.php::testEmptyCollectionReturnsZeroForAggregation (phpunit)

### Requirement: String, Date, and Math Operations
The Twig sandbox security policy MUST allow a curated set of filters and functions for common string, date, and mathematical operations. The allowed operations MUST cover the most common use cases identified in competitive analysis (NocoDB provides 65 functions; OpenRegister targets the 80/20 set via Twig's built-in capabilities).

#### Scenario: String operations
- **GIVEN** allowed Twig filters include `upper`, `lower`, `trim`, `split`, `join`, `slice`, `first`, `last`, `replace`, `format`, `length`
- **WHEN** a computed expression uses `{{ voornaam|upper }}`
- **THEN** the expression MUST evaluate successfully within the sandbox
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testAnUpperFilterEvaluatesInTheSandbox (phpunit)

#### Scenario: Date operations
- **GIVEN** allowed Twig filters include `date`, `date_modify`
- **WHEN** a computed expression uses `{{ ingangsdatum|date_modify('+6 months')|date('Y-m-d') }}`
- **THEN** the date arithmetic MUST be performed correctly
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testDateModifyAndDateComputeADate (phpunit)

#### Scenario: Math operations
- **GIVEN** allowed Twig functions include `max`, `min`, `range`
- **AND** allowed filters include `abs`, `round`, `number_format`
- **WHEN** a computed expression uses `{{ (bedrag * 1.21)|round(2) }}`
- **THEN** the result MUST be rounded to 2 decimal places
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testRoundRoundsToTwoDecimals (phpunit)

#### Scenario: Conditional logic using Twig ternary
- **GIVEN** a computed expression `{{ status == 'actief' ? 'Ja' : 'Nee' }}`
- **WHEN** `status` is `actief`
- **THEN** the result MUST be `Ja`
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testATernaryAnswersJaForActief (phpunit)

#### Scenario: Disallowed filter is blocked by sandbox
- **GIVEN** a computed expression attempts to use a filter not in the security policy (e.g., `{{ data|raw }}`)
- **WHEN** the expression is evaluated
- **THEN** the Twig SandboxExtension MUST throw a SecurityError
- **AND** ComputedFieldHandler MUST catch the error, log a warning, and return null
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testTheRawFilterIsRefusedLoggedAndNull (phpunit)

### Requirement: Error Handling for Invalid Expressions
Expression evaluation errors MUST NOT prevent object save or read operations. ComputedFieldHandler MUST catch all Throwable exceptions during evaluation, log a structured warning, and return null for the computed field. The object MUST still be saved or returned successfully with the computed field set to null.

#### Scenario: Division by zero
- **GIVEN** a computed expression `{{ total / count }}`
- **WHEN** `count` is `0`
- **THEN** the computed value MUST be null
- **AND** a warning MUST be logged with context including `propertyName`, `expression`, and the error message
- **AND** the object MUST still be saved/returned successfully
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testDivisionByZeroIsNullAndLogged (phpunit)

#### Scenario: Reference to non-existent property
- **GIVEN** a computed expression `{{ nonExistentField * 2 }}`
- **WHEN** `nonExistentField` is not present in the object data
- **THEN** Twig MUST treat it as null
- **AND** the computed value MUST be null or an empty string
- @e2e exclude evaluation behaviour with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ComputedFieldSafetyScenarioTest::testReferenceToNonExistentProperty

#### Scenario: Syntax error in Twig expression
- **GIVEN** a computed expression `{{ bedrag * }}`
- **WHEN** the expression is compiled by Twig
- **THEN** a Twig SyntaxError MUST be caught
- **AND** the computed value MUST be null
- **AND** a warning MUST be logged with the syntax error details
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testASyntaxErrorIsNullAndLogged (phpunit)

#### Scenario: Type mismatch in expression
- **GIVEN** a computed expression `{{ naam * 2 }}` where `naam` is a string
- **WHEN** the expression is evaluated
- **THEN** Twig MUST handle the type mismatch
- **AND** ComputedFieldHandler MUST return null and log the error
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testATypeMismatchIsNullAndLogged (phpunit)

#### Scenario: Error in one computed field does not affect others
- **GIVEN** a schema with computed fields `a` (valid expression) and `b` (invalid expression)
- **WHEN** both fields are evaluated during save
- **THEN** field `a` MUST compute successfully
- **AND** field `b` MUST be null due to the error
- **AND** the object MUST still be saved with `a`'s computed value and `b` as null
- @e2e exclude covered by tests/Unit/Service/Object/SaveObject/ComputedFieldEvaluationGoldenTest.php::testAFailingFieldDoesNotAffectAValidOne (phpunit)

### Requirement: Circular Dependency Detection
The system MUST detect circular dependencies between computed fields before evaluation and MUST refuse to evaluate fields involved in cycles. A computed field that depends on itself (directly or transitively) MUST produce a null value and a logged error.

One exception: a MATERIALISED calculation (`materialise: true`) that reads its own name directly reads the value stored before this evaluation, not its own result, so that self-edge MUST NOT count as a cycle. This is how a default (`coalesce(startDate, now)`) and a write-once stamp (`coalesce(breachedAt, now)`, the DSAR register under ADR-031) are written. A virtual calculation has no stored value, so its self-reference stays a cycle, and a materialised calculation that reaches itself through another calculation is still refused.

#### Scenario: Direct self-reference
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a computed field `a` with expression `{{ a + 1 }}`
- **WHEN** ComputedFieldHandler evaluates the field
- **THEN** the field MUST NOT enter an infinite loop
- **AND** the value MUST be null
- **AND** a warning MUST be logged: circular dependency detected

#### Scenario: A materialised calculation may read its own stored value
- **GIVEN** a materialised calculation `startDate` with expression `{ "coalesce": [ { "prop": "startDate" }, { "now": [] } ] }`
- **WHEN** the schema's `x-openregister-calculations` annotation is validated on import or save
- **THEN** no `calculation-cycle` error MUST be reported and nothing MUST be logged as invalid
- **AND** on save the calculation MUST keep a stored `startDate` and fill in today when there is none
- @e2e exclude schema validation and evaluation with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ComputedFieldSafetyScenarioTest::testAMaterialisedCalculationMayReadItsOwnStoredValue

#### Scenario: A stored self-read inside a real cycle is still refused
- **GIVEN** materialised calculations `a` = `coalesce(a, b)` and `b` = `a`
- **WHEN** the annotation is validated
- **THEN** the cycle `a -> b -> a` MUST be reported as `calculation-cycle`
- @e2e exclude schema validation with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ComputedFieldSafetyScenarioTest::testAStoredSelfReadInsideARealCycleIsStillRefused

#### Scenario: Indirect circular reference (A depends on B, B depends on A)
- **GIVEN** computed field `a` with expression `{{ b * 2 }}` and computed field `b` with expression `{{ a + 1 }}`
- **WHEN** the evaluation order is determined
- **THEN** the system MUST detect the cycle
- **AND** both fields MUST evaluate to null
- **AND** a warning MUST be logged identifying the cycle
- @e2e exclude evaluation behaviour with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ComputedFieldSafetyScenarioTest::testIndirectCircularReference

#### Scenario: Valid dependency chain is not flagged
- **GIVEN** computed field `subtotaal` depends on `aantal` and `prijs`, and `totaal` depends on `subtotaal`
- **WHEN** dependency analysis runs
- **THEN** no circular dependency MUST be detected
- **AND** evaluation MUST proceed in topological order: `subtotaal` first, then `totaal`
- @e2e exclude evaluation behaviour with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ComputedFieldSafetyScenarioTest::testValidDependencyChainIsNotFlagged

### Requirement: Performance and Caching
Computed field evaluation MUST NOT significantly degrade API response times. For `evaluateOn: read` fields, the system SHOULD use Nextcloud's ICacheFactory to memoize computed values based on object data hash. For `evaluateOn: save` fields, no runtime evaluation cost exists since values are pre-computed. Template compilation MUST be cached within the request lifecycle to avoid redundant Twig parsing.

#### Scenario: Twig template compilation caching within request
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with 3 computed fields sharing similar expressions
- **WHEN** ComputedFieldHandler evaluates all 3 fields for one object
- **THEN** each unique expression MUST be compiled once (keyed by `md5(expression)`)
- **AND** subsequent evaluations of the same expression MUST reuse the compiled template

#### Scenario: APCu memoization for read-time computed fields
@e2e exclude a cache-hit property of APCu memoisation; the rendered value is identical either way
- **GIVEN** a computed field with `evaluateOn: read` and a deterministic expression
- **WHEN** the same object is fetched twice within the cache TTL
- **THEN** the second fetch SHOULD return the memoized value from ICacheFactory without re-evaluation
- **AND** the cache key MUST include the object UUID and data hash to invalidate on changes

#### Scenario: Bulk evaluation performance target
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a list endpoint returning 100 objects, each with 3 read-time computed fields
- **WHEN** ComputedFieldHandler evaluates all 300 expressions
- **THEN** total evaluation time SHOULD remain under 500ms for simple expressions (concatenation, arithmetic)

#### Scenario: Cross-reference resolution is the performance bottleneck
@e2e exclude a database query-count/performance property; not observable in the page
- **GIVEN** a computed field that uses `_ref` to look up a related object
- **WHEN** 50 objects each reference a different klant
- **THEN** ComputedFieldHandler MUST issue at most 50 database queries (one per unique reference)
- **AND** the system SHOULD batch or cache reference lookups within a single request

### Requirement: Computed Fields as Read-Only in the API
Computed properties MUST be exposed in API responses as regular fields but MUST be marked as `readOnly` in the OpenAPI specification. Any user-provided values for `evaluateOn: save` computed fields MUST be silently overwritten by the computed result. For `evaluateOn: read` fields, user-provided values MUST be ignored entirely since they are not persisted.

#### Scenario: Computed field appears in API response
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a computed field `volledigeNaam` with `evaluateOn: save`
- **WHEN** an object is fetched via `GET /api/objects/{register}/{schema}/{id}`
- **THEN** the response MUST include `volledigeNaam` with its computed value
- **AND** the OpenAPI schema MUST declare `volledigeNaam` as `readOnly: true`

#### Scenario: Computed field in list response
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a schema with computed fields
- **WHEN** objects are listed via `GET /api/objects/{register}/{schema}`
- **THEN** all computed fields (save-time and read-time) MUST appear in each object's data

#### Scenario: ValidationHandler skips computed fields during input validation
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a computed field `bedrag_incl_btw`
- **WHEN** a POST or PUT request does not include `bedrag_incl_btw`
- **THEN** ValidationHandler MUST NOT flag it as a missing required field
- **AND** the computed value MUST be populated by ComputedFieldHandler

### Requirement: Computed Fields in the UI
Computed properties MUST be displayed as read-only fields in the object edit form. They MUST be visually distinguished from editable fields to prevent user confusion. The UI MUST show the current computed value and update it after save operations.

#### Scenario: Display computed field in edit form
- **GIVEN** a computed property `volledigeNaam`
- **WHEN** the user views the object edit form
- **THEN** `volledigeNaam` MUST be displayed as a read-only field with visual distinction (e.g., gray background, lock icon)
- **AND** the field MUST NOT be editable

#### Scenario: Computed field updates after save
- **GIVEN** the user changes `achternaam` from `de Vries` to `van Dijk` in the edit form
- **WHEN** the user saves the object
- **THEN** the response MUST include the recomputed `volledigeNaam: "Jan van Dijk"`
- **AND** the UI MUST display the updated value

#### Scenario: Computed field tooltip shows expression
- **GIVEN** a computed property with `computed.description: "Voornaam + achternaam"`
- **WHEN** the user hovers over the computed field
- **THEN** a tooltip SHOULD display the description explaining how the value is derived

### Requirement: Custom Twig Function Registration
Developers MUST be able to register custom Twig functions and filters for use in computed expressions via the existing MappingExtension infrastructure. Custom functions MUST be added to the sandbox security policy's allowed list. The system MUST NOT require a separate extension registry for computed fields; it MUST reuse the MappingExtension that already provides filters like `b64enc`, `json_decode`, `zgw_enum` and functions like `executeMapping`, `generateUuid`.

#### Scenario: Register a custom filter via MappingExtension
@e2e exclude needs a developer to add a filter to MappingExtension in PHP; no screen registers one
- **GIVEN** a developer adds a new filter `format_postcode` to MappingExtension
- **AND** the filter is added to the sandbox SecurityPolicy's allowed filters list in ComputedFieldHandler
- **WHEN** a computed expression uses `{{ postcode|format_postcode }}`
- **THEN** the custom filter MUST be invoked and its return value used as the computed result

#### Scenario: Custom function not in sandbox policy is blocked
@e2e exclude needs a developer to register a PHP Twig function; no screen registers one
- **GIVEN** a Twig function `dangerousFunction` is registered in MappingExtension but NOT added to the sandbox policy
- **WHEN** a computed expression uses `{{ dangerousFunction() }}`
- **THEN** the sandbox MUST block execution
- **AND** a SecurityError MUST be caught and logged

#### Scenario: Built-in mapping functions available in computed context
- **GIVEN** the existing `generateUuid` function is in the sandbox allowed list
- **WHEN** a computed expression uses `{{ generateUuid() }}`
- **THEN** the function MUST generate and return a valid UUID
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testBuiltInMappingFunctionsAvailableInComputedContext

### Requirement: Migration When Formula Changes
When a computed field's expression is modified on a schema, all existing objects with `evaluateOn: save` MUST be recalculated. The system MUST support batch recalculation via a Nextcloud background job (IJobList) to avoid blocking schema update requests. For `evaluateOn: read` fields, no migration is needed since values are computed fresh on every read.

#### Scenario: Expression change triggers batch recalculation job
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema with 10,000 objects and a save-time computed field `volledigeNaam`
- **WHEN** an admin changes the expression from `{{ voornaam }} {{ achternaam }}` to `{{ achternaam }}, {{ voornaam }}`
- **THEN** the schema update MUST succeed immediately
- **AND** a Nextcloud QueuedJob MUST be enqueued to recalculate `volledigeNaam` for all 10,000 objects
- **AND** the job MUST process objects in batches to avoid memory exhaustion

#### Scenario: New computed field added to existing schema
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema with 500 existing objects
- **WHEN** a new computed field `initialen` with `evaluateOn: save` is added
- **THEN** a background job MUST compute `initialen` for all 500 existing objects
- **AND** objects fetched before the job completes MUST show null for `initialen`

#### Scenario: Computed field removed from schema
- **GIVEN** a schema with a computed field `volledigeNaam` stored on 1,000 objects
- **WHEN** the `computed` attribute is removed from the property definition
- **THEN** existing stored values MUST remain in the object data (no destructive cleanup)
- **AND** the field MUST become a regular editable field
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testComputedFieldRemovedFromSchema

### Requirement: Audit Trail for Computed Values
Changes to computed field values MUST be tracked in the audit trail just like manually-entered values. The audit trail MUST record the previous and new computed values, and MUST indicate, by naming the field under `computedFields`, that the change was system-generated (by the computed field engine) rather than user-initiated.

#### Scenario: Computed value change recorded in audit trail
- **GIVEN** an object with computed `fullName: "Jan de Vries"`
- **WHEN** `surname` is updated to `van Dijk`, causing `fullName` to recompute to `"Jan van Dijk"`
- **THEN** the audit trail entry MUST include the change from `"Jan de Vries"` to `"Jan van Dijk"` for `fullName`
- **AND** the entry MUST name `fullName` under `computedFields`, which marks that change as made by the computed field engine and not typed by a user
- @e2e exclude engine behaviour with no screen of its own; asserted by phpunit:Db\AuditTrail\ComputedChangeMarkerTest::testARecomputedFieldIsNamedAndAUserFieldIsNot

#### Scenario: Batch recalculation audit trail
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a formula change triggers batch recalculation of 100 objects
- **WHEN** the background job processes each object
- **THEN** each object MUST receive an audit trail entry for the computed field change
- **AND** the audit trail MUST reference the schema change that triggered the recalculation

#### Scenario: Read-time computed fields are NOT audited
- **GIVEN** a computed field with `evaluateOn: read`
- **WHEN** the computed value changes because source data changed
- **THEN** no audit trail entry MUST be created for the read-time computed field (since it is never persisted)
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:SaveObject\ComputedFieldReferenceScenarioTest::testReadTimeComputedFieldsAreNotAudited

### Requirement: Import and Export Behavior
During data import, computed field values in the import payload MUST be ignored for `evaluateOn: save` fields (they will be recomputed). During export, computed field values MUST be included in the exported data with a metadata indicator that they are computed.

#### Scenario: Import ignores computed field values
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a CSV import contains a column `volledigeNaam` matching a computed field
- **WHEN** ImportService processes the row
- **THEN** the imported value for `volledigeNaam` MUST be discarded
- **AND** ComputedFieldHandler MUST compute the value from `voornaam` and `achternaam`

#### Scenario: Export includes computed field values
- **GIVEN** a schema with computed field `bedrag_incl_btw` with `evaluateOn: save`
- **WHEN** objects are exported via the API
- **THEN** the export MUST include `bedrag_incl_btw` with its computed value
- **AND** export metadata SHOULD indicate which fields are computed

#### Scenario: Import with missing source fields for computed expression
- **GIVEN** a computed field depends on `voornaam` and `achternaam`
- **WHEN** an import row has `voornaam: "Piet"` but no `achternaam`
- **THEN** the computed field MUST evaluate with `achternaam` as null/empty
- **AND** `volledigeNaam` MUST be computed as `Piet ` (trailing space from expression)
- @e2e exclude evaluation behaviour with no screen of its own; asserted by phpunit:Service\Object\SaveObject\ComputedFieldSafetyScenarioTest::testImportWithMissingSourceFieldsForComputedExpression

### Requirement: Interaction with Schema Hooks
Computed field evaluation MUST occur BEFORE schema hooks fire on `creating` and `updating` events. This ensures that hook workflows receive the fully-computed object data. Schema hooks (as defined in the schema-hooks spec) MAY further modify computed field values via their `modified` response status.

#### Scenario: Hook receives computed values
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a schema with a save-time computed field `volledigeNaam` and a sync hook on `creating`
- **WHEN** an object is created
- **THEN** ComputedFieldHandler MUST evaluate `volledigeNaam` BEFORE HookExecutor dispatches the `creating` event
- **AND** the CloudEvent payload's `data.object` MUST include the computed `volledigeNaam` value

#### Scenario: Hook modifies a computed value
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a sync hook on `creating` returns `{"status": "modified", "data": {"volledigeNaam": "Dr. Jan de Vries"}}`
- **WHEN** the hook response is processed
- **THEN** the modified value MUST override the computed value
- **AND** the object MUST be saved with `volledigeNaam: "Dr. Jan de Vries"`

#### Scenario: Async hook on created event receives computed values
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** an async hook on the `created` event
- **WHEN** the object is saved with computed fields
- **THEN** the CloudEvent payload MUST include all computed field values as they were saved

### REQ-001: The system SHALL provide an OCC command that re-evaluates and persists every materialised calculation declared by a (register, schema) pair

The system SHALL provide an OCC command that re-evaluates and persists every materialised calculation declared by a (register, schema) pair.

> Added by retrofit-2026-05-24-2b-command-repair-middleware (archived).

`occ openregister:rematerialise-calculations <register> <schema> [--dry-run]` iterates every object in the (register, schema) magic table, re-evaluates each materialised calculation declared in the schema's `configuration.x-openregister-calculations` map, and persists the new value when the result differs from the stored value. A calculation is "materialised" when its declaration in the calculations map satisfies `materialise === true`; non-materialised entries are skipped.

The command is implemented in `OCA\OpenRegister\Command\RematerialiseCalculationsCommand`. It accepts two required arguments (`register` and `schema`, each resolvable by slug, uuid, or id) and one optional flag (`--dry-run`). On invocation it:
1. Resolves register and schema via `RegisterMapper::find()` / `SchemaMapper::find()` with `_multitenancy: false`; lookup failures emit `<error>` to stderr and return `Command::FAILURE`.
2. Reads the calculations map via `getCalculations(schema)` (returns `$schema->getConfiguration()['x-openregister-calculations']` or null). Null or empty map → writes `<comment>Schema declares no x-openregister-calculations — nothing to do.</comment>` and exits `Command::SUCCESS`.
3. Filters the map to materialised names. Empty list → writes `<comment>No materialised calculations declared — nothing to do.</comment>` and exits `Command::SUCCESS`.
4. Pulls all entities (capped at 100,000 per run) via `MagicMapper::findAllInRegisterSchemaTable(register, schema, limit: 100000)`.
5. For each entity, builds an evaluation payload by injecting the synthetic `@self` metadata block (`id`, `uuid`, `register`, `schema`, `owner`, `created`, `updated`) into the object data via `withSelf()`. Created/updated are formatted as `DateTimeInterface::ATOM` strings (null when absent).
6. For each materialised calculation: calls `CalculationEvaluator::evaluate(payload, expression)`. `DateTimeInterface` results are normalised to ATOM strings. The stored value at `$data[$name]` is compared against the new value using `!==`; a difference marks the entity as `changed`. Per-calculation evaluation errors are counted in `$failed`, written as `<error>! <name> on <uuid>: <message></error>`, and do not abort the iteration.
7. When `--dry-run` is absent and the entity is changed, the new data is persisted via `ObjectService::saveObject(object: $data, register: $entity->getRegister(), schema: $entity->getSchema(), uuid: $entity->getUuid())`. Save failures are written as `<error>save failed on <uuid>: <message></error>` and counted in `$failed`.

The final line reports `<info>Touched <touched>, unchanged <unchanged>, failed <failed></info>`. Exit status is `Command::FAILURE` when `$failed > 0`, else `Command::SUCCESS`.

#### Scenario: Re-materialise a changed expression across the schema
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it
- **GIVEN** a schema with `x-openregister-calculations: { totalIncl: { materialise: true, expression: "<expr-v2>" } }` whose expression was just changed from v1 to v2
- **AND** 500 objects exist in the register × schema table, all carrying the v1-evaluated value of `totalIncl`
- **WHEN** the admin runs `occ openregister:rematerialise-calculations <register> <schema>`
- **THEN** the command loads all 500 entities, evaluates v2 with the `@self`-augmented payload, and saves each entity via `ObjectService::saveObject()` where the new value differs from the stored value
- **AND** the final line reports `Touched 500, unchanged 0, failed 0`
- **AND** the command exits `Command::SUCCESS` (0)

#### Scenario: Dry-run reports diffs without persisting
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it
- **GIVEN** 100 entities where v2 evaluation produces a value different from the stored v1 value
- **WHEN** the admin runs `occ openregister:rematerialise-calculations <register> <schema> --dry-run`
- **THEN** every entity is evaluated and counted as `touched`
- **AND** `ObjectService::saveObject()` is NEVER called
- **AND** the final line reports `Touched 100, unchanged 0, failed 0`

#### Scenario: DateTime calculation result is normalised to ATOM
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it
- **GIVEN** a materialised calculation whose expression returns a `\DateTime` instance (e.g. `vervaldatum = ingangsdatum + 1 year`)
- **WHEN** the command evaluates it for a given entity
- **THEN** the `\DateTime` result is converted via `->format(DateTimeInterface::ATOM)` before comparison and storage
- **AND** the persisted value is the ATOM string, not the object

#### Scenario: Evaluation failure on a single entity does not abort the batch
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it; the outcome is stderr output and an exit code
- **GIVEN** a calculation whose expression throws on entity `<uuid-bad>`
- **WHEN** the command evaluates that entity
- **THEN** `! <name> on <uuid-bad>: <message>` is written to stderr
- **AND** `$failed` is incremented
- **AND** the loop continues with the next entity
- **AND** the final command exits `Command::FAILURE` (because `$failed > 0`)

### Requirement: Save-Time Materialisation of Declared Calculations

When a schema declares an `x-openregister-calculations` configuration block, the system MUST materialise each calculation marked `materialise: true` into the object payload before the object is persisted, on both create and update. Materialisation MUST run during the `ObjectCreatingEvent` / `ObjectUpdatingEvent` (pre-persist) phase via `CalculationOnSaveListener`. The listener MUST iterate calculations in declaration order (a later calculation MAY reference an earlier one; the validator's cycle check guarantees the graph is acyclic), evaluate each expression through `CalculationEvaluator`, and write the serialised result back into the object data. The listener MUST NOT abort the save when an individual calculation fails.

#### Scenario: Materialise a calculation into the payload on create
- **GIVEN** a schema whose configuration declares `x-openregister-calculations` with an entry `total` having `materialise: true` and an expression over other fields
- **WHEN** an object is created and `ObjectCreatingEvent` fires
- **THEN** `CalculationOnSaveListener::handle()` MUST invoke `process()` with the new object
- **AND** the evaluated value MUST be written into the object data under key `total`
- **AND** the materialised value MUST be present in the persisted object
- @e2e exclude save-path listener, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Listener\CalculationOnSaveGoldenTest::testCreateOutcomes

#### Scenario: Re-materialise on update
- **GIVEN** an existing object with a materialised calculation `total`
- **WHEN** the object is updated and `ObjectUpdatingEvent` fires
- **THEN** `CalculationOnSaveListener::handle()` MUST invoke `process()` with the new object state (`getNewObject()`)
- **AND** `total` MUST be recomputed from the updated source data
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Listener\CalculationOnSaveListenerSequenceTest::testUpdateStillRecomputesCalculationsWithoutASequence

#### Scenario: Only `materialise: true` entries are written
@e2e exclude a non-materialised calculation entry can only be written in schema JSON; the property form always materialises
- **GIVEN** a calculations block containing one entry with `materialise: true` and one with `materialise` unset or false
- **WHEN** the object is saved
- **THEN** only the `materialise: true` entry MUST be written into the payload
- **AND** the non-materialised entry MUST be skipped

#### Scenario: Synthetic `@self` metadata is available during evaluation but stripped before persist
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a calculation expression that references `@self.created` or `@self.uuid`
- **WHEN** `process()` builds the evaluation context
- **THEN** it MUST inject a `@self` array containing `id`, `uuid`, `register`, `schema`, `owner`, and ISO-8601 `created` / `updated` (null when the entity timestamp is null)
- **AND** the expression MUST resolve `@self.*` references against that block
- **AND** the `@self` key MUST be removed from the data before the payload is persisted (it is a runtime aid, not user data)

#### Scenario: No-op save does not rewrite the payload
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** a materialised calculation whose recomputed value equals the value already stored
- **WHEN** `process()` runs
- **THEN** the listener MUST NOT call `setObject()` (the payload is only re-set when at least one materialised value actually changed)

#### Scenario: Per-calculation evaluation error is logged and skipped
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** one calculation whose expression raises an `EvaluationException`
- **WHEN** `process()` evaluates the calculations in order
- **THEN** the failing calculation MUST be skipped
- **AND** a WARNING MUST be logged via `LoggerInterface` including the calculation name, the object UUID, and the error message
- **AND** the remaining calculations MUST still be evaluated and the object MUST still be saved successfully

#### Scenario: DateTime results are serialised to ATOM
@e2e exclude asserts the stored ATOM string format; only the raw API payload shows it
- **GIVEN** a calculation that returns a `DateTimeInterface` value
- **WHEN** the result is written into the payload
- **THEN** `serialise()` MUST format it as an ATOM (`DATE_ATOM`) string
- **AND** non-DateTime values MUST be stored unchanged

#### Scenario: Schema without a calculations block is a no-op
@e2e exclude asserts an internal no-op of the calculation processor; nothing changes on screen
- **GIVEN** a schema whose configuration does not contain `x-openregister-calculations` (or contains a non-array value)
- **WHEN** an object of that schema is saved
- **THEN** `getCalculations()` MUST return null and `process()` MUST return without modifying the payload

#### Notes
- `loadSchema()` resolves the object's schema via `SchemaMapper::find($ref, _multitenancy: false)`; an unresolvable or empty schema reference yields a null schema and the listener returns early. The `_multitenancy: false` flag is a system-level lookup (the listener is not user-scoped) — see the change Notes for the multitenancy-boundary follow-up.
- This listener consumes the JSON-AST `x-openregister-calculations` annotation (archived change `2026-04-29-calculations-annotation`), which is the declarative sibling of the `computed.expression` form covered by the main spec's "Save-Time Evaluation" requirement. Both materialise derived values at save time.

### Requirement: JSON-AST calculation expressions MUST be evaluated by a pure-function evaluator
OpenRegister MUST provide a JSON-AST derivation engine, distinct from the Twig-based
`ComputedFieldHandler`. `CalculationEvaluator::evaluate(array $object, mixed $expression)` MUST
accept a bare scalar (resolved through `PlaceholderResolver`) or a single-key `{ "<op>": <args> }`
array, dispatching on the key. An alias MUST be accepted identically to its symbol form at
validation and at evaluation. The evaluator MUST be side-effect-free, and a malformed expression
MUST raise an `EvaluationException`, never return a silent default.

#### Scenario: The recognised v1 vocabulary
@e2e exclude a code-level parity property between the PHP validator and evaluator, plus absence of I/O
- **GIVEN** an expression whose operator key is one of `prop`, `lit`, `concat`, `if`, `not`, `and`, `or`, `+ - * / %`, the aliases `add` (`+`), `sub` (`-`), `mul` (`*`), `div` (`/`), `eq ne lt lte gt gte`, `now`, `diffDays`, `formatDate` or `dateDiff`
- **WHEN** it is validated and then evaluated
- **THEN** both MUST accept it, and the validator and the evaluator MUST NOT disagree on which operator names are valid
- **AND** any other key, a non-numeric arithmetic operand, a zero divisor or an unknown `dateDiff` unit MUST raise an `EvaluationException`
- **AND** evaluation MUST perform no I/O and no database access

#### Scenario: Single-key dispatch on a known operator
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the expression `{ "+": [{ "prop": "aantal" }, 1] }` and an object `{ "aantal": 4 }`
- **WHEN** `evaluate()` is called
- **THEN** the result MUST be `5`

#### Scenario: The mul alias dispatches identically to the * operator
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the expression `{ "mul": [{ "prop": "aantal" }, 3] }` and an object `{ "aantal": 4 }`
- **WHEN** `evaluate()` is called
- **THEN** the result MUST be `12`, identical to `{ "*": [{ "prop": "aantal" }, 3] }`

#### Scenario: add/sub/div aliases dispatch identically to their symbol forms
- **GIVEN** the expressions `{ "add": [2, 3] }`, `{ "sub": [5, 2] }`, `{ "div": [10, 2] }`
- **WHEN** each is evaluated
- **THEN** the results MUST be `5`, `3`, `5` respectively, identical to `+`/`-`/`/`
- @e2e exclude covered by tests/Unit/Service/Calculation/ArithmeticAliasesTest.php::testAddSubAndDivGiveFiveThreeAndFiveLikeTheirSymbols (phpunit)

#### Scenario: Bare scalar resolves through the placeholder resolver
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the expression is the string `"$now"` (a placeholder, not an array)
- **WHEN** `evaluate()` is called
- **THEN** the value MUST be resolved by the shared `PlaceholderResolver` and returned as-is for non-placeholder scalars

#### Scenario: Dotted-path and @self property resolution
- **GIVEN** an object whose `@self` metadata was injected by the on-save listener
- **WHEN** the expression `{ "prop": "@self.created" }` is evaluated
- **THEN** the value at the dotted path MUST be returned
- **AND** a path that does not exist MUST resolve to null rather than raising
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Calculation\EvaluatorScenarioTest::testDottedPathAndSelfPropertyResolution

#### Scenario: Expression with more than one top-level key is rejected
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the expression `{ "+": [1, 2], "-": [3] }` (two keys)
- **WHEN** `evaluate()` is called
- **THEN** an `EvaluationException` MUST be raised stating the expression must be a single-key object

#### Scenario: Arithmetic guards reject non-numeric and zero-divisor operands
- **GIVEN** the expression `{ "/": [{ "prop": "a" }, { "prop": "b" }] }`
- **WHEN** `b` resolves to `0`
- **THEN** an `EvaluationException` MUST be raised requiring non-zero numeric operands
- **AND** when any operand of `+ - * %` (or their aliases) is non-numeric an `EvaluationException` MUST be raised
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\EvaluatorScenarioTest::testArithmeticGuardsRejectNonNumericAndZeroDivisorOperands

#### Scenario: Comparison normalises ISO-date operands before ordering
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** the expression `{ "lt": [{ "prop": "start" }, { "prop": "end" }] }` with ISO-8601 date strings
- **WHEN** `evaluate()` is called
- **THEN** both operands MUST be coerced to integer timestamps before the `<` comparison
- **AND** an ordering comparison against a null operand MUST yield false

#### Scenario: dateDiff computes a signed integer difference in the requested unit
- **GIVEN** the expression `{ "dateDiff": { "from": "now", "to": { "prop": "@self.dueDate" }, "unit": "days" } }`
- **WHEN** `to` is after `from`
- **THEN** the result MUST be a positive integer day count
- **AND** when `to` is before `from` the result MUST be negative
- **AND** an unsupported `unit` MUST raise an `EvaluationException`
- **AND** an unparseable `from` or `to` MUST yield null
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\EvaluatorScenarioTest::testDateDiffComputesASignedIntegerDifferenceInTheRequestedUnit

### Requirement: Calculation annotations MUST be validated at schema-save time

`CalculationAnnotationValidator::validate(array $schema)` MUST validate the
`x-openregister-calculations` annotation before a schema is persisted and MUST return a
list of `{code, message}` errors (empty list when the annotation is absent or valid).
Each calculation declaration MUST be an object with a `type` drawn from
`[string, integer, number, boolean, date]` and a non-empty `expression`. Every `prop`
reference inside an expression MUST resolve either to a property declared on the schema,
to a sibling calculation declared in the same annotation, or to an allowlisted
`@self.<field>` system field (`id`, `uuid`, `register`, `schema`, `owner`, `created`,
`updated`). A dotted `prop` (`publishedValues.cpvCodes.label`) reads into its first
segment, as the evaluator walks the path, so that first segment MUST resolve as above
and is the dependency edge. Every operator key MUST be in the v1 vocabulary. The validator MUST detect
cycles in the calc-to-calc dependency graph and report them.

#### Scenario: Absent annotation produces no errors
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with no `x-openregister-calculations` key
- **WHEN** `validate()` is called
- **THEN** the result MUST be an empty error list

#### Scenario: Empty annotation is rejected
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `x-openregister-calculations` present but empty
- **WHEN** `validate()` is called
- **THEN** the result MUST include an error with code `calculations-empty`

#### Scenario: Bad type or missing expression is reported per calculation
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a calculation declaring `type: "object"` (not in the allowed set) or omitting `expression`
- **WHEN** `validate()` is called
- **THEN** an error with code `calculation-bad-type` or `calculation-no-expression` MUST be returned for that calculation

#### Scenario: Unknown property reference is reported
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a calculation whose expression references `{ "prop": "doesNotExist" }`
- **WHEN** `validate()` is called
- **THEN** an error with code `calculation-prop-unknown` MUST be returned
- **AND** a reference to a sibling calculation name MUST be accepted and recorded as a dependency edge

#### Scenario: A dotted property reference is checked on its first segment
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with property `publishedValues` and a calculation reading `{ "prop": "publishedValues.cpvCodes.label" }`
- **WHEN** `validate()` is called
- **THEN** no error MUST be returned and the dependency edge MUST be `publishedValues`
- **AND** `{ "prop": "nope.value" }`, whose first segment is neither a property nor a calculation, MUST return `calculation-prop-unknown`

#### Scenario: Unknown @self field is reported
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a calculation referencing `{ "prop": "@self.secret" }`
- **WHEN** `validate()` is called
- **THEN** an error with code `calculation-self-unknown` MUST be returned listing the allowed system fields

#### Scenario: Calculation cycle is detected
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** calculation `a` referencing `b` and calculation `b` referencing `a`
- **WHEN** `validate()` runs DFS-colouring cycle detection over the dependency graph
- **THEN** an error with code `calculation-cycle` MUST be returned naming the cycle path

#### Scenario: dateDiff argument dict is validated
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a calculation using `dateDiff` without all of `from`, `to`, `unit`
- **WHEN** `validate()` is called
- **THEN** an error with code `calculation-dateDiff-missing-keys` MUST be returned
- **AND** a `dateDiff` whose `unit` is a literal string outside the supported list MUST report `calculation-dateDiff-invalid-unit`

### Requirement: Static Identifier Extraction From Twig Expression Source
The system MUST extract candidate variable identifiers from a Twig expression by regex-scanning the source text of every `{{ ... }}` and `{% ... %}` block, without parsing the expression through a Twig AST or sandbox environment. The extractor MUST collect only the top-level word of dotted or array references (`foo`, `foo.bar`, `foo[0]` all yield `foo`). The extractor MUST skip a curated reserved-word set covering Twig keywords (`and`, `or`, `not`, `in`, `is`, `as`, `with`, `if`, `else`, `elseif`, `endif`, `for`, `endfor`, `set`, `do`, `block`, `endblock`), literals (`true`, `false`, `null`), and built-in helpers used inside expressions (`date`, `now`, `min`, `max`, `range`, `random`, `length`, `count`). The extractor MUST strip the cross-object reference prefix `_ref` from the result because `_ref.*` references are foreign-object lookups, not in-schema dependencies.

#### Scenario: Identifier extracted from a simple expression
@e2e exclude an internal PHP identifier-extraction helper (extractTwigVariables); no screen shows its output
- **GIVEN** the expression `{{ voornaam }} {{ achternaam }}`
- **WHEN** `extractTwigVariables` runs
- **THEN** the result MUST contain `voornaam` and `achternaam`
- **AND** the result MUST NOT contain any Twig keyword

#### Scenario: Top-level identifier of a dotted reference
@e2e exclude an internal PHP identifier-extraction helper (extractTwigVariables); no screen shows its output
- **GIVEN** the expression `{{ klant.naam }}`
- **WHEN** `extractTwigVariables` runs
- **THEN** the result MUST contain `klant`
- **AND** the result MUST NOT contain `naam` (it is a sub-property, not a top-level identifier)

#### Scenario: Cross-object reference prefix is stripped
@e2e exclude an internal PHP identifier-extraction helper (extractTwigVariables); no screen shows its output
- **GIVEN** the expression `{{ _ref.klant.naam }}`
- **WHEN** `extractTwigVariables` runs
- **THEN** the result MUST NOT contain `_ref`
- **AND** the identifier `_ref` MUST be filtered out because cross-object references are not in-schema dependencies

#### Scenario: Plain-text content outside Twig blocks is ignored
@e2e exclude an internal PHP identifier-extraction helper (extractTwigVariables); no screen shows its output
- **GIVEN** the expression `Hello {{ name }} world`
- **WHEN** `extractTwigVariables` runs
- **THEN** the result MUST contain `name`
- **AND** the result MUST NOT contain `Hello` or `world` (plain text outside `{{ }}` / `{% %}` is not scanned)

#### Scenario: Empty expression yields empty result
@e2e exclude an internal PHP identifier-extraction helper (extractTwigVariables); no screen shows its output
- **GIVEN** an expression with no `{{ }}` or `{% %}` blocks
- **WHEN** `extractTwigVariables` runs
- **THEN** the result MUST be an empty array

### Requirement: Computed-Only Dependency Graph Construction
The system MUST build the cycle-detection dependency graph using only edges between computed properties. Before extraction, the system MUST collect the set of property names whose definition contains a `computed` array attribute. For each computed property, after extracting candidate identifiers from its expression, the system MUST filter the identifiers down to those also in the computed-property set; references to non-computed properties MUST be discarded because non-computed inputs are inert leaves that cannot close a cycle. The resulting graph MUST be an adjacency list keyed by computed property name with deduplicated edge targets.

#### Scenario: Non-computed property reference is filtered from graph
@e2e exclude an internal PHP dependency-graph helper; the UI only sees the save result, covered by the cycle scenarios
- **GIVEN** computed field `totaal` with expression `{{ aantal * prijs - korting }}`
- **AND** `aantal`, `prijs`, `korting` are non-computed (plain) properties
- **WHEN** the dependency graph is built
- **THEN** the graph entry for `totaal` MUST be an empty edge list
- **AND** no graph entry MUST be created for `aantal`, `prijs`, or `korting` (they are not computed)

#### Scenario: Computed-to-computed reference becomes a graph edge
@e2e exclude an internal PHP dependency-graph helper; the UI only sees the save result, covered by the cycle scenarios
- **GIVEN** computed field `subtotaal` (expression `{{ aantal * prijs }}`)
- **AND** computed field `totaal` (expression `{{ subtotaal - korting }}`)
- **WHEN** the dependency graph is built
- **THEN** the graph MUST contain an edge `totaal -> subtotaal`

#### Scenario: Schema with no computed properties yields an empty graph
@e2e exclude an internal PHP dependency-graph helper; the UI only sees the save result, covered by the cycle scenarios
- **GIVEN** a schema whose `properties` array contains no entry with a `computed` attribute
- **WHEN** `detectCircularDependencies` runs
- **THEN** the function MUST return an empty cycle list immediately without building the graph

#### Scenario: Computed property with empty expression has empty edge list
@e2e exclude an internal PHP dependency-graph helper; the UI only sees the save result, covered by the cycle scenarios
- **GIVEN** a computed property whose `computed.expression` is missing or the empty string
- **WHEN** the dependency graph is built
- **THEN** the graph entry for that property MUST be an empty edge list (the property is in the graph as a node but has no outgoing edges)

### Requirement: DFS-Based Back-Edge Cycle Detection
The system MUST detect cycles in the computed-field dependency graph by depth-first traversal. The traversal MUST maintain an explicit stack of nodes on the current path. When the traversal encounters a node that is already on the stack, that node is a back-edge target and the path from that node back to itself (the slice of the stack from the matched index plus the duplicated closing node) MUST be recorded as a cycle. The traversal MUST also maintain a globally-visited set so that subtrees already explored from another starting node are not re-walked. The traversal MUST be invoked once per node in the graph so cycles reachable only from non-root entry points are still detected.

#### Scenario: Self-loop is detected as a length-1 cycle
@e2e exclude an internal PHP DFS helper (dfsForCycles); no screen shows the cycle list
- **GIVEN** computed field `a` with expression `{{ a + 1 }}` (so `a -> a` is an edge)
- **WHEN** `dfsForCycles` is called for node `a`
- **THEN** the cycle `[a, a]` (start `a`, back-edge to `a`) MUST be recorded

#### Scenario: Two-node cycle is detected from either starting node
@e2e exclude an internal PHP DFS helper (dfsForCycles); no screen shows the cycle list
- **GIVEN** edges `a -> b` and `b -> a`
- **WHEN** DFS runs from node `a`
- **THEN** the cycle `[a, b, a]` MUST be recorded

#### Scenario: Shared subtree not re-walked
@e2e exclude an internal traversal-efficiency property of dfsForCycles; not observable in the page
- **GIVEN** a graph with nodes `a`, `b`, `c` where both `a -> c` and `b -> c` exist and `c` is acyclic
- **WHEN** DFS runs from `a` and then from `b`
- **THEN** the subtree rooted at `c` MUST NOT be re-traversed during the second invocation (visited-set short-circuits the second walk)

#### Scenario: Acyclic graph produces no cycles
@e2e exclude an internal PHP DFS helper (dfsForCycles); no screen shows the cycle list
- **GIVEN** a graph `subtotaal -> []`, `totaal -> [subtotaal]` (no back-edges)
- **WHEN** DFS runs from every node
- **THEN** the returned cycle list MUST be empty

### Requirement: Canonical Cycle Signature Deduplication
The system MUST deduplicate detected cycles by canonical signature so that entering the same cycle from two different DFS starting nodes produces only one entry in the reported cycle list. The signature MUST be computed by dropping the duplicated closing node from the cycle path and then rotating the remaining sequence so the lexicographically smallest node leads. The rotated sequence MUST be joined by `->` to form the signature. The first time a signature is produced the cycle MUST be appended to the output and the signature recorded; subsequent re-discoveries with the same signature MUST be suppressed.

#### Scenario: Same cycle entered from two starts yields one report
@e2e exclude an internal PHP cycle-signature helper (canonicaliseCycle); no screen shows the signature
- **GIVEN** the cycle `a -> b -> a` is reachable from both starting nodes `a` and `b`
- **WHEN** DFS visits both starts in turn
- **THEN** the cycle MUST appear exactly once in the returned cycle list
- **AND** the canonical signature MUST be `a->b` (rotation starting at the lexicographically smallest node)

#### Scenario: Cycle rotated to lexicographically smallest start
@e2e exclude an internal PHP cycle-signature helper (canonicaliseCycle); no screen shows the signature
- **GIVEN** the cycle path `[c, a, b, c]` (closing node duplicated)
- **WHEN** `canonicaliseCycle` runs
- **THEN** the duplicated closing `c` MUST be dropped
- **AND** the body `[c, a, b]` MUST be rotated so `a` (smallest) leads
- **AND** the returned signature MUST be `a->b->c`

#### Scenario: Single-node self-loop produces a single-name signature
@e2e exclude an internal PHP cycle-signature helper (canonicaliseCycle); no screen shows the signature
- **GIVEN** the cycle path `[a, a]`
- **WHEN** `canonicaliseCycle` runs
- **THEN** the duplicated closing `a` MUST be dropped
- **AND** the body `[a]` is already canonical
- **AND** the returned signature MUST be `a`

#### Scenario: Empty cycle returns empty signature
@e2e exclude an internal PHP cycle-signature helper (canonicaliseCycle); no screen shows the signature
- **GIVEN** an empty cycle path
- **WHEN** `canonicaliseCycle` runs
- **THEN** the returned signature MUST be the empty string

### Requirement: Declarative cross-object reference annotation
A schema MAY declare an `x-openregister-references` annotation: a map of named references, each resolving to at most one OTHER object whose fields the schema's calculations MAY read via `@ref.<name>.<field>`. Each reference SHALL declare a target `schema` and a `mode` of either `relatedObject` (resolve by a local foreign-key `field` holding a uuid/id) or `lookup` (resolve by a `filters` criteria map). A `lookup` reference MAY declare an optional `effectiveDate` selector to pick the most-recent row valid as-of a date. References are resolved by `CalculationOnSaveListener` (and `RematerialiseCalculationsCommand`) BEFORE any calculation is evaluated, and injected into the evaluation payload under `@ref.<name>`; the pure `CalculationEvaluator` SHALL remain free of I/O and resolve `@ref.<name>.<field>` only through its existing dotted-path `prop` mechanism. Reference resolution MUST NOT depend on who saves: it MUST read with RBAC and multitenancy off, and MUST admit a referenced object only when it is inside the saving object's tenant scope (see the tenant boundary requirement). Resolution MUST NOT recursively re-trigger the resolved object's own calculations, and MUST NOT fail the save when a reference is unresolvable.

#### Scenario: Resolve a reference by foreign key
- **GIVEN** a schema `DepreciationSchedule` declaring `x-openregister-references.asset` with `mode: relatedObject`, `schema: FixedAsset`, and `field: fixedAssetId`
- **AND** an object whose `fixedAssetId` holds the uuid of a `FixedAsset` with `acquisitionCost = 10000`
- **WHEN** the object is saved and a calculation reads `{ "prop": "@ref.asset.acquisitionCost" }`
- **THEN** the listener MUST resolve the `FixedAsset` via `ObjectService::find()`
- **AND** inject its data under `@ref.asset` so the calculation reads `10000`
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (resolution and injection; the dotted read by EvaluatorScenarioTest); asserted by phpunit:Service\Calculation\ReferenceResolverTest::testResolveRelatedObjectByFk and Service\Calculation\EvaluatorScenarioTest::testDottedPathAndSelfPropertyResolution

#### Scenario: Resolve a reference by effective-dated criteria
- **GIVEN** a schema `MileageEntry` declaring `x-openregister-references.rate` with `mode: lookup`, `schema: MileageRate`, and `filters` keyed by `@self`-derived values
- **AND** a `MileageRate` master row matching those criteria with `ratePerKm = 0.21`
- **WHEN** a `MileageEntry` is saved and a calculation reads `{ "prop": "@ref.rate.ratePerKm" }`
- **THEN** the listener MUST resolve the row via `ObjectService::findAll(['filters'=>…])` parameterised by the object's values
- **AND** inject it under `@ref.rate` so the calculation reads `0.21`
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (resolution and injection; the dotted read by EvaluatorScenarioTest); asserted by phpunit:Service\Calculation\ReferenceResolverTest::testResolveLookupEffectiveDated and Service\Calculation\EvaluatorScenarioTest::testDottedPathAndSelfPropertyResolution

#### Scenario: An empty reference injects null and never fails the save
- **GIVEN** a `lookup` reference whose criteria match no master row, OR a `relatedObject` reference whose `field` is empty
- **WHEN** the object is saved
- **THEN** the listener MUST inject `@ref.<name>` as `null`
- **AND** a calculation reading `{ "prop": "@ref.<name>.<field>" }` MUST yield `null`
- **AND** the save MUST complete successfully
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (resolution and injection; the dotted read by EvaluatorScenarioTest); asserted by phpunit:Service\Calculation\ReferenceResolverTest::testMissingFkInjectsNull and Service\Calculation\ReferenceResolverTest::testEmptyLookupInjectsNull and Service\Calculation\ReferenceResolverTest::testExceptionDuringResolutionInjectsNullAndLogs

#### Scenario: An anonymous save resolves the same reference an administrator's save does
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** a dossiq case whose `caseType` points at a case type in the case's own organisation
- **WHEN** the case is saved by an anonymous web request (a resident on the portal)
- **THEN** the resolver MUST call `ObjectService` with `_rbac: false` and `_multitenancy: false`
- **AND** `@ref.caseType` MUST hold the case type, so `deadline` and `statutoryTerm` compute as they do for an administrator

#### Scenario: Resolving a reference does not recursively re-trigger calculations
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own
- **GIVEN** the resolved object's schema also declares materialised calculations
- **WHEN** a reference to it is resolved during another object's save
- **THEN** resolution MUST use a read path (`find()` / `findAll()`) that does NOT dispatch creating/updating events
- **AND** the resolved object's own calculations MUST NOT re-run as a side effect

#### Scenario: Materialised reference values are save-time snapshots refreshed by rematerialise
@e2e exclude the refresh half needs the occ rematerialise-calculations command; no screen starts it
- **GIVEN** a `MileageEntry` whose `ratePerKm` was materialised from a `MileageRate` row at save time
- **WHEN** that `MileageRate` row is later edited
- **THEN** the previously saved `MileageEntry.ratePerKm` MUST remain unchanged until the entry is re-saved
- **AND** running `openregister:rematerialise-calculations <register> <schema>` MUST re-resolve the reference and refresh the materialised value

### Requirement: Declarative aggregate-reference annotation
A schema MUST be able to declare an `x-openregister-aggregate-refs` annotation: a map of
named aggregate-references, each folding over MANY objects of a target `schema` into a
value the declaring schema's calculations MAY read via `@aggregate.<name>` (scalar) or
`@aggregate.<name>.<field>` (grouped). Each aggregate-reference SHALL declare a target
`schema` and a `metric` (one of `count`, `sum`, `avg`, `min`, `max`); a non-`count`
metric SHALL declare a `field`; it MAY declare a `filters` criteria map (each value a
literal or a `@self.<field>` token, parameterising the aggregation by the saving
object) and an optional `groupBy`. Aggregate-references SHALL be resolved by
`CalculationOnSaveListener` (and `RematerialiseCalculationsCommand`) BEFORE any
calculation is evaluated, via `AggregationRunner::runAdhoc()`, and injected into the
evaluation payload under `@aggregate.<name>`; the pure `CalculationEvaluator` SHALL
remain free of I/O and resolve `@aggregate.<name>` only through its existing dotted-path
`prop` mechanism. Aggregate-reference resolution MUST run under the saving user's
existing RBAC and multitenancy scope (inherited from `runAdhoc`), and MUST NOT fail the
save when an aggregation is unresolvable.

#### Scenario: Resolve a scalar aggregate-reference
- **GIVEN** a schema `UrenRegistratie` declaring `x-openregister-aggregate-refs.billableHoursThisPeriod` with `schema: TimeEntry`, `metric: sum`, `field: hours`, and `filters` keyed by `@self`-derived values (e.g. `{ "resourceId": "@self.resourceId", "billable": true }`)
- **AND** matching `TimeEntry` rows whose `hours` sum to `120`
- **WHEN** a `UrenRegistratie` is saved and a calculation reads `{ "prop": "@aggregate.billableHoursThisPeriod" }`
- **THEN** the listener MUST resolve the aggregation via `AggregationRunner::runAdhoc()` parameterised by the object's values
- **AND** inject the scalar `120` under `@aggregate.billableHoursThisPeriod` so the calculation reads `120`
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (resolution and injection; the dotted read by EvaluatorScenarioTest); asserted by phpunit:Service\Calculation\AggregateReferenceResolverTest::testScalarAggregateResolvesAndInjectsValue

#### Scenario: Resolve a grouped aggregate-reference
- **GIVEN** a schema declaring an aggregate-reference with a `groupBy` (e.g. `{ "field": "status" }`)
- **WHEN** the object is saved and a calculation reads `{ "prop": "@aggregate.<name>.<groupKey>" }`
- **THEN** the listener MUST inject a `{<groupKey>: <value>}` map under `@aggregate.<name>`
- **AND** the calculation MUST read the per-group value via the dotted path
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (resolution and injection; the dotted read by EvaluatorScenarioTest); asserted by phpunit:Service\Calculation\AggregateReferenceResolverTest::testGroupedAggregateInjectsKeyValueMap and Service\Calculation\EvaluatorScenarioTest::testDottedPathAndSelfPropertyResolution

#### Scenario: An unresolvable aggregate-reference injects null and never fails the save
- **GIVEN** an aggregate-reference whose target schema is missing, whose query errors, or which the saving user may not list
- **WHEN** the object is saved
- **THEN** the listener MUST inject `@aggregate.<name>` as `null`
- **AND** a calculation reading `{ "prop": "@aggregate.<name>" }` MUST yield `null`
- **AND** the save MUST complete successfully (a warning MAY be logged)
- @e2e exclude behaviour with no screen of its own, asserted by the unit tests (resolution and injection; the dotted read by EvaluatorScenarioTest); asserted by phpunit:Service\Calculation\AggregateReferenceResolverTest::testRunnerThrowInjectsNullAndNeverRethrows and Service\Calculation\AggregateReferenceResolverTest::testMissingSchemaOrMetricResolvesNull

#### Scenario: Aggregate-reference resolution respects RBAC and tenant scope
@e2e exclude asserts which rows the aggregation query folds over; the page shows only the final number
- **GIVEN** a saving user without list permission on the target schema, or a target schema in another tenant
- **WHEN** an aggregate-reference is resolved during save
- **THEN** the resolution MUST use `AggregationRunner::runAdhoc()` with its RBAC `list` gate and multi-tenancy predicate (never bypassed)
- **AND** the aggregation MUST NOT fold over rows the saving user cannot list, NOR leak cross-tenant data

#### Scenario: Materialised aggregate values are save-time snapshots refreshed by rematerialise
@e2e exclude the refresh half needs the occ rematerialise-calculations command; no screen starts it
- **GIVEN** a `UrenRegistratie` whose `utilizationPercent` was materialised from aggregate-references at save time
- **WHEN** a contributing `TimeEntry` row is later added or edited
- **THEN** the previously saved `utilizationPercent` MUST remain unchanged (a snapshot) until the entry is re-saved
- **AND** running `openregister:rematerialise-calculations <register> <schema>` MUST re-resolve the aggregate-references and refresh the materialised value

#### Scenario: Aggregate-reference annotation is preserved on schema save
@e2e exclude x-openregister-aggregate-refs arrives only by schema import/JSON; the schema editor has no field for it
- **GIVEN** a schema imported with an `x-openregister-aggregate-refs` block
- **WHEN** the schema is saved
- **THEN** the annotation MUST be retained in the schema configuration because `x-openregister-aggregate-refs` is registered in `Schema::ANNOTATION_VOCABULARY`
- **AND** a calculation reading `@aggregate.<name>` MUST NOT be rejected as referencing an undeclared aggregate

### Requirement: sha256 scalar operator
The pure `CalculationEvaluator` SHALL support a `sha256` single-argument operator that
returns the lowercase hex SHA-256 digest of the stringified value of its operand. The
operator SHALL accept both `{ "sha256": [<expr>] }` and a bare `{ "sha256": <expr> }`
argument shape, MUST be deterministic (no I/O), and MUST return `null` when its operand
resolves to `null` (rather than hashing an empty string). The operator name SHALL be
recognised by `CalculationAnnotationValidator`.

#### Scenario: Hash a string operand deterministically
- **GIVEN** a calculation `{ "sha256": ["abc"] }`
- **WHEN** the calculation is evaluated
- **THEN** the result MUST be `ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad`
- **AND** repeated evaluation of the same operand MUST yield the same digest
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\EvaluatorScenarioTest::testHashAStringOperandDeterministically

#### Scenario: Hash a stringified non-string operand
- **GIVEN** a calculation `{ "sha256": [ { "prop": "@aggregate.contributingIds" } ] }` whose operand resolves to a non-string value
- **WHEN** the calculation is evaluated
- **THEN** the operand MUST be cast to its string form before hashing
- **AND** the result MUST be the 64-character hex SHA-256 of that string
- @e2e exclude covered by tests/Unit/Service/Calculation/CalculationEvaluatorTest.php::testSha256StringifiesNonStringOperand (phpunit)

#### Scenario: A null operand yields null, not a hash
- **GIVEN** a calculation `{ "sha256": [ { "prop": "missingField" } ] }` whose operand resolves to `null`
- **WHEN** the calculation is evaluated
- **THEN** the result MUST be `null`
- **AND** the calculation MUST NOT return the SHA-256 of an empty string
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\EvaluatorScenarioTest::testANullOperandYieldsNullNotAHash

### Requirement: The rematerialise command writes as the system

`occ openregister:rematerialise-calculations <register> <schema>` SHALL save each re-evaluated object without RBAC and without multitenancy filtering, because occ runs without a user session and a maintenance command acts for the system. It SHALL exit non-zero when any object could not be saved.

#### Scenario: a schema with an authorization block is rematerialised

- **GIVEN** a schema whose authorization block grants update only to `instructors`, with three objects whose materialised calculation is stale
- **WHEN** an administrator runs the command from occ
- **THEN** all three objects are saved and the command reports "Touched 3, unchanged 0, failed 0" and exits 0
- @e2e exclude {occ command, covered by RematerialiseCalculationsAsSystemTest}

### Requirement: A quantity accrues over graduated rate bands (REQ-GRC-01)

The calculation engine MUST provide a `graduated` operator taking `[quantity, bands, cap?]`. `bands` MUST resolve to a list of `{upTo, rate}` objects with rising `upTo`, where only the last band MAY leave out `upTo` and then covers every later unit. The result MUST be the sum, per band, of the units of the quantity that fall in that band times the band's rate, and MUST NOT exceed `cap` when a cap is given. Units past the last closed band of a schedule without an open band MUST NOT be charged. A quantity of zero or less MUST yield zero. A quantity or schedule that resolves to null MUST yield null.

#### Scenario: A stepped daily fee
- **GIVEN** bands `[{upTo: 3, rate: 2}, {upTo: 8, rate: 3}, {rate: 5}]`
- **WHEN** `graduated` is evaluated for quantity 9
- **THEN** the result MUST be 26 (3 x 2 + 5 x 3 + 1 x 5)
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\GraduatedRateTest::testEachBandChargesItsOwnRate

#### Scenario: The cap holds
- **GIVEN** the same bands and cap 40
- **WHEN** `graduated` is evaluated for quantity 13
- **THEN** the result MUST be 40
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\GraduatedRateTest::testTheCapHoldsTheAmount

### Requirement: The rate of the band a unit falls in (REQ-GRC-02)

The calculation engine MUST provide a `bandRate` operator taking `[unit, bands]` that returns the rate of the band whose range contains the unit, counting units from 1, and null when no band covers the unit (a unit of zero or less, or a unit past a closed schedule).

#### Scenario: The boundary unit belongs to the lower band
- **GIVEN** bands `[{upTo: 3, rate: 2}, {upTo: 8, rate: 3}, {rate: 5}]`
- **WHEN** `bandRate` is evaluated for units 3, 4 and 9
- **THEN** the results MUST be 2, 3 and 5
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\GraduatedRateTest::testBandRateAtTheBoundaries

### Requirement: A malformed schedule is refused (REQ-GRC-03)

An empty schedule, a schedule that is not a list, a band without a numeric rate, an open band before the last position, or `upTo` bounds that do not rise MUST raise an evaluation error. A malformed schedule MUST NOT be read as an amount of zero.

#### Scenario: Falling bounds
- **GIVEN** bands `[{upTo: 5, rate: 1}, {upTo: 3, rate: 2}]`
- **WHEN** `graduated` is evaluated
- **THEN** evaluation MUST fail with an evaluation error
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\GraduatedRateTest::testAMalformedScheduleIsRefused (falling bounds)

### Requirement: A literal operand is data (REQ-GRC-04)

The calculation annotation validator MUST NOT walk into the operand of `lit`, so a literal list of objects such as a rate schedule is accepted on import.

#### Scenario: A schedule written in the expression
- **GIVEN** a calculation `graduated: [{prop: hours}, {lit: [{upTo: 3, rate: 2}, {rate: 5}]}, 40]`
- **WHEN** the schema is validated
- **THEN** the validator MUST return no errors
- @e2e exclude schema validation with no screen of its own; asserted by phpunit:Service\Calculation\BandAndPickScenarioTest::testAScheduleWrittenInTheExpression

### Requirement: A referenced change refreshes the materialised values that read it

When an object is updated, OpenRegister SHALL re-save the objects in the same register that point at it through a
declared `x-openregister-references` entry (mode `relatedObject`), when one of their enabled materialised calculations
reads `@ref.<name>.<field>` for a field whose value changed. It SHALL re-save at most 25 such objects per dependency
within the save and queue one recorded recompute run for a larger set (or, without a queue, log the rest with the
command that refreshes them). A cascade, where a re-saved object's own referrers read a field that changed, SHALL be
queued the same way rather than re-saved within the save, so one write never fans out into hundreds of inline
re-saves with their webhooks and flow triggers (#5141). It SHALL NOT fail the save that triggered it.

#### Scenario: A case type starts listing flows
- **GIVEN** a case whose `hasStartableFlows` materialises `@ref.caseType.startableFlows` and is false
- **WHEN** its case type is saved with a flow in `startableFlows`
- **THEN** the case is re-saved and its `hasStartableFlows` is true
- @e2e exclude covered by tests/Unit/Service/Calculation/ReferencedCalculationRefresherTest.php::testAChangedReadFieldReSavesTheReferringObjects (phpunit); expression true: testTheCaseExpressionIsTrueOnceTheCaseTypeListsFlows

#### Scenario: A cascade waits for the recompute queue
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** a case whose re-save changes a field that its own referrers read through `@ref`
- **WHEN** its case type is saved with a changed field the case reads
- **THEN** the case is re-saved within the save
- **AND** its referrers are not re-saved within the save; one recorded recompute run over them is queued

#### Scenario: A change no calculation reads
@e2e exclude the outcome is that no re-save happens; nothing on screen distinguishes it

- **GIVEN** the same case
- **WHEN** its case type's title changes and `startableFlows` does not
- **THEN** no case is re-saved

#### Scenario: Looking for dependents reads only the schemas that declare references
@e2e exclude a database query-shape/performance property; not observable in the page

- **GIVEN** a register of 187 schemas, of which 4 declare `x-openregister-references` in their configuration
- **WHEN** an object of that register is saved with a changed field
- **THEN** only the schemas whose configuration mentions `x-openregister-references` are read to find the dependents, in one query
- **AND** the dependents found, and the objects re-saved, are the same as when every schema of the register was read

### Requirement: A system re-save hands a string-typed JSON value back as stored

When OpenRegister re-saves a stored row unchanged, it SHALL first restore every `type: string` value the read decoded to its stored JSON string. This covers rematerialising calculations, refreshing referencing calculations and the temporal calculation sweep.

#### Scenario: rematerialising a case with a status history
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it
- **GIVEN** a case schema declaring `statusHistory` as `type: string` and a stored case whose history holds a JSON array
- **WHEN** `occ openregister:rematerialise-calculations dossiq case` runs
- **THEN** the case is re-saved with its history as the stored string, and the save is not refused

### Requirement: A materialised calculation may be a fallback an app overrides

A materialised calculation MAY declare `fallback: true`. Rematerialising SHALL re-save a row with such a calculation, and SHALL NOT count a value the save left as stored as a failure. A calculation without the declaration whose value the save did not write SHALL still be a failure.

#### Scenario: a case deadline that follows its term
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it
- **GIVEN** a case whose deadline calculation is a fallback, and whose statutory term puts the deadline back on save
- **WHEN** `occ openregister:rematerialise-calculations dossiq case` runs
- **THEN** the case counts as touched, not failed

### Requirement: The calculation operator catalogue is published (REQ-CVJ-001)

The system SHALL publish every operator the JSON-AST calculation evaluator
accepts, with its arity, the types of its operands, the type of its result
and a description a human can read. The list SHALL be generated from the
evaluator's own dispatch, so an operator added to the evaluator appears
without a second edit.

#### Scenario: an expression builder offers what the engine has
<!-- @e2e exclude covered by PHPUnit OperatorCatalogueTest::testCatalogueMatchesTheEvaluatorDispatch and ::testEveryRowCarriesArityOperandsResultAndASentence (phpunit). -->

- **GIVEN** an evaluator accepting arithmetic, comparison, logical, string and date operators
- **WHEN** the operator catalogue is read
- **THEN** each operator is returned with its arity and its operand types

#### Scenario: a newly added operator appears on its own
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an operator added to the evaluator's dispatch
- **WHEN** the catalogue is read
- **THEN** that operator is present

### Requirement: A calculation is authored through a property form and tried before it is saved (REQ-CVJ-002)

A calculation declaration SHALL be forwardable by an application's
property form under the published property vocabulary contract, and SHALL
be validated at schema save against the operator catalogue exactly as a
directly written annotation is. The system SHALL evaluate a declaration
against a named object or a sample payload without saving the schema,
returning either the value or the error. The properties an expression
reads SHALL be derived from the expression itself, and circular dependency
detection SHALL run on the derived list.

#### Scenario: an administrator tries an expression before committing it
<!-- @e2e exclude covered by PHPUnit CalculationsControllerTest::testAnUnsavedDateCalculationAnswersTheResultingDateAndWritesNothing (phpunit). -->

- **GIVEN** an unsaved calculation that adds six weeks to `ontvangstdatum`
- **WHEN** it is evaluated against a sample payload holding that date
- **THEN** the response carries the resulting date
- **AND** no schema was written

#### Scenario: an invalid operator is refused at schema save

- **GIVEN** a forwarded calculation naming an operator the catalogue does not hold
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming the operator
- @e2e exclude a schema save refusal with no screen of its own; asserted by phpunit:Service\Calculation\PropertyCalculationsTest::testAnUnknownOperatorIsReportedAndBlocksTheSave (the blocking error names the operator), Db\SchemaMapper\CalculationAnnotationCheckDirectTest::testABrokenPropertyCalculationRefuses (the save is refused) and Controller\SchemasControllerWriteGoldenTest case 'create throws calculation' (422)

#### Scenario: a cycle is caught on the derived list
- **GIVEN** two calculations that read each other's properties, with no declared dependency lists
- **WHEN** the schema is saved
- **THEN** the save fails naming both properties as a cycle
- @e2e exclude no screen: the cycle check runs in the schema save's calculation check; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\SchemaMapper\CalculationAnnotationCheckDirectTest::testTwoCalculationsReadingEachOtherRefuseTheSaveAsACycle and OCA\OpenRegister\Tests\Unit\Service\Calculation\DerivedDependenciesTest::testACycleIsCaughtWithNoDeclaredDependencyLists

### Requirement: The two derivation engines are documented as what they are (REQ-CVJ-003)

The system's documentation SHALL state which of the two derivation engines an
authoring surface offers and which is for code-authored schemas, rather than
presenting them as alternatives a reader has to choose between. A property
authored through an administration surface SHALL carry a JSON-AST
`calculation`; Twig `computed` SHALL remain supported for schemas authored in
code.

#### Scenario: a reader learns which engine is theirs
@e2e exclude a documentation requirement; the docs site is not part of the app UI

- **GIVEN** the computed-fields documentation
- **WHEN** a functional administrator reads it
- **THEN** it says the JSON AST is the engine an authoring surface offers
- **AND** it says Twig stays for schemas authored in code

### Requirement: Rematerialising saves the row as it is stored at the moment of the save

The rematerialise command SHALL read a changed row again just before it saves it, SHALL NOT save data from its first read of the table over a row that changed since, and SHALL count a row whose expected values an earlier save in the same run already materialised as touched, without saving it and without a failure. A run that leaves every value correct SHALL exit zero.

#### Scenario: a sibling's save already materialised the row
@e2e exclude runs only through the occ rematerialise-calculations command; no screen starts it

- **GIVEN** two learniq enrolments of one course, both with an empty `completedLessonCount` declared readOnly, and saving one re-saves the other
- **WHEN** `occ openregister:rematerialise-calculations learniq enrolment` runs
- **THEN** the second row is not saved again, no "Cannot modify readOnly properties" is reported, the report says failed 0 and the command exits 0

### Requirement: Rematerialising writes changed calculated values through the save path

The rematerialise command SHALL write a row whose materialised calculation changed by re-saving the row's stored data through the normal save path, which materialises the calculations, and SHALL NOT write calculated values into the payload itself (they are declared readOnly). After the save it SHALL check that each changed value is on the saved row and SHALL count the row as failed when it is not. A row with an aggregate-reference that could not be resolved SHALL be counted as failed, not as unchanged, and the command SHALL then exit non-zero.

#### Scenario: a session whose isPast changed is written

- **GIVEN** a learniq session whose stored `isPast` is empty and whose calculation now gives `true`, with `isPast` declared readOnly
- **WHEN** `occ openregister:rematerialise-calculations learniq session` runs
- **THEN** the row is saved without "Cannot modify readOnly properties" and the report says touched 1, failed 0
- @e2e exclude {occ command; covered by RematerialiseWritesCalculatedValuesTest}

#### Scenario: an aggregate that cannot be resolved is a failure

- **GIVEN** an enrolment with an aggregate-reference over `lesson-completion` that cannot be resolved
- **WHEN** the command runs
- **THEN** the row is reported failed with the reason and the command exits non-zero
- @e2e exclude {occ command; covered by RematerialiseWritesCalculatedValuesTest}

### Requirement: Aggregate-references resolve regardless of who saves

A materialised aggregate-reference SHALL be resolved as the system, whoever saves the object and also with no session (occ, cron), the same rule cross-object references follow.

#### Scenario: no session
@e2e exclude needs a save with no session user (occ/cron); a browser always has one

- **GIVEN** an enrolment whose `completed` counts `lesson-completion` rows
- **WHEN** it is recomputed under occ, where there is no session user
- **THEN** the count is resolved instead of refused with "You do not have permission to aggregate"

### Requirement: A materialised calculation's declared name MUST also be a declared schema property
`CalculationAnnotationValidator::validate()` MUST reject a materialised calculation (`materialise: true`) whose name is not a declared
schema property, with a `calculation-output-not-in-properties` error naming the calculation and the
property to add. `MagicMapper` writes only declared properties, so without this check the value is
computed and then silently dropped at save.

#### Scenario: A calculation whose name has no matching property is rejected
@e2e exclude the property form always attaches a calculation to an existing property; only schema JSON can omit it
- **GIVEN** a schema declares `x-openregister-calculations: { "total": { "type": "number",
  "expression": {...} } }` and `properties` does NOT contain a `total` key
- **WHEN** the schema is saved
- **THEN** validation MUST fail with a `calculation-output-not-in-properties` error naming `total`

#### Scenario: A calculation whose name matches a declared property validates
- **GIVEN** the same calculation as above, and `properties` DOES contain a `total` key (type
  `number`, matching the calculation's declared `type`)
- **WHEN** the schema is saved
- **THEN** validation MUST succeed and the calculated value MUST be persisted on save
- @e2e exclude schema-save validation, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\CalculationValidationScenarioTest::testAMaterialisedCalculationNeedsAPropertyOfItsName and phpunit:OCA\OpenRegister\Tests\Unit\Listener\CalculationOnSaveGoldenTest::testCreateOutcomes

#### Scenario: A previously-silently-dropped calculation output is now caught at save time
@e2e exclude the property form cannot produce a calculation without a property; only schema JSON can
- **GIVEN** a schema whose calculation `total` was previously validating successfully while its
  output was silently dropped by `MagicMapper` (no matching property)
- **WHEN** the schema is re-saved after this fix
- **THEN** the save MUST surface the `calculation-output-not-in-properties` error instead of
  succeeding silently, so the author is prompted to add the missing property

### Requirement: Scalar function operators in the calculation evaluator
The `CalculationEvaluator` JSON-AST interpreter SHALL support seven additional pure per-object scalar operators — `max`, `min`, `coalesce`, `abs`, `round`, `year`, and `monthsElapsed` — dispatched from `evaluate()` alongside the existing operator vocabulary. Each operator SHALL evaluate its operands as sub-expressions through `evaluate()`, SHALL raise `EvaluationException` on malformed arity or wrong-typed (non-null) operands, and SHALL return `null` for unparseable date inputs (matching the existing `diffDays` / `formatDate` convention). These operators MUST be additive: no existing operator's name, arity, or behaviour changes. The operators SHALL NOT perform cross-object folding (summing or looking up values on OTHER objects); cross-object reduction remains the responsibility of `x-openregister-aggregations`.

#### Scenario: max returns the largest numeric operand
- **WHEN** an expression `{ "max": [ { "prop": "a" }, { "prop": "b" }, 5 ] }` is evaluated against an object where `a = 3` and `b = 9`
- **THEN** the result MUST be `9`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testMaxReturnsTheLargestNumericOperand

#### Scenario: max skips null operands and returns null when all operands are null
- **WHEN** `{ "max": [ { "prop": "missing1" }, { "prop": "missing2" } ] }` is evaluated and both properties are absent
- **THEN** the result MUST be `null`
- **AND** when at least one operand is present, only the present operands MUST be considered
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testMaxSkipsNullOperands

#### Scenario: min returns the smallest numeric operand
- **WHEN** `{ "min": [ 10, { "prop": "a" }, 4 ] }` is evaluated against an object where `a = 7`
- **THEN** the result MUST be `4`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testMinReturnsTheSmallestNumericOperand

#### Scenario: non-numeric operand to max raises an evaluation error
- **WHEN** `{ "max": [ 1, "abc" ] }` is evaluated and `"abc"` is a non-null non-numeric value
- **THEN** an `EvaluationException` MUST be raised
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testNonNumericOperandToMaxRaisesAnEvaluationError

#### Scenario: coalesce returns the first non-null operand
- **WHEN** `{ "coalesce": [ { "prop": "missing" }, { "prop": "fallback" } ] }` is evaluated against an object where `missing` is absent and `fallback = "x"`
- **THEN** the result MUST be `"x"`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testCoalesceReturnsTheFirstNonNullOperand

#### Scenario: coalesce returns null when every operand is null
- **WHEN** `{ "coalesce": [ { "prop": "a" }, { "prop": "b" } ] }` is evaluated and both are absent
- **THEN** the result MUST be `null`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testCoalesceReturnsNullWhenEveryOperandIsNull

#### Scenario: abs returns the absolute value
- **WHEN** `{ "abs": [ { "prop": "variance" } ] }` is evaluated against an object where `variance = -12.5`
- **THEN** the result MUST be `12.5`
- **AND** a null operand MUST yield `null`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testAbsReturnsTheAbsoluteValue

#### Scenario: round honours an optional precision operand
- **WHEN** `{ "round": [ { "prop": "amount" }, 2 ] }` is evaluated against an object where `amount = 3.14159`
- **THEN** the result MUST be `3.14`
- **AND** `{ "round": [ 3.6 ] }` (no precision) MUST return `4`
- **AND** a non-integer precision operand MUST raise an `EvaluationException`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testRoundHonoursAnOptionalPrecisionOperand

#### Scenario: year extracts the four-digit year from a date
- **WHEN** `{ "year": [ { "prop": "@self.created" } ] }` is evaluated and `@self.created` is the ISO date `2026-06-20T10:00:00+00:00`
- **THEN** the result MUST be the integer `2026`
- **AND** an unparseable or absent date operand MUST yield `null`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testYearExtractsTheFourDigitYearFromADate

#### Scenario: monthsElapsed returns whole calendar months between two dates
- **WHEN** `{ "monthsElapsed": [ "2026-06-20", "2026-01-20" ] }` is evaluated
- **THEN** the result MUST be the integer `5`
- **AND** a partial trailing month MUST be floored (e.g. `2026-06-19` vs `2026-01-20` MUST yield `4`)
- **AND** when the later operand precedes the earlier operand the result MUST be negative
- **AND** an unparseable operand MUST yield `null`
- **AND** fewer than two operands MUST raise an `EvaluationException`
- @e2e exclude calculation engine behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\OperatorScenarioTest::testMonthsElapsedReturnsWholeCalendarMonthsBetweenTwoDates

### Requirement: A sequence may count separately per value of a property

`x-openregister-generated` MAY carry `partitionBy`, the name of one property
of the object. Schema save SHALL refuse a `partitionBy` that is not a plain
property name. On create, the system SHALL draw the number from a counter
keyed by the sequence name, the value of that property and the period, so
each value numbers from one in each period. An object whose `partitionBy`
property is empty, or holds a list or an object, SHALL draw from the
sequence's unpartitioned counter. A supplied value SHALL advance the counter
of its own partition.

#### Scenario: two units each start at one
- **GIVEN** schema `registration` whose `registrationNumber` declares sequence `post`, format `{year}-{seq:5}`, `resetOn: year`, `partitionBy: unit`
- **WHEN** a registration of unit `Finance`, one of unit `Housing` and another of unit `Finance` are created in 2026
- **THEN** they are numbered `2026-00001`, `2026-00001` and `2026-00002`
- @e2e exclude covered by tests/Unit/Listener/GeneratedIdentifierPartitionTest.php::testTwoUnitsEachStartAtOne (phpunit)

#### Scenario: an object without a unit keeps the shared counter
- **GIVEN** the same schema
- **WHEN** a registration without `unit` is created
- **THEN** it is numbered from the counter `post` had before `partitionBy` was declared
- @e2e exclude covered by tests/Unit/Listener/GeneratedIdentifierPartitionTest.php::testAnObjectWithoutAUnitKeepsTheSharedCounter (phpunit)

#### Scenario: a path is refused
@e2e exclude partitionBy is set only in schema JSON; the schema editor has no sequence settings

- **GIVEN** a schema declaring `partitionBy: unit.name`
- **WHEN** it is saved
- **THEN** the save is refused naming `partitionBy`

### Requirement: Reference reads admit the Default Organisation's shipped configuration

A `relatedObject` or `lookup` reference resolved during a save MUST admit a referenced object owned
by the configured Default Organisation, whatever organisation the saving object is in, because an
app's shipped configuration is stamped with the organisation that imported it. Objects owned by any
other organisation MUST stay refused unless an existing tenant rule (same organisation, parent
organisation, shared master data) admits them.

#### Scenario: A case in another organisation reads a shipped case type
- **GIVEN** a case type owned by the Default Organisation
- **AND** a case saved in organisation `zuiddrecht` whose lifecycle initial state reads `caseType.initialStatus`
- **WHEN** the reference is resolved
- **THEN** the case type MUST be admitted and its `initialStatus` read

#### Scenario: Another organisation's row stays refused
- **GIVEN** a referenced object owned by an organisation that is neither the Default Organisation nor in the saving organisation's scope
- **WHEN** the reference is resolved
- **THEN** it MUST resolve to `null` and the refusal MUST be logged
- @e2e exclude no screen of its own; asserted by phpunit:Service\Calculation\ReferenceTenantGuardDefaultOrganisationTest::testAnotherOrganisationsRowStaysRefused

#### Scenario: No Default Organisation configured
@e2e exclude needs the app's Default Organisation config removed or unreadable; the outcome is an absence no screen distinguishes
- **GIVEN** no Default Organisation in the app configuration, or a configuration that cannot be read
- **WHEN** a reference is resolved
- **THEN** no object MUST be admitted beyond the existing tenant rules

### Requirement: A property declares a generated identifier from a sequence and a format

A string property MAY declare `x-openregister-generated` with a sequence
name, a format holding `{seq:n}`, `{year}`, `{month}` and literal text, and
`resetOn` of `never` or `year`. Schema save SHALL refuse an unknown
placeholder or a non-string property. On create, when the property is
empty, the system SHALL take the next value of the sequence under a lock
within the create transaction and render the format. Values SHALL be unique
per sequence and period and SHALL never be reused after a rollback.

#### Scenario: two creates get consecutive identifiers
- **GIVEN** schema `case` whose `identifier` declares sequence `case`, format `Z-{year}-{seq:5}`, `resetOn: year`
- **WHEN** two cases are created in 2026 without an identifier
- **THEN** their identifiers are `Z-2026-00001` and `Z-2026-00002`
- @e2e exclude identifier issuing checked in CI by unit tests (the api-direct spec does not run in CI); asserted by phpunit:Listener\GeneratedIdentifierListenerTest::testTwoCreatesGetConsecutiveIdentifiersOfTheYear
- @e2e tests/e2e/api-direct/generated-identifier.spec.ts

#### Scenario: parallel creates never collide

- **GIVEN** the same schema
- **WHEN** fifty cases are created concurrently
- **THEN** fifty distinct identifiers result
- @e2e exclude {concurrency is exercised by a dedicated unit test on both databases}

### Requirement: A generated identifier is frozen after creation

An update that changes a generated property SHALL be refused with 422. An
import or create that supplies a value SHALL keep it and SHALL advance the
sequence to at least the `{seq}` parsed from that value.

#### Scenario: editing the identifier is refused
- **GIVEN** a case with identifier `Z-2026-00001`
- **WHEN** a user updates the case with identifier `Z-2026-00009`
- **THEN** the update is refused with 422 and the identifier is unchanged
- @e2e exclude identifier issuing checked in CI by unit tests (the api-direct spec does not run in CI); asserted by phpunit:Listener\GeneratedIdentifierListenerTest::testAnUpdateThatChangesTheIdentifierIsRefused and Listener\GeneratedIdentifierListenerRefusalGoldenTest::testAChangedIdentifierRefusalPayload and Controller\ObjectsControllerHeldChangeTest::testAnyOtherHookRefusalStillAnswers422
- @e2e tests/e2e/api-direct/generated-identifier.spec.ts

#### Scenario: an imported value advances the counter

- **GIVEN** an import creating a case with identifier `Z-2026-00120`
- **WHEN** the next case is created without an identifier
- **THEN** it receives `Z-2026-00121`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Listener\GeneratedIdentifierListenerTest::testASuppliedValueIsKeptAndAdvancesTheCounter

### Requirement: Two schemas may share one sequence

Two schemas naming the same sequence SHALL draw from one counter.

#### Scenario: cases and complaints number from one counter
- **GIVEN** schemas `case` and `complaint` both naming sequence `register`
- **WHEN** a case and then a complaint are created
- **THEN** the complaint's `{seq}` is one higher than the case's
- @e2e exclude identifier issuing with no screen of its own; asserted by phpunit:Listener\GeneratedIdentifierListenerTest::testTwoSchemasNamingOneSequenceShareItsCounter

### Requirement: A sequence may be random rather than counted (REQ-GID-004)

A sequence MAY be declared random, with a length and an alphabet, and
SHALL allocate under the same uniqueness guarantee as a counted sequence.
A random identifier SHALL NOT be derivable from any other issued
identifier.

#### Scenario: the case volume is not readable from a case number
@e2e exclude a statistical unpredictability property of random identifiers; not observable in one page

- **GIVEN** a property generated from a random sequence of ten characters
- **WHEN** three objects are created
- **THEN** each carries a unique identifier and none implies the others

#### Scenario: uniqueness holds under concurrency

- **GIVEN** a random sequence
- **WHEN** many objects are created at once
- **THEN** no identifier is issued twice
- @e2e exclude {concurrency, covered by unit tests}

### Requirement: An object carries foreign identifiers that name their issuer (REQ-GID-005)

An object MAY carry identifiers allocated by another system, each naming
the issuing system. Foreign identifiers SHALL be indexed and SHALL resolve
an object exactly, so an inbound message can find its object by the
sender's own identifier. Two systems MAY issue the same value without
ambiguity.

#### Scenario: a ZGW message finds its zaak
@e2e exclude a lookup by issuer and foreign identifier exists only as an API/inbound-message path; no screen offers it

- **GIVEN** an object carrying a foreign identifier issued by a named system
- **WHEN** a lookup is made for that system and value
- **THEN** the object is returned

#### Scenario: the same number from two senders is not ambiguous
@e2e exclude a lookup by issuer and foreign identifier exists only as an API/inbound-message path; no screen offers it

- **GIVEN** two objects carrying the same value from two different issuers
- **WHEN** each is looked up with its issuer
- **THEN** each lookup returns its own object

### Requirement: A second human identifier, reserved values, and a scheme change as a migration (REQ-GID-006)

A schema MAY declare a second generated identifier beside the first, with
its own sequence and format. A value or a pattern MAY be reserved so that
no sequence issues it. Changing the format of an already-issued identifier
SHALL run as a background job reporting progress, SHALL keep each previous
value as a foreign identifier issued by this instance, and SHALL be
refused while another migration of the same sequence is running.

#### Scenario: the number in the letter is not the system's
- **GIVEN** a schema declaring a second identifier with its own prefix
- **WHEN** an object is created
- **THEN** it carries both identifiers, each from its own sequence
- @e2e exclude engine behaviour with no screen of its own (run lifecycle, Petri-net core, document validation or API); asserted by phpunit:Listener\GeneratedIdentifierReservedTest::testASecondIdentifierDrawsItsOwnSequence

#### Scenario: a reserved value is never issued
- **GIVEN** a reserved value
- **WHEN** the sequence would reach it
- **THEN** it is skipped and the next value is issued
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Listener\GeneratedIdentifierReservedTest::testReservedValuesAreSkipped

#### Scenario: an old zaaknummer in a brief still finds the case
@e2e exclude a lookup by foreign identifier after a background renumbering job; no screen offers either

- **GIVEN** an identifier scheme change that has run
- **WHEN** the previous value is looked up
- **THEN** the object is returned through its foreign identifier

#### Scenario: two renumberings do not run at once
@e2e exclude a concurrency guard on the background renumbering job; no screen starts a migration

- **GIVEN** a scheme migration running on a sequence
- **WHEN** a second is started on the same sequence
- **THEN** it is refused, naming the running one

### Requirement: An item is picked out of a list by one of its keys (REQ-PICK-01)

The calculation engine MUST provide a `pick` operator taking `{from, where, equals, take?}`. `from` and `equals` MUST be evaluated as expressions; `where` and `take` MUST be key names. The result MUST be the first item of the list `from` whose key `where` equals the value of `equals`, under the same equality as `eq`, or that item's `take` key when `take` is given (null when the item lacks it). Items that are not objects, or lack the key `where`, MUST be skipped. When `from` resolves to null, or no item matches, the result MUST be null. The list property `from` reads MUST count as a dependency of the calculation.

#### Scenario: A case's answered property is read by name
- **GIVEN** a case with `properties` `[{name: procedureSoort, value: "Europees openbaar, diensten"}, {name: geraamdeWaarde, value: "€ 1.840.000 over 4 jaar"}]`
- **WHEN** `{pick: {from: {prop: properties}, where: name, equals: geraamdeWaarde, take: value}}` is evaluated
- **THEN** the result MUST be "€ 1.840.000 over 4 jaar"
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\BandAndPickScenarioTest::testACasesAnsweredPropertyIsReadByName

#### Scenario: A live value compares with the published one
- **GIVEN** the same case with `published` `[{name: geraamdeWaarde, value: "€ 1.500.000 over 4 jaar"}]`
- **WHEN** `ne` is evaluated over the `pick` of geraamdeWaarde from `properties` and from `published`
- **THEN** the result MUST be true
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\BandAndPickScenarioTest::testALiveValueComparesWithThePublishedOne

#### Scenario: Nothing matches
- **GIVEN** the same case
- **WHEN** the `pick` of drempel from `properties` is evaluated
- **THEN** the result MUST be null
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\BandAndPickScenarioTest::testNothingMatches

### Requirement: A malformed pick is refused (REQ-PICK-02)

A `pick` operand that is not an object, lacks `from`, `where` or `equals`, carries another key, or names `where` or `take` with anything but a non-empty string MUST raise an evaluation error. A `from` that resolves to anything but a list or null MUST raise an evaluation error. A malformed pick MUST NOT be read as null.

#### Scenario: A list operand is refused
- **WHEN** `{pick: [{prop: properties}, name, cpv]}` is evaluated
- **THEN** an evaluation error MUST be raised
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Calculation\BandAndPickScenarioTest::testAListOperandIsRefused

### Requirement: A calculation reference stays inside the saving object's tenant
Because references are read without the session's scope, `ReferenceTenantGuard` SHALL decide which referenced objects may feed a calculation. A referenced object MUST be admitted when it has no organisation, when it is in the saving object's organisation or a parent of it, or when its register or schema is shared master data held by its organisation and shared with the saving organisation. Every other referenced object MUST resolve empty. A saving object with no organisation MUST reach only org-less objects.

#### Scenario: A reference to another tenant's object is refused
- **GIVEN** a case in organisation A whose `caseType` points at a case type in organisation B
- **AND** B is neither a parent of A nor a holder of shared master data for A
- **WHEN** the case is saved
- **THEN** `@ref.caseType` MUST be `null`
- **AND** none of the case type's data MUST reach the case
- @e2e exclude covered by tests/Unit/Service/Calculation/ReferenceResolverTest.php::testACrossTenantReferenceIsRefused (phpunit)

#### Scenario: A parent organisation's object is admitted
- **GIVEN** a case in organisation A whose case type sits in A's parent organisation
- **WHEN** the case is saved
- **THEN** `@ref.caseType` MUST hold the case type
- @e2e exclude covered by tests/Unit/Service/Calculation/ReferenceResolverTest.php::testAParentOrganisationsReferenceResolves (phpunit)

#### Scenario: Shared master data is admitted
- **GIVEN** a case type in organisation H, on a schema H shares with organisation A
- **WHEN** a case in A that points at it is saved
- **THEN** `@ref.caseType` MUST hold the case type
- @e2e exclude covered by tests/Unit/Service/Calculation/ReferenceResolverTest.php::testASharedMasterDataReferenceResolves (phpunit)

#### Scenario: An org-less object is admitted from any tenant
- **GIVEN** a referenced object with no organisation
- **WHEN** an object in any organisation that points at it is saved
- **THEN** the reference MUST resolve
- @e2e exclude covered by tests/Unit/Service/Calculation/ReferenceResolverTest.php::testAnOrglessReferenceResolves (phpunit)

### Requirement: A calculation never writes null over a stored value because a reference could not be resolved
A reference is unresolved when it had something to resolve (a filled foreign key, or a lookup that matched rows) and still resolved empty: the target is missing, outside the tenant, or the read failed. A materialised calculation that reads an unresolved reference MUST NOT be evaluated on that save. The stored value MUST stay, and the rule run log MUST record an `error` verdict naming the reference. Calculations that do not read the unresolved reference MUST run as usual. The temporal sweep MUST NOT count such a calculation as changed.

#### Scenario: An unresolved reference keeps the stored value and says why
- **GIVEN** a case with `statutoryTerm = "P8W"` stored, whose `caseType` points at a case type that cannot be resolved
- **WHEN** the case is saved
- **THEN** `statutoryTerm` MUST still be `"P8W"` after the save
- **AND** the rule run log MUST hold an `error` verdict for `calculation:case:statutoryTerm` whose message names `caseType`
- **AND** a calculation on the same schema that reads no reference MUST still record a `fired` verdict
- @e2e exclude no screen of its own; asserted by phpunit:Listener\CalculationOnSaveUnresolvedReferenceTest::testAnUnresolvedReferenceKeepsTheStoredValueAndTracesIt

#### Scenario: A cleared foreign key is not unresolved
- **GIVEN** a case whose `result` foreign key is empty
- **WHEN** the case is saved
- **THEN** `@ref.result` MUST be `null` and calculations reading it MUST be evaluated as usual
- @e2e exclude no screen of its own; asserted by phpunit:Listener\CalculationOnSaveUnresolvedReferenceTest::testAClearedForeignKeyIsNotUnresolved

### Requirement: Computed fields are re-derived on demand over a selection (REQ-RRD-001)

`POST /api/objects/{register}/{schema}/recompute` SHALL accept exactly one selection (`ids`, or the object list filter parameters) and `dryRun`, SHALL require update rights on every selected object (objects the caller may not update are counted as `failed` with reason `forbidden`, never written), and SHALL re-derive every `x-openregister-calculations` field. For up to 500 objects it SHALL answer `{touched, unchanged, failed: [{id, reason}]}`; above 500 it SHALL queue a recorded run and answer `{run}`, the run carrying the same counts when it ends. With `dryRun` nothing SHALL be written. `occ openregister:rematerialise-calculations` SHALL produce the same counts through the same service.

#### Scenario: an officer recomputes the deadlines of a filtered set
- **GIVEN** 40 cases of one case type whose deadline calculation changed, among 300 cases
- **WHEN** an officer filters the case list on that type and chooses "Calculate" in the actions menu
- **THEN** the result says 40 touched, 0 unchanged, 0 failed, and the other 260 are untouched

#### Scenario: a dry run writes nothing
- **GIVEN** a selection whose values would change
- **WHEN** it is posted with `dryRun`
- **THEN** the counts are returned and no object's `updated` moves
- @e2e exclude covered by tests/Unit/Service/Calculation/CalculationRematerialiserRecomputeQueuedDirectTest.php::testADryRunCountsAndWritesNothing (phpunit)

#### Scenario: the command and the endpoint agree
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a schema with stale calculated values
- **WHEN** the command runs with `--dry-run` and the endpoint runs with `dryRun` over the whole schema
- **THEN** both report the same counts

### Requirement: A parent's change re-derives the children that read it (REQ-RRD-002)

On every object update, OpenRegister SHALL determine, from the declared calculations, which schemas read the updated object's schema through a relation, and which of the read properties changed between the old and the new object. When at least one changed, it SHALL re-derive the children whose relation points at the updated object: up to 200 within the save, and for a larger set it SHALL queue one recorded recompute run over all of them, deduplicated per parent while a run for it is pending, listed on the operations console with its counts. When none of the read properties changed, nothing SHALL be queued.

#### Scenario: renaming a case type updates its cases' derived label
- **GIVEN** cases with a calculation `typeLabel` reading `@ref.caseType.title`
- **WHEN** an administrator renames the case type
- **THEN** every case's `typeLabel` holds the new name and is found by searching it: within the save for up to 200 cases, and above that after the recompute run that appears on the operations console ends

#### Scenario: an unrelated change queues nothing
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** the same case type
- **WHEN** a property no calculation reads changes
- **THEN** no run is queued

#### Scenario: ten quick edits make one run
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own

- **GIVEN** ten updates to the same parent before the queued run starts
- **WHEN** the listener handles them
- **THEN** one run is pending for that parent

### Requirement: The length operator counts characters or items
The `CalculationEvaluator` SHALL support the operator `length` with one operand, evaluated as a sub-expression. It SHALL return the number of characters of a text (counted per character, not per byte), the number of items of a list, the number of characters of the text form of a number or boolean, and 0 when the operand is missing or null. It SHALL be listed in `CalculationEvaluator::OPERATORS` (category `string`, result `integer`), so a schema that uses it passes annotation validation. It MUST be additive: no existing operator's name, arity or behaviour changes.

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
