---
status: done
---

# Row and Field Level Security

## Purpose

Implement dynamic per-record access rules based on field values (row-level security / RLS) and per-field visibility and editability rules based on user roles (field-level security / FLS). Beyond schema-level RBAC that controls access to entire object types, the system MUST support row-level security where access to individual objects depends on the object's own properties (e.g., department, classification level, owner), and field-level security where different users see different fields of the same object. Both security layers MUST be enforced consistently across REST, GraphQL, search, export, and MCP access methods, evaluated at the database query level where possible for performance, and composable with schema-level RBAC and multi-tenancy isolation.

**Source**: Gap identified in cross-platform analysis; Directus implements comprehensive row/field-level security with filter-based permissions and dynamic variables ($CURRENT_USER, $CURRENT_ROLE, $NOW). NocoDB provides view-level permissions. 86% of analyzed government tenders require RBAC per zaaktype; 67% require SSO/identity integration with fine-grained data compartmentalization.

## Requirements

### Requirement: Schemas MUST support row-level security rules via conditional authorization matching
Schema authorization blocks MUST accept conditional rules that filter objects based on the current user's context (group membership, identity, organisation) and the object's own field values. Conditional rules use the structure `{ "group": "<group>", "match": { "<property>": "<value-or-operator>" } }` where the user must qualify for the group AND the object must satisfy all match conditions.

#### Scenario: Restrict access by department field using group + match
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "afdeling": "sociale-zaken" } }] }`
- **AND** user `jan` is in group `behandelaars`
- **AND** melding `melding-1` has `afdeling: "sociale-zaken"`
- **AND** melding `melding-2` has `afdeling: "ruimtelijke-ordening"`
- **WHEN** `jan` lists meldingen
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST add a SQL WHERE clause: `t.afdeling = 'sociale-zaken'`
- **AND** `jan` MUST see `melding-1` but NOT `melding-2`
- **AND** filtering MUST happen at the database query level (not post-fetch)

#### Scenario: Restrict access by classification level using operator conditions
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `documenten` has authorization: `{ "read": [{ "group": "medewerkers", "match": { "vertrouwelijkheid": { "$lte": 2 } } }] }`
- **AND** document `doc-1` has `vertrouwelijkheid: 3`
- **AND** document `doc-2` has `vertrouwelijkheid: 1`
- **AND** user `behandelaar` is in group `medewerkers`
- **WHEN** `behandelaar` queries documenten
- **THEN** `MagicRbacHandler::buildOperatorCondition()` MUST generate SQL: `t.vertrouwelijkheid <= 2`
- **AND** `behandelaar` MUST see `doc-2` but NOT `doc-1`

#### Scenario: Owner-based access via $userId dynamic variable
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `aanvragen` has authorization: `{ "read": [{ "group": "authenticated", "match": { "eigenaar": "$userId" } }] }`
- **AND** aanvraag `aanvraag-1` has `eigenaar: "jan"`
- **WHEN** user `jan` (UID: `jan`) queries aanvragen
- **THEN** `MagicRbacHandler::resolveDynamicValue('$userId')` MUST return `jan` via `$this->userSession->getUser()->getUID()`
- **AND** the SQL condition MUST be `t.eigenaar = 'jan'`
- **AND** user `pieter` MUST NOT see `aanvraag-1`

#### Scenario: Object owner always has access regardless of RLS rules
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has authorization with restrictive match conditions
- **AND** user `jan` created object `melding-1` (object owner = `jan`)
- **WHEN** `jan` queries meldingen
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST include `t._owner = 'jan'` as an OR condition alongside the match conditions
- **AND** `jan` MUST see `melding-1` even if the match conditions would otherwise exclude it

#### Scenario: Multiple authorization rules evaluated with OR logic
- **GIVEN** schema `zaken` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }, { "group": "managers", "match": { "status": "escalated" } }] }`
- **AND** user `jan` is in group `behandelaars` with active organisation `org-1`
- **AND** user `jan` is NOT in group `managers`
- **WHEN** `jan` queries zaken
- **THEN** only the first rule MUST apply (group match succeeds for `behandelaars`)
- **AND** the SQL MUST filter on `t._organisation = 'org-1'`
- **AND** escalated zaken from other organisations MUST NOT be visible to `jan`
- @e2e exclude a backend row filter with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicRbacHandlerAlternativeRulesTest::testACaseHandlerIsFilteredOnItsOrganisationAndNotAdmittedToEscalatedRows (jan gets the organisation filter and no escalated condition), ::testAManagerIsAdmittedToEscalatedRowsOfAnyOrganisation and ::testACallerInBothGroupsIsAdmittedByEitherRule (each caller gets the rules of its own groups)

### Requirement: RLS rules MUST support dynamic variable resolution in match conditions
Match conditions MUST support dynamic variables that resolve at runtime to the current user's context. The system MUST support `$userId` / `$user` (current user UID), `$organisation` / `$activeOrganisation` (current user's active organisation UUID), and `$now` (current datetime). Variables MUST be resolved consistently in both `MagicRbacHandler` (SQL-level) and `ConditionMatcher` (PHP-level) evaluation paths.

#### Scenario: Organisation-scoped access via $organisation variable
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `dossiers` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **AND** user `jan` is in group `behandelaars` with active organisation UUID `abc-123`
- **WHEN** `jan` queries dossiers
- **THEN** `MagicRbacHandler::resolveDynamicValue('$organisation')` MUST return `abc-123` via `OrganisationService::getActiveOrganisation()->getUuid()`
- **AND** the SQL condition MUST be `t._organisation = 'abc-123'`
- **AND** the resolved organisation UUID MUST be cached in `$this->cachedActiveOrg` for subsequent calls within the same request

#### Scenario: Time-based access via $now variable with operator
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `publicaties` has authorization: `{ "read": [{ "group": "public", "match": { "publishDate": { "$lte": "$now" } } }] }`
- **WHEN** an unauthenticated user queries publicaties at `2026-03-19 14:30:00`
- **THEN** `MagicRbacHandler::resolveDynamicValue('$now')` MUST return `2026-03-19 14:30:00` (Y-m-d H:i:s format)
- **AND** `ConditionMatcher::resolveDynamicValue('$now')` MUST return the ISO 8601 equivalent
- **AND** only publicaties with `publish_date <= '2026-03-19 14:30:00'` MUST be returned

#### Scenario: Unresolvable dynamic variable denies access safely
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** a match condition using `$organisation` but the user has no active organisation
- **WHEN** `MagicRbacHandler::resolveDynamicValue('$organisation')` returns `null`
- **THEN** `MagicRbacHandler::buildPropertyCondition()` MUST return `null` for that condition
- **AND** the rule MUST NOT grant access (fail-closed behavior)

#### Scenario: User-scoped access via $userId in ConditionMatcher
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** property `interneAantekening` has authorization: `{ "read": [{ "group": "authenticated", "match": { "_owner": "$userId" } }] }`
- **AND** object `obj-1` has `_owner: "jan"` and user `pieter` reads it
- **WHEN** `ConditionMatcher::objectMatchesConditions()` evaluates the match
- **THEN** `$userId` MUST resolve to `pieter` via `$this->userSession->getUser()->getUID()`
- **AND** the condition `_owner === "pieter"` MUST fail because `_owner` is `jan`
- **AND** `pieter` MUST NOT see the `interneAantekening` field

### Requirement: Schemas MUST support field-level security via property authorization blocks
Individual properties in a schema MUST support authorization rules that control read and update access per field. Property authorization uses the same rule structure as schema-level authorization: group names, `public`, `authenticated`, and conditional rules with match criteria. `PropertyRbacHandler` MUST enforce these rules by filtering outgoing data (`filterReadableProperties`) and validating incoming data (`getUnauthorizedProperties`).

#### Scenario: Hide sensitive field from unauthorized users in REST responses
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `inwoners` has property `bsn` with authorization: `{ "read": [{ "group": "bsn-geautoriseerd" }], "update": [{ "group": "bsn-geautoriseerd" }] }`
- **AND** user `medewerker-1` is NOT in group `bsn-geautoriseerd`
- **WHEN** `medewerker-1` reads an inwoner object via REST API
- **THEN** `PropertyRbacHandler::filterReadableProperties()` MUST be called during `RenderObject` processing
- **AND** the `bsn` field MUST be omitted (via `unset($object[$propertyName])`) from the REST response
- **AND** all other fields without property-level authorization MUST still be returned

#### Scenario: Show sensitive field to authorized users
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `specialist` IS in group `bsn-geautoriseerd`
- **WHEN** `specialist` reads the same inwoner object
- **THEN** `PropertyRbacHandler::canReadProperty()` MUST return `true` for `bsn`
- **AND** the `bsn` field MUST be included in both REST and GraphQL responses

#### Scenario: Field-level security in list views
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` cannot read property `bsn`
- **WHEN** `medewerker-1` lists inwoner objects via `GET /api/objects/{register}/{schema}`
- **THEN** `PropertyRbacHandler::filterReadableProperties()` MUST be applied to each object in the list
- **AND** the `bsn` field MUST NOT appear in any object in the response
- **AND** other fields MUST be returned normally for every object

#### Scenario: Field-level write protection blocks unauthorized property updates
@e2e exclude an API write refusal (PUT of a property the caller may not update) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` is NOT in group `redacteuren`
- **AND** property `interneAantekening` has authorization: `{ "update": [{ "group": "redacteuren" }] }`
- **WHEN** `medewerker-1` sends `PUT /api/objects/{register}/{schema}/{id}` with `{ "interneAantekening": "new text" }`
- **THEN** `PropertyRbacHandler::getUnauthorizedProperties()` MUST return `["interneAantekening"]`
- **AND** `SaveObject` MUST reject the request with a validation error listing the unauthorized properties

#### Scenario: Unchanged protected fields in PATCH operations are allowed
@e2e exclude a PATCH payload comparison in PropertyRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` sends a PATCH with `{ "interneAantekening": "existing-value", "status": "open" }`
- **AND** the existing object already has `interneAantekening: "existing-value"`
- **WHEN** `PropertyRbacHandler::getUnauthorizedProperties()` checks the incoming data
- **THEN** `interneAantekening` MUST be skipped because `$incomingData[$propertyName] === $object[$propertyName]`
- **AND** only `status` MUST be evaluated for update authorization
- **AND** the PATCH MUST succeed if `status` is writable

### Requirement: RLS rules MUST apply consistently to all access methods
Row-level security MUST be enforced identically across REST API, GraphQL queries and mutations, search results, data exports, and MCP operations. The enforcement point SHALL be `MagicRbacHandler::applyRbacFilters()` for database queries and `PermissionHandler::hasPermission()` with object data for individual object access checks.

#### Scenario: RLS in search results with filtered facet counts
@e2e exclude a search query filter (RLS before MagicSearchHandler) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with RLS rule restricting by `_organisation`
- **WHEN** user `jan` (org `org-1`) searches for meldingen
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST add WHERE clauses before `MagicSearchHandler` executes the search query
- **AND** only meldingen matching `_organisation = 'org-1'` MUST appear in search results
- **AND** `MagicFacetHandler` facet counts MUST reflect only the RLS-accessible subset of objects

#### Scenario: RLS in data export
@e2e exclude an export query filter in ExportService with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` (org `org-1`) exports meldingen to CSV via `ExportService`
- **WHEN** the export query is built
- **THEN** RLS filters MUST be applied to the export query
- **AND** the CSV MUST only contain objects passing the RLS rules
- **AND** `ExportService` MUST also apply `PropertyRbacHandler::canReadProperty()` to filter columns from export headers

#### Scenario: RLS in GraphQL queries with silent filtering
@e2e exclude a GraphQL API contract with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` (org `org-1`) queries `{ meldingen { edges { node { title afdeling } } } }` via GraphQL
- **WHEN** `GraphQLResolver` builds the query
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST filter results at the SQL level
- **AND** only meldingen from `org-1` MUST appear in the edges
- **AND** no GraphQL error MUST be raised for filtered-out items (silently excluded, matching list behavior)

#### Scenario: RLS in GraphQL mutations rejects unauthorized objects
@e2e exclude a GraphQL API contract with no screen of its own; asserted by PHPUnit
- **GIVEN** user `pieter` (org `org-2`) attempts `mutation { updateMelding(id: "melding-1", input: { status: "closed" }) { id } }`
- **AND** `melding-1` belongs to `org-1`
- **WHEN** `PermissionHandler::hasPermission()` checks with `objectData` containing `_organisation: "org-1"`
- **THEN** the mutation MUST be rejected because `pieter`'s organisation (`org-2`) does not match
- **AND** GraphQL MUST return an error with `extensions.code: "FORBIDDEN"`

#### Scenario: RLS in GraphQL nested resolution
@e2e exclude a GraphQL API contract with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` queries `{ dossier(id: "d-1") { meldingen { edges { node { title } } } } }`
- **AND** some nested meldingen fail RLS checks
- **WHEN** the nested meldingen are resolved
- **THEN** only RLS-passing meldingen MUST appear in the nested edges array
- **AND** no error MUST be raised for filtered-out nested items (silently excluded)

### Requirement: FLS MUST apply consistently to GraphQL field resolution
Field-level security in GraphQL MUST prevent unauthorized field access in queries and mutations, using `PropertyRbacHandler` as the single source of truth for property access decisions.

#### Scenario: FLS in GraphQL query returns null for restricted fields
@e2e exclude a GraphQL API contract with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `inwoners` has property `bsn` restricted to group `bsn-geautoriseerd`
- **AND** user `medewerker-1` is NOT in `bsn-geautoriseerd`
- **WHEN** `medewerker-1` queries `{ inwoner(id: "..") { naam bsn } }` via GraphQL
- **THEN** `PropertyRbacHandler::canReadProperty()` MUST return `false` for `bsn`
- **AND** `bsn` MUST resolve to `null` with a partial error at the field path with `extensions.code: "FIELD_FORBIDDEN"`
- **AND** `naam` MUST still return data (partial success)

#### Scenario: FLS in GraphQL mutation rejects writes to restricted fields
@e2e exclude a GraphQL API contract with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` is NOT in group `redacteuren`
- **AND** property `interneAantekening` requires group `redacteuren` for update
- **WHEN** `medewerker-1` attempts `mutation { updateInwoner(id: "...", input: { interneAantekening: "text" }) { id } }`
- **THEN** `PropertyRbacHandler::getUnauthorizedProperties()` MUST return `["interneAantekening"]`
- **AND** the mutation MUST be rejected with `extensions.code: "FIELD_FORBIDDEN"`

#### Scenario: FLS in GraphQL list queries filters fields on every edge node
@e2e exclude a GraphQL API contract with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` cannot read property `bsn`
- **WHEN** they query `{ inwoners { edges { node { naam bsn } } } }`
- **THEN** on each edge node, `bsn` MUST resolve to `null` with partial errors
- **AND** `naam` MUST return data on every node

### Requirement: The condition syntax MUST support MongoDB-style operators for match expressions
Match conditions in authorization rules MUST support the following operators via `OperatorEvaluator`: `$eq` (equals), `$ne` (not equals), `$gt` (greater than), `$gte` (greater than or equal), `$lt` (less than), `$lte` (less than or equal), `$in` (in array), `$nin` (not in array), `$exists` (field existence check). Multiple operators on the same property MUST be combined with AND logic. Multiple properties in the same match block MUST also be combined with AND logic.

#### Scenario: Equality operator with simple value
@e2e exclude a match-operator to SQL compilation in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "status": "open" }`
- **WHEN** `MagicRbacHandler::buildPropertyCondition()` processes it
- **THEN** the SQL MUST be `t.status = 'open'`
- **AND** `ConditionMatcher::singleConditionMatches()` MUST compare `$objectValue === 'open'`

#### Scenario: Greater-than-or-equal operator for clearance level
@e2e exclude a match-operator to SQL compilation in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "vertrouwelijkheid": { "$lte": 3 } }`
- **WHEN** `MagicRbacHandler::buildComparisonOperatorCondition()` processes it
- **THEN** the SQL MUST be `t.vertrouwelijkheid <= 3`
- **AND** `OperatorEvaluator::operatorLessThanOrEqual()` MUST return `$value <= 3`

#### Scenario: In-array operator for multiple allowed values
@e2e exclude a match-operator to SQL compilation in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "type": { "$in": ["melding", "klacht", "suggestie"] } }`
- **WHEN** `MagicRbacHandler::buildArrayOperatorCondition()` processes it
- **THEN** the SQL MUST be `t.type IN ('melding', 'klacht', 'suggestie')`
- **AND** `OperatorEvaluator::operatorIn()` MUST check `in_array($value, $operand, true)`

#### Scenario: Existence operator for optional fields
@e2e exclude a match-operator to SQL compilation in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "assignedTo": { "$exists": true } }`
- **WHEN** `MagicRbacHandler::buildSingleOperatorCondition()` processes it
- **THEN** the SQL MUST be `t.assigned_to IS NOT NULL`
- **AND** `OperatorEvaluator::operatorExists()` MUST return `false` when value is `null`

#### Scenario: Combined operators with AND logic
@e2e exclude a match-operator to SQL compilation in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "_organisation": "$organisation", "status": "open", "priority": { "$gte": 3 } }`
- **WHEN** `MagicRbacHandler::buildMatchConditions()` processes it
- **THEN** all three conditions MUST be combined with AND via `$qb->expr()->andX()`
- **AND** all three conditions MUST be satisfied for an object to match

### Requirement: RLS and FLS MUST be combinable with schema-level RBAC in a layered evaluation chain
Row-level and field-level security MUST be additive to (not replacing) schema-level RBAC. The evaluation order MUST be: (1) schema-level RBAC via `PermissionHandler` checks if the user's group has any access to the schema at all, (2) row-level security via `MagicRbacHandler` filters which objects the user can see based on match conditions, (3) field-level security via `PropertyRbacHandler` filters which properties the user can see or modify within each accessible object.

#### Scenario: Combined schema + row + field-level RBAC
@e2e exclude a layered RBAC/RLS/FLS evaluation order in PermissionHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `dossiers` with:
  - Schema-level auth: `{ "read": ["behandelaars"] }`
  - Row-level match: `{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }`
  - Property-level auth on `interneAantekening`: `{ "read": ["redacteuren"] }`
- **AND** user `jan` is in `behandelaars`, NOT in `redacteuren`, org `org-1`
- **WHEN** `jan` reads dossiers
- **THEN** `PermissionHandler::hasPermission('read')` MUST pass (jan is in behandelaars)
- **AND** `MagicRbacHandler::applyRbacFilters()` MUST filter to org `org-1` objects only
- **AND** `PropertyRbacHandler::filterReadableProperties()` MUST strip `interneAantekening` from each returned object

#### Scenario: Schema-level denial prevents RLS evaluation
@e2e exclude a PermissionHandler exception for a schema-level denial with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `vertrouwelijk` with schema-level auth: `{ "read": ["directie"] }`
- **AND** user `medewerker-1` is NOT in `directie`
- **WHEN** `medewerker-1` attempts to list objects
- **THEN** `PermissionHandler::checkPermission()` MUST throw an exception with message containing "does not have permission to 'read'"
- **AND** `MagicRbacHandler` MUST NOT be invoked (schema-level denial short-circuits)
- **AND** the HTTP response MUST be 403 Forbidden

#### Scenario: Admin group bypasses all three security layers
@e2e exclude an admin bypass in PermissionHandler; the e2e rig is admin so the bypass cannot be contrasted in a page; asserted by PHPUnit
- **GIVEN** a user in the Nextcloud `admin` group
- **WHEN** they access any schema with RLS and FLS rules
- **THEN** `PermissionHandler::hasPermission()` MUST return `true` immediately
- **AND** `MagicRbacHandler::applyRbacFilters()` MUST return without adding WHERE clauses
- **AND** `PropertyRbacHandler::filterReadableProperties()` MUST return the object unmodified

### Requirement: RLS condition evaluation MUST happen at the SQL query level for performance
Row-level security conditions MUST be translated to SQL WHERE clauses by `MagicRbacHandler` and applied at the database query level, not as post-fetch PHP filtering. This ensures that unauthorized objects are never loaded into PHP memory, pagination counts reflect only accessible objects, and query performance is O(accessible rows) not O(total rows).

#### Scenario: RLS generates SQL WHERE clauses via QueryBuilder
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with conditional rule `{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }`
- **AND** user `jan` is in `behandelaars` with active org `org-1`
- **WHEN** `MagicRbacHandler::applyRbacFilters()` processes the rule
- **THEN** `processConditionalRule()` MUST detect user qualifies for the group
- **AND** `buildMatchConditions()` MUST build the SQL condition via `$qb->expr()->eq('t._organisation', $qb->createNamedParameter('org-1'))`
- **AND** the condition MUST be applied via `$qb->andWhere($qb->expr()->orX(ownerCondition, matchCondition))`

#### Scenario: RLS generates raw SQL for UNION queries
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** a cross-schema search query using UNION across multiple magic tables
- **WHEN** `MagicRbacHandler::buildRbacConditionsSql()` is called for each schema
- **THEN** it MUST return `['bypass' => false, 'conditions' => ["_organisation = 'org-1'"]]`
- **AND** the conditions MUST be injected as WHERE clauses in the raw SQL UNION
- **AND** values MUST be properly escaped via `quoteValue()` to prevent SQL injection

#### Scenario: Pagination counts reflect only accessible objects
@e2e exclude an API pagination total filtered by RLS (needs a non-admin multi-tenant fixture) with no screen of its own; asserted by PHPUnit
- **GIVEN** 100 meldingen total, 30 belonging to org `org-1`
- **WHEN** user `jan` (org `org-1`) requests page 1 with limit 10
- **THEN** the total count MUST be 30 (not 100)
- **AND** only 10 objects from the accessible 30 MUST be returned
- **AND** the `_pagination` metadata MUST show `total: 30`

#### Scenario: Denial produces impossible SQL condition
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** user `pieter` has no matching rules (not in any authorized group)
- **WHEN** `MagicRbacHandler::applyRbacFilters()` finds no valid conditions
- **THEN** it MUST add the impossible condition `$qb->expr()->eq($qb->createNamedParameter(1), $qb->createNamedParameter(0))`
- **AND** the query MUST return zero results
- **AND** no objects MUST be loaded into PHP memory

### Requirement: RLS MUST interact correctly with multi-tenancy isolation
When both RLS conditional rules and multi-tenancy isolation are active, the system MUST avoid double-filtering on organisation without widening the tenant edge. `MagicRbacHandler::hasConditionalRulesBypassingMultitenancy()` MUST lift the separate multi-tenancy filter only for a caller whose conditional rules cross organisations, as defined in rbac-scopes (Multi-Tenancy Integration with Scopes).

#### Scenario: RBAC with non-organisation match fields bypasses multi-tenancy
@e2e exclude a multi-tenancy bypass decision in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `catalogi` has RBAC rule: `{ "read": [{ "group": "beheerders", "match": { "aanbieder": "$organisation" } }] }`
- **AND** user `jan` is in `beheerders`
- **WHEN** `MagicRbacHandler::hasConditionalRulesBypassingMultitenancy()` evaluates the rules
- **THEN** it MUST detect that `aanbieder` is bound to the caller's organisation
- **AND** the multi-tenancy WHERE clause MUST be skipped
- **AND** RBAC MUST handle access control via `t.aanbieder = 'org-uuid'`

#### Scenario: RBAC with only _organisation match does NOT bypass multi-tenancy
@e2e exclude a multi-tenancy bypass decision in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `dossiers` has RBAC rule: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** `hasConditionalRulesBypassingMultitenancy()` evaluates
- **THEN** it MUST return `false` (only the `_organisation` field is bound)
- **AND** multi-tenancy filtering MAY remain active (RBAC and multi-tenancy produce equivalent filtering)

#### Scenario: RBAC with a static match value does NOT bypass multi-tenancy
@e2e exclude a multi-tenancy bypass decision in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has RBAC rule: `{ "read": [{ "group": "team-toezicht", "match": { "caseType": { "$in": ["ct-permit"] } } }] }`
- **WHEN** `hasConditionalRulesBypassingMultitenancy()` evaluates for a member of `team-toezicht`
- **THEN** it MUST return `false` and the multi-tenancy WHERE clause MUST stay

#### Scenario: Simple group rules bypass multi-tenancy
@e2e exclude a multi-tenancy bypass decision in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `producten` has RBAC rule: `{ "read": ["public"] }`
- **AND** user `jan` qualifies for `public`
- **WHEN** `hasConditionalRulesBypassingMultitenancy()` evaluates
- **THEN** the `public` rule MUST read every row for that caller
- **AND** multi-tenancy filtering MUST be bypassed (user has unconditional access)

### Requirement: FLS MUST strip restricted fields from API responses and export outputs
When `PropertyRbacHandler::filterReadableProperties()` determines a user cannot read a property, that property MUST be completely omitted from REST API responses (not returned as `null` or redacted). In exports, `ExportService` MUST exclude restricted columns from CSV/XLSX headers and row data. In GraphQL, restricted fields MUST resolve to `null` with a partial error.

#### Scenario: REST API response omits restricted field entirely
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` cannot read property `bsn`
- **WHEN** `RenderObject` calls `PropertyRbacHandler::filterReadableProperties()`
- **THEN** the response JSON for each object MUST NOT contain the key `bsn`
- **AND** the field MUST NOT appear as `"bsn": null` — it MUST be absent from the JSON object entirely

#### Scenario: Export excludes restricted columns
@e2e exclude an export column filter in ExportService with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` cannot read property `bsn`
- **WHEN** `ExportService` generates CSV headers for schema `inwoners`
- **THEN** `PropertyRbacHandler::canReadProperty()` MUST be called for each property
- **AND** `bsn` MUST be excluded from the CSV header row
- **AND** `bsn` values MUST NOT appear in any data row

#### Scenario: Conditional FLS with organisation matching
- **GIVEN** property `interneAantekening` has authorization: `{ "read": [{ "group": "public", "match": { "_organisation": "$organisation" } }] }`
- **AND** user `jan` has active organisation `org-1`
- **AND** object `obj-1` belongs to `org-1`, object `obj-2` belongs to `org-2`
- **WHEN** `jan` reads both objects
- **THEN** `ConditionMatcher::objectMatchesConditions()` MUST check `_organisation === 'org-1'`
- **AND** `interneAantekening` MUST be visible on `obj-1` but stripped from `obj-2`
- @e2e exclude {a read rule with no screen of its own; asserted by phpunit:Service\PropertyRbacHandlerOrganisationConditionTest::testTheNoteIsVisibleOnTheOwnOrganisationsObjectAndStrippedFromTheOther (a real ConditionMatcher resolves $organisation to org-1; the note stays on obj-1 and is stripped from obj-2)}

### Requirement: FLS on create operations MUST skip organisation matching for conditional rules
When a new object is being created, there is no existing object data to evaluate conditional match rules against. `ConditionMatcher::filterOrganisationMatchForCreate()` MUST remove organisation-based conditions from the match criteria during create operations, so that users can set protected fields on new objects they are creating within their own organisation.

#### Scenario: Create operation skips organisation match
@e2e exclude a create-time condition filter (ConditionMatcher::filterOrganisationMatchForCreate) with no screen of its own; asserted by PHPUnit
- **GIVEN** property `interneAantekening` has authorization: `{ "update": [{ "group": "public", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** user `jan` creates a new object with `{ "interneAantekening": "initial note" }`
- **THEN** `PropertyRbacHandler::canUpdateProperty()` MUST call `ConditionMatcher::filterOrganisationMatchForCreate()`
- **AND** the `_organisation` condition MUST be removed from the match criteria
- **AND** if no remaining conditions exist, access MUST be granted
- **AND** the create MUST succeed

#### Scenario: Create operation preserves non-organisation match conditions
@e2e exclude a create-time condition filter (ConditionMatcher::filterOrganisationMatchForCreate) with no screen of its own; asserted by PHPUnit
- **GIVEN** property `vertrouwelijk` has authorization: `{ "update": [{ "group": "managers", "match": { "_organisation": "$organisation", "priority": { "$gte": 5 } } }] }`
- **WHEN** a new object is created
- **THEN** `filterOrganisationMatchForCreate()` MUST remove `_organisation` but keep `priority`
- **AND** since there is no existing object data, the `priority` condition MUST be evaluated against empty data
- **AND** access evaluation MUST proceed with remaining conditions

### Requirement: Security rules MUST be auditable for compliance
All access decisions based on RLS and FLS SHOULD be loggable for compliance monitoring. Security-relevant events (denials, field stripping) MUST be logged at debug level via `LoggerInterface` for troubleshooting, and SHOULD be integrable with Nextcloud's audit log (`OCP\Log\ILogFactory`) for production compliance.

#### Scenario: Log RLS denial at debug level
@e2e exclude a server log line with no screen of its own; asserted by PHPUnit
- **GIVEN** `MagicRbacHandler::applyRbacFilters()` adds denial conditions (no matching rules)
- **THEN** a debug log MUST record: `[MagicRbacHandler] No access conditions met, denying all` with context including `userId`, `action`, file, and line number

#### Scenario: Log FLS field stripping at debug level
@e2e exclude a server log line with no screen of its own; asserted by PHPUnit
- **GIVEN** `PropertyRbacHandler::filterReadableProperties()` removes property `bsn` from a response
- **THEN** a debug log MUST record: `[PropertyRbacHandler] Filtered unreadable property` with context including `property: "bsn"`, file, and line number

#### Scenario: Log invalid authorization rule format
@e2e exclude a server log line with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema contains a malformed authorization rule (not string and not array with `group`)
- **WHEN** `MagicRbacHandler::processAuthorizationRule()` encounters it
- **THEN** a warning log MUST record: `[MagicRbacHandler] Invalid authorization rule format` with the rule content

#### Scenario: Log unknown operator in match conditions
@e2e exclude a server log line with no screen of its own; asserted by PHPUnit
- **GIVEN** a match condition uses an unsupported operator (e.g., `$regex`)
- **WHEN** `MagicRbacHandler::buildSingleOperatorCondition()` encounters it
- **THEN** a warning log MUST record: `[MagicRbacHandler] Unknown operator` with the operator name
- **AND** `OperatorEvaluator::applySingleOperator()` MUST log `[OperatorEvaluator] Unknown operator` and return `true` (fail-open for unknown operators to avoid false denials)

### Requirement: Schema property authorization configuration MUST be inspectable via Schema entity methods
The `Schema` entity MUST provide methods to check whether any property has authorization rules (`hasPropertyAuthorization()`), to retrieve authorization rules for a specific property (`getPropertyAuthorization(string $propertyName)`), and to list all properties with authorization rules (`getPropertiesWithAuthorization()`). These methods serve as the contract between the Schema entity and `PropertyRbacHandler`.

#### Scenario: Schema with property authorization is detected
@e2e exclude a Schema entity method with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `inwoners` has property `bsn` with `authorization: { "read": ["bsn-geautoriseerd"] }`
- **WHEN** `Schema::hasPropertyAuthorization()` is called
- **THEN** it MUST iterate the `properties` array and return `true` when any property has a non-empty `authorization` key

#### Scenario: Schema without property authorization skips FLS processing
@e2e exclude a Schema entity method with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `tags` has no properties with `authorization` blocks
- **WHEN** `PropertyRbacHandler::filterReadableProperties()` is called
- **THEN** `Schema::hasPropertyAuthorization()` MUST return `false`
- **AND** the object MUST be returned unmodified without iterating individual properties

#### Scenario: Retrieve all properties with authorization for batch checking
@e2e exclude a Schema entity method with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `dossiers` has 3 properties with authorization out of 15 total properties
- **WHEN** `Schema::getPropertiesWithAuthorization()` is called
- **THEN** it MUST return an associative array with exactly 3 entries: `propertyName => authorizationConfig`
- **AND** `PropertyRbacHandler::filterReadableProperties()` and `getUnauthorizedProperties()` MUST only iterate these 3 properties, not all 15

### Requirement: CamelCase property names MUST be correctly mapped to snake_case column names in SQL conditions
`MagicRbacHandler::propertyToColumnName()` MUST convert camelCase property names from authorization rules to snake_case column names used in the dynamic MagicMapper tables. This ensures that match conditions reference the correct database columns.

#### Scenario: CamelCase to snake_case conversion
@e2e exclude a camelCase-to-column mapping in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "assignedTo": "$userId" }`
- **WHEN** `MagicRbacHandler::propertyToColumnName('assignedTo')` is called
- **THEN** it MUST return `assigned_to`
- **AND** the SQL condition MUST reference `t.assigned_to`, not `t.assignedTo`

#### Scenario: Already snake_case property name passes through
@e2e exclude a camelCase-to-column mapping in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "status": "open" }`
- **WHEN** `propertyToColumnName('status')` is called
- **THEN** it MUST return `status` unchanged

#### Scenario: Underscore-prefixed system property
@e2e exclude a camelCase-to-column mapping in MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** match condition `{ "_organisation": "$organisation" }`
- **WHEN** `propertyToColumnName('_organisation')` is called
- **THEN** it MUST return `_organisation` unchanged (no camelCase conversion needed)

### Requirement: ConditionMatcher MUST support @self property lookup for system fields
When evaluating property-level authorization match conditions, `ConditionMatcher::getObjectValue()` MUST check both the `@self` sub-object and the direct property for underscore-prefixed properties, `@self` first. This allows conditions to reference system fields like `_organisation` which may be stored under `@self.organisation` in the rendered object format.

#### Scenario: Direct property lookup
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** object data `{ "status": "open", "_organisation": "org-1" }`
- **AND** match condition references `_organisation`
- **WHEN** `ConditionMatcher::getObjectValue($object, '_organisation')` is called
- **THEN** it MUST return `org-1` from the direct property

#### Scenario: Fallback to @self for underscore-prefixed properties
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** object data `{ "status": "open", "@self": { "organisation": "org-1" } }` (no direct `_organisation` key)
- **AND** match condition references `_organisation`
- **WHEN** `ConditionMatcher::getObjectValue($object, '_organisation')` is called
- **THEN** it MUST strip the underscore prefix, check `@self.organisation`, and return `org-1`

#### Scenario: @self answers before a body key of the same name
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** object data `{ "_organisation": "org-2", "@self": { "organisation": "org-1" } }`
- **AND** match condition references `_organisation`
- **WHEN** `ConditionMatcher::getObjectValue($object, '_organisation')` is called
- **THEN** it MUST return `org-1` from `@self`, because the system sets `@self` and the writer of the data sets the body
- **AND** a permission check MUST build `@self.organisation` from the record's own organisation, never from an `@self` block inside the record's data
- **AND** the incoming data of a create check MUST NOT carry underscore-prefixed keys into the match

#### Scenario: A rule on record metadata reads the record
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** a record owned by `bob` in `org-b` whose data carries `{ "_owner": "alice", "@self": { "owner": "alice", "organisation": "org-a" } }`
- **AND** a rule matching `_owner`, `_organisation`, `_schema` or `_register`
- **WHEN** a permission check, the grants report, a related-object or global-search filter, or a property read rule evaluates it
- **THEN** `@self` MUST hold the record's own metadata and replace any `@self` block in the data
- **AND** body keys named after a metadata field (`_owner`, `_organisation`, ...) MUST NOT reach the match, also when the record's own field is empty
- **AND** a conditional deny on `{ "_owner": "$userId" }` MUST refuse the record's owner

#### Scenario: Every property rule caller asks the record
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** a property with an `update` or `read` rule matching `_organisation`, on an `org-b` record whose stored data carries `{ "_organisation": "org-a", "@self": { "organisation": "org-a" } }`
- **WHEN** the save path decides whether an omitted property is carried forward (single save and bulk row), or the GraphQL update check, the GraphQL read filter, the list render of a record, a merge, a conflict report, an object's history or an access link evaluates the rule
- **THEN** the rule MUST read the stored record's own metadata, and a request's `@self` MUST NOT count
- **AND** a value carried forward MUST still come from the stored data

#### Scenario: Published is not record metadata
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a rule matching `_published`, and an object that carries its record's `@self` and a body key `_published`
- **WHEN** the rule is evaluated
- **THEN** the body key MUST NOT answer it: published is no longer record metadata (see `deprecate-published-metadata`), so the condition can never match, which is an error: saving it is refused and a stored one fails closed (a deny denies, an allow grants nothing; see the next requirement)
- **AND** any underscore-prefixed condition on an object that carries `@self` MUST be answered from `@self` alone; only an object without any `@self` falls back to its body
- **AND** a field `@self` holds as empty MUST answer null, which is told apart from a key that names no record metadata at all
- **AND** `_uuid` MUST read the record's uuid, which `@self` carries as `id`
- **AND** `_expires` MUST read the record's `expires`, which the match envelope carries and the rendered `@self` does not

#### Scenario: Non-underscore property does not check @self
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** object data `{ "status": "open" }`
- **AND** match condition references `status`
- **WHEN** `ConditionMatcher::getObjectValue($object, 'status')` is called
- **THEN** it MUST return `open` from the direct property
- **AND** it MUST NOT check `@self` (only underscore-prefixed properties fall back to `@self`)

### Requirement: A condition on metadata no record carries MUST be refused at save and fail closed when stored
A `match` key that starts with `_` or `@self.` names record metadata. The metadata a record carries is the set of fields of its match envelope (`ObjectEntity::getMatchEnvelope()`), read from the entity rather than from a hand-kept list; `_uuid` and `@self.uuid` name the field the envelope carries as `id`. A condition on any other such key (`_published`, `@self.published`, a typo) can never match a record. A save that ADDS or CHANGES such a condition in a schema's grant or deny rules, a property's rules or a register's rules MUST be refused with a message that names the key, the action, the principal and the schema, property or register. A save that keeps a stored condition unchanged, edits around it or removes it MUST NOT be refused for it, so that access revocation and link writes keep working on a schema or register that already holds one. A stored rule MUST fail closed when evaluated: a deny on it denies, an allow on it grants nothing, on the single-object path, the relation path and the list query alike. Each schema and key MUST be logged once per request. `occ openregister:rbac:unknown-metadata-conditions` MUST list the stored schemas and registers that carry such a condition, without changing them, and MUST say that rules in an object's own `_authorization` are not scanned.

#### Scenario: A schema rule on `_published` is refused at save
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `read` rule for group `public` matches `{ "_published": { "$lte": "$now" } }`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with a message naming `_published`, the `read` rule, group `public` and the schema
- **AND** the same holds for a deny entry, for a property's rule, and for a register's rule
- **AND** a rule matching `_organisation`, `_owner` or another `@self` field MUST save

#### Scenario: A `@self.` key follows the same rule
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a rule matching `@self.published`, and a rule matching `@self.owner`
- **WHEN** they are saved or evaluated
- **THEN** `@self.published` MUST be refused at save and fail closed when stored, like `_published`
- **AND** `@self.owner` MUST read the record's owner: `{ "@self.owner": null }` is not met on a record with an owner, and a deny on `{ "@self.owner": "bob" }` fires on bob's record
- **AND** on the list query it MUST name the same column as `_owner`
- **AND** a body key named `@self.owner` MUST NOT answer it, on an object with or without `@self`

#### Scenario: A field missing from a partial `@self` is not read from the body
@e2e exclude a ConditionMatcher value lookup with no screen of its own; asserted by PHPUnit
- **GIVEN** an object whose `@self` holds only `organisation`, and a body key `_owner`
- **WHEN** a rule matching `_owner` is evaluated
- **THEN** it MUST read null, not the body key

#### Scenario: A save over a stored rule is only refused for what it adds or changes
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored schema or register with a rule on `_published`
- **WHEN** a save keeps that condition unchanged, changes another condition of the rule, changes another rule, or removes the rule
- **THEN** the save MUST NOT be refused for it
- **AND** a save that changes the condition's value, moves it to another action, principal or property, or adds another such condition MUST be refused, naming only what is new

#### Scenario: A stored deny on unknown metadata denies
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored schema whose `deny.update` entry for group `editors` matches `_published`
- **WHEN** a member of `editors` updates a record, through the single-object check or the relation path
- **THEN** the update MUST be denied
- **AND** the list query for that caller MUST return no rows
- **AND** the refusal MUST be logged once with the schema id and the key

#### Scenario: A stored allow on unknown metadata grants nothing
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored rule for group `editors` matching `{ "_published": null }` or `{ "_published": { "$exists": false } }`
- **WHEN** it is evaluated against a record, on the single-object path or as a list predicate
- **THEN** it MUST NOT grant, although the record has no such value
- **AND** the list predicate MUST NOT reference a `_published` column

#### Scenario: Stored rules are reported, not rewritten
@e2e exclude an occ command (openregister:rbac:unknown-metadata-conditions) with no screen of its own; asserted by PHPUnit
- **GIVEN** stored schemas and registers, some with a condition on unknown metadata
- **WHEN** an administrator runs `occ openregister:rbac:unknown-metadata-conditions`
- **THEN** it MUST print one line per such condition, naming the schema or register, the rule and the key, and exit 1
- **AND** it MUST NOT change any schema or register
- **AND** on an instance without such conditions it MUST say so and exit 0
- **AND** it MUST read every schema and register past RBAC and the organisation filter
- **AND** it MUST say that rules in an object's own `_authorization` are not scanned

### Requirement: writeOnly properties MUST never be returned on any read
A property declared `writeOnly: true` MUST be stripped from every read response for every caller, including admin, while remaining writable. This is the field-level read mechanism for secrets and tokens (standard JSON Schema / OpenAPI keyword) and is fully backward compatible: a property without `writeOnly` is returned exactly as before. It closes openregister#380 at the platform level so ADR-063 MCP tools inherit the redaction without per-dialect field projection.

#### Scenario: writeOnly property stripped from single get for admin and non-admin
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **AND** object `cred-1` has `apiToken: "s3cr3t"` and `name: "prod"`
- **WHEN** admin reads `cred-1` via the object read path
- **THEN** the rendered response MUST contain `name` but MUST NOT contain `apiToken`
- **WHEN** a non-admin reads `cred-1`
- **THEN** the rendered response MUST NOT contain `apiToken`

#### Scenario: writeOnly property stripped from list responses
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** any user lists `credential` objects
- **THEN** no object in the list response MUST contain `apiToken`

#### Scenario: writeOnly property remains stored and writable
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** a user writes `apiToken: "new-secret"` to `cred-1`
- **THEN** the value MUST be persisted on the stored object
- **AND** a subsequent read MUST still omit `apiToken` from the response

### Requirement: Read-time field stripping MUST be fail-safe against caller field re-widening
Property-level read stripping (both `writeOnly` and property `authorization.read`) MUST be applied server-side after any caller-supplied `fields`, `extend`, or `unset` selection, so a caller can never re-surface a stripped property by naming it. Stripping MUST apply to single get, list, and nested/related object expansion, all of which flow through the single render choke point.

#### Scenario: fields query cannot re-surface a stripped property
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** a caller reads `cred-1` with `fields=apiToken`
- **THEN** the response MUST NOT contain `apiToken`

#### Scenario: Stripping applies to nested expanded objects
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** object `case-1` expands a related `credential` object via `_extend`
- **AND** the `credential` schema has a `writeOnly` property `apiToken`
- **WHEN** `case-1` is read with the relation expanded
- **THEN** the expanded `credential` MUST NOT contain `apiToken`

### Requirement: Property authorization stripping MUST bypass for trusted internal reads
Property `authorization.read` (group-based) stripping MUST be bypassed when the render is invoked with `_rbac === false` or while `SystemOperationContext::isActive()` is true, mirroring `PermissionHandler::hasPermission()`. This guarantees the application's own service and repair-step reads receive the full object.

This bypass MUST NOT extend to `writeOnly` (see the requirement below): `_rbac === false` is not a secret-bearing trust boundary, because an admin HTTP read renders with `_rbac: false`. Internal code that needs a raw `writeOnly` value MUST read with `_render: false` (or take `ObjectEntity::getObject()` off the mapper), which never enters the render path at all.

#### Scenario: Internal render with _rbac false returns group-restricted properties
@e2e exclude a trusted internal render path (_rbac false, system context or _render false) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has property `internalNote` with `authorization.read` restricted to group `staff`
- **WHEN** an internal caller renders `case-1` with `_rbac: false`
- **THEN** the rendered object MUST contain `internalNote`

#### Scenario: System operation context returns group-restricted properties
@e2e exclude a trusted internal render path (_rbac false, system context or _render false) with no screen of its own; asserted by PHPUnit
- **GIVEN** `SystemOperationContext::isActive()` is true
- **AND** schema `case` has a group-restricted property `internalNote`
- **WHEN** `case-1` is rendered
- **THEN** the rendered object MUST contain `internalNote`

### Requirement: writeOnly stripping MUST NOT be bypassed by _rbac or system context
`writeOnly` stripping is a hard render-boundary rule: it MUST apply on every read regardless of `_rbac`, `SystemOperationContext`, or admin status. An admin HTTP read renders with `_rbac: false`, so gating `writeOnly` on `_rbac` returns plaintext secrets to admin-context reads (openregister#389). The only supported way for internal code to obtain a `writeOnly` value is to not render: `ObjectService::find(_render: false)` returns the raw entity before `renderEntity()` is reached, which is how the credential migration and `CallService` re-resolve secrets.

This rule binds BOTH read paths, which are separate code paths that MUST agree:
1. the single-object path (`RenderObject::renderEntity()`), and
2. the list/search cheap path (`RenderObject::redactWriteOnlyFromRows()`), which lists take when no `_extend`/`_fields`/`_filter`/`_unset` is requested and which therefore never enters `renderEntity()` at all.

Applying the rule to only one of them is a live disclosure, not a partial fix: `ObjectsController` derives `_rbac` as `($isAdmin === false)`, so an ADMIN list/search read arrives on path 2 with `_rbac: false`. Gating the strip there returned every `writeOnly` secret in cleartext for admin list reads even while path 1 was correctly hardened (openregister#460 — the list half of openregister#389). `_rbac: false` on an HTTP read means "this caller bypasses WHICH OBJECTS it may see"; it never means "this caller may see secrets". Conflating those two is the defect both issues describe.

Both paths MUST decide via the same schema-level predicate (top-level `writeOnly` OR a declared `x-openregister-writeonly-paths` entry) and strip via the same choke point, so a rule added to one is enforced by the other. The `@self.relations` mirror (openregister#429) MUST be stripped on the same boundary on both paths.

#### Scenario: writeOnly is stripped even when _rbac is false
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** a caller renders `cred-1` with `_rbac: false`
- **THEN** the rendered object MUST NOT contain `apiToken`
- **AND** `@self.relations` MUST NOT contain `apiToken`

#### Scenario: An admin list read does not return writeOnly secrets
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **AND** the caller is an admin, so the controller derives `_rbac: false`
- **WHEN** the admin lists `credential` objects on the cheap path (no `_extend`/`_fields`/`_filter`/`_unset`)
- **THEN** no row in the response MUST contain `apiToken`
- **AND** no row's `@self.relations` MUST contain `apiToken`

#### Scenario: An admin list read does not return a nested writeOnly path
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `source` declares `x-openregister-writeonly-paths: ["configuration.authentication.client_secret"]`
- **AND** the caller is an admin, so the controller derives `_rbac: false`
- **WHEN** the admin lists `source` objects on the cheap path
- **THEN** no row MUST contain `configuration.authentication.client_secret`
- **AND** each row MUST still contain the non-secret siblings under `configuration`

#### Scenario: A system-context list read does not return writeOnly secrets
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** `SystemOperationContext::isActive()` is true
- **AND** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** `credential` objects are listed on the cheap path
- **THEN** no row in the result MUST contain `apiToken`

#### Scenario: _render false returns the raw value for the engine
@e2e exclude a trusted internal render path (_rbac false, system context or _render false) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** an internal caller reads `cred-1` with `_render: false`
- **THEN** the returned entity's `getObject()` MUST contain `apiToken`

### Requirement: Nested writeOnly paths MUST never be returned on any read
A secret nested inside an untyped `object` property cannot be declared with `writeOnly: true`, because JSON Schema keywords attach only to properties the schema declares — and marking the whole parent object `writeOnly` would break the editors that legitimately read the rest of it back. Schemas MUST therefore be able to declare individual nested dot-paths as write-only via the schema-level annotation `x-openregister-writeonly-paths`, a list of dot-separated paths rooted at a declared property (e.g. `configuration.authentication.client_secret`).

A declared path MUST be stripped from the value at that location AND its entire sub-tree, on the same hard render boundary as top-level `writeOnly`: unconditionally, for every caller including admin, on single get, list (including the cheap path), and nested expansion, after any caller-supplied `fields`/`extend`/`unset` selection, and from the `@self.relations` search-index mirror — which `SaveObject::scanForRelations()` populates with flattened literal dot-path keys, so a nested secret is mirrored there under its full path. `_render: false` remains the internal bypass.

This closes openconnector#235 (`source.configuration.authentication.*`) and the openconnector#147 residual (`rule.configuration.authentication.keys`) at the platform level. It is strictly opt-in: a schema without the annotation is unaffected.

#### Scenario: A declared nested path is stripped for admin
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `source` declares `x-openregister-writeonly-paths: ["configuration.authentication.client_secret"]`
- **AND** object `src-1` has `configuration.authentication.client_secret: "s3cr3t"` and `configuration.endpoint: "https://api.example.gov"`
- **WHEN** an admin reads `src-1`
- **THEN** the response MUST NOT contain `configuration.authentication.client_secret`
- **AND** the response MUST still contain `configuration.endpoint`

#### Scenario: A declared path strips its whole sub-tree
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `rule` declares `x-openregister-writeonly-paths: ["configuration.authentication.keys"]`
- **AND** `configuration.authentication.keys` is a map whose leaf keys are caller-supplied apiKeys
- **WHEN** any user reads the rule
- **THEN** the response MUST NOT contain `keys` nor any entry beneath it

#### Scenario: The relations mirror does not leak a nested path
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** `@self.relations` holds the flattened key `configuration.authentication.client_secret`
- **WHEN** the object is rendered
- **THEN** `@self.relations` MUST NOT contain that key nor any key prefixed by a declared path

#### Scenario: A caller cannot re-widen a nested path via fields
@e2e exclude an API response filter (writeOnly value omitted from the rendered object) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `source` declares a nested write-only path under `configuration`
- **WHEN** a caller reads with `fields=configuration`
- **THEN** the returned `configuration` MUST NOT contain the declared path

#### Scenario: An invalid path declaration fails loudly at save
@e2e exclude a schema-save validation of x-openregister-writeonly-paths with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `x-openregister-writeonly-paths` contains a malformed path or one rooted at an undeclared property
- **WHEN** the schema is saved
- **THEN** the save MUST fail with an error naming the offending path
- **AND** the annotation MUST NOT be silently dropped, because a dropped write-only declaration would persist a schema whose secrets are unprotected while appearing annotated

### Requirement: An omitted writeOnly value MUST be preserved on save
The read-side strip has a mandatory save-side counterpart. `writeOnly`'s semantic — "a client may SEND this, the server never returns it" — tacitly assumes the client re-sends the value on update. **A client that was never given the value cannot re-send it.** Since object update is PUT-semantic (a schema property absent from the payload is nulled so the mapper issues an explicit `SET column=NULL`), the natural round-trip destroys the secret: GET returns the object with the secret stripped (correct), the client edits one field and PUTs the body back without the secret it never saw, and the save nulls it. A read boundary that is airtight while the write boundary silently deletes is not a partial implementation of `writeOnly`; it is data destruction (openregister#463, observed live in openconnector#245, and the blocker on openconnector#147).

Therefore, when persisting an update to an EXISTING object: for each top-level `writeOnly: true` property AND each declared `x-openregister-writeonly-paths` dot-path, if the incoming payload OMITS that location, the stored value MUST be carried forward instead of nulled. Creates have no stored value and are a no-op. The rule is opt-in and fail-safe: a schema declaring neither is unaffected.

Both declaration surfaces MUST be honoured by the same rule, and the set of locations preserved on save MUST be the same set stripped on read — a value the server refuses to return but does not protect on write is the exact defect above.

**Absent and explicit `null` MUST NOT be treated alike.** Only an ABSENT location is preserved; a location present with an explicit `null` clears the stored value. Conflating them would make clearing a secret impossible — settable and rotatable but never removable, leaving a decommissioned credential permanently undeletable. Absent is the accidental case (the client was never shown the value); explicit null is an act a client can only perform deliberately. This also keeps PUT consistent with PATCH, which already merges the payload over the stored object: an omitted key is backfilled from storage, an explicit null overwrites. Both verbs therefore agree — **omit to keep, send null to clear.**

The preserved value MUST be read from the RAW stored object (`ObjectEntity::getObject()`, or a `_render: false` read). `_rbac: false` is NOT sufficient: the writeOnly strip is schema-gated and deliberately ignores `_rbac`, so an `_rbac: false` read still returns the object with the secret already stripped and the preserve would silently no-op.

#### Scenario: An omitted writeOnly property keeps its stored value
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **AND** object `cred-1` has `apiToken: "s3cr3t"` and `name: "prod"`
- **WHEN** a client updates `cred-1` with a payload containing only `name: "prod-renamed"`
- **THEN** the stored `apiToken` MUST still be `"s3cr3t"`
- **AND** the stored `name` MUST be `"prod-renamed"`

#### Scenario: The rendered body fed back as an update payload does not destroy the secret
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `source` declares `x-openregister-writeonly-paths: ["configuration.authentication.client_secret"]`
- **AND** a client GETs `src-1`, receiving a body with the secret stripped
- **WHEN** the client edits an unrelated field and PUTs that same body back
- **THEN** the stored `configuration.authentication.client_secret` MUST be unchanged
- **AND** the edited field MUST be persisted

#### Scenario: An omitted nested path is preserved without clobbering sibling edits
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `source` declares `configuration.authentication.client_secret` write-only
- **AND** `src-1` has `configuration.endpoint: "https://old.example.gov"` and `configuration.authentication: {username: "svc", client_secret: "s3cr3t"}`
- **WHEN** a client updates with `configuration.endpoint: "https://new.example.gov"` and `configuration.authentication: {username: "new-user"}`
- **THEN** the stored `client_secret` MUST still be `"s3cr3t"`
- **AND** `configuration.endpoint` MUST be `"https://new.example.gov"`
- **AND** `configuration.authentication.username` MUST be `"new-user"`
- **BECAUSE** the preserved leaf is merged back into the incoming sub-tree, never restored as a whole parent object

#### Scenario: A new writeOnly value still overwrites
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true` and `cred-1` has `apiToken: "old-secret"`
- **WHEN** an operator updates `cred-1` with `apiToken: "rotated-secret"`
- **THEN** the stored value MUST be `"rotated-secret"`
- **BECAUSE** a preserve rule that is too eager makes secrets unsettable

#### Scenario: An explicit null clears the secret
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true` and `cred-1` has `apiToken: "s3cr3t"`
- **WHEN** a client updates `cred-1` with `apiToken: null` explicitly present in the payload
- **THEN** the stored `apiToken` MUST be null

#### Scenario: An ordinary omitted property is still nulled
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has a non-write-only property `name`
- **WHEN** a client updates `cred-1` with a payload omitting `name`
- **THEN** the stored `name` MUST be null
- **BECAUSE** the preserve rule is scoped to write-only locations and MUST NOT turn PUT into PATCH for ordinary fields

#### Scenario: A create has nothing to preserve
@e2e exclude an update-payload storage rule (omitted writeOnly value kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `credential` has property `apiToken` with `writeOnly: true`
- **WHEN** a client creates a new object without `apiToken`
- **THEN** the save MUST succeed and MUST NOT invent an `apiToken` key

### Requirement: Field rules by state are enforced on save and published on read

On save the system SHALL refuse with 422 an empty field the object's
resulting state requires for the user, and a changed field that state makes
read only; a hidden field SHALL be stripped on read and refused on write
through the property RBAC path. Every object read SHALL carry
`@self.fieldRules` with the effective `hidden`, `readOnly` and `required`
lists for the current user and state.

#### Scenario: closing without an outcome is refused

- **GIVEN** a lifecycle whose state `closed` requires `outcome` and an open object without one
- **WHEN** a user transitions it to `closed`
- **THEN** the response is 422 naming `outcome` and the object stays `open`

#### Scenario: a closed object's decision is read only for handlers

- **GIVEN** state `closed` marks `decision` read only for group `handlers` and a handler
- **WHEN** the handler changes `decision` on a closed object
- **THEN** the response is 422 naming `decision`, and `@self.fieldRules.readOnly` on the read contains `decision`
- @e2e exclude {readOnly refusal asserted in tests/Unit/Listener/StateFieldRuleListenerTest.php::testAClosedObjectsDecisionIsReadOnlyForHandlers, the published hint in tests/Unit/Service/Lifecycle/StateFieldRuleResolverTest.php::testAGroupScopedRuleAppliesToAMember}

#### Scenario: a hidden field is absent for the role and present for another

- **GIVEN** state `intake` hides `internalNote` for group `frontdesk`
- **WHEN** a front desk user and a handler read the same object
- **THEN** the front desk user's response lacks `internalNote` and the handler's holds it
- @e2e exclude the read payload per role, no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\PropertyRbacHandlerStateRulesTest::testAHiddenFieldIsAbsentForItsGroup and phpunit:OCA\OpenRegister\Tests\Unit\Service\PropertyRbacHandlerStateRulesTest::testTheSameFieldIsPresentForAnotherGroup

### Requirement: A field rule may be conditional on the object's own data

A `hidden`, `readOnly` or `required` entry MAY carry a condition over the
object's data. The condition operand MAY be any property the schema
declares, including one declared through an extending form, and not only
the lifecycle field or a built-in scalar. The rule SHALL apply only when
its condition holds, and `@self.fieldRules` SHALL report the rules that
apply to this object as it stands, not the rules that could apply.

#### Scenario: a field becomes required because of a value

- **GIVEN** state `open` requiring `motivering` when `bedrag` is above 50000
- **WHEN** an object with `bedrag` of 60000 is saved without `motivering`
- **THEN** the save fails with 422 naming `motivering`

#### Scenario: the same field is not required below the threshold

- **GIVEN** the same rule
- **WHEN** an object with `bedrag` of 400 is saved without `motivering`
- **THEN** the save succeeds
- **AND** `@self.fieldRules.required` does not contain `motivering`
- @e2e exclude a save-time rule the server resolves, with no screen of its own; asserted by phpunit:Service\Lifecycle\StateFieldRuleResolverTest::testTheSameFieldIsNotRequiredBelowTheThreshold (with `bedrag` 400 in state `open` the resolved rules require nothing, and the published `required` list leaves out `motivering`)

#### Scenario: a condition reads a property an extending form declared

- **GIVEN** a rule whose condition reads a property authored through an extending form
- **WHEN** the object is saved
- **THEN** the condition is evaluated against that property's value
- @e2e exclude a save-time rule the server resolves, with no screen of its own; asserted by phpunit:Service\Lifecycle\StateFieldRuleResolverTest::testAConditionReadsAPropertyTheLifecycleDoesNotDeclare (a condition on `betaalwijze`, a property the lifecycle does not declare, makes `iban` read-only for `automatischeIncasso` and not for `overboeking`)

### Requirement: A rule's `match` key reaches SQL only as a known column of the table
On every list path, a `match` key MUST reach SQL only as a column resolved from the schema's declared properties, the fixed metadata columns or the schema's linked-type columns, quoted as the platform's identifier. Any other key MUST compile to the fail-closed predicate `1 = 0` for an allow, on the raw SQL path, the QueryBuilder path and the cross-organisation branch, and MUST empty the list for a conditional deny, whose negation would otherwise admit every row. A save that ADDS or CHANGES a condition on a malformed key, or on a key a schema does not declare, MUST be refused with a message that names the key, the rule and the schema, property or register. A register's rule can name any of its schemas' properties, so a register save judges only the key's form. A save that keeps a stored condition, edits around it, removes it, or drops a property a stored rule names MUST NOT be refused for it. `occ openregister:rbac:unknown-metadata-conditions` MUST list stored rules with such keys, without changing them.


#### Scenario: A key that names no column admits no row
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored allow rule whose `match` key is malformed or names no property of the schema
- **WHEN** a non-admin lists objects
- **THEN** the rule MUST compile to `1 = 0`
- **AND** none of the key's text MUST appear in the query

#### Scenario: A conditional deny on such a key empties the list
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** a stored deny rule, in `enforcing` mode, whose `match` key names no column
- **WHEN** a caller the deny names lists objects
- **THEN** the list MUST be empty

#### Scenario: A known key compiles to its quoted column
@e2e exclude an SQL WHERE clause built by MagicRbacHandler with no screen of its own; asserted by PHPUnit
- **GIVEN** a rule on a declared property, a metadata key or a `@self.` key
- **WHEN** it compiles
- **THEN** the condition MUST be the one it was before, with the column quoted as an identifier

#### Scenario: A save is refused only for what it adds or changes
@e2e exclude a stored-rule metadata check (refused at schema save, fail closed at evaluation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with a stored condition on a key it does not declare
- **WHEN** a save keeps that condition, or drops a property a stored rule names
- **THEN** the save MUST succeed
- **WHEN** a save adds such a condition or changes its value
- **THEN** the save MUST be refused with a message naming the key and the rule

### Requirement: A property read rule holds on every route that returns its value

When a property read rule withholds a property from a caller, the system SHALL
NOT return that property's value to the caller through any copy of it: not in the
object body, not in `@self.relations`, not in the `@self` name, description,
summary or image the schema copies from it, and not as facet buckets, whether the
facet is discovered from `facetable` or requested explicitly with `_facets`.
Callers the rule admits SHALL see every copy as before.

#### Scenario: The relations mirror
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property `contactPerson` ruled `authorization.read: ["authenticated"]` whose uuid value is mirrored in `@self.relations`
- **WHEN** an anonymous caller reads the object, alone or in a list
- **THEN** neither the body nor `@self.relations` contains the value

#### Scenario: A metadata copy
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose `objectDescriptionField` is a property ruled `authenticated`
- **WHEN** an anonymous caller reads the object
- **THEN** `@self.description` does not carry the property's value

#### Scenario: An explicit facet
@e2e exclude an API facet request refused for an unreadable property with no screen of its own; asserted by PHPUnit

- **WHEN** an anonymous caller asks `_facets[contactPerson][type]=terms` on that schema
- **THEN** the response has no `contactPerson` facet and no query reads the column

#### Scenario: A caller the rule admits
@e2e exclude an API response filter (field omitted by PropertyRbacHandler) with no screen of its own; asserted by PHPUnit

- **WHEN** a signed-in caller reads the same object
- **THEN** `@self.relations` and `@self.description` carry the values

#### Scenario: A filter on the caller's own value
@e2e exclude an API filter on a rule-protected property (needs a non-admin user) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property `ownerUid` ruled `authorization.read: ["gamemasters", {"group": "larpers", "match": {"ownerUid": "$userId"}}]`
- **WHEN** player `anna` (in `larpers`, not in `gamemasters`) lists with the filter `ownerUid=anna`
- **THEN** the list answers with anna's rows, because every matching row shows her that value anyway
- **AND** `ownerUid=bob`, a list of values, an operator filter or `_order[ownerUid]` are still refused with 400
- **AND** a rule whose `match` also names another field admits no such filter

### Requirement: An update that omits a property the caller may not update keeps it

When an update payload omits a stored top-level property that carries property authorization and the caller may
not update it, the stored value SHALL be carried forward instead of being set to null. A caller who may update the
property SHALL keep PUT semantics.

#### Scenario: A PUT without the protected property keeps it
@e2e exclude an update-payload storage rule (omitted unwritable property kept) with no screen of its own; asserted by PHPUnit
- **GIVEN** a document with `restricted: true`, writable only by group `service`
- **WHEN** a member of `staff` PUTs the document without `restricted`
- **THEN** the stored document still has `restricted: true`

#### Scenario: The group that may update it still clears it by omission
@e2e exclude an update-payload storage rule (omitted unwritable property kept) with no screen of its own; asserted by PHPUnit
- **WHEN** a member of `service` PUTs the document without `restricted`
- **THEN** `restricted` is null

### Requirement: An anonymous caller reads no user ids in a record's envelope

A JSON answer to a caller without a session MUST NOT carry `@self.owner`,
`@self.authorization`, `@self.retention`, the linked items in `@self` (`mail`, `contacts`, `notes`,
`todos`, `calendar`, `talk`, `deck`), or the user id inside `@self.locked`, `@self.deleted`,
`@self.archived`, `@self.frozen`, `@self.register` and `@self.schema`. GraphQL's `_owner` MUST answer
null. Rules MUST keep reading the record through `ObjectEntity::getMatchEnvelope()`, so a condition
on `_owner` and the owner bypass decide as they did. A signed-in caller's answer MUST NOT change.

#### Scenario: an anonymous read of a public record

- **GIVEN** a record on a public-read schema, owned by a user
- **WHEN** an anonymous caller reads it through show, index, search or a federation share
- **THEN** the answer holds the record and its `@self.organisation`, and no user id
- @e2e exclude {asserted per read path through the real controllers in tests/Unit/Middleware/AnonymousEnvelopeReadPathsTest.php::testAnAnonymousAnswerCarriesNoUserId}

#### Scenario: an anonymous GraphQL query asks for the owner under an alias

- **GIVEN** a record owned by a user
- **WHEN** an anonymous caller queries `_owner` and `madeBy: _owner`
- **THEN** both answer null, and a property rule still reads the owner
- @e2e exclude {asserted on the real generated schema in tests/Unit/Middleware/AnonymousEnvelopeReadPathsTest.php::testAnAnonymousGraphQlAnswerCarriesNoOwner and ::testAnAnonymousRuleStillReadsTheOwner}

#### Scenario: a signed-in read is unchanged
@e2e exclude an API envelope for a signed-in read compared byte for byte with no screen of its own; asserted by PHPUnit

- **GIVEN** a signed-in caller
- **WHEN** they read the same record
- **THEN** the answer is byte-identical to the answer before this requirement

### Requirement: A relation type declares which properties of the far record it exposes (REQ-RTE-004)

A relation type MAY declare `exposes`, a list of properties of the far
schema. A link SHALL only ever show what the reader may read on the far
record. A reader without the read right on the far record SHALL NOT reach it
through the link, in their own organisation or another: the reference SHALL
stay an identifier, as for any record they cannot read. A reader who may read
the far record SHALL receive through the link exactly the declared properties
their own rules allow. Every other property SHALL read as withheld rather than
as absent or empty, and no metadata of the far record SHALL carry a withheld
value. `exposes` SHALL be validated at schema save against the far schema's
declared properties, and an unknown property SHALL be refused with HTTP 422
naming it.

#### Scenario: a Wmo case sees two fields of a Jeugdwet case
@e2e exclude an API read through a relation (_extend exposes/withheld) with no screen of its own; asserted by PHPUnit

- **GIVEN** a relation type from a Wmo case to a Jeugdwet case declaring `exposes: ["status", "startDate"]`
- **WHEN** a handler who may read the Jeugdwet case reads it through the relation
- **THEN** `status` and `startDate` are returned
- **AND** every other property reads as withheld

#### Scenario: a link does not carry a reader to a record they cannot read
@e2e exclude an API read through a relation (_extend exposes/withheld) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same relation type
- **WHEN** a handler without the read right on the Jeugdwet case, in any organisation, extends the relation
- **THEN** the reference stays the identifier of the Jeugdwet case
- **AND** no property of the Jeugdwet case is returned

#### Scenario: withheld is not empty
@e2e exclude an API read through a relation (_extend exposes/withheld) with no screen of its own; asserted by PHPUnit

- **GIVEN** a handler who may read the far record
- **WHEN** the response is inspected for a property outside the exposed set
- **THEN** it is marked withheld and no value is present

#### Scenario: the metadata of the far record carries no withheld value
@e2e exclude an API read through a relation (_extend exposes/withheld) with no screen of its own; asserted by PHPUnit

- **GIVEN** a far record whose `@self.name` is filled from a property outside the exposed set
- **WHEN** a handler reads it through the relation
- **THEN** `@self` says which record it is
- **AND** `@self.name` is not present

#### Scenario: an unknown property is refused at schema save
@e2e exclude a schema-save validation; no screen exists yet for a relation type's exposes list

- **GIVEN** a relation type exposing a property the far schema does not declare
- **WHEN** the schema is saved
- **THEN** the save fails with HTTP 422 naming the property

### Requirement: An exposure narrows a read and never widens one (REQ-RTE-005)

`exposes` is a display choice, not an access rule. The properties a reader
receives in the extended property SHALL be the intersection of the relation's
declared `exposes` and what that reader could see on the far record through
any other path. A relation SHALL NOT grant access to a property the reader is
otherwise refused. The render SHALL always narrow to the declared properties,
also for a reader who holds the read right on the far record. That reader
SHALL find the full far record, as a direct read shows it to them, in
`@self.objects`.

#### Scenario: a relation is not a back door
@e2e exclude an API read through a relation (_extend exposes/withheld) with no screen of its own; asserted by PHPUnit

- **GIVEN** a relation exposing a property that field-level security refuses to the reader's groups
- **WHEN** the reader reads the far record through the relation
- **THEN** that property reads as withheld

#### Scenario: a reader with the read right finds the full record in @self.objects

- **GIVEN** a reader who may read the far record directly
- **WHEN** the same record is read through the relation
- **THEN** the extended property shows the declared properties and marks the rest withheld
- **AND** `@self.objects` holds every property they could see directly
- @e2e exclude covered by tests/Unit/Service/Object/RenderObjectExtendReadCheckTest.php::testAReaderWithTheReadRightFindsTheFullTargetInSelfObjects (phpunit; the objects cache holds the target's full record for a reader who may read it)

### Requirement: A protected property can audit every reveal

A property `authorization` block MAY declare `audit: true`. Schema save
SHALL refuse it on a property without a `read` rule. When the value of such
a property is returned to a user, the system SHALL write one hash-chained
audit entry `property.revealed` per (user, object, property, request), also
on list reads, batched per request; a stripped property SHALL write
nothing. Trusted internal reads SHALL write one entry per run naming the
process.

#### Scenario: a handler's look at a BSN is on record

- **GIVEN** property `bsn` with `read: [{group: "bsn-geautoriseerd"}]` and `audit: true`, and a user in that group
- **WHEN** the user reads one object
- **THEN** the object's audit trail holds one `property.revealed` entry naming the user and `bsn`
- @e2e exclude an audit row with no screen of its own; asserted by phpunit:Service\PropertyRbacHandlerFilterGoldenTest::testFiltersGolden (case 'g1 open': reading an object whose audited property the user may read records one reveal naming the user, the object and the property), phpunit:Service\Rbac\RevealCollectorTest::testOneLookIsOneEntry (the entry's action is property.revealed) and phpunit:Service\Rbac\RevealFlusherTest::testEveryRevealBecomesOneSealedRow (each reveal is one trail row)

#### Scenario: a list reveals forty times
@e2e exclude a server-side batching of property.revealed audit writes on list reads with no screen of its own; asserted by PHPUnit

- **GIVEN** the same property and a list of forty objects
- **WHEN** the user lists them
- **THEN** forty entries are written in one batch

#### Scenario: a user outside the group leaves no trace

- **GIVEN** a user not in `bsn-geautoriseerd`
- **WHEN** the user reads the object
- **THEN** `bsn` is absent and no reveal entry is written
- @e2e exclude an audit rule with no screen of its own; asserted by phpunit:Service\PropertyRbacHandlerFilterGoldenTest::testFiltersGolden (case 'anonymous open': the audited property is absent from the read and no reveal is recorded)

#### Scenario: auditing a public field is refused
@e2e exclude a schema-save validation (422 for audit without a read rule) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property with `audit: true` and no `read` rule
- **WHEN** the schema is saved
- **THEN** the save fails with 422 naming the property

### Requirement: An explicit-reveal property is masked on every route until one object read asks to see it

A property whose authorization declares `"reveal": "explicit"` SHALL leave OpenRegister as its mask (five stars and
its last four characters; a value of eight characters or fewer, or a list or object value, as five stars only) on
every read route (object renders, lists, GraphQL, access links, MCP resources, exports, history and every audit-trail
route, including entries whose schema can no longer be read), for every reader including administrators. A single-object read naming the property in `_reveal` SHALL
answer the value of that object only, only when the reader may read the property, and SHALL record the reveal when
the property is audited. Filtering and sorting on the property SHALL be refused, and it SHALL take no part in
free-text search or facets. An aggregation (and a board grouped on a property) SHALL refuse to group on it, compute
over it or filter on it, also when the caller bypasses RBAC for a materialised aggregate. A write that sends the mask SHALL keep the stored value. A system operation and
explicitly trusted server code SHALL see the value.

#### Scenario: The BSN on a contact page
@e2e exclude no screen exists yet for revealing a masked property (the Tonen button lives on the dossiq contact page); asserted by PHPUnit

- **GIVEN** brpPerson.citizenServiceNumber with read rights for dossiq-sensitive, `audit: true`, `reveal: "explicit"`
- **WHEN** Pieter opens Sanne's contact page, or an administrator lists persons
- **THEN** the BSN reads "*****7609" and no reveal is recorded
- **WHEN** Pieter presses "Tonen", which reads `GET .../{id}?_reveal=citizenServiceNumber`
- **THEN** he receives the number and one `property.revealed` row is written

#### Scenario: An oracle
@e2e exclude an API filter/sort refusal (400) on an explicit-reveal property with no screen of its own; asserted by PHPUnit

- **WHEN** a reader asks `?citizenServiceNumber=123457609` or `_order[citizenServiceNumber]=asc`
- **THEN** the request is refused with 400

### Requirement: Field access is edited in the property editor

The property editor SHALL offer a table of groups with a Read and a Change switch per
group that writes the property's `authorization` block in the shape
`PropertyRbacHandler` reads. An empty table MUST leave the property without an
`authorization` block. A rule that carries a `match` condition MUST be shown read-only
and MUST NOT be changed by the editor.

#### Scenario: An HR administrator hides the salary field

- **GIVEN** a functional administrator editing the property `salaris` of the schema `medewerker`
- **WHEN** they tick Read and Change for the group `hr` only and save
- **THEN** the schema's `salaris` property carries `authorization.read` and `authorization.update` naming `hr`
- **AND** a user outside `hr` opening a medewerker in the object detail page does not see `salaris`
- @e2e tests/e2e/field-access-editor.spec.ts

#### Scenario: A rule with a condition is not overwritten

- **GIVEN** a property whose `authorization.read` carries a `match` on `_organisation`
- **WHEN** an administrator opens the property editor
- **THEN** the rule is shown read-only with a note that it is edited as JSON
- **AND** saving the property keeps the rule unchanged

### Requirement: The editor warns about a required field a creator cannot fill

The editor SHALL warn when a property is required and a group that may create objects
may not change it.

#### Scenario: A required field locked for the intake group

- **GIVEN** a required property `besluitdatum` and a group `intake` that may create objects
- **WHEN** the administrator leaves Change off for `intake`
- **THEN** the editor shows a warning that `intake` cannot save a new object

### Requirement: The client knows which fields it may not change

The object render SHALL carry `@self.readOnlyProperties` listing the properties the
current user may read but not update. The server MUST still refuse a write to them,
with 403 and the names of the refused properties.

#### Scenario: A caseworker sees a locked field and cannot change it through the API

- **GIVEN** a property `besluitdatum` that only the group `teamleiders` may change
- **WHEN** a caseworker outside that group opens the object and sends a PATCH changing `besluitdatum`
- **THEN** the form shows `besluitdatum` disabled
- **AND** the PATCH is refused with 403 naming `besluitdatum`
- @e2e tests/e2e/field-access-editor.spec.ts

## Current Implementation Status

**Substantially implemented.** The row-level and field-level security system is production-ready with the following components:

**Fully implemented (row-level security):**
- `MagicRbacHandler` (`lib/Db/MagicMapper/MagicRbacHandler.php`) — SQL-level RBAC filtering with QueryBuilder integration and raw SQL for UNION queries. Supports conditional rules with `group` + `match`, dynamic variable resolution (`$organisation`, `$userId`, `$now`), MongoDB-style operators (`$eq`, `$ne`, `$gt`, `$gte`, `$lt`, `$lte`, `$in`, `$nin`, `$exists`), owner bypass (`t._owner`), admin bypass, `public` and `authenticated` pseudo-groups, camelCase-to-snake_case column mapping, and SQL injection prevention via `quoteValue()`.
- `PermissionHandler` (`lib/Service/Object/PermissionHandler.php`) — Schema-level RBAC with `hasPermission()` for non-query access checks, supporting conditional rules with object data for individual object authorization.
- `MultiTenancyTrait` (`lib/Db/MultiTenancyTrait.php`) — Organisation-level data isolation with RBAC bypass detection via `hasConditionalRulesBypassingMultitenancy()`.

**Fully implemented (field-level security):**
- `PropertyRbacHandler` (`lib/Service/PropertyRbacHandler.php`) — Property-level RBAC with `canReadProperty()`, `canUpdateProperty()`, `filterReadableProperties()`, `getUnauthorizedProperties()`. Supports conditional rules with match criteria, admin bypass, `public`/`authenticated` pseudo-groups, and create-operation organisation match skipping.
- `ConditionMatcher` (`lib/Service/ConditionMatcher.php`) — Evaluates match conditions with dynamic variable resolution (`$organisation`, `$userId`, `$now`), `@self` property lookup for system fields, and delegation to `OperatorEvaluator`.
- `OperatorEvaluator` (`lib/Service/OperatorEvaluator.php`) — MongoDB-style operator evaluation for PHP-level condition matching (`$eq`, `$ne`, `$in`, `$nin`, `$exists`, `$gt`, `$gte`, `$lt`, `$lte`).
- `Schema` entity (`lib/Db/Schema.php`) — `hasPropertyAuthorization()`, `getPropertyAuthorization()`, `getPropertiesWithAuthorization()` methods for inspecting property-level authorization rules.
- Write-only secrets (`lib/Db/Schema.php`, `lib/Service/PropertyRbacHandler.php`) — top-level `writeOnly: true` via `hasWriteOnlyProperties()`/`getWriteOnlyProperties()`, and nested dot-paths via the `x-openregister-writeonly-paths` annotation (`Schema::WRITEONLY_PATHS_ANNOTATION`, `hasWriteOnlyPaths()`, `getWriteOnlyPaths()`). Both are enforced by `PropertyRbacHandler::stripWriteOnlyProperties()`, which strips the object body and the flattened `@self.relations` mirror. Enforcement is unconditional at the render boundary (`RenderObject::renderEntity()` and the list cheap path `redactWriteOnlyFromRows()`), gated only by `RenderObject::schemaHasWriteOnlyRule()`. The annotation is validated at save time by `Schema::validateWriteOnlyPathsValue()` and is the one configuration key exempt from per-key isolation: a malformed declaration aborts the save rather than being dropped, because a dropped write-only declaration is fail-open.
- Save-side preservation (`lib/Service/PropertyRbacHandler.php`, `lib/Service/Object/SaveObject.php`) — the counterpart to the read-side strip (openregister#463). `collectOmittedWriteOnlyPaths()` reports which declared locations an incoming update payload omits, and `restoreWriteOnlyValues()` carries the stored values forward, both honouring top-level `writeOnly` and nested dot-paths under one rule (a top-level property is treated as a single-segment path). `SaveObject::prepareObjectForUpdate()` detects omissions against the raw payload before `setDefaultValues()` can materialise a key, and restores after `prepareObjectData()` (so an encrypted stored value is not double-encrypted) but before `fillMissingSchemaPropertiesWithNull()` (which would otherwise erase the absent-vs-explicit-null distinction). Absent preserves; explicit `null` clears. The stored value is read from the raw `ObjectEntity::getObject()` snapshot, never a rendered read.

**Fully integrated across access methods:**
- REST API: `RenderObject` calls `PropertyRbacHandler::filterReadableProperties()` during object rendering (line ~1065).
- REST write: `SaveObject` calls `PropertyRbacHandler::getUnauthorizedProperties()` during save validation (line ~2562).
- GraphQL queries: `GraphQLResolver` integrates `PropertyRbacHandler` for field-level filtering and `MagicRbacHandler` for query-level RLS.
- GraphQL mutations: `GraphQLResolver` checks `PropertyRbacHandler::getUnauthorizedProperties()` before mutation execution.
- Exports: `ExportService` uses `PropertyRbacHandler::canReadProperty()` to filter export columns (line ~531).
- Search: `MagicRbacHandler::applyRbacFilters()` is called before search query execution, ensuring facet counts reflect accessible data.

**Partially implemented:**
- Save-side write-only preservation covers the single-object path only (`SaveObject::prepareObjectForUpdate()`, which also serves `saveObjectsStreaming()` since it delegates per row). The **bulk** path does not have it: `SaveObjects::saveObjects()` builds payloads via `extractBusinessData()` and persists through `MagicMapper::ultraFastBulkSave()` as an upsert-by-UUID (`INSERT ... ON CONFLICT DO UPDATE`), never reading the existing row (`existingObjects: []`), so a bulk update omitting a declared write-only location overwrites it. This is a narrower vector than the single-object round-trip — bulk payloads originate from import files rather than from a stripped GET — and closing it requires a chunk-level batched existing-row fetch gated on the schema declaring write-only. Tracked separately.
- Audit logging of RLS/FLS decisions exists at debug level via `LoggerInterface` but is not integrated with Nextcloud's audit log (`OCP\Log\ILogFactory`) for production compliance visibility.
- No dedicated security rule management API (rules are configured as part of the schema definition JSON, not via a separate CRUD endpoint).
- No security rule testing/dry-run endpoint to preview what a user would see without executing the actual query.

**Not implemented:**
- `$CURRENT_USER.groups` dynamic variable for matching user group membership in conditions (currently only `$userId` for user identity).
- `$CURRENT_USER.customAttribute` for matching against Nextcloud user profile attributes.
- Security rule versioning or rollback capability.
- Real-time security rule change propagation to active sessions (changes take effect on next request via schema reload).
- Permission matrix UI for visual management of property-level authorization rules.

## Standards & References
- **PostgreSQL Row-Level Security (RLS)** — Conceptual reference for row-level filtering where policies define visibility predicates per table.
- **Directus ABAC (v11)** — Competitive reference for filter-based permissions with dynamic variables (`$CURRENT_USER`, `$CURRENT_ROLE`, `$NOW`), additive policy system, and field-level access per CRUD action.
- **ABAC — NIST SP 800-162** — Attribute-Based Access Control guide for fine-grained authorization using subject, object, and environment attributes.
- **Dutch BIO (Baseline Informatiebeveiliging Overheid)** — Baseline information security for Dutch government organizations, requiring data compartmentalization and need-to-know access controls.
- **AVG/GDPR** — Data protection regulation requiring purpose limitation and data minimization, supported by field-level security to restrict access to personal data fields.
- **WCAG 2.1 AA** — Accessible display of security-restricted content (e.g., indicating that fields are hidden, not showing empty columns).
- **RBAC — NIST RBAC Model** — Role-Based Access Control standard that `MagicRbacHandler` implements using Nextcloud groups as roles.
- **MongoDB Query Operators** — The operator syntax (`$eq`, `$gt`, `$in`, etc.) used in match conditions follows MongoDB's filter query language.
- **Nextcloud OCP Interfaces** — `IUserSession`, `IGroupManager`, `IAppConfig` for user identity and group resolution.
- **ZGW Autorisaties API (VNG)** — Dutch government authorization patterns for zaaktype-based access control with confidentiality levels.

## Cross-References
- **`auth-system`** — Defines the authentication system that resolves all access methods to Nextcloud user identities before RLS/FLS evaluation. RLS and FLS depend on `IUserSession::getUser()` being set correctly by the auth system.
- **`rbac-scopes`** — Maps Nextcloud group-based RBAC to OAuth2 scopes in the OAS output. Property-level authorization groups are extracted by `OasService` and included as OAuth2 scopes.
- **`rbac-zaaktype`** — Schema-level RBAC per zaaktype. RLS and FLS extend this with finer-grained per-object and per-field control within the same schema.

## Specificity Assessment
- **Highly specific and substantially implemented**: All core RLS and FLS components are implemented and integrated across REST, GraphQL, search, and export access methods.
- **Code-grounded scenarios**: Every scenario references specific classes (`MagicRbacHandler`, `PropertyRbacHandler`, `ConditionMatcher`, `OperatorEvaluator`), methods, and line numbers from the actual implementation.
- **Complete operator coverage**: All 9 MongoDB-style operators are specified with SQL generation and PHP evaluation paths.
- **Dynamic variables fully specified**: `$userId`, `$organisation`, `$now` with resolution paths, caching behavior, and null-handling.
- **No major design ambiguity**: The condition syntax, evaluation order (schema > row > field), and interaction with multi-tenancy are well-defined.
- **Minor gaps identified**: Audit log integration, security rule management API, and extended `$CURRENT_USER` variable support are the remaining enhancement opportunities.

<!-- Added by change sensitive-field-reveal-audit (archived 2026-12-05). -->
