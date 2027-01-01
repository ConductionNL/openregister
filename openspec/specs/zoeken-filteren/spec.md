---
status: in-progress
retrofit_extensions:
  - search-trail-analytics-dashboard
---
# Zoeken en Filteren

# Zoeken en Filteren
## Purpose

Provide a comprehensive, backend-agnostic search and filtering system for register objects that supports full-text search with relevance ranking, field-level filtering with comparison operators, faceted drill-down navigation, multi-field sorting, cursor and offset pagination, and saved search trails. The system MUST transparently operate against PostgreSQL (with optional pg_trgm fuzzy matching), Apache Solr, or Elasticsearch as interchangeable backends, while exposing a single unified API surface through `ObjectService.searchObjectsPaginated()` and `SearchBackendInterface`.

**Tender demand**: 78% of analyzed government tenders require advanced search and filtering capabilities, including full-text search, faceted navigation, and multi-criteria filtering across structured data.

**OpenSpec changes**
- `searchable-property-index` (in progress) — backs the existing `_name` fuzzy/full-text search with a `pg_trgm` GIN index (was an unindexed `similarity()`/`ILIKE` scan); adds an opt-in `searchable: true` schema-property flag (mirroring `facetable`) for indexed search on other string properties.

## Requirements

### Requirement: Full-text search across object properties
The system MUST support free-text search across all string-typed properties of register objects. The `_search` query parameter MUST trigger a case-insensitive search that matches against every string column in the schema's dynamic table, plus the metadata fields `_name`, `_description`, and `_summary`. Search MUST be performed using SQL `ILIKE` patterns in the PostgreSQL/Magic-Tables backend, which is the sole search backend.

#### Scenario: Full-text search across all string properties
- **GIVEN** schema `meldingen` with objects containing `title` (string), `description` (string), `location` (string), and `priority` (integer) properties
- **AND** object `melding-1` has title `Geluidsoverlast` and description `Buren maken veel lawaai na middernacht`
- **WHEN** the user searches with `?_search=lawaai`
- **THEN** `melding-1` MUST appear in the results because `lawaai` matches the `description` column via `ILIKE '%lawaai%'`
- **AND** the `priority` integer column MUST NOT be included in the search conditions (only `type: string` columns are searched)
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerBooleanTermTest::testOnlyStringColumnsAndTheNameAndSummaryAreScanned

#### Scenario: Search matches metadata fields
- **GIVEN** an object with `_name` set to `Parkeeroverlast Kerkstraat` and `_summary` set to `Melding over foutparkeren`
- **WHEN** the user searches with `?_search=Kerkstraat`
- **THEN** the object MUST appear in results because `_name` is always included in full-text search via `_name::text ILIKE '%kerkstraat%'`
- **AND** searching for `foutparkeren` MUST also match via `_summary`
- @e2e exclude query-builder output asserted in unit tests, no screen of its own; asserted by phpunit:Db\MagicSearchHandlerBooleanTermTest::testOnlyStringColumnsAndTheNameAndSummaryAreScanned

#### Scenario: Case-insensitive search
- **GIVEN** an object with title `Geluidsoverlast in Het Centrum`
- **WHEN** the user searches with `?_search=het centrum`
- **THEN** the object MUST appear in results because `MagicSearchHandler.applyFullTextSearch()` applies `LOWER()` to both column values and search terms before comparison
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerBooleanTermTest::testSearchIsCaseInsensitive

#### Scenario: Date-formatted string properties excluded from text search
- **GIVEN** a schema with property `aanmaakdatum` of `type: string, format: date`
- **WHEN** the user performs a full-text search with `?_search=2026`
- **THEN** the `aanmaakdatum` column MUST NOT be included in the ILIKE search conditions because `MagicSearchHandler` skips properties with format `date`, `date-time`, or `time`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerBooleanTermTest::testOnlyStringColumnsAndTheNameAndSummaryAreScanned

#### Scenario: Search across multiple schemas (UNION query)
- **GIVEN** register `zaken` with schemas `meldingen` (table `or_r1_s1`) and `vergunningen` (table `or_r1_s2`)
- **WHEN** the user searches with `?_search=centrum&_schemas[]=1&_schemas[]=2` at the register level
- **THEN** `MagicMapper.searchObjectsPaginatedMultiSchema()` MUST build a UNION ALL query across both dynamic tables
- **AND** each result MUST include `_register` and `_schema` metadata indicating its source
- **AND** results MUST be combined into a single paginated response with unified `total` count

### Requirement: Field-level filtering with comparison operators
The system MUST support exact match, array containment, IN-list, NOT-IN-list, not-equal, null-check and range comparison operators for filtering on individual schema properties. Filter parameters are passed as query parameters where the parameter name matches the schema property name.

An operator is expressed as a suffix on the parameter name: `?bedrag_gte=5000`, `?status_in[]=new`, `?assignee_isnull=true`. `SearchQueryHandler::buildSearchQuery()` reconstructs a suffixed key into a nested operator bag (`bedrag => ['gte' => '5000']`), and `MagicSearchHandler::COMPARISON_OPERATORS` is the list of operator names that reconstruction may produce: `gte`, `lte`, `gt`, `lt`, `in`, `notIn`, `ne`, `isnull`. A suffix outside that list is NOT an operator — it is read as part of a nested field path, contributes no condition, and the filter is silently ignored, so the set above is exhaustive and adding an operator means adding it there AND in each of the four condition builders.

Operator values arrive as strings, because a query string carries nothing else. `isnull` MUST therefore be read with boolean coercion (`true`/`"true"`/`"1"`/`1`/`"on"`/`"yes"` mean IS NULL; everything else, `"false"`/`"0"`/`""` included, means IS NOT NULL). A strict comparison against a PHP boolean MUST NOT be used: no query string can satisfy it, and the resulting failure is silent and inverted.

A filter value MAY also be the literal string `IS NULL` or `IS NOT NULL` (`?assignee=IS NULL`), which every condition builder matches by value. This sentinel and the `_isnull` suffix are two spellings of one predicate.

#### Scenario: Exact match filter on a string property
- **GIVEN** schema `meldingen` with property `status` (string)
- **WHEN** the user filters with `?status=in_behandeling`
- **THEN** `MagicSearchHandler.applyObjectFilters()` MUST add `WHERE t.status = 'in_behandeling'` to the query
- **AND** only objects with exactly `status = 'in_behandeling'` MUST be returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testAnExactValueReturnsOnlyItsRows

#### Scenario: IN-list filter for multiple values
- **GIVEN** schema `meldingen` with property `status` (string)
- **WHEN** the user filters with `?status[]=nieuw&status[]=in_behandeling` (PHP array syntax)
- **THEN** the system MUST generate `WHERE t.status IN ('nieuw', 'in_behandeling')`
- **AND** objects with either status value MUST be returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testAListReturnsTheRowsHoldingAnyOfIt

#### Scenario: Greater-than and less-than range filters
- **GIVEN** schema `subsidies` with property `bedrag` (number)
- **WHEN** the user filters with `?bedrag_gte=5000&bedrag_lte=10000`
- **THEN** the suffixes MUST reconstruct into `bedrag: { gte: 5000, lte: 10000 }`
- **AND** only objects with `bedrag >= 5000 AND bedrag <= 10000` MUST be returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testSuffixedBoundsRebuildAndBoundTheRows

#### Scenario: Null-check filter
- **GIVEN** schema `meldingen` with property `afgehandeld_op` (string, format: date)
- **WHEN** the user filters with `?afgehandeld_op_isnull=true`
- **THEN** the query MUST carry `afgehandeld_op IS NULL`
- **AND** only objects without an `afgehandeld_op` value MUST be returned
- **AND** `?afgehandeld_op_isnull=false` MUST return exactly the complement
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testIsnullAndItsComplement

#### Scenario: An operator bag carrying only isnull is not a bare IN list
@e2e exclude query-layer operator with no browser surface — pinned by the same unit test

- **WHEN** a filter resolves to `assignee => ['isnull' => 'true']`
- **THEN** it MUST emit a null check
- **AND** it MUST NOT be treated as the historical bare-list `IN ('true')`, which matches
  nothing and reads as a correct empty result

#### Scenario: Both filter paths agree
@e2e exclude query-layer operator with no browser surface — pinned by the same unit test

- **WHEN** the same `isnull` filter runs through the QueryBuilder path and the raw-SQL
  UNION path
- **THEN** both MUST emit the same predicate

#### Scenario: Filter on non-existent property returns empty results
- **GIVEN** schema `meldingen` that does NOT have a property `nonexistent`
- **WHEN** the user filters with `?nonexistent=somevalue`
- **THEN** `MagicSearchHandler.applyObjectFilters()` MUST add `WHERE 1 = 0` to ensure zero results
- **AND** the property name MUST be tracked in `ignoredFilters` for client feedback in the response
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerNestedPathFilterTest::testAnUndeclaredPropertyMatchesNothingAndIsReportedIgnored and Db\MagicMapper\PropertyFiltersOnARealTableTest::testAnUndeclaredPropertyReturnsNothing

### Requirement: Both filter spellings mean the same filter on object search and the aggregations

A property filter MAY be written bare (`?origin=manual`) or bracketed (`?filter[origin]=manual`), and both spellings MUST mean the same filter on `GET /api/objects/{register}/{schema}` and on every `GET /api/objects/aggregations/{register}/{schema}/…` surface. Before this, each endpoint read one spelling and answered the other with a plausible wrong number: object search read `filter[origin]` as a filter on a property literally named `filter`, which no schema declares, so every such query returned the empty set, and the aggregations dropped a bare key and returned the figure for the whole schema. Neither failed loudly, and a caller that summed the empty set rendered a `0` indistinguishable from a real one.

Reserved parameters are never filters, on either spelling: every underscore-prefixed parameter (`_limit`, `_order`, `_search`, …), the object-search context parameters (`register`, `schema`, `registers`, `schemas`, `extend`) and the system parameters `id`, `rbac`, `multi`, `deleted`, plus each aggregation action's own control parameters (`metric`, `field`, `metrics`, `groupBy`, `sort`, `limit`, `interval`, `from`, `to`, `metricField`, `cumulative`, and `name` on the declared-aggregation route). A property that shares one of those names can only be filtered with the bracket spelling. `filter[_limit]` is not a way to reach a control parameter either: the bracket spelling is lifted only for keys that could be bare filters.

On the aggregations, a bare key joins the filter map ONLY when it names a property the schema declares. A bare parameter that names nothing keeps being ignored, because a cache-buster or a stray `v=2` must not start filtering and answer `0` where a widget used to read a total. A bracket key that names no property keeps matching no rows, as it already did. The one exception is `filter[id]`: every aggregation row carries the object's uuid as `id`, so `filter[id]=<uuid>` scopes the figure to that object and MUST NOT be reported as unknown. `filter[uuid]` and `filter[@self.…]` name nothing a row carries, so they still match no rows and are still reported.

An unrecognised filter key MUST be logged once per request as a warning naming the keys, the endpoint and the schema, and MUST NOT be refused: every caller on the wrong spelling would break in the same minute. Refusing it with HTTP 400 is the follow-up once the logs show no caller depends on the old answer.

The ad-hoc aggregation cache key MUST be derived from the NORMALISED filter map, so two spellings of one query share an entry and two different queries never do. Deriving it from the parameters the endpoint happened to recognise is what let `?origin=manual` and `?origin=nonsense` answer each other's cached figure.

#### Scenario: The bracket spelling filters object search
- **GIVEN** schema `TimeEntry` with property `origin` and 9 objects, 8 of them `origin = manual`
- **WHEN** the client calls `GET /api/objects/humaniq/TimeEntry?filter[origin]=manual`
- **THEN** the response MUST carry the same 8 results as `?origin=manual`
- **AND** `filter` MUST NOT appear in `@self.ignoredFilters`
- @e2e exclude Backend query-grammar normalisation on an HTTP read path; verified by PHPUnit unit tests over the query builder and the controller, no browser flow.

#### Scenario: The bare spelling filters an aggregation
- **GIVEN** the same schema and rows
- **WHEN** the client calls `GET /api/objects/aggregations/humaniq/TimeEntry/value?metric=count&origin=manual`
- **THEN** the value MUST be `8`, the same figure `filter[origin]=manual` returns
- @e2e exclude Backend query-grammar normalisation on an HTTP read path; verified by PHPUnit unit tests over the controller and the aggregation query, no browser flow.

#### Scenario: A control parameter is never read as a filter
- **GIVEN** a schema that declares properties named `limit` and `name`
- **WHEN** the client calls the grouped aggregation with `?groupBy=status&limit=5`
- **THEN** `limit` MUST steer the top-N and MUST NOT become a filter on the `limit` property
- **AND** only `filter[limit]=5` MUST filter on that property
- @e2e exclude Backend parameter classification; verified by PHPUnit unit tests, no browser flow.

#### Scenario: An unknown filter key warns and changes nothing
- **GIVEN** schema `TimeEntry`, which declares no property `origni`
- **WHEN** the client calls either endpoint with `?origni=manual`
- **THEN** the endpoint MUST answer exactly what it answered before this requirement: no rows from object search, the unscoped figure from the aggregations
- **AND** exactly one warning MUST be logged naming `origni`, the endpoint and the schema
- **AND** the response MUST NOT be an HTTP 400
- @e2e exclude Backend logging and result-preservation on an HTTP read path; verified by PHPUnit unit tests with a logger spy, no browser flow.

#### Scenario: filter[id] scopes an aggregation to one object without a warning
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** schema `lead` with property `value` and two objects worth 450000 and 2237500
- **WHEN** the client calls `GET /api/objects/aggregations/pipelinq/lead/value?metric=sum&field=value&filter[id]=<uuid of the first>`
- **THEN** the value MUST be `450000`
- **AND** no unknown-filter-key warning MUST be logged

#### Scenario: The aggregation cache key follows the normalised filter
- **GIVEN** an ad-hoc aggregation over schema `TimeEntry`
- **WHEN** one caller asks `?filter[origin]=manual` and another asks `?origin=manual`
- **THEN** both MUST resolve to the same cache key
- **AND** `?origin=manual` and `?origin=migration` MUST resolve to different cache keys
- @e2e exclude Backend cache-key derivation; verified by PHPUnit unit tests over AggregationCache, no browser flow.

### Requirement: A register or schema reference on the read path resolves or is refused
The read path MUST accept a register or schema reference in every spelling the write path accepts: a numeric id, a uuid or a slug. It MUST resolve the reference to its numeric id before the search runs, and it MUST refuse a reference that names nothing by raising `RegisterNotFoundException` or `SchemaNotFoundException`, the same two the write path raises.

The read path MUST NOT int-cast a reference. `(int)` turns a slug, a uuid and an empty string into `0`, `0` is not `null`, so the search runs scoped to a register no instance carries, the lookup fails, and the caller receives an empty page. An empty page is indistinguishable from a legitimate answer, and three apps acted on it as a fact about their data.

A reference that is empty or only whitespace MUST drop the filter instead of scoping to `0`, so the search reaches the same global fallbacks a real `null` reaches.

The rule applies wherever a reference enters a search: the query builder's `register` and `schema` parameters, and the `@self.register`, `@self.schema`, `_register` and `_schema` keys of a query a caller built by hand.

#### Scenario: A slug scopes a search the way an id does
- **GIVEN** register `zaken` with id 19 and schema `zaak` with id 9476, holding 3 objects
- **WHEN** a caller searches or counts with `@self.register = 'zaken'` and `@self.schema = 'zaak'`
- **THEN** the answer MUST be the same as for ids 19 and 9476
- **AND** it MUST NOT be an empty result
- @e2e exclude Backend reference resolution on a read path; verified by PHPUnit unit tests over the query handler with a mapper double, no browser flow.

#### Scenario: A reference that names nothing is refused
- **GIVEN** an instance with no register named `no-such-register`
- **WHEN** a caller searches with that reference
- **THEN** the search MUST raise `RegisterNotFoundException`
- **AND** it MUST NOT answer `['results' => [], 'total' => 0]`
- @e2e exclude Backend refusal on a read path; verified by PHPUnit unit tests, no browser flow.

#### Scenario: An empty reference filters nothing
- **GIVEN** a query carrying `@self.register = ''`
- **WHEN** the search runs
- **THEN** the register filter MUST be absent from the query
- **AND** the search MUST NOT be scoped to register `0`
- @e2e exclude Backend query normalisation; verified by PHPUnit unit tests over the resolver, no browser flow.

#### Scenario: A list refuses the member it cannot resolve
- **GIVEN** a query carrying `_schemas = ['zaak', 'no-such-schema']`
- **WHEN** the search runs
- **THEN** it MUST raise `SchemaNotFoundException`
- **AND** it MUST NOT drop the unresolvable member and search the rest in silence
- @e2e exclude Backend list resolution; verified by PHPUnit unit tests over the resolver, no browser flow.

### Requirement: JSON array and object property filtering
The system MUST support filtering on `type: array` (JSONB array columns) using PostgreSQL's `@>` containment operator, and on `type: object` properties using JSON path extraction. This enables filtering on multi-valued and nested structured properties.

#### Scenario: Filter on array property with single value
- **GIVEN** schema `meldingen` with property `tags` of `type: array`
- **AND** object A has `tags: ["overlast", "geluid"]` and object B has `tags: ["parkeren"]`
- **WHEN** the user filters with `?tags=overlast`
- **THEN** `MagicSearchHandler.applyJsonArrayFilter()` MUST use `COALESCE(t.tags, '[]')::jsonb @> '["overlast"]'::jsonb`
- **AND** only object A MUST be returned
- @e2e exclude query semantics with no screen of their own; run against a real sqlite table; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testOneValueOnAListPropertyReturnsTheRowsHoldingIt

#### Scenario: Filter on array property with multiple values (OR logic)
- **GIVEN** the same schema with objects having various tags
- **WHEN** the user filters with `?tags[]=overlast&tags[]=parkeren`
- **THEN** the system MUST generate OR conditions: `(tags @> '["overlast"]' OR tags @> '["parkeren"]')`
- **AND** both object A and object B MUST be returned
- @e2e exclude query semantics with no screen of their own; run against a real sqlite table; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testSeveralValuesOnAListPropertyAreOred

#### Scenario: Filter on object property with UUID value
- **GIVEN** schema `meldingen` with property `melder` of `type: object` containing `{ "value": "uuid-123", "label": "Jan" }`
- **WHEN** the user filters with `?melder=uuid-123`
- **THEN** `MagicSearchHandler::objectValueMatch()` MUST match both a plain uuid and the `"value": "<uuid>"` key of a stored object
- @e2e exclude a query-building rule with no screen of its own; covered by tests/Unit/Db/MagicSearchHandlerNestedPathFilterTest.php::testAUuidFilterMatchesTheValueKeyOfAStoredObject (the filter matches a plain uuid and the `"value": "<uuid>"` key of a stored object) (phpunit)

### Requirement: Metadata filtering via @self namespace
The system MUST support filtering on object metadata fields (register, schema, uuid, organisation, owner, application, created, updated, deleted) through the `@self` namespace in the query structure. These map to underscore-prefixed columns in the dynamic tables (`_register`, `_schema`, `_uuid`, etc.).

#### Scenario: Filter by register and schema
- **GIVEN** objects across multiple registers and schemas
- **WHEN** the API receives `?register=1&schema=2`
- **THEN** `SearchQueryHandler.buildSearchQuery()` MUST place these into `query['@self']['register'] = 1` and `query['@self']['schema'] = 2`
- **AND** `MagicSearchHandler.applyMetadataFilters()` MUST add `WHERE t._register = 1 AND t._schema = 2`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testRegisterAndSchemaNarrowTogether

#### Scenario: Filter by owner
- **GIVEN** objects owned by different users
- **WHEN** the API receives `?owner=admin`
- **THEN** the system MUST filter on `t._owner = 'admin'` via the `@self` metadata filter mechanism
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testTheOwnerIsAMetadataFilter

#### Scenario: Filter by multiple registers (array)
- **GIVEN** a view combining objects from registers 1, 2, and 3
- **WHEN** `SearchQueryHandler.applyViewsToQuery()` merges view registers into the query
- **THEN** `query['@self']['register']` MUST be `[1, 2, 3]`
- **AND** `MagicSearchHandler.applyMetadataFilters()` MUST use `WHERE t._register IN (1, 2, 3)`
- @e2e exclude query semantics with no screen of their own; run against a real sqlite table; asserted by phpunit:Db\MagicMapper\PropertyFiltersOnARealTableTest::testSeveralRegistersAreAnInList

### Requirement: @self metadata filters support comparison operators
A `@self` metadata filter MUST accept the same comparison-operator vocabulary as a schema-property filter — the bare keys `gte`, `lte`, `gt`, `lt`, `in`, `notIn`, `ne` — so that the same comparison does not need different syntax depending on whether the field is metadata or a property. An array value carrying none of those keys MUST retain its IN-list meaning. Multiple operators on one field MUST combine with AND.

This vocabulary MUST be applied identically on both query paths: the single-table `IQueryBuilder` path (`MagicSearchHandler.applyMetadataFilters()`) and the raw-SQL multi-table UNION path (`MagicSearchHandler.buildWhereConditionsSql()`). Neither path may silently ignore a `@self` filter.

#### Scenario: Date cutoff selects objects created before a moment
- **GIVEN** a schema whose objects were created between 2026-05-21 and 2026-08-02
- **WHEN** the caller filters with `@self[created][lte]=2026-06-01T00:00:00Z`
- **THEN** `MagicSearchHandler.applyMetadataFilters()` MUST emit `WHERE t._created <= '2026-06-01T00:00:00Z'`
- **AND** only objects created at or before that moment MUST be returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testCreatedLteEmitsALessThanOrEqualComparison

#### Scenario: A cutoff in the future selects every object
- **GIVEN** the same schema
- **WHEN** the caller filters with `@self[created][lte]=2030-01-01T00:00:00Z`
- **THEN** every non-deleted object MUST be returned
- **AND** the result MUST NOT be empty — an empty result here indicates the operator key was discarded and the value compared for equality
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testAFutureCutoffProducesTheSameComparisonShape

#### Scenario: Two operators bound a range
- **GIVEN** objects with varying `_updated` timestamps
- **WHEN** the caller filters with `@self[updated][gte]=2026-01-01&@self[updated][lte]=2026-02-01`
- **THEN** the system MUST emit both `t._updated >= '2026-01-01'` and `t._updated <= '2026-02-01'`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testGteAndLteCombineIntoARange

#### Scenario: A metadata filter is honoured on the multi-table UNION path
- **GIVEN** a search spanning more than one register/schema table
- **WHEN** the caller supplies a `@self` metadata filter
- **THEN** `MagicSearchHandler.buildWhereConditionsSql()` MUST include a condition for that filter in every UNION arm
- **AND** the filter MUST NOT be dropped — dropping it would return objects the caller explicitly excluded
- @e2e exclude query-builder output asserted in unit tests, no screen of its own; asserted by phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testTheUnionPathNoLongerDropsMetadataFilters

#### Scenario: A null-check does not also compare against the sentinel
- @e2e exclude query-builder output with no screen of its own; asserted by phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testANullCheckDoesNotAlsoCompareAgainstTheSentinel (`IS NOT NULL` emits only `isNotNull(t._owner)`) and phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testIsNullDoesNotAlsoCompareAgainstTheSentinel
- **GIVEN** objects that all have an `_owner` value
- **WHEN** the caller filters with `@self[owner]=IS NOT NULL`
- **THEN** the system MUST emit only `t._owner IS NOT NULL`
- **AND** it MUST NOT additionally emit `t._owner = 'IS NOT NULL'`, which would match nothing on a text column and raise a cast error on a timestamp column

#### Scenario: A camelCase metadata field resolves to its snake_case column
- **GIVEN** the metadata column `_schema_version`
- **WHEN** the caller filters with `@self[schemaVersion]=1.0`
- **THEN** the system MUST compare against `t._schema_version`
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerMetadataOperatorTest.php::testACamelCaseFieldResolvesToItsSnakeCaseColumn (phpunit)

#### Scenario: An unknown metadata field is refused by name
- **GIVEN** a caller filtering with `@self[creatd]=…` (a misspelling)
- **WHEN** the query is built
- **THEN** the system MUST raise `UnknownMetadataFieldException` and respond HTTP 400
- **AND** the message MUST name the offending field and list the filterable metadata fields
- **AND** the system MUST NOT interpolate the name into SQL, which previously surfaced as an opaque HTTP 500
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerMetadataOperatorTest::testAnUnknownMetadataFieldIsRefusedByName and Db\MagicSearchHandlerMetadataOperatorTest::testTheRejectionNamesTheFilterableFields

### Requirement: Fuzzy search with pg_trgm integration

The system MUST support optional fuzzy (typo-tolerant) search when the `_fuzzy=true` parameter is explicitly set AND the PostgreSQL `pg_trgm` extension is available. Fuzzy search MUST use the `similarity()` function on the `_name` column with a threshold of `0.1`. When fuzzy search is active, a `_relevance` score column MUST be available for sorting. Every magic table's `_name` column MUST additionally be backed by a `pg_trgm` GIN index (`USING GIN (_name gin_trgm_ops)`), created automatically at table-creation and sync time whenever the platform is PostgreSQL and the `pg_trgm` extension is available. The index serves a query that matches `_name` itself (`_name ILIKE '%term%'`, `similarity(_name, …)`). The query logic (`MagicSearchHandler.buildSearchConditionSql()` / `applyFullTextSearch()`) is unchanged by this change: `_search` still ORs `LOWER(col) LIKE` over every string property plus the tsvector branches, so it does not use the index yet (measured 2026-11-25, see tasks 5.4). Making `_search` index-backed changes either what it reads or what every string column costs to write; that is a follow-up change, not this one.

#### Scenario: Fuzzy search enabled with pg_trgm
- @e2e exclude a search-handler decision with no screen of its own (a fuzzy search on PostgreSQL with pg_trgm adds similarity() on `_name` above 0.1 next to the substring match, and none without `_fuzzy`); asserted by phpunit:Db\MagicMapper\MagicSearchHandlerTest::testBuildSearchConditionSqlWithFuzzyOnPostgresAddsASimilarityOnTheName
- **GIVEN** PostgreSQL database with `pg_trgm` extension installed
- **AND** an object with `_name = "Geluidsoverlast"`
- **WHEN** the user searches with `?_search=Geluidoverlast&_fuzzy=true` (missing 's')
- **THEN** the system MUST add `similarity(_name::text, 'Geluidoverlast') > 0.1` to the OR conditions
- **AND** the object MUST appear in results despite the typo

#### Scenario: Relevance score in results
- **GIVEN** fuzzy search is enabled
- **WHEN** search results are returned
- **THEN** each result MUST include a `_relevance` field computed as `ROUND(similarity(_name::text, searchTerm) * 100)::integer`
- **AND** results MUST be sortable by `_relevance DESC` via `?_order={"_relevance":"DESC"}`
- @e2e exclude a query-building rule with no screen of its own; covered by tests/Unit/Db/MagicMapper/MagicSearchHandlerSearchTableTest.php::testFuzzySearchPageWithReferenceOrderAndRecentViews (phpunit; the page selects `ROUND(similarity(t._name::text, :p_foo) * 100)::integer AS _relevance`) and tests/Unit/Db/MagicSearchHandlerResultOrderGoldenTest.php::testResultOrderMatchesGolden (phpunit; a `_relevance` order is rendered per platform) and tests/Unit/Db/MagicMapper/MagicSearchHandlerSearchTableTest.php::testFuzzySearchSelectsAndSortsByTheRelevanceScore (phpunit; the score is selected and ordered by)

#### Scenario: Fuzzy search disabled by default
- @e2e exclude a search-handler decision with no screen of its own (without `_fuzzy=true` the handler answers false even with pg_trgm installed, and only `true` turns it on); asserted by phpunit:Db\MagicMapper\MagicSearchHandlerTest::testFuzzySearchIsOffUnlessTheClientAsksForItEvenWithPgTrgm
- **GIVEN** a search request without `_fuzzy=true`
- **WHEN** `MagicSearchHandler.isFuzzySearchEnabled()` is called
- **THEN** it MUST return `false` regardless of pg_trgm availability
- **AND** only ILIKE-based search MUST be performed (approximately 13% faster than fuzzy)

#### Scenario: Fuzzy search gracefully degrades without pg_trgm
- **GIVEN** a MariaDB or PostgreSQL database WITHOUT `pg_trgm` extension
- **WHEN** the user searches with `?_search=test&_fuzzy=true`
- **THEN** `hasPgTrgmExtension()` MUST return `false` (cached for request lifetime)
- **AND** the search MUST fall back to ILIKE-only matching without error
- @e2e exclude a search-handler decision with no screen of its own (no pg_trgm on MariaDB, on PostgreSQL without the extension and on a failed check answers false, and a client `_fuzzy` then emits no similarity()); asserted by phpunit:Db\TrgmProbeAndAppConfigurationsDirectTest::testPostgresWithoutTheExtensionAnswersFalse, phpunit:Db\TrgmProbeAndAppConfigurationsDirectTest::testNoProbeOffPostgres, phpunit:Db\TrgmProbeAndAppConfigurationsDirectTest::testAFailedProbeAnswersFalseWithAWarning, phpunit:Db\MagicMapper\MagicSearchHandlerTest::testBuildSearchConditionSqlWithFuzzyOnMySqlDoesNotEmitSimilarity

#### Scenario: A `_name` match is index-backed on PostgreSQL with pg_trgm
- @e2e exclude index DDL with no screen of its own; the query plan needs a live PostgreSQL; asserted by phpunit:Db\MagicMapper\MagicMapperSearchableIndexTest::testBaselineNameTrgmIndexCreatedOnPostgresWithPgTrgm
- **GIVEN** a magic table with 80,000+ rows, PostgreSQL, and `pg_trgm` installed
- **WHEN** a query matches `_name ILIKE '%<rare term>%'`
- **THEN** the query plan MUST use the `{table}_name_trgm_idx` GIN index (not a sequential scan)
- **AND** `?_search=` keeps its current query and results; it is not required to use the index (it ORs unindexed branches)

#### Scenario: Index absent gracefully degrades to unindexed matching
- @e2e exclude index DDL with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicMapperSearchableIndexTest::testBaselineNameTrgmIndexSkippedWithoutPgTrgm and phpunit:Db\MagicMapper\MagicMapperSearchableIndexTest::testBaselineNameTrgmIndexSkippedOnMariaDb
- **GIVEN** PostgreSQL without `pg_trgm`, or MariaDB/SQLite
- **WHEN** a magic table is created or synced
- **THEN** no `_name` trgm index MUST be created (no error, informative log only)
- **AND** `_search`/`_fuzzy=true` queries MUST continue to return correct results via the existing unindexed path — only the performance characteristic changes, not correctness

### Requirement: Multi-field sorting with metadata and relevance support
The system MUST support sorting by one or more fields via the `_order` parameter, which accepts a JSON object mapping field names to sort directions (`ASC` or `DESC`). Sorting MUST work on schema property columns, metadata columns (prefixed with `_` or `@self.`), and the special `_relevance` pseudo-column for fuzzy search ranking.

#### Scenario: Single-field sort on schema property
- **GIVEN** schema `meldingen` with property `aanmaakdatum`
- **WHEN** the user requests `?_order={"aanmaakdatum":"DESC"}`
- **THEN** `MagicSearchHandler.applySorting()` MUST add `ORDER BY t.aanmaakdatum DESC`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerOrderFormsTest::testASingleFieldSortsOnItsColumn

#### Scenario: Multi-field sort
- **GIVEN** schema `meldingen` with properties `status` and `aanmaakdatum`
- **WHEN** the user requests `?_order={"status":"ASC","aanmaakdatum":"DESC"}`
- **THEN** the system MUST add `ORDER BY t.status ASC, t.aanmaakdatum DESC`
- **AND** sorting MUST be applied BEFORE pagination so the query optimizer can use indexes
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerOrderFormsTest::testSeveralFieldsSortInTheGivenSequence

#### Scenario: Sort by metadata field using @self prefix
- **GIVEN** objects with `_created` and `_updated` metadata timestamps
- **WHEN** the user requests `?_order={"@self.created":"DESC"}`
- **THEN** `applySorting()` MUST translate `@self.created` to `t._created` and add `ORDER BY t._created DESC`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerOrderFormsTest::testASelfPrefixedFieldSortsOnTheMetadataColumn

#### Scenario: Sort by relevance in fuzzy search
- **GIVEN** a search with `?_search=overlast&_fuzzy=true&_order={"_relevance":"DESC"}`
- **WHEN** `applySorting()` encounters the `_relevance` field
- **THEN** it MUST add `ORDER BY similarity(t._name::text, 'overlast') DESC`
- **AND** if `pg_trgm` is not available, the `_relevance` sort MUST be silently skipped
- @e2e exclude a search-handler decision with no screen of its own (the relevance order expression and its silent skip without pg_trgm); asserted by phpunit:Db\MagicMapper\MagicSearchHandlerAccentFoldingTest::testTheRelevanceOrderScoresFoldedText, phpunit:Db\MagicMapper\MagicSearchHandlerAccentFoldingTest::testTheRelevanceOrderIsSkippedWithoutPgTrgm

#### Scenario: Sort direction is expressed with `_order`
- **GIVEN** a request with `?_order[aanmaakdatum]=DESC`
- **WHEN** the search runs
- **THEN** results MUST be ordered by `aanmaakdatum` descending

The `?ordering=-aanmaakdatum` form this scenario used to describe is NOT supported.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerOrderFormsTest::testEveryFormOrdersTheSearch

#### Scenario: Every form of `_order` orders the same
- **GIVEN** a search on one schema or across several
- **WHEN** `_order` is a map, that map as JSON, a list of objects with `field` and `direction`, a list of names, or one name, where a name is `field` or `field:direction`
- **THEN** the search MUST order on those fields, ascending unless the direction is `desc` in any case
- **AND** an entry that names no field MUST be left out, not end in an error
- **AND** a field that may not be sorted on MUST be refused in every form
It was only ever implemented in `SearchQueryHandler::cleanQuery()`, which no
production code called; over HTTP `ordering` is read as a filter on a property no
schema declares, which adds `1 = 0` and returns **zero rows**. Measured on a live
instance 2026-09-04: `?ordering=title` -> 0 of 13. The method has been deleted
rather than left as a second, dead filter language.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerOrderFormsTest::testEveryFormAgreesSkipsBlanksAndRefusesTheSameField

### Requirement: Faceted search with configurable facets
The system MUST compute facet counts (value distributions) for properties marked as `facetable` in the schema definition. Facets MUST be calculated on the full filtered dataset independent of pagination. The faceting system MUST support aggregated facets (merged across schemas), non-aggregated facets (schema-scoped), configurable titles/descriptions/ordering, and date histogram facets. See `faceting-configuration` spec for full facet configuration details.

#### Scenario: Display facet counts for search results
- **GIVEN** 100 `meldingen` objects with property `status` marked `facetable: true`
- **AND** values distributed as: `nieuw` (30), `in_behandeling` (45), `afgehandeld` (25)
- **WHEN** a search query returns these results
- **THEN** the `facets` section of the response MUST include `status` with buckets showing each value and its count
- **AND** facet computation MUST use `MagicFacetHandler` (SQL) on PostgreSQL or `MariaDbFacetHandler` on MariaDB

#### Scenario: Facets recalculate with applied filters
- **GIVEN** the user has applied filter `?wijk=centrum` reducing results to 20 objects
- **WHEN** facets are recalculated
- **THEN** `status` facet counts MUST reflect only the 20 filtered objects (e.g., `nieuw: 5, in_behandeling: 10, afgehandeld: 5`)
- **AND** `FacetHandler` MUST use its smart fallback: if filtered facets are empty, it falls back to collection-wide facets

#### Scenario: Combine multiple facet filters
- **GIVEN** the user applies `?status=in_behandeling&wijk=centrum`
- **WHEN** both filters are active
- **THEN** results MUST match BOTH criteria (AND logic between different properties)
- **AND** facet counts for all other faceted properties MUST reflect the combined filter state

#### Scenario: Facet caching for performance
- **GIVEN** facets were recently computed for the same query
- **WHEN** the same query is repeated within the cache TTL
- **THEN** `FacetCacheHandler` MUST return cached facet results from APCu (1 hour TTL)
- **AND** cache keys MUST incorporate register, schema, and active filters to prevent stale data
- @e2e exclude cache keying and TTL with no screen of their own; asserted by phpunit:Service\Object\FacetResponseCacheBehaviourTest::testPutStoresWithTheTtlAndLogsTheStrategy and Service\Object\FacetResponseCacheBehaviourTest::testTheKeyCarriesRegisterSchemaAndFilters

### Requirement: Saved searches and search trails
The system MUST support persisting search queries as `SearchTrail` entities for analytics and quick re-execution. Each trail MUST record the search term, query parameters, result count, total results, register/schema context, user information, session, IP address, request URI, HTTP method, response time, and page number. Search trail creation MUST be controlled by the `searchTrailsEnabled` retention setting.

#### Scenario: Save a search trail entry
- **GIVEN** search trails are enabled via `settingsService.getRetentionSettingsOnly()['searchTrailsEnabled'] = true`
- **AND** a user searches for `overlast` with filters `status=in_behandeling&wijk=centrum`
- **WHEN** `SearchQueryHandler.logSearchTrail()` is called after search execution
- **THEN** a `SearchTrail` entity MUST be created with `searchTerm: 'overlast'`, `queryParameters: { status: 'in_behandeling', wijk: 'centrum' }`, `resultCount`, `totalResults`, `responseTime`, and user/session metadata
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\SearchTrailMapperMigratedTest::testCreateSearchTrailRecordsQueryRequestAndUser

#### Scenario: Search trail includes context metadata
- **GIVEN** a search is performed against register ID 1, schema ID 2
- **WHEN** the trail is created
- **THEN** it MUST include `register: 1`, `schema: 2`, `registerUuid`, `schemaUuid`, `registerName`, `schemaName` for analytics grouping

#### Scenario: CRUD operations on search trails
- **GIVEN** the `SearchTrailController` exposes REST endpoints
- **WHEN** a client makes GET/POST/PUT/DELETE requests to the search trail API
- **THEN** `SearchTrailService` MUST handle CRUD operations including a self-clearing capability for expired trails

#### Scenario: Search trails disabled
- **GIVEN** `searchTrailsEnabled = false` in retention settings
- **WHEN** a search is performed
- **THEN** `logSearchTrail()` MUST skip trail creation entirely without error
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SearchQueryHandlerRecordingModeTest::testSwitchedOffTrailsRecordNothing

### Requirement: Nextcloud Unified Search integration
The system MUST integrate with Nextcloud's global search bar via `IFilteringProvider`. The `ObjectsProvider` MUST appear as a search provider in NC's unified search, returning register objects as `SearchResultEntry` items with proper titles, descriptions, and deep-linked URLs.

#### Scenario: Objects appear in NC global search
- **GIVEN** a user types `overlast` in the Nextcloud top search bar
- **WHEN** NC's search framework invokes `ObjectsProvider.search()`
- **THEN** it MUST call `ObjectService.searchObjectsPaginated()` with `_search: 'overlast'`
- **AND** return `SearchResult` with `SearchResultEntry` items containing object name, summary, and URL
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\ObjectsProviderTest::testATermFromTheSearchBarComesBackAsEntries

#### Scenario: Deep-linked search results
- **GIVEN** a consuming app (e.g., opencatalogi) has registered a deep link pattern via `DeepLinkRegistryService`
- **WHEN** a search result is returned for an object in that app's register/schema
- **THEN** the `SearchResultEntry` URL MUST point to the consuming app's detail page, not the raw OpenRegister URL
- @e2e exclude asserted on the provider the Nextcloud search bar calls; asserted by phpunit:Search\ObjectsProviderTest::testAClaimedHitLinksToTheConsumingAppsPage

#### Scenario: Pagination via ISearchQuery
- **GIVEN** NC passes `ISearchQuery` with `cursor` and `limit` parameters
- **WHEN** `ObjectsProvider.search()` processes the query
- **THEN** it MUST translate NC's cursor-based pagination to OpenRegister's offset-based pagination
- @e2e exclude cursor translation with no screen of its own; asserted by phpunit:Search\ObjectsProviderTest::testSecondPageUsesCursorOffset

### Requirement: Search across registers (global search)
The system MUST support searching across ALL registers and schemas when no register/schema context is provided. Global text search MUST scan all dynamic tables. Global ID search MUST look up objects by UUID across all magic tables.

#### Scenario: Global text search without register/schema
- **GIVEN** objects exist across registers 1, 2, 3 with various schemas
- **WHEN** the user searches with `?_search=centrum` without specifying register or schema
- **THEN** `MagicMapper.searchObjectsPaginated()` MUST detect `isGlobalTextSearch = true`
- **AND** call `searchObjectsGloballyBySearch()` which iterates all magic tables
- **AND** return combined, deduplicated results with register/schema metadata

#### Scenario: Global ID search across all tables
- **GIVEN** object with UUID `abc-123` exists in register 2, schema 5
- **WHEN** the user searches with `?_ids=abc-123` without register/schema context
- **THEN** `MagicMapper` MUST call `findMultipleAcrossAllMagicTables()` to locate the object
- **AND** return it via `getGlobalSearchResult()`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\MagicMapperSearchIdsTest::testQueryIdsWithoutATableAreAnsweredByTheTable

#### Scenario: Global relations search
- **GIVEN** objects across multiple schemas reference UUID `ref-456` in their `_relations` field
- **WHEN** the user searches with `?_relations_contains=ref-456` without register/schema
- **THEN** `findByRelationAcrossAllMagicTables()` MUST search all magic tables using JSONB containment (`@>`)
- **AND** return all objects that reference the given UUID
- @e2e exclude cross-table lookup with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicMapperSearchIdsTest::testARelationSearchWithoutATableIsAnsweredByTheTable

### Requirement: View-based search composition
The system MUST support composing searches from saved view definitions. Views define pre-configured filters for registers, schemas, and search terms. Multiple views MUST be combinable with additive filter logic.

#### Scenario: Apply a single view to a search
- **GIVEN** a view with `query: { registers: [1, 2], schemas: [3, 4], searchTerms: ["overlast"] }`
- **WHEN** `SearchQueryHandler.applyViewsToQuery()` merges the view into the base query
- **THEN** `query['@self']['register']` MUST be `[1, 2]`
- **AND** `query['@self']['schema']` MUST be `[3, 4]`
- **AND** `query['_search']` MUST include `overlast`
- @e2e exclude query composition with no screen of its own; asserted by phpunit:Service\Object\ViewCompositionScenarioTest::testOneViewSetsRegistersSchemasAndItsTerm

#### Scenario: Combine multiple views
- **GIVEN** view A filters for registers `[1]` and view B filters for registers `[2, 3]`
- **WHEN** both views are applied
- **THEN** `query['@self']['register']` MUST be `[1, 2, 3]` (merged with `array_unique`)
- @e2e exclude query composition with no screen of its own; asserted by phpunit:Service\Object\ViewCompositionScenarioTest::testTwoViewsAddTheirRegistersUp

#### Scenario: View with search terms merged into existing search
- **GIVEN** a user has typed `centrum` in the search box
- **AND** a view adds search term `overlast`
- **WHEN** the view is applied
- **THEN** `query['_search']` MUST become `centrum overlast` (space-concatenated)
- @e2e exclude query composition with no screen of its own; asserted by phpunit:Service\Object\ViewCompositionScenarioTest::testAViewTermJoinsTheTypedTerm

### Requirement: Access control in search results (RBAC and multi-tenancy)
Search results MUST respect role-based access control (RBAC) and multi-tenancy filters. RBAC MUST filter results based on the user's roles and schema-level authorization rules. Multi-tenancy MUST restrict results to the user's active organisation, with automatic bypass for public schemas.

#### Scenario: RBAC filtering applied to search
- **GIVEN** schema `meldingen` has authorization rule `read: [role:medewerker]`
- **AND** the current user has role `medewerker`
- **WHEN** the user searches with `?_search=overlast`
- **THEN** `MagicSearchHandler.applyAccessControlFilters()` MUST include RBAC conditions from `MagicRbacHandler`
- **AND** only objects the user is authorized to read MUST appear in results
- @e2e exclude row visibility asserted against real SQL rows; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerPublicReadBranchTest::testListReturnsTheExpectedRows

#### Scenario: Public schema bypasses multi-tenancy
- **GIVEN** schema `publicaties` has authorization `read: ["public"]`
- **AND** multi-tenancy is enabled but NOT explicitly requested via `_multitenancy_explicit`
- **WHEN** a search is performed
- **THEN** `resolveMultitenancyFlag()` MUST detect public read access and set `_multitenancy = false`
- **AND** objects from ALL organisations MUST be visible
- @e2e exclude row visibility asserted against real SQL rows; asserted by phpunit:Db\MagicMapper\OrganisationContextTenancyTest::testOutsideAContextAPublicRuleReadsEveryOrganisation

#### Scenario: Explicit multi-tenancy with RBAC
- **GIVEN** a user with RBAC access explicitly sets `?_multitenancy_explicit=true`
- **WHEN** search results are returned
- **THEN** both RBAC and organisation-level filtering MUST be applied simultaneously
- **AND** results MUST be restricted to the user's organisation even though they have RBAC access
- @e2e exclude row visibility asserted against real SQL rows; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerPublicReadBranchTest::testExplicitMultitenancyKeepsTheStrictFilter

### Requirement: Search Trail Analytics and Audit API

The system MUST expose an analytics and audit API over the search-trail log so
operators can review search activity, surface aggregate insight, export the
trail, and apply retention. The API MUST provide: a paginated list of trail
entries returning the same `{results, total, page, pages, limit, offset}`
pagination envelope used by the objects list endpoint; retrieval of a single
trail entry by id returning HTTP `404` when it does not exist; aggregate search
statistics over an optional `from`/`to` window; popular search terms; a search
activity time-series; per-(register, schema) search statistics; and user-agent
statistics. The API MUST support exporting the trail (CSV or JSON), and MUST
provide retention operations: age-based cleanup, single-entry delete, and a
clear-all purge. Date-window and pagination parameters MUST be parsed through a
shared parameter-extraction helper, and system/query parameters (`_route`,
`id`) MUST be stripped before they reach the service.

#### Scenario: List search trail entries with pagination envelope
- **GIVEN** search-trail entries exist
- **WHEN** a GET request is sent to the search-trail list endpoint
- **THEN** the response MUST be the shared pagination envelope (`results`, `total`, `page`, `pages`, `limit`, `offset`)
- **AND** `_route` and `id` MUST be stripped from the parameters passed to the service
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\SearchTrailControllerTest::testTheListAnswersTheSharedEnvelopeWithoutRouteOrId

#### Scenario: Fetch a missing trail entry yields 404
- **GIVEN** no search-trail entry exists for the requested id
- **WHEN** the show endpoint is invoked with that id
- **THEN** the response MUST be HTTP `404` with `{error: "Search trail not found"}`
- @e2e exclude an HTTP status with no screen of its own; asserted by phpunit:Controller\SearchTrailControllerTest::testShowReturns404WhenNotFound

#### Scenario: Aggregate statistics honour the date window
- **GIVEN** a statistics request carrying optional `from` and `to` parameters
- **WHEN** the statistics endpoint is invoked
- **THEN** the service MUST receive the parsed `from`/`to` window and return aggregate search statistics
- @e2e exclude request parsing with no screen of its own; asserted by phpunit:Controller\SearchTrailControllerTest::testStatisticsWithDateFilters

#### Scenario: Export the search trail
- **GIVEN** search-trail entries exist
- **WHEN** the export endpoint is invoked
- **THEN** the trail MUST be returned in the requested export format (CSV or JSON)
- @e2e exclude a download payload with no screen of its own; asserted by phpunit:Controller\SearchTrailControllerTest::testExportCsvFormat and Controller\SearchTrailControllerTest::testExportJsonFormat

#### Scenario: Retention operations prune the trail
- **GIVEN** stale search-trail entries
- **WHEN** the cleanup, single-delete, or clear-all endpoint is invoked
- **THEN** the matching entries MUST be removed and the operation result MUST be reported
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\SearchTrailControllerTest::testEachRetentionOperationRemovesAndReports

### Requirement: Search-Trail Analytics Statistics Surface

The system MUST expose a search-trail analytics surface through `SearchTrailService` that
enriches raw aggregations from `SearchTrailMapper` into report-ready structures, each
accepting an optional `from`/`to` datetime window. `getPopularSearchTerms()` MUST return
the most-used search terms annotated with each term's share-of-total percentage and an
effectiveness rating derived from its average result count. `getRegisterSchemaStatistics()`
MUST return per-register/schema search counts annotated with percentage and a performance
rating, sorted by percentage descending. `getSearchActivity()` MUST return search counts
bucketed by a time interval (e.g. day) together with computed activity insights.
`getSearchStatistics()` MUST return aggregate totals enriched with searches-with-results /
without-results splits, a success rate, unique-term and unique-user counts, and
per-session averages. `getUserAgentStatistics()` MUST return top user agents with parsed
browser info plus an aggregated browser distribution.

#### Scenario: Popular terms include percentage and effectiveness
- **GIVEN** persisted search trails within the requested window
- **WHEN** `getPopularSearchTerms()` is called
- **THEN** each returned term MUST include its share-of-total percentage and an effectiveness rating
- @e2e exclude service aggregation with no screen of its own; asserted by phpunit:Service\SearchTrailServiceTest::testGetPopularSearchTermsReturnsEnhancedTerms

#### Scenario: Aggregate statistics include success rate and uniqueness counts
- **GIVEN** persisted search trails
- **WHEN** `getSearchStatistics()` is called
- **THEN** the result MUST include searches-with-results, searches-without-results, a success rate, unique-term and unique-user counts, and per-session averages
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SearchTrailServiceTest::testGetSearchStatisticsReturnsEnhancedStats

#### Scenario: User-agent statistics aggregate by browser
- **GIVEN** persisted search trails carrying user-agent strings
- **WHEN** `getUserAgentStatistics()` is called
- **THEN** each user agent MUST be annotated with parsed browser info
- **AND** the result MUST include an aggregated browser distribution
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\SearchTrailServiceTest::testGetUserAgentStatisticsReturnsEnhancedStats and Service\SearchTrailServiceTest::testGetUserAgentStatisticsBrowserDistribution

### Requirement: Search-trail analytics dashboard

The search-trail sidebar (`SearchTrailSideBar.vue`) MUST render a read-only analytics dashboard over persisted `SearchTrail` data, sourced from `searchTrailStore`. The canonical `zoeken-filteren` spec covers search-trail *persistence*; this requirement covers the *analytics reporting* surface that the persistence-spec Notes section flags as unspecified. On mount the sidebar MUST load the trail list (`loadSearchTrailData`), aggregate statistics (`loadStatistics` → totals, averages, success rate, unique terms/users/organisations, per-session averages, and a `queryComplexity` distribution), popular terms (`loadPopularTerms`), register/schema usage (`loadRegisterSchemaStats`), user-agent usage (`loadUserAgentStats`), and period-bucketed activity (`loadActivityData` for the selected `hourly`/`daily`/`weekly`/`monthly` period). Each loader MUST degrade gracefully to safe empty/zero defaults on error. Display helpers MUST format the aggregates for the panel: `getComplexityPercentage(type)` returns the share of a complexity bucket, `formatActivityPeriod(period)` localises a bucket label per the selected period, `getRegisterSchemaName(stat)` resolves register/schema ids to titles, `getBrowserName(agent)` derives a browser label from the user-agent record, and `updateFilteredCount()` reflects the current list length. Changing the activity period MUST reload activity data and reflect the period in the route query.

#### Scenario: Mounting the sidebar loads every analytics dataset
- **GIVEN** the search-trail sidebar is mounted
- **WHEN** the `mounted()` hook runs
- **THEN** `loadSearchTrailData`, `loadStatistics`, `loadPopularTerms`, `loadRegisterSchemaStats`, `loadUserAgentStats`, and `loadActivityData` MUST each be invoked
- **AND** the filtered count MUST be initialised from the store list length

#### Scenario: A failing analytics loader degrades to safe defaults
- **GIVEN** `searchTrailStore.getStatistics()` rejects
- **WHEN** `loadStatistics()` handles the error
- **THEN** all statistic fields MUST be reset to zero defaults (totals `0`, `queryComplexity = { simple: 0, medium: 0, complex: 0 }`)
- **AND** no exception MUST propagate to the caller
- @e2e exclude {a component contract below the screen; asserted by jest:src/sidebars/logs/SearchTrailSideBar.logic.spec.js 'degrades a failing statistics loader to zero defaults without throwing' (a rejected `getStatistics()` resolves `loadStatistics()` and leaves totals and `queryComplexity` at zero)}

#### Scenario: Changing the activity period reloads bucketed activity
- **GIVEN** the user selects a different activity period (e.g. `monthly`)
- **WHEN** `loadActivityData()` runs
- **THEN** `searchTrailStore.getActivity(period)` MUST be called with the selected period
- **AND** the selected period MUST be reflected in the `/search-trails` route query via `updateRouteQueryFromState()`
- @e2e exclude {a component contract below the screen; asserted by jest:src/sidebars/logs/SearchTrailSideBar.logic.spec.js 'reloads activity for the selected period and mirrors it in the route query' (`monthly` calls `getActivity('monthly')` and `updateRouteQueryFromState()` runs once)}

#### Scenario: Complexity percentage is computed against the bucket total
- **GIVEN** `queryComplexity = { simple: 3, medium: 1, complex: 0 }`
- **WHEN** `getComplexityPercentage('simple')` runs
- **THEN** it MUST return `75`
- **AND** when the total is `0` it MUST return `0` without dividing by zero
- @e2e exclude {a component contract below the screen; asserted by jest:src/sidebars/logs/SearchTrailSideBar.logic.spec.js 'computes the complexity percentage against the bucket total and never divides by zero' (`getComplexityPercentage('simple')` returns 75 for 3 of 4, and 0 once every bucket is 0)}

### Requirement: Postgres backend MUST translate operator filters to SQL

When the runner uses the Postgres backend, it MUST translate `in`/`gte`/`lte`/`gt`/`lt`/`ne` operators to SQL clauses (`IN (...)`, `>= ?`, `<= ?`, `> ?`, `< ?`, `<> ?`) and bind concrete values for placeholder strings (`$now`, `$startOfMonth`, etc.) at query time. v1 only supported equality filters and fell back to the PHP runner for everything else.

#### Scenario: Range filter with placeholder binding
- @e2e exclude query-builder output with no screen of its own (a declared `gte: $startOfMonth` is resolved and bound as the first day of the month on the column); asserted by phpunit:Service\Aggregation\AggregationRunnerNativePredicateTest::testARangeFilterBindsThePlaceholderToTheStartOfTheMonth
- GIVEN an aggregation declared with `filters: { createdAt: { gte: "$startOfMonth" } }`
- WHEN the runner executes against the Postgres backend
- THEN the SQL emitted carries `created_at >= ?` with `$startOfMonth` bound to the current month's first-day timestamp at query time
- AND the result matches what the PHP runner would compute over the same dataset

### Requirement: AggregationRunner MUST cache results for 60s

The runner MUST consult `AggregationCache` before computing. Cache key: `agg:{registerSlug}:{schemaSlug}:{name}:{filtersHash}:{rbacScopeHash}`. TTL: 60 seconds. The cache MUST be evicted for the affected `(register, schema)` on any `ObjectCreatedEvent`/`ObjectUpdatedEvent`/`ObjectDeletedEvent`/`ObjectTransitionedEvent`.

#### Scenario: cache hit returns within 5 ms
- GIVEN a previous call to `byStatus` populated the cache
- WHEN a second call arrives within 60 s
- THEN the response carries `X-OR-Cache: hit`
- AND total request time is under 5 ms (no backend roundtrip)
- @e2e exclude covered by tests/Unit/Search/Controller/AggregationControllerTest.php::testHeaderHitOnCacheReplay (phpunit; the hit carries `X-OR-Cache: hit`) and tests/Unit/Service/Aggregation/AggregationRunnerRunGoldenTest.php::testACacheHitAnswersWithoutReadingTheTable (phpunit; a hit never reads the table, which is why it is fast; the 5 ms figure itself is a timing and is not asserted)

### Requirement: Response MUST carry backend attribution
Every aggregation response MUST include a `backend` field with one of `"postgres"` or `"php-fallback"`. Apps and operators use this to debug slow queries.

#### Scenario: Backend attribution surfaced on every response
- **GIVEN** any aggregation request
- **WHEN** the response is rendered
- **THEN** the JSON body MUST include a top-level `backend` field
- **AND** the value MUST be one of `"postgres"` or `"php-fallback"`
- **AND** a fallback path (Postgres rejecting the input shape) MUST attribute `"php-fallback"`, the backend that produced the result
- @e2e exclude response field with no screen of its own; asserted by phpunit:Service\Aggregation\AggregationRunnerMultiMetricTest::testPhpFallbackUngroupedMultiMetric (phpunit)

### Requirement: Saved views MUST be managed through an access-controlled CRUD lifecycle with a single default per user

`ViewService` MUST manage saved `View` definitions (the `{registers, schemas, filters, searchTerms}` query objects consumed by `SearchQueryHandler.applyViewsToQuery()`) with owner/public access control and a single-default-view-per-user invariant.

- `find(id, owner)` MUST load the view by id and grant access only when the caller is the owner OR the view is public; otherwise it MUST throw `DoesNotExistException("View not found or access denied")` (denial is indistinguishable from not-found, so a private view's existence is not leaked).
- `findAll(owner)` MUST return the views the user owns or that are public, delegating to `ViewMapper::findAll(owner:)`.
- `create(name, description, owner, isPublic, isDefault, query)` MUST persist a new `View`; when `isDefault` is `true` it MUST first clear any existing default for that owner so at most one default view exists per user; `favoredBy` MUST be initialised to an empty list.
- `update(id, name, description, owner, isPublic, isDefault, query, favoredBy?)` MUST resolve the view via the access-controlled `find()`, and when it is being newly promoted to default (`isDefault` true and previously false) MUST clear the owner's existing default first; `favoredBy` MUST be updated only when explicitly provided (non-null).
- `delete(id, owner)` MUST resolve the view via the access-controlled `find()` before deleting, so a caller cannot delete a view they cannot access.
- The single-default invariant MUST be enforced by `clearDefaultForUser(owner)`, which unsets `isDefault` on every default view owned by that user.
- All write operations MUST log and re-throw on failure (the persisted state is the mapper's; the service does not swallow errors).

#### Scenario: Access control on find hides other users' private views
- **GIVEN** a private view owned by `alice`
- **WHEN** `find(id, owner: "bob")` is called and the view is not public
- **THEN** the method MUST throw `DoesNotExistException("View not found or access denied")`
- **AND** when `bob` is the owner OR the view is public, the view MUST be returned
- @e2e exclude covered by tests/Unit/Service/ViewServiceAccessAndDefaultTest.php::testAnotherUsersPrivateViewReadsAsNotFound (phpunit)

#### Scenario: Creating a default view clears the previous default
- **GIVEN** user `alice` already has a default view
- **WHEN** `create(..., isDefault: true, ...)` is called for `alice`
- **THEN** `clearDefaultForUser("alice")` MUST run first so the prior default is unset
- **AND** exactly one of `alice`'s views MUST have `isDefault = true` afterwards
- **AND** the new view's `favoredBy` MUST be an empty list
- @e2e exclude covered by tests/Unit/Service/ViewServiceAccessAndDefaultTest.php::testCreatingADefaultViewClearsThePreviousDefault (phpunit)

#### Scenario: Update only clears the default when newly promoting
- **GIVEN** a view that is currently not the default
- **WHEN** `update(..., isDefault: true, ...)` promotes it to default
- **THEN** the owner's existing default MUST be cleared first
- **AND** when the view was already default (`isDefault` unchanged) no extra clear MUST occur
- **AND** `favoredBy` MUST be changed only when a non-null `favoredBy` argument is supplied
- @e2e exclude covered by tests/Unit/Service/ViewServiceSaveGoldenTest.php::testUpdateGivenFieldsReplace (phpunit)

#### Scenario: Delete is access-controlled
- **GIVEN** a view the caller does not own, whether private or public
- **WHEN** `delete(id, reach)` is called by a non-administrator
- **THEN** the service MUST throw `DoesNotExistException` before any deletion occurs
- **AND** a view the caller owns, or any view when the caller is an administrator, MUST be deleted via `ViewMapper::delete()` (owner-only delete, archived change 2026-10-30-saved-view-delete-owner-only)
- @e2e exclude covered by tests/Unit/Search/Service/ViewServiceTest.php::testDeleteThrowsForPublicViewOfOtherUser (phpunit)

### Requirement: `_content_search` opt-in flag widens `searchObjectsPaginated` to include document body text (ZKN-CONTENT-001)

`ObjectService::searchObjectsPaginated()` MUST accept an optional boolean `_content_search` flag (either as a named parameter or as a `_content_search` key inside the `$query` array). When absent or `false`, the method's behaviour MUST be byte-identical to the pre-change baseline (metadata + string properties only, no chunk fan-out) — no envelope drift, no row-order drift, no `total` drift, no additional query fan-out MUST occur.

When `_content_search=true`, the method MUST additionally invoke `ChunkMapper::searchByKeyword($query['_search'])` — scoped by the same `_register` / `_schemas` the caller passed — and include the objects whose file chunks match the query, subject to the mapping and deduplication rules in `ZKN-CONTENT-002` and the response-shape rule in `ZKN-CONTENT-003`.

The flag MUST be exposed at the `SearchBackendInterface` seam so alternate backends can implement it or explicitly fall back. On backends without native `tsvector` (e.g. MariaDB), the backend MAY fall back to unranked `LIKE` on `openregister_chunks.text_content` — behaviour is preserved, ranking degrades. On PostgreSQL, the existing `ts_rank`-scored `ChunkMapper::searchByKeyword()` path MUST be used.

#### Scenario: default omits chunk fan-out

- GIVEN a call to `ObjectService::searchObjectsPaginated($query)` with no `_content_search` key,
- WHEN the response is compared to the pre-change baseline for the same `$query`,
- THEN the response envelope, row order, and `total` MUST be byte-identical to that baseline,
- AND no query MUST be issued against `openregister_chunks`.
- @e2e exclude covered by tests/Unit/Service/Object/QueryHandlerContentSearchTest.php::testContentSearchHandlerIsNeverCalledWhenFlagAbsent (phpunit)

#### Scenario: opt-in triggers chunk fan-out
- @e2e exclude query fan-out with no screen of its own; asserted by phpunit:Service\Object\QueryHandlerContentSearchTest::testContentSearchHandlerIsInvokedAndItsResultReplacesResultsAndTotalWhenFlagTrue (one chunk arm) and phpunit:Service\Object\ContentSearchHandlerTest::testTheOverlapProbeIsTheSameQueryRestrictedToTheCandidatesWithoutPaging (register and schema scope)

- GIVEN a call to `searchObjectsPaginated($query)` with `_content_search=true` and `_search=<phrase>`,
- WHEN backend query logs are inspected,
- THEN exactly one additional query MUST be issued against `openregister_chunks` (or its backend-specific equivalent),
- AND that query MUST be scoped by the same `_register` / `_schemas` present in `$query`.

#### Scenario: MariaDB fallback preserves match set, degrades ranking

- GIVEN a MariaDB backend without a `tsvector` index on `openregister_chunks.text_content`,
- WHEN `searchObjectsPaginated(..., _content_search=true)` runs,
- THEN the response MUST include every object whose chunk `text_content` contains the query as a substring,
- AND the response ordering MAY differ from the PostgreSQL `ts_rank` ordering,
- AND the response MUST NOT error or return HTTP 500.
- @e2e exclude a search-backend rule with no screen of its own; covered by Db\ChunkMapperKeywordSearchTest::testSearchByKeywordUnrankedFallbackRunsLikeQueryOnMariaDbWhenRequested and ::testSearchByKeywordUnrankedFallbackDegradesGracefullyOnQueryFailure (phpunit)

### Requirement: Chunk hits are mapped back to their owning object (ZKN-CONTENT-002)

When `_content_search=true` returns chunk hits, `searchObjectsPaginated` MUST map each chunk to its owning object before merging into the result set:

- Chunks with `source_type = 'object'` MUST map to the object identified by `source_id` directly.
- Chunks with `source_type = 'file'` MUST map to the object that owns the file, resolved via the existing file→object join OpenRegister already uses for other file-relative queries.
- Chunks whose owning object cannot be resolved (deleted, cross-tenant, etc.) MUST be silently skipped — no error surfaced to the caller.

The mapped-object set MUST be unioned with the metadata-match set produced by the pre-change search path and deduplicated on object id. An object that matches on BOTH surfaces MUST appear exactly once in the response.

#### Scenario: chunk hit maps to owning object

- GIVEN a chunk in `openregister_chunks` with `source_type='file'` and `source_id=42`, where file 42 is attached to object `obj-X`,
- WHEN `searchObjectsPaginated(..., _content_search=true, _search=<phrase>)` matches that chunk,
- THEN `obj-X` MUST appear in the response's result rows.
- @e2e exclude covered by tests/Unit/Service/Object/ContentSearchHandlerTest.php::testFileSourceTypeResolvesViaFileMapperJoin (phpunit)

#### Scenario: object matching both surfaces appears once

- GIVEN an object whose `_name` metadata AND a linked chunk's `text_content` both contain the query,
- WHEN `searchObjectsPaginated(..., _content_search=true, _search=<query>)` runs,
- THEN the object MUST appear exactly once in the response's result rows,
- AND the `total` field MUST count it once.
- @e2e exclude covered by tests/Unit/Service/Object/ContentSearchHandlerTest.php::testObjectAlreadyMatchedByMetadataArmIsNotDuplicated (phpunit)

#### Scenario: chunk with unresolvable owning object is silently skipped

- GIVEN a chunk whose `source_id` references a deleted or cross-tenant object,
- WHEN `searchObjectsPaginated(..., _content_search=true)` runs,
- THEN the chunk MUST NOT surface any row in the response,
- AND the call MUST NOT return an error.
- @e2e exclude covered by tests/Unit/Service/Object/ContentSearchHandlerTest.php::testFileChunkWithUnresolvableOwningObjectIsSkippedSilently (phpunit)

### Requirement: Response envelope stays object-shaped — no raw chunk payloads (ZKN-CONTENT-003)

Chunk hits routed through `_content_search=true` MUST NOT leak chunk-shaped fields into the `searchObjectsPaginated` response. The row shape MUST be exactly what `searchObjectsPaginated` returns for a metadata-only match, with the caller's `_extend` / `_fields` selection applied uniformly. Amended by `search-dutch-language-quality` under decision D5 (2026-10-05): the only exception is the `@self.snippet` of REQ-SDL-002.

#### Scenario: the fields a row never carries

- GIVEN a `_content_search=true` call,
- WHEN the response rows are inspected,
- THEN no row MUST contain a `chunk_id`, `chunk` or `source_id` field (unless the object schema has one for other reasons),
- AND no row MUST contain a `text_content` field, snippet or excerpt derived from the chunk, except the `@self.snippet` allowed by REQ-SDL-002 under its conditions,
- AND no row MUST expose a `ts_rank` / `score` field or any ranking number as a row property.
- @e2e exclude covered by tests/Unit/Service/Object/ContentSearchHandlerTest.php::testAChunkOnlyRowHasNoChunkFieldsAndTheShapeOfAMetadataRow (phpunit)

#### Scenario: no chunk fields in response rows

- GIVEN a `_content_search=true` call whose sole matches are chunk-only (no metadata match), without `_snippet=true`,
- WHEN the response rows are inspected,
- THEN no row MUST contain a `chunk_id`, `text_content`, `snippet`, or `ts_rank` / `score` field,
- AND every row MUST be shape-identical to the rows produced by a metadata-only match on the same schemas.
- @e2e exclude covered by tests/Unit/Service/Object/ContentSearchHandlerTest.php::testAChunkOnlyRowHasNoChunkFieldsAndTheShapeOfAMetadataRow (phpunit)

#### Scenario: `_extend` / `_fields` selection applies uniformly

- GIVEN two calls with identical query except one is a metadata match and the other is a chunk-only match,
- AND both calls pass the same `_extend` / `_fields` selection,
- WHEN both responses' first rows are compared,
- THEN the rows MUST have the same set of top-level keys and the same nested shape under `@self`.
- @e2e exclude covered in part by tests/Unit/Service/Object/ContentSearchHandlerTest.php::testAChunkOnlyRowHasNoChunkFieldsAndTheShapeOfAMetadataRow (phpunit; a chunk-only row is built from the same object as a metadata row and has the same top-level keys and the same keys under `@self`, so a selection applied to the rows afterwards treats both alike). Not covered: the selection itself being applied to a response, which the objects API tests own.

### Requirement: A like filter matches a substring ignoring case

The system SHALL support a `like` operator on property filters and on `@self`
metadata filters, written `?title[like]=foo` or `?title_like=foo`. It SHALL
return the objects whose value contains the term anywhere, ignoring case, on
every condition builder (QueryBuilder path and raw UNION path) and on the DBAL
object source listing. The column SHALL be compared as text, so the operator
also works on numeric, date and JSON columns. A list of terms SHALL match any
of them, and an empty term SHALL add no condition.

#### Scenario: a table header filter finds a client by part of its name
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a client schema with objects named "Gemeente Demo" and "Meridiaan Advies B.V."
- **WHEN** the client calls `GET /api/objects/{register}/client?name[like]=demo`
- **THEN** the result holds "Gemeente Demo" and not "Meridiaan Advies B.V."

#### Scenario: the suffix spelling means the same filter

- **WHEN** the client calls `?name_like=demo`
- **THEN** `buildSearchQuery()` rebuilds it into `name => ['like' => 'demo']` and the result equals `?name[like]=demo`
- @e2e exclude {query-layer normalisation, no browser surface}

#### Scenario: a cleared filter shows everything

- **WHEN** the client calls `?name[like]=`
- **THEN** no condition is added for `name`
- @e2e exclude query-layer normalisation with no screen of its own; asserted by phpunit:Db\MagicSearchHandlerLikeOperatorTest::testEmptyTermAddsNoCondition

### Requirement: Like matches percent, underscore and backslash literally

The system SHALL escape `%`, `_` and `\` in a `like` term so they match
themselves, and SHALL pass the pattern as a bound parameter on every path that
has a query builder. The raw UNION path, which joins SQL text, SHALL pass it
through the platform's `quote()`.

#### Scenario: a percent sign is not a wildcard

- **GIVEN** objects named "100% zeker" and "1000 zeker"
- **WHEN** the client filters `?name[like]=0%`
- **THEN** only "100% zeker" is returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerLikeOperatorTest::testAPercentSignIsNotAWildcard

#### Scenario: an underscore is not a wildcard

- **GIVEN** objects named "a_b" and "axb"
- **WHEN** the client filters `?name[like]=a_b`
- **THEN** only "a_b" is returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerLikeOperatorTest::testAnUnderscoreIsNotAWildcard

### Requirement: The object query filters on rows of a related schema

The object query SHALL accept `_related[<schema>][<fk>]` blocks holding one
or more field conditions with the existing operators, and SHALL return the
objects for which at least one row of `<schema>` whose `<fk>` references the
object satisfies every condition in the block. Two blocks SHALL be
independent existence tests. The related schema's read predicate SHALL be
applied inside the subquery. The clause SHALL be one `EXISTS` subquery per
block on both supported databases.

#### Scenario: a case is found by a property row's value

- **GIVEN** a `case` object with a `caseProperty` row (`case` = the object, `propertyDefinition` = P, `value` = 120) and another case whose row for P has value 80
- **WHEN** the case list is queried with `_related[caseProperty][case][propertyDefinition]=P` and `_related[caseProperty][case][value][gte]=100`
- **THEN** only the first case is returned
- @e2e exclude {a query contract with no screen of its own; asserted by phpunit:Service\Query\RelatedRowPropertyValueDatabaseTest::testACaseIsFoundByThePropertyRowValueAndNotByTextOrder (the applier's SQL run on a database: the case whose row for P holds 120 is found, the one holding 80 is not, on a text-typed value column as dossiq declares it) and ::testABoundBelowBothValuesFindsBothCases}

#### Scenario: an unreadable related row cannot be probed

- **GIVEN** a user with no read scope on `caseProperty`
- **WHEN** they query cases with a `_related[caseProperty]` block
- **THEN** no case is returned by that block, and no error reveals the row's existence
- @e2e exclude {a query contract with no screen of its own; asserted by phpunit:Service\Query\RelatedRowPropertyValueDatabaseTest::testAnUnreadableRelatedRowFindsNoCaseAndRaisesNothing (with the related schema's read predicate FALSE the block returns no case and the query raises nothing)}

### Requirement: Facets over a related schema's field

The facet request SHALL accept the same `_related` addressing so that an
index page can show the value distribution of a related field across the
matching objects, bounded by the facet limit.

#### Scenario: chips from property definitions

- **GIVEN** cases whose `caseProperty` rows for P hold values `A`, `A` and `B`
- **WHEN** facets are requested for `_related[caseProperty][case][value]`
- **THEN** the facet lists `A` with count 2 and `B` with count 1

### Requirement: A related-schema block is answered by the database path

The `_related` block SHALL be answered by the database path (the magic tables),
which is the only search path; there is no external search backend to translate
it to and none to fall back from.

#### Scenario: a related block is answered by the database path

- **GIVEN** a related schema holding rows for the cases
- **WHEN** a query with a `_related` block on it runs
- **THEN** the results come from the database path
- @e2e exclude covered by tests/Unit/Service/Query/RelatedRowPropertyValueDatabaseTest.php::testACaseIsFoundByThePropertyRowValueAndNotByTextOrder (phpunit)

### Requirement: A boolean filter value filters like its string form

A property filter whose value is a PHP boolean SHALL return the same objects as
the same filter with the value written as a string (`false` as `'false'`, `true`
as `'true'`), on the list, on the count and on the facets, on PostgreSQL, MySQL and
MariaDB. This SHALL hold for equality, `in`, `notIn` and `ne`.

A null or missing property value SHALL match neither `true` nor `false`. A caller
that means "false or not set" SHALL ask for that explicitly; the filter SHALL NOT
widen to it on its own.

#### Scenario: a PHP false filter returns the rows that hold false

- **GIVEN** a schema with a boolean property `isDraft`, two objects with `isDraft` false, one with `isDraft` true and one without `isDraft`
- **WHEN** a PHP caller searches with `['isDraft' => false]`
- **THEN** the two objects with `isDraft` false are returned
- **AND** the same search with `['isDraft' => 'false']` returns the same two objects
- @e2e exclude {a PHP-caller value type; no browser or HTTP request can send a PHP boolean. Covered by tests/Db/BooleanFilterIntegrationTest.php against a real database}

#### Scenario: a PHP true filter returns the rows that hold true

- **GIVEN** the same objects
- **WHEN** a PHP caller searches with `['isDraft' => true]`
- **THEN** only the object with `isDraft` true is returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\BooleanFiltersOnARealTableTest::testAPhpTrueFilterReturnsOnlyTheRowHoldingTrue

#### Scenario: an unset value is not false

- **GIVEN** the same objects
- **WHEN** a caller searches with `isDraft` false, as a boolean or as a string
- **THEN** the object without `isDraft` is not returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\BooleanFiltersOnARealTableTest::testAPhpFalseFilterReturnsTheTwoFalseRows (the unset row is not among the rows returned, as a boolean or as a string)

#### Scenario: a boolean in an operator bag

- **GIVEN** the same objects
- **WHEN** a PHP caller searches with `['isDraft' => ['ne' => true]]` or `['isDraft' => ['in' => [false]]]`
- **THEN** the two objects with `isDraft` false are returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\BooleanFiltersOnARealTableTest::testABooleanInAnOperatorBagReturnsTheTwoFalseRows

### Requirement: A filter can name a field inside an object property

A property filter SHALL accept a path into an object-typed property, written
as a dotted key (`dunning.currentStage=2`) or as the nested map the request
layer rebuilds from it (`['dunning' => ['currentStage' => 2]]`). It SHALL
compare the value at that path on PostgreSQL, MySQL and MariaDB, for the list
and the count, with equality, a list of values, `in`, `notIn`, `ne`, `isnull`,
`like` and the comparisons `gt`, `gte`, `lt` and `lte`. The comparisons SHALL
be numeric when the operand is a number. A boolean value SHALL compare in its
JSON spelling. A path segment that is not a plain property name SHALL match
nothing. A path into an encrypted property SHALL be refused, the same as a
filter on that property. A filter on the object property itself SHALL keep
its meaning.

#### Scenario: invoices in a reminder round

- **GIVEN** an ARInvoice schema whose object property `dunning` holds `currentStage`, two invoices at stage 1 and 2, and one without a stage
- **WHEN** a client lists `ARInvoice?dunning.currentStage[isnull]=false`
- **THEN** the two invoices with a stage are returned, and the total is 2
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerNestedPathFilterTest.php::testOperatorsApplyInsideThePath (phpunit; dunning.currentStage[isnull]=false becomes IS NOT NULL at that path)

#### Scenario: the same filter from PHP

- **GIVEN** the same invoices
- **WHEN** a PHP caller searches with `['dunning.currentStage' => 2]`
- **THEN** the invoice at stage 2 is returned
- @e2e exclude a PHP-caller filter with no screen of its own; asserted by phpunit:Db\MagicSearchHandlerNestedPathFilterTest::testTheDottedAndTheNestedSpellingReadTheSamePath

#### Scenario: a path segment that is not a name

- **WHEN** a client filters on `dunning.current'Stage=1`
- **THEN** nothing matches and the filter is reported as ignored
- @e2e exclude query-layer validation with no screen of its own; asserted by phpunit:Db\MagicSearchHandlerNestedPathFilterTest::testANonNameSegmentMatchesNothingAndIsReportedIgnored

### Requirement: A filter can also admit empty values with orNull

An operator bag on a property filter or a `@self` metadata filter SHALL accept
the modifier `orNull`. When its value reads as true (`true`, `"true"`, `"1"`,
`"on"`, `"yes"`), the field's other operators SHALL still all have to hold, OR
the field SHALL be empty (NULL or not set). When it reads as false, or is
absent, the filter SHALL behave exactly as it does without the modifier. On its
own, `orNull` SHALL add no condition. This SHALL hold on the list and the count,
on PostgreSQL, MySQL and MariaDB, and on paths inside object
properties.

#### Scenario: ne with orNull returns the unwritten row

- **GIVEN** a schema with a boolean property `isFinalStatus` and three objects holding `true`, `false` and no value
- **WHEN** a caller searches with `isFinalStatus[ne]=true&isFinalStatus[orNull]=true`
- **THEN** the objects holding `false` and no value are returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerOrNullModifierTest::testOnARealDatabaseOrNullBringsBackTheUnwrittenRow

#### Scenario: ne without orNull keeps its meaning

- **GIVEN** the same objects
- **WHEN** a caller searches with `isFinalStatus[ne]=true`
- **THEN** only the object holding `false` is returned
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\BooleanFiltersOnARealTableTest::testABooleanInAnOperatorBagReturnsTheTwoFalseRows (a real table: `ne true` returns the false rows and not the unset one) and phpunit:Db\MagicSearchHandlerOrNullModifierTest::testNeWithoutOrNullKeepsItsMeaning

#### Scenario: orNull on a metadata field

- **GIVEN** objects with and without `@self.expires`
- **WHEN** a caller searches with `@self[expires][lt]=2026-01-01&@self[expires][orNull]=true`
- **THEN** the objects that expire before 2026 and the objects without an expiry are returned
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerOrNullModifierTest.php::testOnARealDatabaseMetadataOrNullBringsBackTheRowsWithoutAnExpiry (phpunit)

### Requirement: An object records when a person last wrote it

Every object SHALL carry `@self.lastUserActivity`. A create or update made by a
signed-in user in a web request SHALL set it to the time of the write. A write
made on the command line, from Nextcloud's cron, without a signed-in user,
inside the system-operation scope, or labelled with a write cause other than
`person` SHALL leave it unchanged. `@self.updated` SHALL keep moving on every
write. `@self.lastUserActivity` SHALL be filterable with the same operators as
`@self.updated` and sortable with `_order[@self.lastUserActivity]`.

#### Scenario: a recompute job does not make a case look worked on

- **GIVEN** a case a person last wrote on 1 September
- **WHEN** a background job rewrites one of its fields on 10 October
- **THEN** its `@self.updated` is 10 October
- **AND** its `@self.lastUserActivity` is still 1 September
- @e2e exclude {a background-job write cannot be driven from a browser; covered by tests/Unit/Service/Object/UserActivityStamperTest.php}

#### Scenario: a person's edit moves it

- **GIVEN** the same case
- **WHEN** a signed-in user saves it through the API
- **THEN** its `@self.lastUserActivity` is the time of that save
- @e2e exclude covered by tests/Unit/Service/Object/UserActivityStamperTest.php::testASignedInUsersWebRequestIsAUserWrite and tests/Unit/Service/Object/UserActivityStamperTest.php::testStampSetsNowOnAUserWrite (phpunit; a signed-in user's API save is a user write and stamps lastUserActivity with now) and tests/Unit/Service/Object/UserActivityStamperTest.php::testTheObjectSerialisesItUnderSelf (phpunit)

#### Scenario: stalled cases are found by filter

- **GIVEN** cases last written by a person before and after 1 October
- **WHEN** a caller searches with `@self[lastUserActivity][lt]=2026-10-01T00:00:00`
- **THEN** only the cases a person last wrote before 1 October are returned
- @e2e exclude covered by tests/Unit/Db/LastUserActivityMetadataTest.php::testItFiltersOnTheQueryBuilderPath and tests/Unit/Db/LastUserActivityMetadataTest.php::testItFiltersOnTheUnionPath (phpunit; @self[lastUserActivity][lt] becomes _last_user_activity < the date on both search paths)

### Requirement: A filter can match one element of an array property

A list query MAY carry `_element[<property>][<field>]=<value>` for an array-of-objects property. The object SHALL match
when one element of the array carries every field of the block; numbered blocks (`_element[<property>][<n>][…]`) SHALL
each be matched by an element of their own. A field SHALL take a value, a list or an operator bag as a nested-path
filter does. A block on a property that is not an array, or that the caller may not read, SHALL match nothing; an
encrypted property SHALL refuse; a query across several schemas SHALL refuse `_element`.

#### Scenario: A case-type field on the case list
- @e2e exclude query-builder output with no screen of its own; asserted by phpunit:Db\MagicMapper\ArrayElementFilterTest::testABoundOnTheAnswerComparesItAsANumberOnTheSameElement

- **GIVEN** a case carries `properties: [{ "propertyDefinition": "pd-7", "name": "Oppervlakte", "value": "120" }]`
- **WHEN** the list asks `_element[properties][propertyDefinition]=pd-7&_element[properties][value][gte]=100`
- **THEN** the case is listed, and a case whose pd-7 answer is 80 is not

#### Scenario: Both fields on the same element

- **GIVEN** a case answers pd-7 with "80" and pd-8 with "120"
- **WHEN** the list asks `_element[properties][propertyDefinition]=pd-7&_element[properties][value][gte]=100`
- **THEN** the case is not listed
- @e2e exclude covered by tests/Unit/Db/MagicMapper/ArrayElementFilterTest.php::testPostgresMatchesOneElementOnEveryField (phpunit; one EXISTS over the array elements with every field of the block ANDed, so the fields must hold on the same element)

### Requirement: The search index status reads index names in bulk

The search index status SHALL read the index names of all tables in scope in one query per 500 tables, and SHALL answer every table in scope, with an empty list for a table without indexes.

#### Scenario: Three tables
- WHEN the status is read for three tables
- THEN one pg_indexes query runs and each table lists its index names
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Search\SearchIndexMaintenanceTest::testIndexNamesOfManyTablesAreReadInOneQuery

### Requirement: The search index status names how many rows it covers

The search index status SHALL answer `rowsInTables`, the rows of all tables in scope, and `indexed`, the rows per schema slug, summed over the registers that hold that slug. It SHALL count the rows of up to 200 tables in one query. A slug with a table that cannot be counted SHALL be left out of `indexed`, and `rowsInTables` SHALL then be left out too, so a reader never sees a count that is too low.

#### Scenario: Cases and documents
- WHEN the status is read and the tables in scope hold 12418 cases and 31902 documents
- THEN it answers `rowsInTables` 44320 and `indexed` with `cases` 12418 and `documents` 31902
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Search\SearchIndexRowCountsTest::testRowsAreCountedInOneQueryAndSummedPerSlug

#### Scenario: A table that cannot be counted
- WHEN one table of the `documents` schema cannot be counted
- THEN `indexed` leaves `documents` out, keeps `cases`, and the answer has no `rowsInTables`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Search\SearchIndexRowCountsTest::testATableThatCannotBeCountedLeavesItsSlugAndTheTotalOut

### Requirement: Search results MUST paginate by offset or page
The system MUST support pagination through `_limit`, `_offset`, and `_page` parameters. Page-based pagination MUST be 1-indexed. The response MUST include `total` (total matching count), `page` (current page), `pages` (total pages), `limit`, and `offset` fields. Navigation URLs (`next`, `prev`) MUST be generated when multiple pages exist.

#### Scenario: Page-based pagination
- **GIVEN** 150 matching objects and `_limit=30`
- **WHEN** the user requests `?_page=2&_limit=30`
- **THEN** `MagicSearchHandler.searchObjects()` MUST convert page to offset: `offset = (2 - 1) * 30 = 30`
- **AND** the response MUST include `{ total: 150, page: 2, pages: 5, limit: 30, offset: 30 }`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SearchPaginationScenarioTest::testPageTwoStartsAtOffsetThirtyAndReportsFivePages

#### Scenario: Offset-based pagination
- **GIVEN** 150 matching objects
- **WHEN** the user requests `?_offset=60&_limit=30`
- **THEN** the system MUST return objects 61-90
- **AND** `SearchQueryHandler.addPaginationUrls()` MUST add `next` and `prev` URL links
- @e2e exclude an API envelope with no screen of its own; asserted by phpunit:Service\Object\SearchPaginationScenarioTest::testAnOffsetStartsThereAndLinksBothWays

#### Scenario: Pagination URLs generated only when needed
- **GIVEN** a query returning 20 results with `_limit=30`
- **WHEN** `addPaginationUrls()` is called with `page=1, pages=1`
- **THEN** no `next` or `prev` URLs MUST be added (single page of results)
- @e2e exclude an API envelope with no screen of its own; asserted by phpunit:Service\Object\SearchPaginationScenarioTest::testOnePageGetsNoLinks

#### Scenario: First page has no prev URL
- **GIVEN** 100 results with `_limit=30`, currently on page 1
- **WHEN** pagination URLs are generated
- **THEN** only `next` MUST be present (pointing to page 2), not `prev`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\SearchPaginationScenarioTest::testTheFirstPageLinksOnlyForward

### Requirement: Database-backed search architecture
The search system MUST operate exclusively on the database (Magic-Tables) backend using SQL `ILIKE`/`pg_trgm` on PostgreSQL and the JSON path on MariaDB. There is no external search engine, no `SearchBackendInterface` and no `IndexService` facade. `MagicSearchHandler` and `MagicMapper` MUST own all search execution, indexing-free, querying the live dynamic tables. `GET /api/settings/search-backend` MUST stay available as a read-only report and MUST answer `{ active: "database", available: ["database"] }`; there is no endpoint to select another backend.

#### Scenario: Database-backed search is the only path
- @e2e exclude covered by tests/Unit/Db/MagicSearchDutchTest.php::testPostgresOrsTheStemmedArmOnTheUnionPath (phpunit; the full-text search compiles to an `ILIKE '%term%'` condition on the dynamic table) and tests/Unit/Service/Object/SearchPagingQueriesResponseTest.php::testTheResponseCountsThePagesAndEchoesTheWindow (phpunit; the answer carries `results`, `total`, `page` and `pages`); the response-time figure is a timing and is not asserted
- **GIVEN** an OpenRegister instance (no external search engine can be configured)
- **WHEN** the user performs a full-text search
- **THEN** `MagicSearchHandler` MUST execute SQL queries with ILIKE patterns against the dynamic tables
- **AND** results MUST be returned within acceptable response times for datasets under 100,000 objects
- **AND** the response envelope MUST be `{ results, total, page, pages }`
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicSearchHandlerTest.php::testBuildSearchConditionSqlQuotesEveryStringPropertyOnPostgres and ::testASearchTermMatchesAStringPropertyCaseInsensitivelyOnBothPlatforms (phpunit; the search term becomes an ILIKE condition on each string column of the dynamic table) and tests/Unit/Service/Object/SearchPagingQueriesResponseTest.php::testTheResponseCountsThePagesAndEchoesTheWindow (phpunit; the envelope carries results, total, page and pages); the response time for under 100,000 objects is not asserted by a test

#### Scenario: No object indexing step on save
- **GIVEN** an object is created or updated via `ObjectService`
- **WHEN** the save completes
- **THEN** the object MUST be persisted to its magic table only
- **AND** no external search index call (`indexObject`/`bulkIndexObjects`) MUST occur, because none exists
- @e2e exclude covered by tests/Unit/Search/DatabaseOnlySearchTest.php::testNoClassDeclaresAnExternalIndexingStep (phpunit)

#### Scenario: Search backend report names the database
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an admin
- **WHEN** they request `GET /api/settings/search-backend`
- **THEN** the response MUST be `{ active: "database", available: ["database"] }`
- **AND** `PUT` or `PATCH` on the same path MUST NOT be routed (HTTP 404 or 405)

### Requirement: Search result highlighting MUST be computed client-side
Matching terms in search results MUST be visually highlightable. The database backend does not compute highlights, so the API response MUST NOT carry server-side `_highlights` fragments; highlighting MUST be computed client-side from the `_search` term.

#### Scenario: Database backend highlighting fallback
- **GIVEN** a search with a `_search` term
- **WHEN** search results are returned
- **THEN** the `_highlights` field MUST be absent or empty
- **AND** the frontend MUST perform client-side highlighting using the `_search` term from the query
- @e2e exclude covered by tests/Unit/Search/DatabaseOnlySearchTest.php::testNothingEmitsAHighlightsKey (phpunit)

#### Scenario: Multiple field highlighting
- **GIVEN** a search term matches in both `title` and `description` of an object
- **WHEN** the frontend renders the result
- **THEN** the term MUST be highlighted in each displayed field where it matches

### Requirement: Dutch language search MUST match case-insensitively on the database backend
The system MUST support Dutch language search capabilities. Stemming and stop-word analysis are not provided (they were Solr-only). The database backend MUST support case-insensitive matching for Dutch diacritics via PostgreSQL's `ILIKE` which handles UTF-8 natively.

#### Scenario: Case-insensitive diacritics in database backend
- @e2e exclude a query-building rule with no screen of its own (a search term matches a string property with ILIKE on PostgreSQL and LOWER() on both sides of LIKE on MariaDB); asserted by phpunit:Db\MagicMapper\MagicSearchHandlerTest::testASearchTermMatchesAStringPropertyCaseInsensitivelyOnBothPlatforms
- **GIVEN** the database search backend
- **AND** an object has location `Cafe de Flore` (without accent)
- **WHEN** the user searches for `cafe`
- **THEN** `ILIKE` MUST match case-insensitively: `LOWER(t.location) LIKE '%cafe%'`

### Requirement: Search performance MUST come from caching, query metrics and separate count queries
The system MUST provide configurable performance optimizations including: facet result caching via APCu, query execution metrics in responses, and count query optimization separate from search queries. There is no external index, so there is no index warmup and no bulk indexing step.

#### Scenario: Search performance metrics in response
- **GIVEN** a search query is executed
- **WHEN** `MagicMapper.searchObjectsPaginated()` completes
- **THEN** the response MUST include `metrics: { search_ms: X, count_ms: Y }` with actual execution times
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicMapperSearchObjectsPaginatedTest::testSearchTakesTheRecordedRoute (every paginated answer carries metrics.search_ms and metrics.count_ms as measured numbers)

#### Scenario: Separate count and search queries
- **GIVEN** a paginated search request
- **WHEN** the system processes the query
- **THEN** it MUST execute TWO queries: one for results (with LIMIT/OFFSET) and one for total count (SELECT COUNT(*))
- **AND** the count query MUST use `_count: true` to trigger `MagicSearchHandler` to return only the integer count
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperSearchObjectsPaginatedTest.php::testSearchTakesTheRecordedRoute (phpunit: the page query with `_limit` and the count query run as two calls), tests/Unit/Db/MagicMapper/MagicMapperCountInTableTest.php::testACountAsksTheHandlerWithTheCountFlag (phpunit: the count query carries `_count: true`) and tests/Unit/Db/MagicMapper/MagicSearchHandlerSearchTableTest.php::testCountRunsTheFilteredQueryAsACount (phpunit: the handler answers that flag with the integer count)

#### Scenario: Query parameter deduplication via PHP dot-to-underscore fix
- **GIVEN** PHP converts dots in query parameter names to underscores (e.g., `@self.register` becomes `@self_register`)
- **WHEN** `SearchQueryHandler.buildSearchQuery()` processes request parameters
- **THEN** it MUST reconstruct the nested structure by splitting underscore-separated keys back into nested arrays
- **AND** system parameters starting with `_` MUST be preserved as-is
- @e2e exclude request-parameter normalisation with no screen of its own; asserted by phpunit:Service\Object\SearchQueryHandlerFilterSpellingTest::testUnderscoredDotKeysAreRebuiltAndSystemParametersKept

### Requirement: AggregationRunner MUST dispatch to the Postgres backend
When the runner executes a named aggregation it MUST use the Postgres-native fast path against the magic table, falling back to the PHP runner when the Postgres path rejects the input shape. There is no external (Solr/Elasticsearch) dispatch tier.

#### Scenario: Postgres-indexed schema computes via SQL
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job
- **GIVEN** an `ActionItem` schema with a `byStatus` aggregation declared with `metric: count, groupBy: { field: "taskStatus" }`
- **WHEN** the controller calls `GET /api/objects/aggregations/decidesk/action-item/byStatus`
- **THEN** the response carries `backend: "postgres"`
- **AND** the value matches what the PHP runner would compute

#### Scenario: Unsupported input shape falls back to the PHP runner
- **GIVEN** an aggregation whose filter shape the Postgres path cannot translate
- **WHEN** the runner executes it
- **THEN** the PHP runner MUST compute the result
- **AND** the response MUST carry `backend: "php-fallback"`
- @e2e exclude covered by tests/Unit/Service/Aggregation/AggregationRunnerArrayGroupByTest.php::testOnPostgresAnUntranslatableShapeFallsBackToThePhpRunner (phpunit)

### Requirement: Objects can be filtered by a field of the row they reference

The object search SHALL accept `_referenced[<schema>][<property>][<field>]`
blocks, with the conditions, operators and numbered blocks of `_related`. An
object SHALL match a block when its own `<property>` holds the uuid of a
non-deleted row of `<schema>` that the caller may read and that satisfies
every condition of the block. The referenced schema's own read access
predicate SHALL be part of the subquery, so a row the caller may not read
never decides which objects they see. An unusable block or an unknown schema
SHALL be refused, never ignored.

#### Scenario: beschikkingen of one case through their application
- GIVEN beschikking B1 whose `subsidieaanvraag` is A1, and A1's `case` is C1
- AND beschikking B2 whose `subsidieaanvraag` is A2, and A2's `case` is C2
- WHEN beschikkingen are searched with `_referenced[subsidieAanvraag][subsidieaanvraag][case]=C1`
- THEN only B1 is returned
- @e2e exclude covered by tests/Unit/Service/Query/ReferencedRowForwardDatabaseTest.php::testOnlyTheBeschikkingOfTheAskedCaseIsReturned (phpunit)

#### Scenario: an application the caller may not read decides nothing
- GIVEN A1 is not readable for the caller under its schema's authorization
- WHEN the same search runs
- THEN B1 is not returned through A1
- @e2e exclude query building with no screen of its own; asserted by phpunit:Service\Query\ReferencedRowFilterTest::testTheApplierAddsForwardBlocksWithTheReferencedSchemasOwnAccessPredicate (the referenced schema's own read predicate is inside the subquery) and Service\Query\RelatedRowAccessGoldenTest::testRenderRefusesAMissingAccessPredicate (no predicate, no subquery)

### Requirement: A camel-case property reads its snake-case column

In a related or referenced block, a property or condition field written as the
schema spells it (`propertyDefinition`) SHALL be read from its magic-table
column (`property_definition`).

#### Scenario: A camel-case field in a related block
- **GIVEN** a `caseProperty` schema whose property `propertyDefinition` is stored in the column `property_definition`
- **WHEN** cases are listed with `_related[caseProperty][case][propertyDefinition]=P`
- **THEN** the clause reads `property_definition` and the cases with a `caseProperty` row for `P` are returned
- @e2e exclude covered by tests/Unit/Service/Query/RelatedRowPropertyValueDatabaseTest.php::testABoundBelowBothValuesFindsBothCases (phpunit)

### Requirement: The object query filters on a field of a referenced object

The object query SHALL accept `_ref[<property>][<field>]` with a value, or with an operator and a value, where `<property>` is a reference property of the queried schema. It SHALL return the objects whose `<property>` points to at least one object of the referenced schema that matches every condition of the block. The conditions SHALL be evaluated only over referenced objects the caller may read. A property that is not a reference, a field the referenced schema does not have, an unknown operator or a chain of more than one reference SHALL be refused with HTTP 400 naming it. The filter SHALL be applied inside the query, so totals and paging are correct.

#### Scenario: requests by the applicant's place

- **GIVEN** requests whose property `aanvrager` references a person, and persons with `woonplaats`
- **WHEN** a client lists requests with `_ref[aanvrager][woonplaats]=Zuiddrecht`
- **THEN** exactly the requests whose applicant lives in Zuiddrecht are returned, and the total counts them

#### Scenario: a hidden referenced object does not answer

- **GIVEN** a request whose applicant the caller may not read, living in Zuiddrecht
- **WHEN** the caller lists requests with `_ref[aanvrager][woonplaats]=Zuiddrecht`
- **THEN** that request is not returned
- @e2e exclude query building with no screen of its own; asserted by phpunit:Service\Query\ReferenceFilterApplyTest::testARefBlockRunsAsTheForwardClauseOnTheReferencedSchema (the EXISTS subquery on the applicant carries the applicant schema's own read predicate, so an applicant the caller may not read matches nothing)

#### Scenario: a misspelt field is refused

- **GIVEN** the same schemas
- **WHEN** a client lists requests with `_ref[aanvrager][woonplaatz]=Zuiddrecht`
- **THEN** the response is HTTP 400 naming `woonplaatz`

### Requirement: Ordering on a field of a referenced object

The object query SHALL accept `_order[<property>.<field>]`, where `<property>` is a single reference property of the queried schema, and order the objects by `<field>` of the object it points to, the value `_extend` shows. The referenced object SHALL be read under its own schema's access rules and organisation scope; an object whose reference is empty, deleted or unreadable SHALL stay in the result and sort as if the field were empty. A dotted key whose first part is a property of the schema but which cannot be followed (not a reference, a list of references, a field the referenced schema does not have, more than one reference deep, or a property or field the caller may not read) SHALL be refused with HTTP 400 naming the key, never ignored (issue #3676).

#### Scenario: documents ordered by the title of the document they link

- **GIVEN** `zaakinformatieobject` rows whose `informatieobject` references documents with a `title`
- **WHEN** a client lists them with `_order[informatieobject.title]=asc` and then `=desc`
- **THEN** the second answer is the first one reversed

#### Scenario: an order the query cannot follow is refused

- **GIVEN** a schema whose property `titel` is a plain string
- **WHEN** a client lists with `_order[titel.foo]=asc`
- **THEN** the response is HTTP 400 naming `_order[titel.foo]`

### Requirement: Facets of a content search count both arms

With `_content_search`, the facets SHALL describe every object the search returns: the objects the metadata query matches and the objects that match only through their attachment text (the chunk arm). The chunk-only objects SHALL be faceted under the same filters, read rights and organisation scope as the list, and their counts added to the metadata facets; the two sets are disjoint, so no object is counted twice (issue #4039).

#### Scenario: an attachment-only hit appears in the schema facet

- **GIVEN** a publication whose metadata does not contain `Klimaatakkoord` but whose attachment text does
- **WHEN** a client searches `_search=Klimaatakkoord&_content_search=true&_facets[@self][schema][type]=terms`
- **THEN** the publication is in the results and its schema's bucket counts it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\FacetBucketSumTest::testAChunkOnlyHitIsCountedInTheSchemaFacet

### Requirement: A list query takes a condition group

The list API SHALL accept a reserved parameter `_where` holding a condition
group: `{"type": "AND" | "OR", "children": [...]}`, where each child is a
group or a leaf `{"field", "operator", "value"}`. A leaf SHALL mean exactly
what the flat filter on the same property and operator means. The group
SHALL be ANDed with the flat filters, RBAC and organisation scoping, and
paging, the total, the count and facets SHALL be computed on the same
condition. PHP callers SHALL pass the same tree through
`searchObjectsPaginated()`, `countSearchObjects()` and `findAll()`.

#### Scenario: one property, or one of two others

- **GIVEN** clients with `place` "Zuiddrecht" and `industry` "horeca" (4), "detailhandel" (3) or "bouw" (5), and 6 horeca clients in another place
- **WHEN** a caller lists them with `_where` = AND(place eq Zuiddrecht, OR(industry in [horeca], industry in [detailhandel]))
- **THEN** the 7 Zuiddrecht clients in horeca or detailhandel are returned
- **AND** the total is 7
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerConditionGroupTest::testOnARealTableTheTreeReturnsTheSevenZuiddrechtClients

#### Scenario: a group cannot widen what the caller may see

- **GIVEN** a user whose organisation scope admits only organisation A
- **WHEN** the user lists with `_where` = OR(place eq Zuiddrecht, place isnull true)
- **THEN** only objects of organisation A are returned
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicSearchHandlerConditionGroupScopeTest.php::testTheTreeIsANarrowingConditionBesideTheScope (phpunit)

#### Scenario: the count and a facet agree with the list

- **GIVEN** the tree of the first scenario
- **WHEN** the caller asks the count and the `industry` facet with the same `_where`
- **THEN** the count is 7 and the facet holds horeca 4 and detailhandel 3
- @e2e exclude a query contract with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicMapper\MagicFacetConditionGroupAgreementTest::testTheCountAndTheIndustryFacetAgreeWithTheList (on a real SQLite table the facet's conditions give the list 7 rows, the count 7 and the facet horeca 4 and detailhandel 3) and ::testTheFacetKeepsTheConditionGroupOfTheList (the facet request keeps the list's `_where`)

### Requirement: A condition group OpenRegister cannot answer is refused

The list API SHALL answer 400 with the error and the path of the failing node
when `_where` is not a valid group, a group is empty, a type is not `AND` or
`OR`, a leaf names an undeclared or encrypted property, an operator is
unknown, or the tree is deeper than 5 groups or holds more than 200 leaves.
It SHALL NOT
return an empty list or an unfiltered list in those cases.

#### Scenario: an unknown property

- **WHEN** a caller sends `_where` = AND(place eq Zuiddrecht, OR(branche eq horeca)) and the schema declares no `branche`
- **THEN** the answer is 400 with path `$.children[1].children[0]`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\MagicSearchHandlerConditionGroupTest::testALeafTheSchemaCannotAnswerIsRefusedWithItsPathOnBothPaths and Middleware\ConditionGroupMiddlewareTest::testARefusedTreeAnswers400WithItsPath

### Requirement: A property can ask for an index without being a facet

A schema property MAY declare `indexed: true`. The system SHALL create a btree index on
the property's magic-table column when the table is created or synced, and SHALL drop
a convention-named index on sync when no property flag (`indexed`, `facetable` or a
relation) asks for it any more. A hand-made index MUST NOT be dropped.

#### Scenario: A functional administrator indexes a date for sorting

- **GIVEN** a functional administrator editing the property `registratiedatum` of the schema `zaken`
- **WHEN** they switch on Index for filtering and sorting, save, and run the table sync
- **THEN** `GET /api/schemas/{id}/indexes` lists an index on `registratiedatum` asked for by `indexed`
- **AND** `registratiedatum` does not appear in the facet response

#### Scenario: Switching the index off removes it

- **GIVEN** the indexed property `registratiedatum` that is not facetable and not a relation
- **WHEN** the administrator switches the index off and runs the table sync
- **THEN** the index list no longer shows that index
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperIndexedPropertyTest.php::testSwitchingTheIndexOffDropsItAndLeavesTheRest (phpunit)

### Requirement: The property editor offers both index kinds

The property editor SHALL show a switch for `indexed` and a switch for `searchable`
beside Facetable. The `searchable` switch MUST be disabled, with the reason shown, when
the instance cannot build a trigram index.

#### Scenario: The text index switch explains itself on MariaDB

- **GIVEN** an instance running on MariaDB
- **WHEN** an administrator opens the property editor
- **THEN** Index for text search is disabled and says it needs PostgreSQL with pg_trgm

### Requirement: A list filter can match a value or no value in one query

The list API SHALL accept the comparison operator `inOrEmpty` on a property,
as `?<property>_inOrEmpty[]=<value>` or `<property>[inOrEmpty][]=<value>`, and
SHALL return the objects whose property equals one of the values or is null,
missing, an empty string or an empty array. Paging, totals and facets SHALL be
computed on the same condition.

#### Scenario: a game master sees one world plus the shared objects

- **GIVEN** a game master in larpinq, and 12 characters with `setting` "Aldoria", 5 with `setting` "Norheim" and 3 with no `setting`
- **WHEN** larpinq lists `GET /api/objects/larpinq/character?setting_inOrEmpty[]=<Aldoria uuid>&_limit=10`
- **THEN** the first page holds 10 characters from Aldoria or with no setting, none from Norheim
- **AND** the total is 15
- @e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

#### Scenario: the operator works on a list property

- **GIVEN** items whose `settings` is an array, one with `["Aldoria"]`, one with `[]` and one with `["Norheim"]`
- **WHEN** the list is filtered with `settings_inOrEmpty[]=<Aldoria uuid>`
- **THEN** the first two items are returned
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerInOrEmptyTest.php::testAnArrayColumnUsesItsOwnAnyOfMatchInsideTheGroup (phpunit; an array column matches the value through its any-of match, OR null / '' / '[]')

### Requirement: A @self filter can name a field inside the archival metadata
A `@self` filter key MUST be able to name a field inside the `retention` or `tmlo` metadata block with a dotted key (`retention.archiefactiedatum`). It MUST take the operator vocabulary of a filter inside an object property and MUST be applied identically on the QueryBuilder path and the raw UNION path. A dotted key into any other metadata column MUST still be refused as an unknown metadata field. (REQ-SFR-001)

#### Scenario: Dossiers past their archive action date
- **GIVEN** objects whose `retention.archiefactiedatum` is 2026-03-31 and 2027-03-31
- **WHEN** the caller filters with `@self[retention.archiefactiedatum][lt]=2026-11-24`
- **THEN** only the object dated 2026-03-31 MUST be returned
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerMetadataJsonPathTest.php::testAnLtOnTheArchiveActionDateComparesTheTextAtThePathOnPostgres and tests/Unit/Db/MagicSearchHandlerMetadataJsonPathTest.php::testTheUnionPathWritesTheSameCondition (phpunit; @self[retention.archiefactiedatum][lt] compares the date at that path)

#### Scenario: Retention not resolved
- **GIVEN** an object whose `retention` holds no `archiefnominatie`
- **WHEN** the caller filters with `@self[retention.archiefnominatie][isnull]=true`
- **THEN** that object MUST be returned
- @e2e exclude covered by tests/Unit/Db/MagicSearchHandlerMetadataJsonPathTest.php::testIsNullAsksForAnUnresolvedValue (phpunit; @self[retention.archiefnominatie][isnull]=true becomes IS NULL at that path)

#### Scenario: A path into an access column is refused
- **WHEN** the caller filters with `@self[authorization.read]=x`
- **THEN** the filter MUST be refused as an unknown metadata field, never evaluated
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicSearchHandlerMetadataJsonPathTest::testAPathIntoAnAccessColumnIsStillRefused

### Requirement: The records table sorts by a column and shows the columns the user picks (REQ-RAT-002)

The records page SHALL show the objects of the selected register and schema in a table with one column per chosen property and the metadata columns. Clicking a column header SHALL sort the list on that column server-side, a second click SHALL reverse the order, and the sort SHALL survive paging. The sidebar SHALL let the user choose which properties and metadata fields are columns, and the choice SHALL be kept for that schema when the user comes back.

#### Scenario: A user sorts on a column
- **GIVEN** the records page for schema `melding` with more than one page of objects
- **WHEN** the user clicks the `aangemaakt` header twice
- **THEN** the list is sorted on `aangemaakt` descending
- **AND** the second page continues in the same order

#### Scenario: A user picks the columns
- **GIVEN** the records page for schema `melding`
- **WHEN** the user turns on `prioriteit` and turns off `omschrijving` in the sidebar
- **THEN** the table shows a `prioriteit` column and no `omschrijving` column
- **AND** the choice is still there after reloading the page

### Requirement: Object search ignores accents where the database supports it

When accent-insensitive search is enabled, object search SHALL match a term
regardless of accents as well as case, on PostgreSQL through the `unaccent`
extension and on MariaDB and MySQL through an accent-insensitive collation.
This SHALL apply to the plain search, to every leaf of a boolean search, to
fuzzy matching and to the search condition behind facet counts, so a facet
count equals the number of results it stands for.

#### Scenario: a reader finds an accented name without typing the accent
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a decision object titled "Reünie oud-raadsleden" and a location object named "Café de Flore"
- **WHEN** a council clerk calls `GET /api/objects/{register}/{schema}?_search=reunie` and `?_search=cafe`
- **THEN** the first response contains the decision and the second contains the location

#### Scenario: the facet count matches the results

- **GIVEN** three objects with `Café` in their name and a facet on their status
- **WHEN** the clerk searches `cafe` with that facet
- **THEN** the facet buckets add up to the three results returned

### Requirement: Accent folding is visible to administrators and can be bypassed

The search settings SHALL report whether accent-insensitive search is enabled
and available, with the reason when it is not. It SHALL be enabled by default
where available. Enabling it where it is unavailable SHALL be refused naming
the reason. A caller SHALL be able to request an exact comparison for one
search with `_accents=exact`.

#### Scenario: an administrator sees that the extension is missing
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** a PostgreSQL instance where the `unaccent` extension could not be created
- **WHEN** an administrator calls `GET /api/settings/search-backend`
- **THEN** `accentInsensitive.available` is false and `reason` names the extension
- **AND** `PATCH /api/settings/search-backend` with `accentInsensitive: true` answers 400 naming the same reason

#### Scenario: an integration asks for an exact match
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** accent-insensitive search enabled and an object named "Café de Flore"
- **WHEN** an integration calls `GET /api/objects/{register}/{schema}?_search=cafe&_accents=exact`
- **THEN** the object is not in the results

### Requirement: Schema properties MAY opt into indexed fuzzy/substring search via a `searchable` flag

The system MUST recognise a `searchable: true` boolean on schema string properties, structurally identical in shape to the existing `facetable` flag. When present, and when the platform is PostgreSQL with the `pg_trgm` extension available, the system MUST create a `pg_trgm` GIN index on that property's magic-table column (`CREATE INDEX IF NOT EXISTS {table}_{column}_trgm_idx ON {table} USING GIN ({column} gin_trgm_ops)`) at table-creation time, and MUST retrofit the index when an existing table's schema is synced to add the flag. Index creation MUST be tolerant of failure (index already exists, or the column's type is incompatible with `gin_trgm_ops`) — a failure MUST be logged and MUST NOT abort table creation/sync. On non-PostgreSQL platforms, or when `pg_trgm` is unavailable, the flag MUST be silently accepted (no index, no error) — schema definitions remain portable across database platforms.

#### Scenario: Property marked searchable gets a trgm index at table creation
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema property `title` (type `string`) has `"searchable": true`
- **AND** the platform is PostgreSQL with `pg_trgm` installed
- **WHEN** `MagicMapper::createTableForRegisterSchema()` runs for that schema
- **THEN** a GIN index `{table}_title_trgm_idx` MUST be created on the `title` column using `gin_trgm_ops`

#### Scenario: Existing table retrofits the index when the flag is added later
@e2e exclude a PHP service call with no screen of its own; asserted by PHPUnit
- **GIVEN** a magic table already exists for a schema without `searchable` on `title`
- **AND** the schema is updated to add `"searchable": true` to `title`
- **WHEN** `MagicTableHandler::syncTableForRegisterSchema()` runs
- **THEN** the `{table}_title_trgm_idx` GIN index MUST be created on the existing table (mirroring how a newly-added `facetable` property gets its btree index retrofitted)

#### Scenario: searchable on a non-string property degrades without failing the sync
- **GIVEN** a schema property `amount` (type `number`) is incorrectly marked `"searchable": true`
- **WHEN** the table-creation/sync index-creation loop reaches that property
- **THEN** the `CREATE INDEX ... USING GIN (amount gin_trgm_ops)` attempt MUST be wrapped in a try/catch
- **AND** a failure MUST be logged as a warning, not thrown
- **AND** the rest of the table creation/sync MUST complete successfully
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperSearchableIndexTest.php::testSearchableNonStringLogsWarningAndDoesNotAbort (phpunit)

#### Scenario: searchable flag is a portable no-op on MariaDB/SQLite
- **GIVEN** a schema property has `"searchable": true` and the active platform is MariaDB
- **WHEN** the magic table is created
- **THEN** no trgm index MUST be created (the `gin_trgm_ops` operator class doesn't exist on MariaDB)
- **AND** table creation MUST succeed without error
- **AND** `_search` over that property MUST continue to work via the existing `ILIKE`/`CAST` path already used on non-Postgres platforms
- @e2e exclude covered by tests/Unit/Db/MagicMapper/MagicMapperSearchableIndexTest.php::testSearchableIsNoOpOnMariaDb and tests/Unit/Db/MagicMapper/SearchLeafNullSafeMatchTest.php::testMysqlPlainMatchCastsTheBareColumn (phpunit)

### Requirement: The object query filters on values a record used to hold (REQ-SHD-001)

The object query SHALL accept predicates over a property's past values: that
the property ever held a given value, that it ever held one of a set, and
that it changed within a period. The predicates SHALL be combinable with the
current-state filters of the same query, SHALL be paged and sorted like any
other result, and SHALL be compiled into the same access-filtered query, so
no record the caller may not read is matched, counted or facetted. A
predicate naming a property with no recorded history SHALL be refused,
naming the property, rather than returning an empty result.

#### Scenario: every case that ever went to bezwaar

- **GIVEN** three cases, one of which passed through `bezwaar` and is now `afgehandeld`
- **WHEN** the list is filtered on `status` having ever been `bezwaar`
- **THEN** that case is returned and the other two are not

#### Scenario: the history filter combines with a current filter

- **GIVEN** the same cases
- **WHEN** the list is filtered on `status` having ever been `bezwaar` and being `afgehandeld` now
- **THEN** only cases meeting both are returned

#### Scenario: a record the caller may not read is not matched

- **GIVEN** a case the caller has no read access to that was once in the filtered state
- **WHEN** the caller runs the history filter
- **THEN** the case is absent from the result and from the count
- @e2e exclude the history filter only hands candidate ids to the ordinary access-filtered search, with no screen of its own; covered by tests/Unit/Service/Object/QueryHandlerPaginatedDatabaseTest.php::testThePaginatedSearchAnswersAsRecorded (case "history narrows to some": the narrowed ids go into the one searchObjectsPaginated call that pages and counts, with RBAC on; mutation: turning RBAC off when history narrows turns it red) and tests/Unit/Service/Search/HistoryNarrowingIntersectionTest.php::testTheExistingIdSetIsNarrowedAndNeverWidened (history only removes ids) (phpunit)

#### Scenario: a property with no history is refused, not silently empty

- **GIVEN** a property whose history is not projected
- **WHEN** a history predicate names it
- **THEN** the query is refused naming the property
- @e2e exclude covered by tests/Unit/Service/Search/HistoryPredicateTest.php::testAnUnprojectedPropertyIsRefusedByName and tests/Unit/Controller/ObjectsControllerSmallUnitsGoldenTest.php::testHistoryRefusalMatchesTheRecording (phpunit)

### Requirement: The history predicate reads an indexed projection, not the trail (REQ-SHD-002)

The past values a predicate reads SHALL come from a derived, indexed
projection carrying the object, the property, the value, the moment it was
entered and the moment it was left. The projection SHALL be rebuildable from
the recorded transitions, resumable and bounded, and SHALL be pruned on the
same retention as the records it derives from. A history query SHALL NOT
scan the audit trail.

#### Scenario: a rebuild reproduces the same answers

- **GIVEN** a populated projection and the transitions it was derived from
- **WHEN** the projection is dropped and rebuilt
- **THEN** the same history filter returns the same records
- @e2e exclude projection rebuild with no screen of its own; asserted by phpunit:Service\History\StateHistoryRebuildTest::testRebuildingReplacesTheLineRatherThanAddingToIt and phpunit:Service\History\StateHistoryRebuildTest::testTheLineCoversEveryStateTheObjectHeld

#### Scenario: a rebuild resumes where it stopped

- **GIVEN** a rebuild interrupted part-way
- **WHEN** it is started again
- **THEN** it continues from its cursor rather than starting over
- @e2e exclude {background job, covered by unit tests}

### Requirement: An administrator maintains synonyms and stopwords per language (REQ-SHD-003)

The system SHALL hold synonym groups and stopwords as administered records,
per language, editable through an admin surface and readable through the
objects API. A search term SHALL be expanded with the members of every
matching synonym group of the active language before the query runs, and
declared stopwords SHALL be dropped from the term. A change to the
dictionary SHALL take effect on the next query, with no index rebuild.

#### Scenario: a citizen's word finds the municipality's record

- **GIVEN** a synonym group holding `omgevingsvergunning` and `bouwvergunning` for Dutch
- **WHEN** a citizen searches for `bouwvergunning`
- **THEN** records holding `omgevingsvergunning` are returned
- @e2e exclude covered by tests/Unit/Service/Search/SearchDictionaryTest.php::testATaughtWordIsSearchedAlongsideItsGroup (phpunit; omgevingsvergunning is searched as (omgevingsvergunning OR bouwvergunning OR bouwaanvraag)) and tests/Unit/Service/Object/QueryHandlerContentSearchTest.php::testTheDictionaryExpansionReachesTheChunkArm (phpunit; the expanded term is what the search runs)

#### Scenario: an edit takes effect at once

- **GIVEN** a search that returns nothing for a term
- **WHEN** an administrator adds that term to a synonym group and the search is repeated
- **THEN** the results include the group's other members
- @e2e exclude covered by tests/Unit/Service/Search/SearchDictionaryProviderTest.php::testAnEditTakesEffectOnTheNextRequest (phpunit; the dictionary is read once per request and kept nowhere longer, so an edit is searched with on the next request)

#### Scenario: the dictionary is per language

- **GIVEN** a group declared for Dutch only
- **WHEN** the same term is searched with English as the active language
- **THEN** the expansion does not apply
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Search\SearchDictionaryProviderTest::testALanguageWithNoLabelsAnswersAnEmptyDictionary

### Requirement: Expansion is bounded, reported, and never empties a query (REQ-SHD-004)

Term expansion SHALL be bounded by an administered cap per group and per
query, and a query that would exceed the cap SHALL be expanded up to it and
reported as capped. The response SHALL name the terms the query was expanded
to. When removing stopwords would leave no term at all, the original term
SHALL be used unchanged.

#### Scenario: the search says what it searched for

- **GIVEN** an expanded query
- **WHEN** the response is read
- **THEN** it names the terms the query was expanded to
- @e2e exclude covered by tests/Unit/Service/Object/SearchResponseReportsTest.php::testSearchReportsOnlyWhatShapedTheSearch (phpunit; an expanded search reports its dictionary expansion under @self) and tests/Unit/Service/Search/SearchDictionaryTest.php::testTheReportNamesTheOriginalAndWhatWasAdded (phpunit; original, searched, added, removedStopwords)

#### Scenario: a large group is capped and says so

- **GIVEN** a synonym group larger than the administered cap
- **WHEN** a query matching it runs
- **THEN** the expansion stops at the cap and the response reports it as capped

- @e2e exclude covered in part by tests/Unit/Service/Search/SearchDictionaryTest.php::testThePerGroupCapBoundsOneWord and ::testThePerQueryCapBoundsTheWholeTerm (phpunit; the expansion stops at the per-group and per-query caps). Not covered: the response reporting the cap, since the dictionary report carries only original, searched, added and removedStopwords

#### Scenario: a query of only stopwords still searches

- **GIVEN** a query consisting entirely of declared stopwords
- **WHEN** it runs
- **THEN** the original term is searched rather than an empty one
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Search\SearchDictionaryTest::testATermOfOnlyStopwordsFallsBackToWhatWasTyped and Service\Search\DictionaryExpansionTest::testAllStopwordTermKeepsTheOriginalAndSaysWhy

### Requirement: The search term accepts boolean operators and wildcards (REQ-SQF-002)

The full-text term SHALL accept `AND`, `OR` and `NOT`, grouping with
brackets, a quoted phrase, and a leading or trailing `*` as a wildcard. A
term the parser cannot read SHALL be refused with a message naming the
position of the fault. A malformed term SHALL NOT be evaluated as a
literal string.

#### Scenario: a caseworker excludes a word

- **GIVEN** objects matching `dakkapel`, some of which also match `geweigerd`
- **WHEN** the term `dakkapel AND NOT geweigerd` is searched
- **THEN** only the objects that do not match `geweigerd` are returned

#### Scenario: a wildcard matches a stem

- **GIVEN** objects holding `vergunning` and `vergunningaanvraag`
- **WHEN** the term `vergunning*` is searched
- **THEN** both are returned

#### Scenario: an unbalanced bracket is refused

- **GIVEN** the term `dakkapel AND (geweigerd`
- **WHEN** it is searched
- **THEN** the response is a refusal naming the position of the fault, and holds no results
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\ObjectsControllerSearchRefusalTest::testAnUnbalancedBracketIsRefusedWithThePosition

### Requirement: A property declares its match type and its input control (REQ-SQF-003)

A property MAY declare a match type of `exact`, `prefix`, `range`, `fuzzy`
or `fulltext`, and the input control a list surface should render for it.
Search SHALL apply the declared match type. A property that declares none
SHALL keep the type auto-detected from its property definition. An unknown
match type SHALL be refused at schema save, naming the property.

#### Scenario: a date property offers a range

- **GIVEN** a date property declaring the match type `range`
- **WHEN** the list surface reads the searchable fields
- **THEN** it is told to render a range control for that property
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Search\PropertySearchProfileTest::testADatePropertyDeclaringRangeOffersARangeControl

#### Scenario: an identifier matches exactly

- **GIVEN** a property declaring `exact` and an object with `Z-2026-0044`
- **WHEN** `Z-2026` is searched against that property
- **THEN** the object is not returned
- @e2e exclude search grammar with no screen of its own, asserted on the SQL both search paths generate; asserted by phpunit:Db\MagicSearchHandlerBooleanTermTest::testAnExactPropertyComparesTheWholeValue and Db\MagicSearchHandlerBooleanTermTest::testAnExactPropertyComparesTheWholeValueOnAPlainTerm

#### Scenario: an undeclared property behaves as today

- **GIVEN** a property that declares no match type
- **WHEN** it is searched
- **THEN** the auto-detected type is applied, unchanged from before this change
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Search\PropertySearchProfileTest::testAnUndeclaredPropertyGetsTheAutoDetectedType and phpunit:Search\Service\Search\PropertySearchProfileTest::testAnUndeclaredPropertyTakesPartExactlyAsItDidBefore

### Requirement: The index is rebuilt, snapshotted and restored under administration (REQ-SQF-004)

An administrator SHALL be able to rebuild the search index, take a
snapshot of it and restore a snapshot. A rebuild SHALL report progress and
SHALL keep the current index answering queries until the new one is
complete, at which point it is swapped. A failed rebuild SHALL leave the
current index in place and SHALL name the failure.

#### Scenario: search keeps answering during a rebuild

- **GIVEN** a rebuild running over a register with objects
- **WHEN** a user searches while it runs
- **THEN** results are returned from the index in use before the rebuild started
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Search\Service\Search\SearchIndexMaintenanceTest::testARebuildBuildsBesideTheIndexInUse (REINDEX CONCURRENTLY, nothing dropped)

#### Scenario: a failed rebuild changes nothing

- **GIVEN** a rebuild that fails halfway
- **WHEN** the administrator reads the operations console
- **THEN** the failure is named and search still answers from the previous index
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Search\Service\Search\SearchIndexMaintenanceTest::testAFailedRebuildNamesTheFailureAndChangesNothingElse

### Requirement: A query resolves field names through the property's own label (REQ-SQF-005)

A field name typed in a query SHALL resolve through the property's label
in the active language as well as through its technical name. A property
with no label in that language SHALL resolve by its technical name only,
and a name that resolves to more than one property SHALL be refused,
naming both.

#### Scenario: a Dutch field name finds the property

- **GIVEN** a property `assignee` labelled `behandelaar` in Dutch
- **WHEN** a user with Dutch active searches `behandelaar:me`
- **THEN** the filter is applied to `assignee`

#### Scenario: an ambiguous name is refused

- **GIVEN** two properties sharing one label in the active language
- **WHEN** that label is used as a field name
- **THEN** the query is refused, naming both properties
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Search\SearchFieldTermsTest::testAnAmbiguousNameIsRefusedNamingBothProperties

#### Scenario: a field term is a filter and combines by AND only

- **GIVEN** a property `assignee` labelled `behandelaar` in Dutch
- **WHEN** a user with Dutch active searches `behandelaar:me OR dakkapel`
- **THEN** the query is refused with the position of the field term
- **AND** `behandelaar:me dakkapel` filters `assignee` on the caller and searches `dakkapel` in the rest

#### Scenario: a word with a colon that names no property stays a word

- **GIVEN** no property is named `https` in any language
- **WHEN** a user searches `https://example.org`
- **THEN** the term is searched as the words it always was
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Search\SearchFieldTermsTest::testAColonWordThatNamesNoPropertyStaysAWord

### Requirement: The register is reconciled against its search index on a schedule (REQ-SQF-006)

The consistency check SHALL include five index probes: `index-file-missing` (a file in extraction scope with no chunks and no recorded skip status), `index-chunk-orphaned` (a chunk whose source file or object no longer exists), `index-chunk-stale` (a chunk older than its source's last modification), `index-embedding-missing` (a chunk without an embedding while vectorisation is enabled) and `index-embedding-orphaned` (an embedding whose chunk is gone). A daily background job SHALL run them and store the report with its run time. The operations console SHALL show each probe's count, up to 20 sample ids and the last run, and SHALL offer the repair: queue extraction for missing and stale, delete orphans. Probes SHALL be read-only.

#### Scenario: an administrator sees what the index is missing
- **GIVEN** three files in extraction scope that never got chunks and two chunks whose file was deleted
- **WHEN** the nightly reconciliation has run and an administrator opens the operations console
- **THEN** it shows three missing files and two orphaned chunks with their ids and the time of the run
- @e2e exclude covered by tests/Unit/Service/Operations/IndexReconciliationReportTest.php::testAnAdministratorSeesWhatTheIndexIsMissing (phpunit; the stored report carries the run time and each probe's count and sample ids, which is what the operations console lists)

#### Scenario: repairing missing files queues their extraction

- **GIVEN** the report above
- **WHEN** the administrator repairs the missing-file probe
- **THEN** an extraction job is queued for each of the three files and nothing else changes
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Operations\IndexReconciliationTest::testRepairQueuesExtractionForMissingFiles

#### Scenario: the check writes nothing

- **GIVEN** the five probes
- **WHEN** they run
- **THEN** no table they inspect is written
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Operations\IndexReconciliationTest::testEveryIndexProbeIsARead

### Requirement: An administrator reindexes a selection and watches it run (REQ-SQF-007)

`POST /api/operations/reindex` SHALL be administrator only and SHALL accept exactly one selection: a register and schema, a register and schema with object list filters, or a list of object ids. It SHALL resolve the selection, refuse more than 50,000 objects with 400, and queue one recorded run that re-extracts each object's text chunks and each attached file's text and embeddings. The run SHALL appear in `GET /api/operations/runs` with `processed`, `total`, `failed` and the failed ids with reasons, updated at least every 100 objects while it runs, and the operations console SHALL show it live.

#### Scenario: an administrator reindexes one request's documents
- @e2e exclude the run's total, progress reports every 100 objects and named failures are asserted at the service; the operations console only renders that run row (processed / total) and its live view is not proven here; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Operations\ReindexSelectionTest::testTheRunReportsProgressAndFailures
- **GIVEN** 240 publications of one Woo request selected by the filter `wooVerzoek=2026-118`
- **WHEN** an administrator starts a reindex of that selection from the operations console
- **THEN** a run appears with total 240, its processed count rises while it runs, and it ends with processed 240 and the failures named
- @e2e exclude the run is a background job whose counts are asserted without a screen; covered by tests/Unit/Service/Operations/ReindexSelectionTest.php::testAFilterSelectionOfOneRequestIsQueuedWithItsTotalAndRunsToTheEnd (phpunit)

#### Scenario: a selection too large is refused

- **GIVEN** a selection resolving to 60,000 objects
- **WHEN** it is posted
- **THEN** the response is 400 naming the whole-index rebuild
- @e2e exclude the refusal is the reindex endpoint's 400 answer, staged with more than 50,000 objects only in a unit test; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Operations\ReindexSelectionTest::testMoreThanFiftyThousandIsRefused and OCA\OpenRegister\Tests\Unit\Controller\ReindexSelectionControllerTest::testARefusedSelectionAnswers400WithItsSentence

### Requirement: On PostgreSQL search matches Dutch inflected forms (REQ-SDL-001)

On PostgreSQL, `_search` SHALL match an object when the existing case-insensitive substring match holds or the stemmed match `to_tsvector(<config>, <expression>) @@ plainto_tsquery(<config>, :term)` holds, with `<config>` the setting `search.textSearchConfig` (default `dutch`). On MySQL and MariaDB behaviour SHALL be unchanged.

#### Scenario: the stemmed match covers the object's text and the chunk text
<!-- @e2e exclude Covered by PHPUnit MagicSearchDutchTest, ChunkDutchSearchTest and MagicMapperDutchIndexTest. -->

- **GIVEN** an instance on PostgreSQL
- **WHEN** `_search` or `ChunkMapper::searchByKeyword()` runs
- **THEN** `<expression>` covers `_name`, `_description`, `_summary` and the schema's string properties, the chunk search adds the same arm over `text_content`, and each magic table and the chunk table has a functional GIN index matching the expression

#### Scenario: an unknown text search configuration is refused

- **GIVEN** an administrator saving `search.textSearchConfig`
- **WHEN** the value is not listed in `pg_ts_config`
- **THEN** the setting is refused
- @e2e exclude covered by tests/Unit/Service/Settings/SearchConfigSettingTest.php::testAnUnknownConfigurationIsRefused (phpunit)

#### Scenario: PostgreSQL reports its configuration
@e2e exclude an HTTP contract with no screen of its own; Playwright tests the UI only, the API check is Newman's job

- **GIVEN** an instance on PostgreSQL
- **WHEN** a client reads the capabilities or `GET /api/settings/search`
- **THEN** `stemming` is the configuration in use

#### Scenario: an inflected form finds its base form
- **GIVEN** on PostgreSQL a publication titled `Omgevingsvergunning bouwen Dorpsstraat`
- **WHEN** a visitor searches for `omgevingsvergunningen`
- **THEN** the publication is in the results
- @e2e exclude {query semantics with no screen of their own; run against a live PostgreSQL table, in CI on the pgsql PHPUnit job's own database (tests/Unit/Support/LiveDatabaseDsn.php); asserted by phpunit:Db\MagicSearchDutchTest::testAnInflectedFormFindsItsBase}

#### Scenario: a document's text is found by an inflected form
- @e2e exclude chunk SQL with no screen of its own; asserted by phpunit:Db\ChunkDutchSearchTest::testTheStemmedArmIsOredWithTheSimpleOneAndRankedByTheBetterOfBoth, and against a real PostgreSQL by phpunit:Db\ChunkDutchSearchTest::testAnInflectedFormFindsChunkText when OPENREGISTER_TEST_PGSQL_DSN is set

- **GIVEN** a file whose text contains `besluit` and not `besluiten`
- **WHEN** `searchByKeyword('besluiten')` runs on PostgreSQL
- **THEN** the file's chunk is returned

#### Scenario: MySQL says it does not stem

- **GIVEN** an instance on MariaDB
- **WHEN** a client reads the capabilities
- **THEN** `stemming` is `false`, and `_search` behaves as before this change
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Capabilities\SearchCapabilityTest::testMariaDbReportsNoStemming and Db\MagicSearchDutchTest::testMysqlSqlIsUnchanged

### Requirement: A result shows the passage that matched, only from what the reader may see (REQ-SDL-002)

With `_snippet=true`, each result row SHALL carry `@self.snippet` `{source: "property"|"content", property?, fileId?, text}` with the matched terms marked by `<mark>`, at most 300 characters, HTML-escaped apart from the marks, and only from text the reader may see.

#### Scenario: a property hit quotes that property

- **GIVEN** a row found through a property value
- **WHEN** `_snippet=true` is passed
- **THEN** the text comes from that property's value, never from a property declared write-only or encrypted
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Search\SnippetSafetyTest::testAPropertyHitIsQuoted and phpunit:Service\Search\SnippetSafetyTest::testAWriteOnlyPropertyIsNeverQuoted

#### Scenario: a content hit quotes only a clean, published, readable anonymised copy

- **GIVEN** a row found through a file's text
- **WHEN** `_snippet=true` is passed
- **THEN** the text comes only from a chunk of an anonymised copy whose stored verification verdict is `clean`, which is published and which the caller can read, and any other content hit carries no snippet
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Search\SnippetSafetyTest::testAPublishedCleanCopyIsQuotedWithTheTermMarked and phpunit:Service\Search\SnippetSafetyTest::testAnUnpublishedCopyHasNoSnippet and phpunit:Service\Search\SnippetSafetyTest::testALeakingVerdictHasNoSnippet and phpunit:Service\Search\SnippetSafetyTest::testWithoutAVerdictNoContentSnippet and phpunit:Service\Search\SnippetSafetyTest::testAContentHitOnAnOriginalHasNoSnippet

#### Scenario: the passage window
- @e2e exclude snippet text built server-side; asserted by phpunit:Service\Search\StemmedPassageTest::testASubstringMatchKeepsTheWindowAndNeverAsksTheHeadline and phpunit:Service\Search\StemmedPassageTest::testAStemOnlyMatchIsMarkedByTheHeadline

- **GIVEN** a term that matches
- **WHEN** the passage is built
- **THEN** it is a window around the first substring match, which also marks a term inside a compound the stemmer does not split, and on PostgreSQL, when only the stemmer matches, it is produced by `ts_headline` with the search configuration

#### Scenario: a visitor sees why a document matched
- **GIVEN** a public publication whose published anonymised attachment contains `de aanvraag voor de omgevingsvergunning is afgewezen` with a clean verdict
- **WHEN** a client searches `_content_search=true&_snippet=true&_search=vergunning`
- **THEN** the row carries a content snippet from the anonymised copy with `omgevingsvergunning` marked

#### Scenario: the original's text never appears

- **GIVEN** an original file holding a redacted name and its anonymised copy
- **WHEN** a search for that name matches the original's chunk
- **THEN** the row carries no snippet
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Search\SnippetSafetyTest::testAContentHitOnAnOriginalHasNoSnippet

#### Scenario: an unpublished or unverified copy gives no snippet

- **GIVEN** an anonymised copy that is not published, or whose verdict is `leaking` or `unverifiable`
- **WHEN** its chunk matches
- **THEN** the row carries no snippet
- @e2e exclude no screen of its own; asserted by phpunit:Service\Search\SnippetSafetyTest::testAnUnpublishedCopyHasNoSnippet

#### Scenario: a write-only property is never quoted

- **GIVEN** a schema with a write-only property `bsn` that matches the search
- **WHEN** `_snippet=true` is passed
- **THEN** no snippet quotes `bsn`
- @e2e exclude covered by tests/Unit/Service/Search/SnippetSafetyTest.php::testAWriteOnlyPropertyIsNeverQuoted (phpunit)

### Requirement: Ordering on a string property ignores letter case on every supported database (REQ-CIO-001)

When `_order` names a property whose schema type is `string` (or the metadata fields `@self.name`, `@self.summary`), the query SHALL order by the lower-cased value, then by the raw value in the same direction, then by `_id` ascending. This SHALL hold on PostgreSQL and on MySQL/MariaDB with the same result for the same data. Properties of other types SHALL keep native ordering. On PostgreSQL every string column that has an index SHALL also have a `lower()` expression index.

#### Scenario: mixed case sorts as a reader expects
- **GIVEN** publications titled "Zienswijze", "aanvraag" and "Besluit"
- **WHEN** a reader lists them ordered by title ascending
- **THEN** the order is "aanvraag", "Besluit", "Zienswijze"

#### Scenario: the same order on MariaDB

- **GIVEN** the same three records on MariaDB
- **WHEN** they are ordered by title ascending
- **THEN** the order is the same as on PostgreSQL
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\CaseInsensitiveOrderingTest::testTheSqlIsLowerThenRawThenIdOnPostgres and phpunit:Db\MagicMapper\CaseInsensitiveOrderingTest::testTheSqlIsLowerThenRawThenIdOnMySql

#### Scenario: equal values page stably

- **GIVEN** "besluit" and "Besluit" on two records
- **WHEN** the list is paged one record at a time
- **THEN** each record appears exactly once, in the same order on every request
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\CaseInsensitiveOrderingTest::testTiesAreBrokenByRawValueThenId

#### Scenario: a date still sorts as a date

- **GIVEN** a date property in `_order`
- **WHEN** the list is ordered
- **THEN** no `LOWER()` is applied to it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Db\MagicMapper\CaseInsensitiveOrderingTest::testANonStringPropertyKeepsNativeOrdering

### Requirement: The Tables page searches inside attached files on request (ZKN-CONTENT-004)

The Tables page's search SHALL offer a switch to also search inside attached files. When it is on, the list query SHALL carry `_content_search=true`, and a row that matched only through a file SHALL show the name of that file. The list response SHALL carry that name as `@self.matchedFile` and SHALL carry no text from the file.

#### Scenario: a word that is only in the PDF

- **GIVEN** a record whose attached PDF contains "funderingsherstel" and whose fields do not
- **WHEN** the user searches the Tables page for "funderingsherstel" with the switch on
- **THEN** the record is in the list with "found in" and the PDF's name
- **AND** with the switch off the record is not in the list

#### Scenario: no file text reaches the row

- **GIVEN** the same record
- **WHEN** it is listed through a content hit
- **THEN** the row carries the file name in `@self.matchedFile` and no excerpt of the file
- @e2e exclude covered by tests/Unit/Service/Object/ContentSearchMatchedFileTest.php::testARowFoundThroughAFileCarriesTheFileNameAndNoText (phpunit)

## Current Implementation Status

**Substantially implemented.** The search and filtering system is mature with comprehensive SQL-based and Solr-based backends.

**Fully implemented:**
- `lib/Db/MagicMapper/MagicSearchHandler.php` -- SQL-based full-text search (ILIKE), fuzzy search (pg_trgm), metadata filtering, object field filtering, JSON array/object filtering, access control (RBAC + multi-tenancy), multi-field sorting, pagination
- `lib/Db/MagicMapper/MagicFacetHandler.php` -- SQL-based facet computation with UNION queries, configurable max buckets
- `lib/Db/MagicMapper.php` -- Orchestrates single-schema, multi-schema (UNION), global text, global ID, and global relations search via `searchObjectsPaginated()`
- `lib/Service/Object/SearchQueryHandler.php` -- Query building, parameter normalization, operator suffix parsing, view application, pagination URL generation, search trail logging
- `lib/Service/Object/FacetHandler.php` -- Centralized faceting with smart fallback, response caching, non-aggregated facet isolation, custom titles/descriptions/ordering, date histogram facets
- `lib/Service/Schemas/FacetCacheHandler.php` -- APCu-based facet result caching
- `lib/Service/Index/SearchBackendInterface.php` -- Backend-agnostic interface (22 methods)
- `lib/Service/Index/Backends/SolrBackend.php` -- Full Solr integration with indexing, searching, collection management
- `lib/Service/Index/Backends/Solr/SolrQueryExecutor.php` -- Solr query building, execution, pagination format conversion
- `lib/Service/Index/Backends/Solr/SolrFacetProcessor.php` -- Solr-native faceting
- `lib/Service/Index/Backends/ElasticsearchBackend.php` -- Elasticsearch integration with `ElasticsearchQueryExecutor`, `ElasticsearchDocumentIndexer`, `ElasticsearchIndexManager`, `ElasticsearchHttpClient`
- `lib/Service/IndexService.php` -- Facade coordinating FileHandler, ObjectHandler, SchemaHandler across backends
- `lib/Service/Index/BulkIndexer.php` -- Batch indexing with configurable batch sizes
- `lib/Search/ObjectsProvider.php` -- Nextcloud unified search provider (implements `IFilteringProvider`)
- `lib/Db/SearchTrail.php` + `SearchTrailMapper.php` -- Search trail entity and persistence
- `lib/Controller/SearchTrailController.php` + `SearchTrailService.php` -- CRUD API for search trails with self-clearing
- `lib/Controller/SearchController.php` -- REST API for Solr-based search
- `lib/Db/ObjectHandlers/OptimizedFacetHandler.php`, `HyperFacetHandler.php`, `MariaDbFacetHandler.php`, `MetaDataFacetHandler.php` -- Various facet computation strategies
- `lib/BackgroundJob/SolrWarmupJob.php`, `SolrNightlyWarmupJob.php` -- Background index warmup
- `lib/Command/SolrManagementCommand.php`, `SolrDebugCommand.php` -- CLI tools for Solr management

**Not fully implemented:**
- Search result highlighting: Solr supports `hl` parameter but it is not exposed in API responses; no highlighting in database backend
- Dutch language stemming in SQL-based search: only Solr has Dutch analyzers configured; database backend relies on ILIKE
- Search trail persistence: `logSearchTrail()` method has a TODO comment; the service/entity exist but actual trail creation is commented out
- Geo-spatial search: not yet implemented in any backend
- Saved search re-execution UI: backend CRUD exists but frontend integration for re-executing saved searches is not verified

## Standards & References
- Apache Solr (https://solr.apache.org/) -- primary external search engine
- Elasticsearch (https://www.elastic.co/) -- secondary external search engine
- PostgreSQL pg_trgm (https://www.postgresql.org/docs/current/pgtrgm.html) -- fuzzy text matching extension
- Nextcloud Unified Search API (`IFilteringProvider`, `ISearchQuery`, `SearchResult`)
- Dutch language analysis (Snowball stemmer, Dutch stop words)
- JSON API filtering conventions (operator suffixes: `_gt`, `_lt`, `_gte`, `_lte`, `_in`, `_isnull`)
- Cross-reference: `faceting-configuration` spec (per-property facet config, non-aggregated facets, date histogram types)
- Cross-reference: `api-test-coverage` spec (search endpoint test coverage)

## Specificity Assessment
- **Specific enough to implement?** Yes -- the 15 requirements cover the complete search/filter/sort/paginate/facet lifecycle with concrete scenarios referencing actual class names and method signatures.
- **Missing/ambiguous:**
  - Relevance boost configuration: no specification for per-field or per-schema boosting in Solr/Elasticsearch
  - Highlighting format: should use `<em>` tags? configurable markers? max fragment length?
  - Search indexing latency: real-time (sync on save) vs. background (eventual consistency) -- currently sync for Solr, but no SLA defined
  - Search permissions: RBAC is applied but there is no specification for field-level security (FLS) in search results
  - Search analytics: search trails are partially implemented but no specification for popular query reporting or zero-result query alerting
  - Geo-spatial search: not yet specified (would require Solr spatial fields or PostGIS)
- **Open questions:**
  - Should search trail creation be re-enabled? The `logSearchTrail()` method body is commented out.
  - How should highlighting fragments be delivered in the API response? As a separate `_highlights` map or inline within result fields?
  - Should the Elasticsearch backend support the same faceting capabilities as Solr, or is Solr the primary faceted search backend?

## Nextcloud Integration Analysis

- **Status**: Already implemented in OpenRegister
- **Existing Implementation**: Full-text search via `MagicSearchHandler` (SQL ILIKE + pg_trgm fuzzy) and `SolrBackend` / `ElasticsearchBackend` (native search engines). `ObjectsProvider` implements NC unified search via `IFilteringProvider`. Multiple facet handlers (`MagicFacetHandler`, `SolrFacetProcessor`, `OptimizedFacetHandler`, `HyperFacetHandler`, `MariaDbFacetHandler`). `SearchTrail` entity for saved searches. `IndexService` orchestrates cross-backend search. Solr warmup jobs for performance. `DeepLinkRegistryService` for search result URLs.
- **Nextcloud Core Integration**: Implements `IFilteringProvider` (NC unified search provider) via `ObjectsProvider`, enabling OpenRegister objects to appear in NC's global search bar. Uses `ISearchQuery` for pagination parameters. APCu caching for facet results via NC's `ICacheFactory` infrastructure. Background jobs (`SolrWarmupJob`, `SolrNightlyWarmupJob`) use NC's `TimedJob`. CLI commands extend NC's `Command` base class. Multi-tenancy integrates with NC's user/group management.
- **Recommendation**: Mark as implemented. The `IFilteringProvider` integration is the key NC-native touchpoint. Priority improvements: (1) expose Solr highlighting in API responses, (2) re-enable search trail persistence, (3) add Dutch stemming fallback for SQL backend.
