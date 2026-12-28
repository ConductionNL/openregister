---
status: in-progress
---

# RBAC Scopes

**OpenSpec changes**
- `unify-rbac-condition-matching` (active) — collapses `PermissionHandler::evaluateMatchConditions` and `MagicRbacHandler`'s private PHP-side condition matcher onto the shared `ConditionMatcher` service, so schema-level RBAC honours the full operator set (`$eq/$ne/$gt/$gte/$lt/$lte/$in/$nin/$exists`) and dynamic variables (`$organisation/$userId/$now`) that the SQL and property layers already support. Fixes OpenCatalogi `PublicationsController::attachments` throwing on schemas with operator-based `public`-with-match rules.
- `or-delegated-identity` (active) — states the contract for the two scoped operations on ObjectService that shipped without one (`runAs()` narrowing to a named user, `runAsSystem()` elevating to a trusted userless principal), moves the narrowing one off `IUserSession::setUser()` so an acting identity is never written into the session, gives the elevating one a reachability boundary (code-initiated only), and records that delegation is never expressed as a permission verb (ADR-010, ADR-099).

- `or-delegation-grants` (active) — turns a DECLARED acting identity into an AUTHORIZED one: a delegation grant record with a consent lifecycle, refusal at save and at every fire when the author holds no grant for the user they named, and an `awaiting_consent` run state deduped on (principal, actingAs, scope) (ADR-099).

## Purpose

Validate and extend OpenRegister's existing three-level RBAC system. The core RBAC is already implemented via PermissionHandler (schema-level), MagicRbacHandler (row-level SQL filtering), and PropertyRbacHandler (field-level). This spec documents the existing behavior as requirements and identifies extensions needed for scope management APIs, caching, and audit. Specifically, it maps the existing hierarchical RBAC model (register, schema, object, property) to standard OAuth2 scopes in the generated OpenAPI Specification, and validates that per-operation security requirements are correctly enforced so that API consumers can discover and request the precise group-based permissions they need. The scope system bridges Nextcloud's native group management with standardised OAuth2/OAS security semantics, enabling external API consumers, ZGW-compliant systems, and MCP clients to understand and negotiate access programmatically.

**Source**: Core OpenRegister capability; 67% of tenders require SSO/identity integration; 86% require RBAC per zaaktype; ZGW Autorisaties API compliance.

## Relationship to Existing Implementation
This spec primarily documents and validates existing functionality, with targeted extensions:

- **Schema-level RBAC (fully implemented)**: `PermissionHandler` with `hasPermission()`, `checkPermission()`, `hasGroupPermission()`, and `getAuthorizedGroups()`. Conditional match evaluation is delegated to the shared `ConditionMatcher` service (previously a local `evaluateMatchConditions()` helper with equality-only / `$organisation`-only support, now removed in favour of the canonical matcher).
- **Property-level RBAC (fully implemented)**: `PropertyRbacHandler` with `canReadProperty()`, `canUpdateProperty()`, `filterReadableProperties()`, and `getUnauthorizedProperties()` with conditional rule evaluation via `ConditionMatcher`.
- **Database-level RBAC (fully implemented)**: `MagicRbacHandler` with `applyRbacFilters()` (QueryBuilder), `buildRbacConditionsSql()` (raw SQL for UNION), dynamic variable resolution (`$organisation`, `$userId`, `$now`), and full operator support.
- **OAS scope generation (fully implemented)**: `OasService::extractSchemaGroups()` extracts groups from authorization blocks, `getScopeDescription()` generates descriptions, `applyRbacToOperation()` adds per-operation security blocks.
- **Scope caching (fully implemented)**: `MagicRbacHandler.$cachedActiveOrg`, `ConditionMatcher.$cachedActiveOrg`, `OasService.$schemaRbacMap`.
- **Consumer identity mapping (fully implemented)**: `Consumer` entity with `userId` field, `AuthorizationService` resolving all auth methods to Nextcloud users.
- **What this spec adds as extensions**: Register-level default authorization cascade, permission matrix UI for administrators, scope migration tooling for group renames, and explicit RBAC policy change audit logging.

## Requirements

### Requirement: Scope Model Hierarchy (Register > Schema > Object > Property)
The RBAC scope model SHALL follow a four-level hierarchy: register-level scopes govern access to an entire register and serve as defaults for schemas without their own authorization, schema-level scopes control CRUD operations per schema (zaaktype/objecttype), object-level scopes apply to individual records via conditional matching, and property-level scopes restrict visibility and mutability of specific fields. Each level MUST be independently configurable via the `authorization` JSON structure. Register-level authorization SHALL cascade to schemas that do not define their own authorization block. Named roles defined at register level SHALL be expandable in authorization blocks at any level.

#### Scenario: Schema-level authorization defines CRUD scopes
@e2e exclude a server-side rule (schema authorization becomes OAuth2 CRUD scopes in the generated OAS) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `bezwaarschriften` has authorization: `{ "read": ["juridisch-team"], "create": ["juridisch-team"], "update": ["juridisch-team"], "delete": ["admin"] }`
- **WHEN** OAS is generated for the register containing this schema
- **THEN** the scopes `juridisch-team` and `admin` MUST appear in `components.securitySchemes.oauth2.flows.authorizationCode.scopes`
- **AND** the GET endpoints MUST list `juridisch-team` in their `security` requirements
- **AND** the DELETE endpoint MUST list `admin` in its `security` requirements

#### Scenario: Register authorization cascades to OAS generation for unconfigured schemas
@e2e exclude a server-side rule (register authorization cascades into OAS for unconfigured schemas) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register has authorization `{ "read": ["medewerkers"], "create": ["medewerkers"] }` AND a schema in that register has no authorization block
- **WHEN** OAS is generated for that register
- **THEN** the schema's endpoints SHALL use the register's authorization for scope generation
- **AND** the scopes `medewerkers` and `admin` SHALL appear in the OAS security definitions

#### Scenario: Property-level authorization contributes additional scopes
@e2e exclude a PHP service call (OasService::extractSchemaGroups adds property-level scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `inwoners` has property `bsn` with authorization: `{ "read": [{ "group": "bsn-geautoriseerd" }], "update": [{ "group": "bsn-geautoriseerd" }] }`
- **AND** schema-level authorization allows group `kcc-team` to read
- **WHEN** `OasService::extractSchemaGroups()` processes this schema
- **THEN** `readGroups` MUST include both `kcc-team` and `bsn-geautoriseerd`
- **AND** `updateGroups` MUST include `bsn-geautoriseerd`
- **AND** both groups MUST appear as OAuth2 scopes in the generated OAS

#### Scenario: Object-level conditional scopes produce group entries without match details
@e2e exclude a PHP service call (OasService::extractGroupFromRule drops match details from conditional rules) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** `OasService::extractGroupFromRule()` processes this conditional rule
- **THEN** the extracted group MUST be `behandelaars` (the `match` conditions are not reflected in the OAS scope, only in runtime enforcement)
- **AND** `behandelaars` MUST appear as an OAuth2 scope with description `Access for behandelaars group`

#### Scenario: Schema with no authorization produces no extra scopes
@e2e exclude a PHP service call (OasService::extractSchemaGroups on a schema with no authorization yields no scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `tags` has no `authorization` block (null or empty) AND its parent register also has no authorization
- **WHEN** `OasService::extractSchemaGroups()` processes this schema
- **THEN** `createGroups`, `readGroups`, `updateGroups`, and `deleteGroups` MUST all be empty arrays
- **AND** the schema's endpoints MUST NOT have operation-level `security` overrides

#### Scenario: Scope hierarchy is flattened for OAS (no nesting)
@e2e exclude a server-side rule (OAS scopes are a flat list, not nested) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register with 3 schemas, each having different group rules at schema-level and property-level
- **WHEN** OAS is generated
- **THEN** all unique group names across all schemas and properties MUST be collected into a single flat `scopes` object in `components.securitySchemes.oauth2.flows.authorizationCode.scopes`
- **AND** duplicate group names MUST be deduplicated (each group appears only once)

### Requirement: Register-level authorization cascade
The system SHALL support authorization configuration on Register entities. When a Schema has no `authorization` block (null or empty), the system SHALL fall back to the parent Register's `authorization` block for permission evaluation. If neither Register nor Schema has authorization configured, all authenticated users SHALL have full CRUD access (preserving current behavior).

#### Scenario: Schema without authorization inherits register authorization
@e2e exclude a server-side rule (a schema without authorization inherits the register's) with no screen of its own; asserted by PHPUnit
- **WHEN** a schema has no `authorization` block AND its parent register has `authorization`: `{ "read": ["public"], "create": ["behandelaars"], "update": ["behandelaars"], "delete": ["admin"] }`
- **THEN** permission checks on the schema SHALL use the register's authorization rules
- **AND** a user in group `behandelaars` SHALL be able to create objects in that schema
- **AND** an unauthenticated user SHALL be able to read objects in that schema

#### Scenario: Schema authorization overrides register authorization
@e2e exclude a server-side rule (schema authorization overrides register authorization) with no screen of its own; asserted by PHPUnit
- **WHEN** a schema has its own `authorization` block AND the parent register also has authorization
- **THEN** the schema's authorization SHALL be used exclusively
- **AND** the register's authorization SHALL NOT be merged or combined with the schema's

#### Scenario: Neither schema nor register has authorization
@e2e exclude a server-side rule (no schema or register authorization leaves access open) with no screen of its own; asserted by PHPUnit
- **WHEN** a schema has no `authorization` AND its parent register has no `authorization`
- **THEN** all authenticated users SHALL have full CRUD access (current behavior preserved)
- **AND** unauthenticated users SHALL NOT have access unless `public` group is explicitly configured

### Requirement: Named role definitions on registers
The system SHALL support named role definitions stored in the Register entity's `configuration` field under a `roles` key. Each role SHALL have a `name`, `description`, and `actions` array listing permitted CRUD actions. Role names MAY be used in authorization blocks as shorthand for action groups.

#### Scenario: Define roles on a register
@e2e exclude a pure data rule (register-level role definitions returned by the Register API); no screen exists yet for editing register roles
- **WHEN** a register's configuration contains `{ "roles": [{ "name": "viewer", "description": "Read-only access", "actions": ["read"] }, { "name": "editor", "description": "Full edit access", "actions": ["read", "create", "update"] }] }`
- **THEN** the roles SHALL be retrievable via the Register API
- **AND** role names SHALL be usable in authorization blocks

#### Scenario: Role-based authorization in schema
@e2e exclude a server-side rule (role names in a schema authorization expand to their actions) with no screen of its own; asserted by PHPUnit
- **WHEN** a schema has authorization: `{ "roles": { "viewer": ["public"], "editor": ["behandelaars"] } }`
- **THEN** group `public` SHALL have `read` permission (from viewer role)
- **AND** group `behandelaars` SHALL have `read`, `create`, and `update` permissions (from editor role)
- **AND** permissions not covered by any assigned role SHALL be denied

#### Scenario: Role expansion coexists with direct action authorization
@e2e exclude a server-side rule (role expansion merges with direct action entries) with no screen of its own; asserted by PHPUnit
- **WHEN** a schema has both `roles` and direct action entries: `{ "roles": { "viewer": ["public"] }, "read": ["extra-groep"] }`
- **THEN** group `public` SHALL have `read` permission (from role)
- **AND** group `extra-groep` SHALL also have `read` permission (from direct entry)
- **AND** both formats SHALL be evaluated together

### Requirement: Delegation via manage action
The system SHALL support a `manage` action type in authorization blocks. Users with `manage` permission on a register SHALL be able to edit authorization configuration for schemas within that register. Users with `manage` permission on a schema SHALL be able to assign groups to existing roles on that schema.

#### Scenario: Register manager edits schema authorization
@e2e exclude an authorisation rule (manage on a register lets a non-admin edit its schemas' authorization) with no screen of its own; asserted by PHPUnit
- **WHEN** user is in group `register-beheerders` AND the register authorization grants `manage` to `register-beheerders`
- **THEN** the user SHALL be able to update the `authorization` field on any schema within that register
- **AND** the user SHALL NOT need to be a Nextcloud admin

#### Scenario: Schema manager assigns groups to roles
@e2e exclude an authorisation rule (schema manage may reassign role groups but not define roles) with no screen of its own; asserted by PHPUnit
- **WHEN** user has `manage` permission on a schema
- **THEN** the user SHALL be able to modify which groups are assigned to roles in that schema's authorization
- **AND** the user SHALL NOT be able to create new roles (roles are defined at register level)

#### Scenario: User without manage permission cannot edit authorization
@e2e exclude an HTTP contract (403 with a message on an authorization update without manage) with no screen of its own; asserted by PHPUnit
- **WHEN** user does NOT have `manage` permission on the register or schema
- **THEN** attempts to update the `authorization` field SHALL be rejected with a 403 response
- **AND** the rejection SHALL include a descriptive error message

### Requirement: Register authorization cache
The system SHALL cache register authorization lookups within a single request to avoid repeated database queries when checking permissions for multiple schemas in the same register.

#### Scenario: Multiple schema checks within same register use cached authorization
@e2e exclude a performance property (register authorization cached across schema checks in one request) not observable in a page; asserted by PHPUnit
- **WHEN** permission checks are performed for 10 schemas in the same register within a single API request
- **THEN** the register SHALL be loaded from the database at most once
- **AND** subsequent checks SHALL use the cached authorization data

### Requirement: Permission Types (read, create, update, delete, list)
The system MUST support six distinct permission types in authorization rules: `read` (get a single object), `create` (post a new object), `update` (put/patch an existing object), `delete` (remove an object), `list` (query a collection, currently treated as `read`), and `manage` (edit authorization configuration). The `manage` type controls delegation of authorization management. Each permission type except `manage` MUST map to the corresponding HTTP method in the generated OAS security requirements. The `manage` type SHALL be enforced only on authorization-editing API endpoints.

#### Scenario: GET operations use read groups
@e2e exclude an OAS contract (GET operations carry the read-group scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema where read authorization references groups `public` and `behandelaars`
- **WHEN** OAS is generated for the GET collection and GET single-item endpoints
- **THEN** both operations MUST have a `security` array including `{ "oauth2": ["public", "behandelaars", "admin"] }`
- **AND** both MUST include `{ "basicAuth": [] }` as an alternative authentication method

#### Scenario: POST operations use create groups
@e2e exclude an OAS contract (POST operations carry the create-group scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema where create authorization references group `intake-medewerkers`
- **WHEN** OAS is generated for the POST endpoint
- **THEN** the operation `security` MUST include `{ "oauth2": ["intake-medewerkers", "admin"] }`
- **AND** the `admin` group MUST always be included even if not explicitly listed in the schema authorization

#### Scenario: PUT/PATCH operations use update groups
@e2e exclude an OAS contract (PUT/PATCH operations carry the update-group scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema where update authorization references groups `behandelaars` and `redacteuren`
- **WHEN** OAS is generated for the PUT endpoint
- **THEN** the operation `security` MUST include `{ "oauth2": ["behandelaars", "redacteuren", "admin"] }`

#### Scenario: DELETE operations use delete groups (falling back to update groups)
@e2e exclude an OAS contract (DELETE operations carry delete scopes, falling back to update) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with explicit delete authorization: `{ "delete": ["admin"] }`
- **WHEN** OAS is generated for the DELETE endpoint
- **THEN** the operation `security` MUST include `{ "oauth2": ["admin"] }`

#### Scenario: Manage permission controls authorization editing
@e2e exclude an authorisation rule (manage permission gates authorization edits) with no screen of its own; asserted by PHPUnit
- **WHEN** a user with `manage` permission attempts to update a schema's authorization
- **THEN** the update SHALL be permitted
- **AND** the `manage` permission SHALL NOT grant any CRUD access to objects

#### Scenario: Manage permission in OAS generation
@e2e exclude a server-side rule (manage in a schema authorization appears in the generated OAS) with no screen of its own; asserted by PHPUnit
- **WHEN** OAS is generated for a schema with `manage` in its authorization
- **THEN** the `manage` groups SHALL NOT appear in CRUD endpoint security blocks
- **AND** the `manage` groups SHALL appear only on authorization-management endpoints if they are defined in the OAS

#### Scenario: List and single-get share read permission
@e2e exclude an HTTP contract (list and single GET on /api/objects/{register}/{schema} share the read permission) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `producten` with `read: ["public"]`
- **WHEN** a user queries GET `/api/objects/{register}/{schema}` (list) or GET `/api/objects/{register}/{schema}/{id}` (single)
- **THEN** both endpoints MUST enforce the same `read` authorization groups
- **AND** `MagicRbacHandler::applyRbacFilters()` MUST be called with action `read` for list queries
- **AND** `PermissionHandler::hasPermission()` MUST be called with action `read` for single-get operations

### Requirement: Role Definitions and Hierarchy
The system MUST enforce a clear role hierarchy: `admin` > object owner > named Nextcloud groups > `authenticated` pseudo-group > `public` pseudo-group. Each level in the hierarchy MUST be consistently evaluated across `PermissionHandler`, `PropertyRbacHandler`, `MagicRbacHandler`, and `OasService`.

#### Scenario: Admin group always has full access and is always included in scopes
@e2e exclude a server-side rule (the admin group always has full access and is always in the OAS scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register where schemas do NOT explicitly mention `admin` in their authorization rules
- **WHEN** OAS is generated
- **THEN** `admin` MUST still appear in `components.securitySchemes.oauth2.flows.authorizationCode.scopes` with description `Full administrative access`
- **AND** `admin` MUST be included in the OAuth2 scopes for POST, PUT, and DELETE operation security requirements
- **AND** at runtime, `PermissionHandler::hasPermission()` MUST return `true` immediately when `in_array('admin', $userGroups)` is true

#### Scenario: Object owner bypasses schema-level RBAC
@e2e exclude an authorisation rule (an object owner bypasses schema-level RBAC on update) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` created object `melding-1` (owner = `jan`)
- **AND** schema `meldingen` restricts update to group `beheerders`
- **AND** `jan` is NOT in group `beheerders`
- **WHEN** `jan` updates `melding-1`
- **THEN** `PermissionHandler::hasGroupPermission()` MUST return `true` because `$objectOwner === $userId`
- **AND** owner bypass is NOT reflected in OAS scopes (it is a runtime policy, not an API scope)

#### Scenario: Public pseudo-group grants unauthenticated access
@e2e exclude an HTTP contract (an unauthenticated request reads objects of a public schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `producten` has `read: ["public"]`
- **WHEN** an unauthenticated HTTP request reads producten objects
- **THEN** `PermissionHandler::hasPermission()` MUST detect `$user === null` and check the `public` group
- **AND** `MagicRbacHandler::processSimpleRule('public')` MUST return `true`
- **AND** the OAS scope for `public` MUST have description `Public (unauthenticated) access`

#### Scenario: Authenticated pseudo-group grants access to any logged-in user
@e2e exclude an authorisation rule (the authenticated pseudo-group admits any signed-in user on create) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `feedback` has authorization: `{ "create": ["authenticated"] }`
- **WHEN** any logged-in Nextcloud user creates a feedback object
- **THEN** `MagicRbacHandler::processSimpleRule('authenticated')` MUST return `true` when `$userId !== null`
- **AND** `authenticated` MUST appear as an OAuth2 scope in the OAS with description `Access for authenticated group`

#### Scenario: Logged-in users inherit public permissions
@e2e exclude an authorisation rule (signed-in users inherit public permissions) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `producten` has `read: ["public"]`
- **AND** user `jan` is logged in but not in any special group
- **WHEN** `jan` reads producten
- **THEN** `PermissionHandler::hasPermission()` MUST check the `public` group as a fallback after evaluating the user's actual groups
- **AND** access MUST be granted because logged-in users have at least public-level access

### Requirement: Scope Inheritance (Register Permissions Cascade to Schemas)
When a register defines default authorization rules, those defaults SHALL cascade to all schemas that do not define their own authorization. Schema-level authorization, when present, MUST override the register defaults entirely (most-specific-wins principle).

#### Scenario: Schema without authorization inherits register defaults
@e2e exclude a PHP service call (PermissionHandler::hasPermission inherits register defaults for an unconfigured schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `catalogi` has a default authorization: `{ "read": ["public"], "create": ["beheerders"], "update": ["beheerders"], "delete": ["admin"] }`
- **AND** schema `producten` has NO authorization block
- **WHEN** `PermissionHandler::hasPermission()` evaluates access for `producten`
- **THEN** the register's default authorization SHOULD be used as the effective authorization
- **AND** the OAS endpoints for `producten` SHOULD reflect the register's default groups

#### Scenario: Schema with explicit authorization overrides register defaults
@e2e exclude a server-side rule (explicit schema authorization overrides register defaults in OAS and enforcement) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `catalogi` has default authorization allowing `public` read
- **AND** schema `interne-notities` has explicit authorization: `{ "read": ["redacteuren"] }`
- **WHEN** OAS is generated and RBAC is enforced
- **THEN** `interne-notities` MUST use its own authorization rules, NOT the register defaults
- **AND** only `redacteuren` (and `admin`) MUST appear in the read scopes for `interne-notities` endpoints

#### Scenario: Mixed register with inherited and explicit schemas
@e2e exclude a server-side rule (inherited and explicit schemas mixed in one register's OAS) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `catalogi` with default auth and 3 schemas: `producten` (no auth), `diensten` (no auth), `interne-notities` (explicit auth)
- **WHEN** OAS is generated
- **THEN** `producten` and `diensten` operations MUST use register-level scopes
- **AND** `interne-notities` operations MUST use its own explicit scopes
- **AND** all unique groups from both sources MUST appear in the global OAuth2 scopes

### Requirement: Conditional Scopes with Dynamic Variables
Authorization rules MUST support conditional matching where access depends on both group membership AND runtime conditions evaluated against the object's data. The system MUST resolve dynamic variables `$organisation`, `$userId`/`$user`, and `$now` at query time via `MagicRbacHandler::resolveDynamicValue()` and `ConditionMatcher::resolveDynamicValue()`.

#### Scenario: Organisation-scoped access via $organisation variable
@e2e exclude an authorisation rule (a $organisation match condition limits a list to the caller's organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `zaken` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **AND** user `jan` is in group `behandelaars` with active organisation UUID `abc-123`
- **WHEN** `jan` queries zaken
- **THEN** `MagicRbacHandler::resolveDynamicValue('$organisation')` MUST return `abc-123` via `OrganisationService::getActiveOrganisation()`
- **AND** the SQL condition MUST be `t._organisation = 'abc-123'`
- **AND** the OAS scope MUST show `behandelaars` (the conditional match is enforced at runtime, not in the OAS)

#### Scenario: User-scoped access via $userId variable
@e2e exclude an authorisation rule (a $userId match condition limits a list to the caller's own rows) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `taken` has authorization: `{ "read": [{ "group": "medewerkers", "match": { "assignedTo": "$userId" } }] }`
- **AND** user `jan` (UID: `jan`) is in group `medewerkers`
- **WHEN** `jan` queries taken
- **THEN** `MagicRbacHandler::resolveDynamicValue('$userId')` MUST return `jan`
- **AND** only taken where `assigned_to = 'jan'` MUST be returned
- **AND** the OAS scope MUST list `medewerkers` without exposing the `$userId` match

#### Scenario: Time-based conditional access via $now variable
@e2e exclude an authorisation rule (a $now match condition limits public reads by date) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `publicaties` has authorization: `{ "read": [{ "group": "public", "match": { "publishDate": { "$lte": "$now" } } }] }`
- **WHEN** an unauthenticated user queries publicaties
- **THEN** `MagicRbacHandler::resolveDynamicValue('$now')` MUST return the current datetime in `Y-m-d H:i:s` format
- **AND** only publicaties with `publish_date <= NOW()` MUST be returned
- **AND** the OAS scope MUST list `public` for the GET operation

#### Scenario: Multiple match conditions require AND logic
@e2e exclude an authorisation rule (several match conditions combine with AND) with no screen of its own; asserted by PHPUnit
- **GIVEN** a rule: `{ "group": "behandelaars", "match": { "_organisation": "$organisation", "status": "open" } }`
- **WHEN** a user in `behandelaars` queries objects
- **THEN** `MagicRbacHandler::buildMatchConditions()` MUST combine both conditions with SQL AND logic
- **AND** both `_organisation` and `status` conditions MUST be satisfied for an object to be returned

#### Scenario: Conditional rule on create skips organisation matching
@e2e exclude an authorisation rule (organisation matching is skipped on create) with no screen of its own; asserted by PHPUnit
- **GIVEN** property `interneAantekening` has authorization: `{ "update": [{ "group": "public", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** a user creates a new object (no existing object data yet)
- **THEN** `ConditionMatcher::filterOrganisationMatchForCreate()` MUST remove `_organisation` from match conditions
- **AND** if the remaining match is empty, access MUST be granted

### Requirement: Nextcloud Group Mapping
Every RBAC scope MUST map directly to a Nextcloud group managed via `OCP\IGroupManager`. The system SHALL NOT maintain a separate group/role database. Group membership changes in Nextcloud (including LDAP/SAML/OIDC-synced groups) MUST take effect immediately for subsequent RBAC evaluations without requiring any OpenRegister-specific synchronisation.

#### Scenario: Nextcloud group becomes an OAuth2 scope
@e2e exclude a server-side rule (a Nextcloud group becomes an OAuth2 scope in the generated OAS) with no screen of its own; asserted by PHPUnit
- **GIVEN** Nextcloud has groups: `admin`, `kcc-team`, `juridisch-team`, `redacteuren`
- **AND** schema `bezwaarschriften` uses `juridisch-team` in its authorization
- **WHEN** OAS is generated
- **THEN** `juridisch-team` MUST appear in the OAuth2 scopes
- **AND** the scope description MUST be `Access for juridisch-team group`

#### Scenario: LDAP-synced group is immediately usable in RBAC
@e2e exclude an external system (LDAP-synced groups via IGroupManager) the e2e rig does not run; asserted by PHPUnit
- **GIVEN** Nextcloud syncs group `vth-behandelaars` from LDAP
- **AND** user `jan` is added to `vth-behandelaars` in LDAP
- **WHEN** `jan` authenticates and `IGroupManager::getUserGroupIds()` is called
- **THEN** `vth-behandelaars` MUST be in the returned group list
- **AND** `PermissionHandler::hasPermission()` MUST grant access to schemas authorising `vth-behandelaars`

#### Scenario: SAML group assertion maps to RBAC scope
@e2e exclude an external system (a SAML identity provider's group assertion) the e2e rig does not run; asserted by PHPUnit
- **GIVEN** Nextcloud's `user_saml` app maps SAML group assertion `urn:gov:team:juridisch` to Nextcloud group `juridisch-team`
- **WHEN** user authenticates via SAML and accesses OpenRegister
- **THEN** the user's group memberships (including `juridisch-team`) MUST be used for all RBAC checks
- **AND** no OpenRegister-specific group synchronisation MUST be required

### Requirement: Scope Resolution Algorithm (Most Specific Wins)
When multiple authorization levels apply to the same request, the system MUST resolve them using a "most specific wins" algorithm: property-level authorization overrides schema-level for that property, schema-level overrides register-level, and conditional rules (with `match`) are more specific than unconditional rules. The `admin` group and object ownership bypass all resolution.

#### Scenario: Property-level auth restricts access within an otherwise-permitted schema
@e2e exclude an authorisation rule (property-level authorization narrows a readable schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `dossiers` allows group `behandelaars` to read (schema-level)
- **AND** property `interneAantekening` restricts read to group `redacteuren` (property-level)
- **AND** user `jan` is in `behandelaars` but NOT in `redacteuren`
- **WHEN** `jan` reads a dossier object
- **THEN** schema-level check via `PermissionHandler::hasPermission()` MUST pass
- **AND** `PropertyRbacHandler::filterReadableProperties()` MUST remove `interneAantekening` from the response
- **AND** all other fields MUST still be returned

#### Scenario: Unconditional group rule grants broader access than conditional rule
@e2e exclude an authorisation rule (an unconditional group rule outranks a conditional one) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has authorization: `{ "read": ["public", { "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** an unauthenticated user queries meldingen
- **THEN** `MagicRbacHandler::processSimpleRule('public')` MUST return `true` (unconditional access)
- **AND** the conditional `behandelaars` rule MUST NOT restrict the public access

#### Scenario: Admin bypasses all resolution levels
@e2e exclude an authorisation rule (admin bypasses schema, property and object checks) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user in the `admin` group
- **WHEN** they access any schema, property, or object
- **THEN** `PermissionHandler::hasPermission()` MUST return `true` immediately
- **AND** `PropertyRbacHandler::isAdmin()` MUST return `true`, skipping all property filtering
- **AND** `MagicRbacHandler::applyRbacFilters()` MUST return without adding WHERE clauses

### Requirement: OAS Scope Generation from RBAC Configuration
`OasService` MUST dynamically generate OAuth2 scopes from the RBAC configuration of all schemas in a register. The `BaseOas.json` template MUST NOT contain hardcoded `read`/`write` scopes; scopes SHALL be populated entirely from schema and property authorization rules at generation time.

#### Scenario: Extract and deduplicate groups across all schemas
@e2e exclude a PHP service call (OasService::createOas deduplicates groups across schemas) with no screen of its own; asserted by PHPUnit
- **GIVEN** register `zaken` with 3 schemas, each referencing overlapping groups
- **WHEN** `OasService::createOas()` iterates schemas and calls `extractSchemaGroups()` for each
- **THEN** `$allGroups` MUST be the union of all `createGroups`, `readGroups`, `updateGroups`, and `deleteGroups` across schemas
- **AND** `admin` MUST always be appended to `$allGroups`
- **AND** `array_unique()` MUST deduplicate the combined list

#### Scenario: Scope descriptions follow naming conventions
@e2e exclude a PHP service call (OasService::getScopeDescription naming conventions) with no screen of its own; asserted by PHPUnit
- **GIVEN** extracted groups: `admin`, `public`, `behandelaars`, `juridisch-team`
- **WHEN** `OasService::getScopeDescription()` generates descriptions
- **THEN** `admin` MUST have description `Full administrative access`
- **AND** `public` MUST have description `Public (unauthenticated) access`
- **AND** `behandelaars` MUST have description `Access for behandelaars group`
- **AND** `juridisch-team` MUST have description `Access for juridisch-team group`

#### Scenario: Per-operation security requirements applied via applyRbacToOperation
@e2e exclude a PHP service call (OasService::addCrudPaths applies per-operation security via applyRbacToOperation) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has `readGroups: ["public", "behandelaars"]` and `updateGroups: ["behandelaars"]`
- **WHEN** `OasService::addCrudPaths()` generates path operations
- **THEN** the GET operation MUST have `security: [{ "oauth2": ["admin", "public", "behandelaars"] }, { "basicAuth": [] }]`
- **AND** the PUT operation MUST have `security: [{ "oauth2": ["admin", "behandelaars"] }, { "basicAuth": [] }]`
- **AND** the 403 Forbidden response MUST be added to operations with RBAC restrictions

#### Scenario: BaseOas.json has empty scopes placeholder
@e2e exclude a pure data rule (BaseOas.json carries an empty scopes placeholder) with no screen of its own; asserted by PHPUnit
- **GIVEN** the base template file `BaseOas.json`
- **WHEN** it is loaded before RBAC processing
- **THEN** `components.securitySchemes.oauth2.flows.authorizationCode.scopes` MUST be an empty object `{}`
- **AND** the dynamic scope generation in `createOas()` MUST populate it based on schema RBAC

#### Scenario: Register with no RBAC still has valid security schemes
@e2e exclude a server-side rule (a register without RBAC still gets valid OAS security schemes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register where no schemas have authorization blocks
- **WHEN** OAS is generated
- **THEN** `components.securitySchemes` MUST still contain `basicAuth` and `oauth2`
- **AND** the OAuth2 scopes object MUST contain at least `{ "admin": "Full administrative access" }`

### Requirement: Scope Caching for Performance
The system MUST cache frequently evaluated permission data to avoid repeated database and LDAP lookups within the same request lifecycle. Active organisation UUID, user group memberships, and schema authorization configurations SHOULD be resolved once per request and reused.

#### Scenario: MagicRbacHandler caches active organisation UUID
@e2e exclude a performance property (MagicRbacHandler caches the active organisation UUID per request) not observable in a page; asserted by PHPUnit
- **GIVEN** user `jan` with active organisation `org-uuid-1`
- **WHEN** `MagicRbacHandler::getActiveOrganisationUuid()` is called multiple times within one request (e.g., across multiple schema queries)
- **THEN** the first call MUST resolve via `OrganisationService::getActiveOrganisation()` and store in `$this->cachedActiveOrg`
- **AND** subsequent calls MUST return the cached value without calling OrganisationService again

#### Scenario: ConditionMatcher caches active organisation UUID independently
@e2e exclude a PHP service call (ConditionMatcher caches the active organisation UUID independently) with no screen of its own; asserted by PHPUnit
- **GIVEN** `ConditionMatcher` is used for property-level RBAC within the same request
- **WHEN** `ConditionMatcher::getActiveOrganisationUuid()` is called
- **THEN** it MUST cache the result in its own `$this->cachedActiveOrg` field
- **AND** subsequent calls within the same request MUST return the cached value

#### Scenario: RBAC at SQL level avoids post-fetch filtering
@e2e exclude a PHP service call (MagicRbacHandler::applyRbacFilters adds SQL WHERE clauses, no post-fetch filtering) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` with conditional RBAC rules
- **WHEN** `MagicRbacHandler::applyRbacFilters()` adds WHERE clauses to the QueryBuilder
- **THEN** filtering MUST happen at the database query level
- **AND** unauthorised objects MUST never be loaded into PHP memory
- **AND** pagination counts MUST reflect only the accessible result set

#### Scenario: OAS generation caches extracted groups per schema
@e2e exclude a PHP service call (extractSchemaGroups results cached per schema during OAS generation) with no screen of its own; asserted by PHPUnit
- **GIVEN** `OasService::createOas()` processes 10 schemas
- **WHEN** `extractSchemaGroups()` is called for each schema
- **THEN** the results MUST be stored in `$schemaRbacMap` keyed by schema ID
- **AND** each schema's RBAC groups MUST be reused when generating path operations without re-extraction

### Requirement: Multi-Tenancy Integration with Scopes
RBAC scopes MUST integrate with the multi-tenancy system so that organisation-based data isolation works alongside group-based access control. OpenRegister owns this boundary: apps MUST NOT re-implement tenancy checks. Every read rule MUST keep the caller's organisation filter unless the rule declares `"crossOrganisation": true`. This holds for plain group rules, `authenticated`, user rules, conditional rules and `public` rules. A plain string rule cannot carry the marker; an author writes it as an object (`{"group": "hr", "crossOrganisation": true}`). A `crossOrganisation` value other than the boolean `true` MUST NOT take a rule across organisations.

For a signed-in, non-admin caller, the organisation filter MUST be widened by the match of every marked read rule the caller holds: the caller reads the rows a marked rule admits in every organisation, and the rows of their other rules only in their own. A marked rule the caller holds with no match reads every row, so the filter MUST be lifted. A caller holds a rule by the same qualification the RBAC filter applies (a named group, `authenticated`, `public` with public inheritance, or the named user). Only a schema with an authorization block of its own has marked rules; the block is read resolved, so expanded roles and compiled department matrix rules count. A register's rules MUST NOT take a caller across organisations.

An admin, an explicit `_multi=true`, a caller holding per-object grants and an anonymous caller read as before: an admin reads every organisation, `_multi=true` keeps the strict filter with no cross-organisation branch, a per-object grant keeps the tenant edge, and a `public` rule (marked or not) lifts the filter for an anonymous caller. Rows with no organisation that the register cascade admits and shared master data holders are unchanged. Every read path (list, union search, facets, count, aggregation, export and the single-object read) MUST take this decision from `MagicRbacHandler`; the aggregation fast path cannot render a cross-organisation branch and falls back to the list.

#### Scenario: A plain group rule keeps the organisation filter
@e2e exclude an authorisation rule (a plain group rule keeps the organisation filter on list, count and get) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `client-organisation` has RBAC: `{ "read": ["hr", "coordinators"] }`
- **AND** user `ann` is in `hr` with active organisation `school-a`
- **AND** a client organisation row belongs to `school-b`
- **WHEN** `ann` lists the schema, counts it, or reads that row by id
- **THEN** the `school-b` row MUST NOT be returned

#### Scenario: A marked plain group rule reads every organisation
@e2e exclude an authorisation rule (a crossOrganisation-marked group rule reads every organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `sector` has RBAC: `{ "read": [{ "group": "vng-raadpleger", "crossOrganisation": true }] }`
- **WHEN** a member of `vng-raadpleger` in `org-1` lists the schema
- **THEN** the organisation filter MUST be lifted and rows of every organisation MUST be returned

#### Scenario: A rule that binds a field to the caller's organisation stays inside it unless marked
@e2e exclude an authorisation rule (a field bound to the caller's organisation stays inside it unless marked) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `usage` has `{ "group": "aanbod-beheerder", "match": { "provider": "$organisation" } }` without the marker
- **WHEN** a member of `aanbod-beheerder` in `org-1` lists usages
- **THEN** only `org-1`'s usages whose `provider` is `org-1` MUST be returned
- **AND** with `"crossOrganisation": true` on that rule, usages of other organisations whose `provider` is `org-1` MUST be returned as well

#### Scenario: A marked conditional rule widens the filter by its own rows only
@e2e exclude an authorisation rule (a marked conditional rule widens the organisation filter by its own rows only) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has `{ "group": "landelijk-team", "match": { "caseType": "ct-national" }, "crossOrganisation": true }` and `{ "group": "team-toezicht", "match": { "caseType": "ct-permit" } }`
- **AND** user `femke` in `org-1` is in both groups
- **WHEN** `femke` lists cases, counts them, or reads one by id
- **THEN** `ct-national` cases of every organisation MUST be returned
- **AND** `ct-permit` cases of other organisations MUST NOT be returned

#### Scenario: A public rule crosses for signed-in callers only when marked
@e2e exclude an authorisation rule (a public rule crosses organisations for signed-in callers only when marked) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `publication` has `{ "group": "public", "match": { "publicationDate": { "$lte": "$now" } } }` and public inheritance on
- **WHEN** a signed-in, non-admin user in `org-1` lists publications
- **THEN** only `org-1`'s published rows MUST be returned
- **AND** with `"crossOrganisation": true` on that rule, the published rows of every organisation MUST be returned, and the user's other rules MUST still read only `org-1`
- **AND** an anonymous caller MUST read the published rows of every organisation in both cases

#### Scenario: An authenticated rule keeps the organisation filter
@e2e exclude an authorisation rule (an authenticated rule keeps the organisation filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `feedback` has `{ "read": ["authenticated"] }`
- **WHEN** a signed-in user in `org-1` lists feedback
- **THEN** only `org-1`'s rows MUST be returned

#### Scenario: An explicit _multi keeps the strict filter
@e2e exclude an authorisation rule (_multi=true keeps the strict organisation filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller who holds a marked rule
- **WHEN** they list with `_multi=true`
- **THEN** only their own organisations' rows MUST be returned

#### Scenario: Admin users see all organisations
@e2e exclude an authorisation rule (admins see all organisations) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user in the `admin` group
- **WHEN** they query any register
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST return without filtering (admin bypass)
- **AND** multi-tenancy filtering MUST also be bypassed for admin users

#### Scenario: Organisation filtering combined with RBAC
@e2e exclude an authorisation rule (organisation filtering combines with RBAC on list) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` has active organisation `org-uuid-1` and is in group `behandelaars`
- **AND** schema `meldingen` has RBAC: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** `jan` lists meldingen
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST add `t._organisation = 'org-uuid-1'` as a SQL condition
- **AND** `MultiTenancyTrait` filtering MUST be coordinated to avoid double-filtering

#### Scenario: Conditional RBAC bypasses multi-tenancy for cross-org field matching
@e2e exclude an authorisation rule (conditional RBAC bypasses multitenancy for cross-organisation field matches) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `catalogi` has RBAC: `{ "read": [{ "group": "catalogus-beheerders", "match": { "aanbieder": "$organisation" }, "crossOrganisation": true }] }`
- **AND** user `jan` is in `catalogus-beheerders` with active organisation `org-1`
- **WHEN** `jan` lists catalogi
- **THEN** the rows whose `aanbieder` is `org-1` MUST be returned in every organisation, the RBAC condition doing the filtering
- **AND** without the marker the same rule MUST read only `org-1`'s rows

#### Scenario: A conditional rule on a static value keeps the organisation filter
@e2e exclude an authorisation rule (a conditional rule on a static value keeps the organisation filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has RBAC: `{ "read": [{ "group": "team-toezicht", "match": { "caseType": { "$in": ["ct-permit"] } } }] }`
- **AND** user `femke` is in `team-toezicht` with active organisation `org-1`
- **AND** a `ct-permit` case belongs to `org-2`
- **WHEN** `femke` lists cases, counts them, or reads that case by id
- **THEN** the organisation filter MUST apply and the `org-2` case MUST NOT be returned

#### Scenario: Holding a crossing rule and a rule inside the organisation keeps the filter
@e2e exclude an authorisation rule (a crossing rule plus an in-organisation rule keeps the filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `catalogi` has the marked `aanbieder` rule above and an unmarked `team-toezicht` rule on `caseType`
- **AND** user `jan` is in both groups
- **WHEN** `jan` lists catalogi
- **THEN** the organisation filter MUST stay for the `caseType` rule, so it cannot reach other organisations' rows
- **AND** only the rows the marked rule admits MAY come from other organisations

#### Scenario: An own-organisation rule beside a crossing rule does not keep the filter
@e2e exclude an authorisation rule (an own-organisation rule beside a crossing rule does not keep the filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `usage` has `{ "group": "aanbod-beheerder", "match": { "_organisation": "$organisation" } }` and `{ "group": "aanbod-beheerder", "match": { "provider": "$organisation" }, "crossOrganisation": true }`
- **WHEN** a member of `aanbod-beheerder` in `org-1` lists usages
- **THEN** usages of other organisations whose `provider` is `org-1` MUST be returned, besides `org-1`'s own

#### Scenario: A conditional public rule does not take the caller's other rules across organisations
@e2e exclude an authorisation rule (a conditional public rule does not carry other rules across organisations) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has RBAC: `{ "read": [{ "group": "public", "match": { "status": "open" }, "crossOrganisation": true }, { "group": "team-toezicht", "match": { "caseType": { "$in": ["ct-permit"] } } }], "inheritFromPublic": true }`
- **AND** user `femke` is in `team-toezicht` with active organisation `org-1`
- **WHEN** `femke` lists cases, counts them, or reads one by id
- **THEN** open cases of every organisation MUST be returned
- **AND** `ct-permit` cases of other organisations that are not open MUST NOT be returned

#### Scenario: A rule may declare that it crosses organisations
@e2e exclude an authorisation rule (a rule declared crossOrganisation lists every organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a read rule `{ "group": "landelijk-team", "match": { "caseType": "ct-national" }, "crossOrganisation": true }`
- **WHEN** a member of `landelijk-team` lists the schema
- **THEN** the `ct-national` rows of every organisation MUST be returned for that member
- **AND** a `crossOrganisation` value other than the boolean `true` MUST NOT take the rule across organisations

#### Scenario: A search that names no table reads under each table's rules
@e2e exclude an authorisation rule (a search naming no table applies each table's own rules) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` has active organisation `org-1`
- **AND** a search names no register or schema and selects by `_ids` or `_relations_contains`
- **AND** the selected rows lie in several tables, some of them in `org-2`
- **WHEN** `jan` runs the search
- **THEN** each table MUST answer under the same organisation boundary and read rules as a listing of that table
- **AND** the `org-2` rows MUST NOT appear in the results, the total, or the registers and schemas of the response

### Requirement: Scope Audit (Who Has Access to What)
The system MUST provide mechanisms to determine which groups/users have access to which schemas and properties, supporting compliance auditing and access reviews.

#### Scenario: Extract authorised groups per schema for audit reporting
@e2e exclude a PHP service call (PermissionHandler::getAuthorizedGroups per schema and action for audit) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register with 5 schemas, each with different authorization configurations
- **WHEN** an administrator queries the effective permissions via `PermissionHandler::getAuthorizedGroups()` for each schema and action
- **THEN** the system MUST return the list of group IDs that have permission for each CRUD action
- **AND** an empty array MUST indicate "all groups have permission" (no authorization configured)

#### Scenario: OAS specification serves as a machine-readable access audit
@e2e exclude an OAS contract (the scopes block serves as a machine-readable access audit) with no screen of its own; asserted by PHPUnit
- **GIVEN** the generated OAS for a register
- **WHEN** an auditor examines `components.securitySchemes.oauth2.flows.authorizationCode.scopes`
- **THEN** all groups that have any access to any endpoint MUST be listed
- **AND** each operation's `security` block MUST show exactly which groups can access that endpoint
- **AND** the 403 response in RBAC-protected operations MUST indicate that authorization is enforced

#### Scenario: Property-level audit via schema inspection
@e2e exclude a PHP service call (Schema::getPropertiesWithAuthorization for property-level audit) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `inwoners` with properties `naam` (no auth), `bsn` (auth: `bsn-geautoriseerd`), `adres` (auth: `adres-geautoriseerd`)
- **WHEN** `Schema::getPropertiesWithAuthorization()` is called
- **THEN** it MUST return `{ "bsn": { "read": [...], "update": [...] }, "adres": { "read": [...], "update": [...] } }`
- **AND** `naam` MUST NOT appear in the result (it has no property-level authorization)

#### Scenario: Security event logging for access decisions
@e2e exclude a background log write (security event logged on an RBAC denial) with no screen of its own; asserted by PHPUnit
- **GIVEN** `SecurityService` logs authentication events (success, failure, lockout)
- **WHEN** RBAC denies access to a schema or property
- **THEN** `PermissionHandler` MUST log a warning with the user, schema, action, and denial reason
- **AND** the log entry MUST be queryable for compliance reviews

### Requirement: Default Scopes for New Registers and Schemas
When a new register or schema is created without explicit authorization configuration, the system MUST apply sensible defaults that ensure security without blocking legitimate access.

#### Scenario: New schema without authorization allows all authenticated access
@e2e exclude a PHP service call (PermissionHandler::hasPermission opens an unconfigured new schema to signed-in users) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user creates a new schema `notities` without setting any `authorization` block
- **WHEN** `PermissionHandler::hasPermission()` evaluates access for `notities`
- **THEN** `$authorization` MUST be `null` or empty
- **AND** `hasGroupPermission()` MUST return `true` (no authorization = open access to all)
- **AND** the generated OAS MUST NOT have per-operation `security` overrides for `notities` endpoints

#### Scenario: New register inherits no authorization defaults
@e2e exclude a pure data rule (a new register carries no authorization defaults) with no screen of its own; asserted by PHPUnit
- **GIVEN** a new register is created
- **WHEN** schemas are added to the register without explicit authorization
- **THEN** each schema MUST independently default to open access (no inherited restrictions)
- **AND** administrators SHOULD be prompted or advised to configure authorization before production use

#### Scenario: Adding authorization to an existing open schema
@e2e exclude an authorisation rule (adding authorization to an open schema closes it to other groups) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `notities` currently has no authorization (open access)
- **WHEN** an administrator adds `{ "read": ["medewerkers"], "create": ["medewerkers"] }`
- **THEN** the new authorization MUST take effect on the next request (after OPcache refresh)
- **AND** previously-open endpoints MUST now enforce the new group requirements
- **AND** the OAS MUST be regenerated to include the new scopes

### Requirement: Scope Migration on Schema Changes
When a schema's authorization configuration changes (groups added, removed, or renamed), the system MUST handle the transition gracefully without orphaning existing objects or breaking active API sessions.

#### Scenario: Adding a new group to a schema's authorization
@e2e exclude an authorisation rule (a group added to a schema's authorization gains access immediately) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` currently has `read: ["behandelaars"]`
- **WHEN** `kcc-team` is added: `read: ["behandelaars", "kcc-team"]`
- **THEN** users in `kcc-team` MUST gain immediate read access to meldingen
- **AND** existing `behandelaars` access MUST remain unchanged
- **AND** the next OAS generation MUST include `kcc-team` in the scopes

#### Scenario: Removing a group from a schema's authorization
@e2e exclude an authorisation rule (a group removed from a schema's authorization loses access immediately) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has `update: ["behandelaars", "kcc-team"]`
- **WHEN** `kcc-team` is removed: `update: ["behandelaars"]`
- **THEN** users in `kcc-team` (but not `behandelaars`) MUST lose update access immediately
- **AND** the next OAS generation MUST no longer include `kcc-team` in update scopes (unless used by other schemas)

#### Scenario: Renaming a Nextcloud group used in authorization
@e2e exclude an external change (a group renamed in Nextcloud leaves stale authorization entries) with no screen of its own; asserted by PHPUnit
- **GIVEN** Nextcloud group `vth-team` is used in schema authorization
- **WHEN** the administrator renames the group to `vergunningen-team` in Nextcloud
- **THEN** the schema authorization JSON MUST be manually updated to reference `vergunningen-team`
- **AND** until updated, users in the renamed group MUST lose access (the old group name no longer matches)

### Requirement: API Scope Enforcement Across All Access Methods
RBAC scopes MUST be enforced consistently across all access methods: REST API, GraphQL, MCP tools, search, and data export. The enforcement MUST use the same `PermissionHandler`, `PropertyRbacHandler`, and `MagicRbacHandler` for all methods.

#### Scenario: REST API enforces scopes via PermissionHandler
@e2e exclude an HTTP contract (GET /api/objects/{register}/{schema} enforced by PermissionHandler) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `medewerker-1` in group `kcc-team`
- **AND** schema `bezwaarschriften` allows only `juridisch-team`
- **WHEN** `medewerker-1` sends GET `/api/objects/{register}/bezwaarschriften`
- **THEN** `PermissionHandler::checkPermission()` MUST throw an Exception
- **AND** the HTTP response MUST be 403 Forbidden

#### Scenario: GraphQL enforces scopes identically to REST
@e2e exclude a GraphQL API contract (GraphQL enforces the same scopes as REST) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema and user as above
- **WHEN** `medewerker-1` sends a GraphQL query for `bezwaarschriften`
- **THEN** `PermissionHandler::checkPermission()` MUST be called with action `read`
- **AND** the same authorization rules MUST be evaluated

#### Scenario: Cross-schema GraphQL queries enforce per-schema scopes
@e2e exclude a GraphQL API contract (cross-schema GraphQL queries enforce per-schema scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** user can read `orders` (schema-level) but NOT `klanten` (schema-level)
- **WHEN** they query `order { title klant { naam } }` via GraphQL
- **THEN** `klant` MUST return `null` with a partial error at `["order", "klant"]` with `extensions.code: "FORBIDDEN"`
- **AND** the `title` field MUST still return data (partial success)

#### Scenario: MCP tools enforce scopes via Nextcloud auth
@e2e exclude an MCP API contract (the objects MCP tool enforces scopes via Nextcloud auth) with no screen of its own; asserted by PHPUnit
- **GIVEN** an MCP client authenticated via Basic Auth as user `api-user`
- **AND** `api-user` is in group `kcc-team` but not `juridisch-team`
- **WHEN** the MCP client invokes `mcp__openregister__objects` with action `list` on schema `bezwaarschriften`
- **THEN** RBAC MUST be enforced using `api-user`'s group memberships
- **AND** access to `bezwaarschriften` MUST be denied if `kcc-team` is not in the authorization rules

#### Scenario: Search results respect RBAC scopes
@e2e exclude an authorisation rule (search API results respect RBAC scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` in group `sociale-zaken`
- **AND** schema `meldingen` has conditional RBAC matching on `_organisation`
- **WHEN** `jan` searches for meldingen via the search API
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST filter results at the query level
- **AND** facet counts MUST reflect only the accessible objects

### Requirement: Frontend Scope Checking
The frontend MUST be able to determine the current user's effective permissions for UI rendering decisions (e.g., hiding create buttons, disabling edit fields) without making speculative API calls.

#### Scenario: Frontend checks schema-level permissions via API
@e2e exclude an HTTP contract (schema metadata and OAS expose the authorization configuration) with no screen of its own; asserted by PHPUnit
- **GIVEN** the frontend needs to know if the current user can create objects in schema `meldingen`
- **WHEN** it queries the schema metadata endpoint or the OAS specification
- **THEN** the response MUST include the authorization configuration for the schema
- **AND** the frontend MUST be able to compare the user's groups (available from Nextcloud session) against the `create` groups

#### Scenario: Frontend hides UI elements based on property-level RBAC
- **GIVEN** the frontend renders an object detail view for schema `dossiers`
- **AND** property `interneAantekening` has property-level read authorization for `redacteuren`
- **WHEN** the current user is NOT in `redacteuren`
- **THEN** the `interneAantekening` field MUST be absent from the API response (filtered by `PropertyRbacHandler::filterReadableProperties()`)
- **AND** the frontend MUST handle the missing field gracefully (not rendering the field rather than showing an empty value)

#### Scenario: Frontend uses OAS security blocks for permission discovery
- **GIVEN** the frontend has loaded the OAS specification for the register
- **WHEN** it inspects the `security` block of the POST operation for schema `meldingen`
- **THEN** it MUST find the OAuth2 scopes required for creating objects
- **AND** it can compare these against the current user's groups to determine if the "Create" button should be shown

### Requirement: Effective-Scope Discovery API

The system MUST expose an effective-scope discovery endpoint so clients
(frontend feature gates, OAuth2 token exchange, downstream apps) can learn which
`(register, schema, action)` tuples the current user may perform without probing
every endpoint. `ScopesController::index()` (`GET /api/scopes`) MUST return an
envelope `{user, isAdmin, groups, scopes}` where `scopes` is a list of
`{register, schema, actions}` entries keyed by slug. For each in-scope
(register, schema) pair the controller MUST probe `PermissionHandler::hasPermission()`
for the five canonical actions (`read`, `create`, `update`, `delete`, `list`)
and include only the granted ones, omitting pairs with no granted actions. Admin
callers MUST short-circuit to the full action vocabulary for every pair,
mirroring the admin-bypass in `PermissionHandler`. Unauthenticated callers MUST
be supported with `user: null`. Optional `register` and `schema` query
parameters (id|uuid|slug) MUST narrow the response, and resolution MUST keep the
multitenancy filter on so the endpoint cannot enumerate across tenants.

#### Scenario: Authenticated user discovers effective scopes
@e2e exclude an HTTP contract (GET /api/scopes returns the caller's effective scopes) with no screen of its own; asserted by PHPUnit
- **GIVEN** an authenticated non-admin user in groups `users` and `hr`
- **WHEN** a GET request is sent to `/api/scopes`
- **THEN** the response MUST include `user`, `isAdmin: false`, `groups`, and a `scopes` list
- **AND** each scope entry MUST list only the actions granted by `PermissionHandler::hasPermission()` for that (register, schema) pair
- **AND** pairs with no granted action MUST be omitted

#### Scenario: Admin receives the full action vocabulary
@e2e exclude a PHP service call (the scopes controller index returns the full action vocabulary to admins) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller in the `admin` group
- **WHEN** `index()` builds the response
- **THEN** `isAdmin` MUST be `true`
- **AND** `collectActionsForUser()` MUST short-circuit to `["read", "create", "update", "delete", "list"]` for every (register, schema) pair

#### Scenario: Filter discovery by register and schema
@e2e exclude a PHP service call (resolveRegisters and resolveSchemas filter scope discovery) with no screen of its own; asserted by PHPUnit
- **GIVEN** a GET request to `/api/scopes?register=decidesk&schema=meeting`
- **WHEN** `resolveRegisters()` and `resolveSchemas()` apply the filters
- **THEN** only the matching register/schema MUST be evaluated
- **AND** the multitenancy filter MUST remain on so cross-tenant enumeration is not possible

#### Scenario: Unauthenticated caller is supported
@e2e exclude an HTTP contract (GET /api/scopes for an unauthenticated caller) with no screen of its own; asserted by PHPUnit
- **GIVEN** no active user session
- **WHEN** a GET request is sent to `/api/scopes`
- **THEN** the response MUST set `user: null` and `isAdmin: false`
- **AND** only scopes reachable by the `public` pseudo-group MUST be returned

### Requirement: RBAC settings configuration API
The system SHALL expose an admin-gated API for reading and writing the RBAC enablement and
configuration dials that govern scope enforcement. `ConfigurationSettingsController`
provides `getRbacSettings` (delegating to `SettingsService::getRbacSettingsOnly()`) and
`updateRbacSettings` (delegating to `SettingsService::updateRbacSettingsOnly()`). Both
return HTTP 500 with an `error` field on service failure.

#### Scenario: Read RBAC settings
@e2e exclude an HTTP contract (getRbacSettings returns the RBAC settings document) with no screen of its own; asserted by PHPUnit
- **WHEN** `getRbacSettings` is called
- **THEN** it MUST return the RBAC settings document from `SettingsService::getRbacSettingsOnly()`

#### Scenario: Update RBAC settings
- **GIVEN** an admin toggles RBAC enforcement and posts the change
- **WHEN** `updateRbacSettings` runs
- **THEN** it MUST persist the change via `SettingsService::updateRbacSettingsOnly()` and return the updated settings
- @e2e exclude covered by tests/Unit/Controller/Settings/ConfigurationSettingsControllerUpdatesTest.php::testParamsReachTheSectionsOwnMethod 'rbac' (phpunit)

### Requirement: Custom (non-canonical) action verbs MUST be resolvable via a voting event pair
When `PermissionHandler` evaluates an action that is NOT one of the canonical five (`read`, `create`, `update`, `delete`, `list`), it MUST dispatch a `CustomScopeEvaluatingEvent` so consuming apps that declare custom action verbs on a register can contribute a verdict. The verdict is first-vote-wins: the first listener to call `allow()` OR `deny()` decides, and subsequent votes are ignored so the outcome is deterministic regardless of listener registration order. When no listener votes, the handler MUST fall through to the standard rule chain. After a listener-driven verdict, a paired telemetry `CustomScopeEvaluatedEvent` MUST be dispatched for observers (audit, dashboards, analytics) without participating in the decision.

#### Scenario: Custom verb dispatches the evaluating event with full context
@e2e exclude a background event (the custom-verb evaluating event dispatched with full context) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register declares a custom action verb `approve` and a user `jan` (groups `["behandelaars"]`) attempts it on schema `besluiten`
- **WHEN** `PermissionHandler` evaluates the `approve` action
- **THEN** a `CustomScopeEvaluatingEvent` MUST be dispatched
- **AND** `getSchema()` MUST return the `besluiten` schema, `getAction()` MUST return `"approve"`, `getUserId()` MUST return `"jan"`, and `getUserGroups()` MUST return `["behandelaars"]`
- **AND** `getObject()` MUST return the target `ObjectEntity` when one was supplied, otherwise `null`

#### Scenario: First listener vote wins and short-circuits
@e2e exclude a background event (the first listener vote wins and short-circuits) with no screen of its own; asserted by PHPUnit
- **GIVEN** two listeners are registered for `CustomScopeEvaluatingEvent`
- **WHEN** the first listener calls `allow()` and the second calls `deny()`
- **THEN** `getVerdict()` MUST return `true` (the first vote)
- **AND** `hasVerdict()` MUST return `true`
- **AND** the second listener's `deny()` MUST be ignored

#### Scenario: No listener votes falls through to the standard rule chain
@e2e exclude a background event (no listener vote falls through to the standard rule chain) with no screen of its own; asserted by PHPUnit
- **GIVEN** no listener casts a verdict on the `CustomScopeEvaluatingEvent`
- **WHEN** evaluation completes
- **THEN** `hasVerdict()` MUST return `false` and `getVerdict()` MUST return `null`
- **AND** `PermissionHandler` MUST evaluate the action against the standard static rule chain
- **AND** no `CustomScopeEvaluatedEvent` MUST be dispatched (the standard rule-chain audit paths capture that outcome)

#### Scenario: Telemetry event reports the resolved verdict and its origin
@e2e exclude a background event (CustomScopeEvaluatedEvent reports the verdict and its origin) with no screen of its own; asserted by PHPUnit
- **GIVEN** a listener resolved a custom-scope evaluation to `true`
- **WHEN** the paired `CustomScopeEvaluatedEvent` is dispatched
- **THEN** `getVerdict()` MUST return `true` and `isFromListener()` MUST return `true`
- **AND** `getSchema()`, `getAction()`, and `getUserId()` MUST mirror the evaluating event's context

### Requirement: Schema and register authorization MUST accept an optional `inheritFromPublic` boolean

Schema and register authorization blocks MUST accept an optional `inheritFromPublic` field, boolean. The default value (when the field is absent or `null`) MUST be resolved via the cascade documented below. Existing schemas and registers that do not set the field MUST behave identically to before this change (default `true`).

#### Scenario: Schema authorization without inheritFromPublic preserves pre-change behaviour
@e2e exclude an authorisation rule (a schema without inheritFromPublic behaves as before) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose authorization block has no `inheritFromPublic` field
- **AND** the register's authorization block also has no `inheritFromPublic` field
- **AND** the tenant default IAppConfig key is unset
- **WHEN** RBAC checks run
- **THEN** the effective `inheritFromPublic` value is `true` (the pre-change behaviour)
- **AND** authenticated users qualify for `public` rules as they did before

#### Scenario: Schema sets inheritFromPublic explicitly
@e2e exclude a pure data rule (a schema stores inheritFromPublic explicitly) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose authorization block contains `"inheritFromPublic": false`
- **WHEN** RBAC checks run
- **THEN** the effective value is `false` for that schema
- **AND** authenticated users do NOT qualify for `public` rules on that schema

#### Scenario: Schema authorization round-trip preserves the field
@e2e exclude a PHP service call (Schema::getAuthorization round-trips inheritFromPublic) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema saved with `"inheritFromPublic": false` in its authorization block
- **WHEN** the schema is fetched and re-serialised via `Schema::getAuthorization()`
- **THEN** the returned array contains `inheritFromPublic` with value `false`
- **AND** the JSON serialisation includes the field

### Requirement: The effective value of `inheritFromPublic` MUST be resolved via cascade

The cascade order MUST be: schema's authorization → register's authorization → tenant-wide `IAppConfig` key `openregister.rbac.inherit_from_public_default` → hard-coded `true`. The first explicitly-set value wins. `null` MUST be treated as "unset" (cascade falls through to the next level).

#### Scenario: Cascade falls back to register when schema has no value
@e2e exclude a server-side rule (inheritFromPublic cascades to the register when the schema is unset) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose authorization has NO `inheritFromPublic` field
- **AND** the parent register's authorization has `"inheritFromPublic": false`
- **WHEN** the resolver is called for that schema
- **THEN** the resolved value is `false`

#### Scenario: Cascade falls back to tenant default when neither schema nor register sets it
@e2e exclude a server-side rule (inheritFromPublic cascades to the tenant default) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema and register without the field
- **AND** IAppConfig `openregister.rbac.inherit_from_public_default` is set to `false`
- **WHEN** the resolver is called
- **THEN** the resolved value is `false`

#### Scenario: Cascade falls back to hard-coded true when nothing is set
@e2e exclude a server-side rule (inheritFromPublic falls back to true when nothing is set) with no screen of its own; asserted by PHPUnit

- **GIVEN** no schema, register, or tenant default is set
- **WHEN** the resolver is called
- **THEN** the resolved value is `true`

#### Scenario: Schema explicit value wins over register and tenant
@e2e exclude a server-side rule (a schema's explicit inheritFromPublic wins over register and tenant) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema sets `"inheritFromPublic": true`
- **AND** register sets `"inheritFromPublic": false`
- **AND** tenant default is `false`
- **WHEN** the resolver is called
- **THEN** the resolved value is `true` (schema wins)

#### Scenario: null is treated as "unset"
@e2e exclude a server-side rule (inheritFromPublic null is treated as unset) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema authorization contains `"inheritFromPublic": null`
- **AND** register sets `"inheritFromPublic": false`
- **WHEN** the resolver is called
- **THEN** the cascade continues past the schema; the resolved value is `false` (from register)

### Requirement: When `inheritFromPublic` is `false`, authenticated users MUST NOT qualify for `public` rules

When the resolved `inheritFromPublic` is `false`, the PHP-side `PermissionHandler::hasPermission` MUST NOT fall back to `hasGroupPermission(public, ...)` for authenticated users; it MUST return only the result of evaluating the user's own group memberships (plus owner / admin checks). Anonymous users see no behaviour change — the public-fallback path was never used for them in the first place.

The SQL-side filter (`MagicRbacHandler::applyRbacFilters` and `buildRbacConditionsSql`) MUST equivalently exclude `public`-grouped rules from contributing conditions for authenticated users. The simple-string `'public'` rule MUST NOT grant unconditional access to authenticated users when the flag is `false`. Conditional `{group: "public", match: ...}` rules MUST NOT add their match conditions to the WHERE clause for authenticated users when the flag is `false`.

#### Scenario: Authenticated user is denied when inheritance is off and only public has access
@e2e exclude an authorisation rule (inheritFromPublic false denies a signed-in user a public-only read) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `inheritFromPublic: false` and authorization `read: [{group: "public", match: <some-match>}]`
- **AND** an authenticated user `alice` not a member of any group named in any rule
- **AND** an object that satisfies the public match
- **WHEN** alice attempts to read the object
- **THEN** access is denied
- **AND** the SQL filter excludes the object from listings for alice

#### Scenario: Anonymous user is granted when public match passes (regardless of flag)
@e2e exclude an HTTP contract (an anonymous read is granted by a public match whatever the flag) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema as above
- **WHEN** an anonymous (unauthenticated) request reads the object
- **THEN** access is granted (the public match is satisfied)
- **AND** the SQL filter includes the object

#### Scenario: Authenticated user with explicit group membership is still granted
@e2e exclude an authorisation rule (explicit group membership still grants with inheritFromPublic false) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `inheritFromPublic: false` and authorization `read: [{group: "public", match: ...}, "editors"]`
- **AND** an authenticated user `bob` in the `editors` group
- **WHEN** bob attempts to read the object
- **THEN** access is granted (via the explicit `editors` rule)
- **AND** the SQL filter includes the object for bob

#### Scenario: Owner check is unaffected by the flag
@e2e exclude an authorisation rule (the owner check ignores inheritFromPublic) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `inheritFromPublic: false` and `read: [{group: "public", match: ...}]`
- **AND** an authenticated user `carol` who is the owner of an object
- **WHEN** carol attempts to read the object
- **THEN** access is granted via the owner shortcut, regardless of the flag

#### Scenario: Admin user is unaffected by the flag
@e2e exclude an authorisation rule (admin ignores inheritFromPublic) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `inheritFromPublic: false`
- **AND** an authenticated user in the `admin` group
- **WHEN** the admin reads any object on this schema
- **THEN** access is granted via the admin bypass, regardless of the flag

### Requirement: When `inheritFromPublic` is `true` (or unset), behaviour MUST be identical to before this change

For any schema, register, or tenant where the resolved `inheritFromPublic` is `true` (the default), authenticated users MUST continue to qualify for `public` rules exactly as they did before this change. The new code paths MUST NOT introduce any behavioural drift for schemas that don't opt out.

#### Scenario: Pre-change schema is unaffected
@e2e exclude an authorisation rule (a pre-change schema reads as before) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with no `inheritFromPublic` field anywhere in its cascade
- **AND** an authenticated user
- **AND** an object satisfying a public match rule
- **WHEN** the user attempts to read the object
- **THEN** access is granted
- **AND** the result is identical to pre-change behaviour

### Requirement: The simple-string `'authenticated'` rule MUST be unaffected by the flag

The existing `'authenticated'` simple-rule string (recognised by `MagicRbacHandler::processSimpleRule` line 274-276) grants unconditional access to any logged-in user. This behaviour MUST be unchanged by `inheritFromPublic`. The flag concerns the `public` group only.

#### Scenario: 'authenticated' rule still grants access when public inheritance is disabled
@e2e exclude an authorisation rule (an authenticated rule still grants with public inheritance off) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `inheritFromPublic: false` and `read: ["authenticated"]`
- **AND** an authenticated user
- **WHEN** the user attempts to read
- **THEN** access is granted (via the `authenticated` rule, independent of the flag)

### Requirement: PHP-side and SQL-side enforcement MUST be identical

For any combination of (user state, flag value, authorization rules, object data), the result of `PermissionHandler::hasPermission` (per-object check) MUST agree with whether the SQL filter (`MagicRbacHandler::applyRbacFilters`) would include the object in a listing. The two layers MUST NOT diverge.

#### Scenario: Per-object check and listing filter agree across the four-state matrix
@e2e exclude an HTTP contract (per-object hasPermission and the listing filter agree across the four-state matrix) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `read: [{group: "public", match: <m>}]`
- **AND** the four states: (anon, authenticated) × (inheritFromPublic true, false)
- **AND** an object satisfying the public match
- **WHEN** the per-object `hasPermission` check runs AND the listing endpoint runs
- **THEN** for each of the four states, the per-object check's boolean result matches the listing's include/exclude decision for that object

### Requirement: A declared group MUST exist as a Nextcloud group

Every group id named in a register, schema or property `authorization` block, and every group id declared in a configuration's `components.securitySchemes.oauth2.flows.authorizationCode.scopes` map, SHALL be created as a Nextcloud group if it does not already exist.

This closes a silent-denial gap. `PermissionHandler::hasGroupPermission()` resolves access by membership test alone, so a group that was never created and a group nobody belongs to are indistinguishable: both deny every caller, with no error raised or logged. A typo in an `authorization` block is therefore invisible and reads exactly like a working access control.

Group ids are free-form and SHALL NOT be prefixed or namespaced. Two apps declaring the same id converge on one Nextcloud group by design; a declaring app therefore MUST NOT assume it owns a group it declared.

Provisioning SHALL be create-only: it MUST NOT delete a group, and MUST NOT add or remove members. `admin` and `public` SHALL never be provisioned — `admin` is Nextcloud's built-in group and is short-circuited before any group test, and `public` is a pseudo-principal for anonymous access rather than a membership-bearing group.

#### Scenario: A group named only in a property rule is created
@e2e exclude an import rule (a group named only in a property rule is created) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema whose property `bsn` declares `authorization.read: ["privacy-officers"]` and whose schema-level block never mentions that group
- **AND** no Nextcloud group `privacy-officers` exists
- **WHEN** the configuration is imported
- **THEN** the Nextcloud group `privacy-officers` exists
- **AND** it has no members, so the rule still denies every caller until an administrator populates it

#### Scenario: Reserved principals are never created as groups
@e2e exclude an import rule (reserved principals are never created as groups) with no screen of its own; asserted by PHPUnit

- **GIVEN** an authorization block granting `read` to `public` and `delete` to `admin`
- **WHEN** the configuration is imported
- **THEN** no Nextcloud group named `public` is created
- **AND** no attempt is made to create `admin`

#### Scenario: Match conditions are not mistaken for principals
@e2e exclude an import rule (match conditions are not collected as principals) with no screen of its own; asserted by PHPUnit

- **GIVEN** a rule `{ "group": "behandelaars", "match": { "status": "open" } }`
- **WHEN** declared groups are collected
- **THEN** only `behandelaars` is provisioned
- **AND** no group named `status` or `open` is created

#### Scenario: Role assignments name groups in their values, not their keys
@e2e exclude an import rule (role assignments name groups in their values, not keys) with no screen of its own; asserted by PHPUnit

- **GIVEN** an authorization block with `roles: { "behandelaar": "groep-a", "beheerder": ["groep-b", "groep-c"] }`
- **WHEN** declared groups are collected
- **THEN** `groep-a`, `groep-b` and `groep-c` are provisioned
- **AND** no group named `behandelaar` or `beheerder` is created

#### Scenario: Provisioning survives a refusing group backend
@e2e exclude an import rule (provisioning survives a refusing group backend) with no screen of its own; asserted by PHPUnit

- **GIVEN** three declared groups, of which the second is refused by a read-only group backend
- **WHEN** provisioning runs
- **THEN** the first and third groups are created
- **AND** the refusal is logged against the declaring app rather than aborting the import

### Requirement: Declared groups MUST be provisioned before the import skip check

Provisioning SHALL run on every configuration import, including one that the content-hash check would skip.

The skip means "importing would write exactly what is already stored" — a statement about stored data, which says nothing about whether the Nextcloud groups those authorization blocks name still exist. Provisioning after the skip would mean a group deleted by an administrator is never restored, because the very configuration that declares it is the one being skipped.

#### Scenario: An unchanged re-import restores a hand-deleted group
@e2e exclude an import rule (an unchanged re-import restores a hand-deleted group) with no screen of its own; asserted by PHPUnit

- **GIVEN** a configuration whose stored content hash matches the incoming document, so the import is skipped
- **AND** a group it declares has since been deleted by an administrator
- **WHEN** the configuration is imported again
- **THEN** the declared group exists again
- **AND** no configuration entities are re-written

### Requirement: Provisioning MUST NOT depend on a leaf app's repair-step wiring

Declared groups SHALL be reconciled by an OpenRegister-owned background sweep in addition to the import path, and that sweep SHALL read the live registers and schemas rather than the shipped configuration files.

Import-time provisioning alone inherits each leaf app's `<repair-steps>` declaration, which is frequently wrong. Nextcloud runs `migrateSchemaOnly()` on a first install (`\OC\Installer::installAppLastSteps`): `<pre-migration>` and `<post-migration>` steps are both skipped, and `<install>` is the only unconditional hook. An app that declares its register import only under `<post-migration>` never imports on a fresh instance — precisely the case where no declared group exists yet.

Reading live entities rather than files additionally covers virtual apps that ship no `register.json`, and restores a group an administrator deleted by hand.

#### Scenario: A fresh install with no `<install>` hook still gets its groups
@e2e exclude a background job (the reconciliation sweep provisions groups without an install hook) with no screen of its own; asserted by PHPUnit

- **GIVEN** an app whose register import is declared only under `<post-migration>`
- **AND** the app is installed for the first time, so that step never runs
- **WHEN** the reconciliation sweep next runs
- **THEN** every group declared by the live registers and schemas exists

#### Scenario: The sweep reads unfiltered rows
@e2e exclude a background job (the reconciliation sweep reads unfiltered rows) with no screen of its own; asserted by PHPUnit

- **GIVEN** the sweep runs from cron, with no logged-in user and no active organisation
- **WHEN** it enumerates registers and schemas
- **THEN** it does so with RBAC and multi-tenancy filtering disabled
- **AND** it therefore does not report a clean pass over rows it never read

### Requirement: An exported configuration MUST declare the groups it depends on

`ExportHandler` SHALL emit `components.securitySchemes.oauth2.flows.authorizationCode.scopes` into the exported configuration document, covering every group named by the exported registers and schemas, at parity with the map `OasService` generates for API consumers.

The scope map is derived from the definitions the document already carries, so it does not recover data the importer could not otherwise derive; what it adds is an explicit, self-describing declaration at the OAS-native location.

#### Scenario: The scope map alone carries every group
@e2e exclude a pure data rule (an exported configuration's scope map carries every group) with no screen of its own; asserted by PHPUnit

- **GIVEN** a configuration with a register-level group, a schema-level group and a property-level group
- **WHEN** it is exported
- **THEN** reading the scope map ALONE — without walking any authorization block — yields all three group ids
- **AND** `admin` is present as a scope
- **AND** `public` is absent unless the configuration grants anonymous access

### Requirement: A declared group with no members MUST be visible

The system SHALL expose, per declared group, whether it exists and how many members it has, so that a declared-but-unpopulated group is discoverable rather than silently denying every caller.

Where the group backend cannot report a count, the member count SHALL be reported as UNKNOWN rather than zero. `OCP\IGroup::count()` returns `int|bool` and yields `false` on backends that cannot count; reporting that as `0` would present a fully populated group as empty and raise the exact false alarm this surface exists to prevent.

#### Scenario: An uncountable backend reports unknown, not empty
@e2e exclude an HTTP contract (the declared-group inventory reports an uncountable backend as unknown); no screen exists yet for the declared-group inventory

- **GIVEN** a declared group on a backend whose `count()` returns `false`
- **WHEN** the declared-group inventory is read
- **THEN** the group's member count is reported as unknown
- **AND** it is NOT reported as having zero members

### Requirement: A userless read inside runAsSystem is a system read
A read made without a user inside `ObjectService::runAsSystem()` (SystemOperationContext) SHALL be treated as a system read by the magic-table access filters, the same way a userless read on the command line already is: RBAC filtering (query-builder and raw-SQL paths) and the organisation boundary SHALL NOT clamp it. This SHALL NOT open any user-facing read: a logged-in user inside the scope MUST still be filtered as that user, a forced-anonymous evaluation (AnonymousEvaluationContext) MUST still be filtered as anonymous, and a userless web read outside the scope MUST still be filtered. SaaS mode keeps the organisation boundary.

#### Scenario: A system write's calculation resolves its references in a web request
@e2e exclude a server-side rule (a system write's calculation resolves references under runAsSystem) with no screen of its own; asserted by PHPUnit
- **GIVEN** a web request with no user, and a case written inside `runAsSystem()` whose calculations declare references to `caseType` and `statusType`, schemas readable by staff only
- **WHEN** ReferenceResolver reads those objects with RBAC and multitenancy on
- **THEN** the referenced objects MUST be found, so the case gets its deadline and status label

#### Scenario: A logged-in user inside the scope is still that user
@e2e exclude a server-side rule (a signed-in user inside runAsSystem is still that user) with no screen of its own; asserted by PHPUnit
- **GIVEN** a logged-in non-admin user inside `runAsSystem()`
- **WHEN** a staff-only schema is read
- **THEN** the read MUST be filtered by that user's rights

#### Scenario: Outside the scope nothing changes
@e2e exclude a server-side rule (outside the runAsSystem scope nothing changes) with no screen of its own; asserted by PHPUnit
- **GIVEN** a web request with no user, outside `runAsSystem()`
- **WHEN** a staff-only schema is read
- **THEN** the read MUST be filtered as anonymous

### Requirement: Related schemas are a catalog read
`GET /api/schemas/{id}/related` SHALL resolve the schema and scan the other schemas without the multitenancy filter (a metadata read, like `GET /api/schemas/{id}`), so a caller who may see the schema gets its related schemas whatever their active organisation.

#### Scenario: A non-admin in another organisation gets related schemas
@e2e exclude an HTTP contract (GET /api/schemas/module/related for a non-admin in another organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** a non-admin whose active organisation does not own schema `module`
- **WHEN** they request `GET /api/schemas/module/related`
- **THEN** the response MUST be HTTP 200 with the incoming and outgoing related schemas, not "Schema not found"

### Requirement: The scoped acting-user and trusted-system operations MUST have a stated contract

Two scoped operations exist on the object service and have shipped without a
spec-level contract: one narrows the caller to a named user for the duration of a
callable, the other elevates to a trusted userless principal. Both are relied on
by flow nodes and background jobs to decide access, so their guarantees are
observable behaviour rather than implementation detail.

The narrowing operation MUST behave as `delegated-identity` requires: it
establishes the named user as the acting identity for the callable only, restores
the previously acting identity when the callable ends — including on a throw —
and grants nothing the named user does not already hold.

The elevating operation MUST be reachable only from code shipped with the
application, per `delegated-identity`.

#### Scenario: The narrowing operation grants nothing
@e2e exclude a PHP service call (the narrowing acting-user operation grants nothing) with no screen of its own; asserted by PHPUnit

- **WHEN** a callable runs narrowed to a user who lacks a permission
- **THEN** an action requiring that permission is refused inside the callable
- **AND** the refusal names the narrowed user, not the ambient caller

#### Scenario: The elevating operation is not reachable from request handling
@e2e exclude a security property (the elevating operation is unreachable from request handling) not observable in a page; asserted by PHPUnit

- **WHEN** handling of an inbound request attempts a trusted userless operation
- **THEN** the attempt is refused
- **AND** the refusal is reported rather than downgraded to a silent no-op

### Requirement: Authorization decisions MUST answer for the acting identity, not the ambient session

Every predicate that decides access — the row-level authorization predicate and
the tenancy predicate — MUST resolve the subject from the acting identity in
force. A caller holding an explicit identity MUST NOT have that identity ignored
in favour of whatever the ambient session carries.

Where no acting identity is in force, an access decision MUST fail closed. A read
MUST NOT silently drop its authorization predicate and return more than the
subject may see; a write MUST NOT be attributed to a named owner while being
decided against a different subject.

#### Scenario: A read and the write it feeds decide against one identity
@e2e exclude an authorisation rule (a read and the write it feeds decide against one identity) with no screen of its own; asserted by PHPUnit

- **WHEN** a lookup selects the object that a subsequent write or delete acts on,
  both within one scoped identity
- **THEN** both the lookup and the action decide against that same identity
- **AND** an object the identity may not act on is not selected by the lookup

#### Scenario: A sessionless read does not widen
@e2e exclude an authorisation rule (a sessionless read does not widen) with no screen of its own; asserted by PHPUnit

- **WHEN** a read runs with no acting identity in force
- **THEN** the read is refused
- **AND** it does not return rows that an authorization predicate would have
  excluded

### Requirement: Delegation MUST NOT be expressed as a permission verb

Acting as another user is a property of the caller's identity, not an action
performed on an object. It MUST NOT be added to the permission vocabulary, and
MUST NOT be expressed as a scope, role or verb on a register, schema or object.

This preserves ADR-010's rule that the core verb set is core's bitmask and that
extensions are enforced at the endpoint performing the action rather than by
widening the RBAC vocabulary.

#### Scenario: No delegation verb appears in the permission model
@e2e exclude a pure data rule (no delegation verb in the permission model) with no screen of its own; asserted by PHPUnit

- **WHEN** the permission model for a register or schema is read
- **THEN** it contains no verb, scope or role expressing "may act as another
  user"

### Requirement: A roles block that resolves to nothing grants nothing

When an authorization block declares `roles` and none of them can be expanded,
because the parent register declares no role definitions or every role name is
unknown, the expanded block SHALL grant no verb to anybody: `read`, `create`,
`update` and `delete` SHALL each be an empty list. It SHALL NOT be read as an
absent block, which is open to every signed in account. The administrator and
object owner bypasses SHALL still apply, and a block that keeps any other rule
after expansion SHALL be evaluated as written.

#### Scenario: A schema with roles only and a register without role definitions
@e2e exclude an authorisation rule (a roles-only schema in a register without role definitions grants nothing) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose authorization is `{"roles": {"behandelaar": ["behandelaars"]}}`
- **AND** a parent register that declares no role definitions
- **WHEN** a signed in user in no group asks to read, update or delete an object of it
- **THEN** each SHALL be refused
- **AND** an administrator SHALL still be allowed

#### Scenario: A schema whose role names are all unknown
@e2e exclude an authorisation rule (a roles block of unknown names expands to nothing) with no screen of its own; asserted by PHPUnit
- **GIVEN** a register declaring the role `viewer`
- **AND** a schema whose authorization assigns only the unknown role `ghost`
- **WHEN** the block is expanded
- **THEN** every canonical verb SHALL be an empty list

### Requirement: A matrix row may add conditions and an end

A department matrix row SHALL accept `where`, extra conditions in the scope vocabulary joined with AND to the row's field condition, and `until`, after which the row grants nothing. A `where` key SHALL be a property of the schema or one of the metadata fields `_organisation` and `_owner`, which the system sets and every enforcement path reads from the row's own column; any other key is refused with `matrix.where-unknown-field`. A `where` that binds a field other than `_organisation` to the caller's organisation (`"$organisation"`, `"$activeOrganisation"` or their `.uuid` form) compiles into a rule that reads other organisations' rows, so anyone who may write matrix rows could otherwise open that door. Such a row SHALL declare `"crossOrganisation": true` (the boolean); without it the validator refuses the row with `matrix.where-crosses-organisations` and the compiler drops it whole. The compiled scope SHALL be an ordinary conditional scope, evaluated identically on the PHP and SQL paths. A row whose `where` holds an empty `$in` SHALL be dropped whole.

#### Scenario: an edit right limited to statuses
@e2e exclude an authorisation rule (a matrix row limited to statuses) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema `case` with a matrix on `assignedGroup`, a row for group `intakers` with value `team-a`, actions `update` and `where` `{status: {$in: ["s1"]}}`, and a second row for `intakers` with actions `read` and no `where`
- **AND** user A in groups `intakers` and `team-a`
- **WHEN** A updates a `team-a` case in status `s1`, then one in status `s2`
- **THEN** the first update is allowed and the second refused
- **AND** A still reads the case in `s2`

#### Scenario: a row limited to the caller's organisation
@e2e exclude an authorisation rule (a matrix row limited to the caller's organisation) with no screen of its own; asserted by PHPUnit

- **GIVEN** a matrix row for group `team-toezicht` with `where` `{_organisation: "$organisation"}`
- **WHEN** the schema is saved, or an app adds the row at check time
- **THEN** the row is accepted and its compiled scope carries `_organisation: "$organisation"` beside the field condition
- **AND** a `where` on `_uuid`, `_created` or another metadata field is refused

#### Scenario: a row whose where reads across organisations must say so
@e2e exclude a validation rule (a matrix row reading across organisations must say so) with no screen of its own; asserted by PHPUnit

- **GIVEN** a matrix row with `where` `{provider: "$organisation"}` and no `crossOrganisation`
- **WHEN** the schema is saved, or an app adds the row at check time
- **THEN** it is refused with `matrix.where-crosses-organisations` and the compiler drops it
- **AND** the same row with `"crossOrganisation": true` compiles into `{provider: "$organisation"}` beside the field condition

#### Scenario: a row past its end
@e2e exclude an authorisation rule (a matrix row past its end grants nothing) with no screen of its own; asserted by PHPUnit

- **GIVEN** a row with `until` yesterday
- **WHEN** its group lists objects
- **THEN** the row admits nobody

### Requirement: `$self` can mean a group the caller is in

A matrix user source SHALL accept `{groups: true}`, making the caller's own values their Nextcloud group ids without a prefix.

#### Scenario: own team
@e2e exclude an authorisation rule ($self resolves to a group the caller is in) with no screen of its own; asserted by PHPUnit

- **GIVEN** a matrix on `assignedGroup` with user source `{groups: true}` and a row `$self` for group `handlers` with `read`
- **AND** user A in `handlers` and `team-a`
- **WHEN** A lists cases
- **THEN** A sees the cases assigned to `team-a` and none assigned to `team-b`

### Requirement: An app contributes matrix rows at check time

A matrix SHALL accept `rowsFrom`, a provider id. At check time OpenRegister SHALL dispatch `MatrixRowsRequestedEvent` once per request and schema and compile the rows listeners add beside the declared rows, through the same validator. A listener failure SHALL contribute no rows.

#### Scenario: a provider row admits, a failing provider admits nobody

- **GIVEN** a schema whose matrix declares `rowsFrom: "dossiq.case-type-rights"` and no rows of its own
- **WHEN** a listener adds a row granting `read` to group `inspectors` on value `team-a`
- **THEN** a member of `inspectors` and `team-a` reads a `team-a` object
- **AND** when the listener throws, the same member reads nothing through the matrix
- @e2e exclude {covered by PHPUnit with a real event dispatcher}

### Requirement: The delegation store MUST sit outside the access control it informs

Grant lookups MUST NOT pass through the object-level authorization path. A read
that decides authorization cannot itself depend on the decision it is making, and
routing it through `ObjectService` would make it do exactly that.

It MUST NOT be resolved by elevating to a trusted userless principal either. That
would put a security-critical read behind the one escape hatch
`delegated-identity` forbids on request paths, and make every grant check a
reason to reach for it.

#### Scenario: Resolving a grant needs neither a subject nor elevation
@e2e exclude a server-side rule (resolving a delegation grant needs neither subject nor elevation) with no screen of its own; asserted by PHPUnit

- **WHEN** an access decision resolves whether a grant exists
- **THEN** the lookup performs no object-level permission check
- **AND** it does not enter a trusted userless scope

### Requirement: Delegation MUST remain outside the permission vocabulary

Consistent with ADR-010 and with `or-delegated-identity`: acting as another user
is a property of the caller's identity, not an action performed on an object. The
grant store MUST NOT be expressed as a permission verb, scope or role.

#### Scenario: No delegation verb is introduced
@e2e exclude a pure data rule (no delegation verb is introduced in the permission model) with no screen of its own; asserted by PHPUnit

- **WHEN** the permission model is read after this change
- **THEN** it contains no verb, scope or role expressing delegation

### Requirement: A schema declares the property that names its parent (REQ-RIC-001)

A schema MAY declare `x-openregister-hierarchy` with a `parent` property
name and a `maxDepth`. The named property MUST be a declared reference to
the same schema; a schema that names anything else SHALL fail to save with
HTTP 422. A schema without the annotation SHALL resolve authorization
exactly as it does today.

#### Scenario: a valid hierarchy declaration is accepted
@e2e exclude a validation rule (a valid x-openregister-hierarchy declaration is accepted on schema save) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema `case` with a `parentCase` property declared as a reference to `case`
- **WHEN** the schema is saved with `x-openregister-hierarchy: {"parent": "parentCase", "maxDepth": 5}`
- **THEN** the save succeeds

#### Scenario: a parent property that points elsewhere is refused
@e2e exclude a validation rule (a hierarchy parent property pointing elsewhere is refused on save) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema `case` whose `assignee` property references the schema `user`
- **WHEN** the schema is saved with `x-openregister-hierarchy: {"parent": "assignee"}`
- **THEN** the save fails with HTTP 422 and the message names the property

#### Scenario: an undeclared hierarchy changes nothing
@e2e exclude an authorisation rule (an undeclared hierarchy leaves per-object grants unchanged) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema without `x-openregister-hierarchy`
- **WHEN** a per-object grant is evaluated on one of its objects
- **THEN** the answer is the same as before this change

### Requirement: A grant on an ancestor answers for its descendants (REQ-RIC-002)

Where a schema declares its hierarchy, a per-object grant on an object
SHALL grant the same verbs on every descendant reachable through the
declared parent property, without a second grant. The inherited grant
SHALL carry the ancestor's verbs and no others. A grant written directly
on a descendant SHALL be evaluated beside the inherited one under the
existing most-specific-wins resolution. The object list SHALL return the
same set the per-object check allows.

#### Scenario: read on the root reaches the grandchild
@e2e exclude an authorisation rule (read on a root reaches its grandchild) with no screen of its own; asserted by PHPUnit

- **GIVEN** a root object, a child and a grandchild linked by the declared parent property
- **AND** a user holding a per-object `read` grant on the root only
- **WHEN** the user reads the grandchild
- **THEN** the grandchild is returned

#### Scenario: read does not become write
@e2e exclude an authorisation rule (inherited read does not become write) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same user and the same `read` grant on the root
- **WHEN** the user saves a change to the child
- **THEN** the write is refused

#### Scenario: the list agrees with the read
@e2e exclude an authorisation rule (the list agrees with inherited reads) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same user and the same grant
- **WHEN** the user lists the schema's objects
- **THEN** the root, the child and the grandchild are all in the result
- **AND** an object in a different tree they hold no grant on is not

#### Scenario: a direct grant on a descendant still applies
@e2e exclude an authorisation rule (a direct grant on a descendant still applies) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user with `read` on the root and a direct `update` grant on the child
- **WHEN** the user saves a change to the child
- **THEN** the write succeeds

### Requirement: Resolution is bounded and fails closed (REQ-RIC-003)

Ancestor resolution SHALL stop at the schema's `maxDepth` and SHALL detect
a cycle in the parent chain. In both cases the resolution SHALL return no
grant and SHALL log the refusal with the object and the reason. Resolution
SHALL be a single recursive query on both the object path and the list
path.

#### Scenario: a cycle grants nothing
@e2e exclude an authorisation rule (a hierarchy cycle grants nothing) with no screen of its own; asserted by PHPUnit

- **GIVEN** two objects that name each other as parent
- **AND** a user with a per-object grant on neither
- **WHEN** the user reads one of them
- **THEN** access is refused and the refusal is logged with the cycle

#### Scenario: a chain longer than maxDepth stops
@e2e exclude an authorisation rule (a chain longer than maxDepth stops) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with `maxDepth: 3` and a chain of six objects
- **AND** a user holding a grant on the top object only
- **WHEN** the user reads the sixth
- **THEN** access is refused

#### Scenario: a list over a tree stays one query

- **GIVEN** a tree of 500 objects at depth 5
- **WHEN** a user with a grant on the root lists them
- **THEN** the list is answered within the performance budget of openregister ADR-009
- @e2e exclude {performance assertion, covered by the query-count test}

### Requirement: An inherited grant names where it came from (REQ-RIC-004)

`GET /api/scopes` and the scope audit SHALL report an inherited grant with
the ancestor object that carries it, distinguishable from a grant written
on the object itself.

#### Scenario: the audit points at the ancestor
@e2e exclude an HTTP contract (the access audit names the ancestor behind an inherited grant) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user who may read a grandchild only through a grant on the root
- **WHEN** an administrator asks who has access to the grandchild
- **THEN** the user is listed with the root named as the source of the grant

### Requirement: The set of grantable permissions is published (REQ-PPD-001)

The system SHALL expose every permission that may be granted in this
instance through a discovery endpoint. Each entry SHALL name the verb,
the app that declared it, the scope levels it may be granted at and a
description a human can read. The canonical verbs (`read`, `create`,
`update`, `delete`, `list`, `manage`) SHALL always be present. A custom
verb SHALL appear only when an app has declared it, and a verb that is
not in the catalogue SHALL NOT be grantable: a role's `actions` array or
an authorization block naming an unknown verb SHALL fail to save with
HTTP 422 naming the verb.

#### Scenario: an administrator reads what can be granted
@e2e exclude an HTTP contract (the permission catalogue lists canonical and app-declared verbs); no screen exists yet for the permission catalogue

- **GIVEN** an instance where one app has declared the custom verb `publish`
- **WHEN** a client requests the permission catalogue
- **THEN** the response includes the six canonical verbs and `publish`
- **AND** `publish` names the app that declared it and a description

#### Scenario: an unknown verb is refused at save
@e2e exclude a validation rule (an unknown verb is refused on register save) with no screen of its own; asserted by PHPUnit

- **GIVEN** a register whose `roles` configuration names the action `approve`, which no app declares
- **WHEN** the register is saved
- **THEN** the save fails with HTTP 422 and the message names `approve`

#### Scenario: a declared verb without an evaluator fails closed
@e2e exclude a background event (a declared verb without an evaluator fails closed) with no screen of its own; asserted by PHPUnit

- **GIVEN** a declared custom verb whose app registers no listener for `CustomScopeEvaluatingEvent`
- **WHEN** the verb is evaluated
- **THEN** the answer is a refusal
- **AND** the refusal names the app that owes the listener

### Requirement: A rule may deny a verb, and a deny is not overridden (REQ-PPD-002)

An authorization entry SHALL be able to name a verb as denied for a
group, a role or an object. A deny SHALL remove that verb inside its
scope and SHALL NOT be overridden by a broader grant, including a grant
inherited from an ancestor object under `x-openregister-hierarchy`. A
grant and a deny written for the same principal at the same level SHALL
fail to save with both rules named. The object list SHALL return the same
set the per-object check allows, so a denied object SHALL NOT appear in a
list.

#### Scenario: a deny on a child beats an inherited grant
@e2e exclude an authorisation rule (a deny on a child beats an inherited grant) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user holding a per-object `read` grant on a root object
- **AND** a deny of `read` on one child of that root
- **WHEN** the user reads that child
- **THEN** the read is refused

#### Scenario: the denied object is absent from the list
@e2e exclude an authorisation rule (a denied object is absent from the list) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same user, the same grant and the same deny
- **WHEN** the user lists the schema's objects
- **THEN** the root and its other descendants are returned
- **AND** the denied child is not in the list

#### Scenario: a broader grant does not restore a denied verb
@e2e exclude an authorisation rule (a broader grant does not restore a denied verb) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema rule granting `update` to the group `behandelaars`
- **AND** a deny of `update` for the role `waarnemer`, held by a member of that group
- **WHEN** that member saves a change
- **THEN** the write is refused

#### Scenario: a grant and a deny at one level is a configuration error
@e2e exclude a validation rule (a grant and a deny at one level is refused on save) with no screen of its own; asserted by PHPUnit

- **GIVEN** an authorization block granting and denying `delete` to the same group at the same level
- **WHEN** the block is saved
- **THEN** the save fails with HTTP 422
- **AND** the message names both rules

#### Scenario: an owner denies a group on their own object
@e2e exclude an HTTP contract (PUT /api/objects/{register}/{schema}/{id}/deny by the owner); no screen exists yet for editing an object's deny list

- **GIVEN** an object whose schema grants `read` to every signed-in user, and its owner
- **WHEN** the owner writes `{"deny": {"read": ["waarnemers"]}}` to `PUT /api/objects/{register}/{schema}/{id}/deny`
- **THEN** a member of `waarnemers` can no longer read or list the object, and the owner still can
- **AND** the change is on the object's audit trail as `deny_changed`, with the list before and after
- **AND** a caller who is neither the owner nor an administrator is refused with 403, and `@self.authorization` stays server-managed on every other write path
- `@e2e tests/e2e/ci/permission-provenance-and-deny.spec.ts` and ObjectDenyWriterTest

#### Scenario: a deny that reaches the owner is refused
@e2e exclude a validation rule (a deny reaching the owner is refused) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same object
- **WHEN** a deny names `authenticated`, the owner's own account or one of the owner's groups
- **THEN** the write is refused with 400 naming the principal, because a deny is not overridden and the record would lose the person who manages it

### Requirement: Administration cannot be denied away (REQ-PPD-003)

A deny SHALL NOT remove `manage` from the last principal holding it on a
register. The save SHALL be refused, and the refusal SHALL name what
would be left without an administrator.

#### Scenario: the last manager cannot be denied
@e2e exclude a validation rule (the last manager cannot be denied manage) with no screen of its own; asserted by PHPUnit

- **GIVEN** a register where one group holds `manage`
- **WHEN** an administrator saves a deny of `manage` for that group
- **THEN** the save fails
- **AND** the message names the register and the group

### Requirement: Every effective permission names the rule that decided it (REQ-PPD-004)

The effective-scope discovery endpoint SHALL report, for each granted
action, the rule that granted it: the register default, the schema rule,
the named role, the per-object grant, or the ancestor object it was
inherited from. For an action a broader rule would have granted and a
deny removed, it SHALL report that deny. The existing `actions` list
SHALL keep its shape so existing callers are unaffected. The scope audit
SHALL report the same provenance, and a denial log entry SHALL name the
rule and not only the decision.

#### Scenario: a grant says where it came from
@e2e exclude an HTTP contract (effective scopes name the rule behind each grant) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user who may `read` a schema through a role on the register
- **WHEN** the client requests the effective scopes
- **THEN** `read` is listed in `actions`
- **AND** its provenance names the role and the register

#### Scenario: an absence says which rule removed it
@e2e exclude an HTTP contract (effective scopes name the rule that removed an absent verb) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user who would hold `update` through a schema rule, with `update` denied for their role
- **WHEN** the client requests the effective scopes
- **THEN** `update` is absent from `actions`
- **AND** the provenance names the deny and the role it was written for

#### Scenario: an instance with no deny is unchanged
@e2e exclude an authorisation rule (an instance with no deny decides as before) with no screen of its own; asserted by PHPUnit

- **GIVEN** an instance declaring no deny and no custom verb
- **WHEN** any authorization decision is made
- **THEN** the answer is the same as before this change

### Requirement: Access is compiled into the query, not applied to the result (REQ-PPD-005)

Grants, inherited grants and denies SHALL be compiled into the object
query and into the search index query as predicates, so that the returned
page, the total and every facet count are computed over the set the caller
may see. The system SHALL NOT filter a fetched page after the fact. The
list path and the per-object check SHALL agree for every object.

#### Scenario: the total counts only what the caller may see
@e2e exclude an HTTP contract (the total and the pages count only the permitted set) with no screen of its own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Db\MagicMapper\MagicRbacRowPredicatePagingTest::testTheTotalAndThePagesCountOnlyWhatTheCallerMaySee

- **GIVEN** a schema holding 100 objects of which the caller may read 12
- **WHEN** the caller lists the schema with a page size of 10
- **THEN** the total is 12, the first page holds 10 and the second holds 2

#### Scenario: facets count the permitted set
@e2e exclude an HTTP contract (facets count only the permitted set) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same caller and a facet over a property
- **WHEN** the facet is requested
- **THEN** the counts sum to 12

#### Scenario: search and list agree
@e2e exclude an authorisation rule (search and list return the same permitted set) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same caller and an object they may not read
- **WHEN** they search for a term that object contains
- **THEN** the object is absent from the results and from the result count

### Requirement: A record is returned with the actions its reader may take (REQ-PPD-006)

An object read SHALL carry the actions the current user may take on that
object, resolved in the same pass that decided the read. The list SHALL
contain the verbs the caller actually holds, deny included, so a client
does not have to guess and does not discover a refusal by attempting it.

#### Scenario: the page renders only what is allowed
@e2e exclude an HTTP contract (an object read lists the reader's allowed actions) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user who may read and update an object but may not delete it
- **WHEN** the object is read
- **THEN** the response lists `read` and `update` and does not list `delete`

#### Scenario: a deny removes the action from the record
@e2e exclude an HTTP contract (a per-object deny removes the verb from the record's actions) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same user with `update` denied on that one object
- **WHEN** the object is read
- **THEN** `update` is absent from the actions

### Requirement: An object answers who holds which right on it, and how that changed (REQ-PPD-007)

The system SHALL answer, for a named object, which principals hold which
verbs on it and the rule behind each grant. The system SHALL keep the
history of that set, so it can report who held which right at a past
moment and which rule changed it. Two roles SHALL be readable side by side
against the catalogue, showing which permissions differ.

#### Scenario: an auditor asks who could open a dossier
@e2e exclude an HTTP contract (an object's effective permissions list each principal with its rule); no screen exists yet for an object's effective permissions

- **GIVEN** an object reachable by one role grant, one per-object grant and one inherited grant
- **WHEN** the object's effective permissions are read
- **THEN** the three principals are listed, each with its verbs and the rule behind it

#### Scenario: the access history answers a question about last year
@e2e exclude an HTTP contract (an object's access history at a past date); no screen exists yet for an object's access history

- **GIVEN** a grant that was removed three months ago
- **WHEN** the object's access history is read for a date before the removal
- **THEN** the grant is reported as held at that date, with the rule that removed it afterwards

#### Scenario: two roles are compared
@e2e exclude a server-side rule (comparing two roles' effective permissions) with no screen of its own; asserted by PHPUnit

- **GIVEN** the roles `behandelaar` and `senior behandelaar`
- **WHEN** the two are compared
- **THEN** the verbs only the senior role holds are listed

### Requirement: Grants may be derived at login, scoped, and given an end (REQ-PPD-008)

A rule SHALL be able to map the claims an identity provider asserts to
roles and scopes when a user signs in, in the same declared shape as any
other authorization rule. A grant MAY carry an end, including an end bound
to the deadline of the workflow step that created it, and an expired grant
SHALL NOT be resolved. When a rule that derives access changes, the system
SHALL re-run the derivation and report how many grants changed. The
`manage` verb SHALL be grantable scoped to a named area, so a person may
administer part of the instance without administering all of it.

#### Scenario: a new employee is authorised without a matrix
@e2e exclude an external system (an identity-provider claim derives grants at login) the e2e rig does not run; asserted by PHPUnit

- **GIVEN** a rule mapping the claim `department: vergunningen` to the role `behandelaar` in that department
- **WHEN** a user with that claim signs in
- **THEN** they hold the role in that department and no other

#### Scenario: a step's grant dies with the step

- **GIVEN** a workflow step granting `read` on a file to its assignee until its deadline
- **WHEN** the deadline passes and the assignee reads the file
- **THEN** the read is refused
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

#### Scenario: changing the rule reports what moved
@e2e exclude a server-side rule (narrowing a derivation rule reports what moved) with no screen of its own; asserted by PHPUnit

- **GIVEN** a derivation rule granting access to 240 objects
- **WHEN** the rule is narrowed and saved
- **THEN** the derivation re-runs and the response names how many grants changed

#### Scenario: a delegated administrator cannot administer everything
@e2e exclude an authorisation rule (a delegated administrator is scoped to their own register) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user holding `manage` scoped to one register
- **WHEN** they try to change the configuration of another register
- **THEN** the write is refused naming the scope of their grant

### Requirement: The deny is recorded before it refuses anything (REQ-PPD-009)

The system SHALL carry a deny enforcement mode with three values: `off`,
`staging` and `enforcing`. The default SHALL be `staging`, and a value the
system does not recognise SHALL be read as `staging`. In `staging` a deny
SHALL be resolved and recorded and SHALL NOT change any answer: the grant
stands, no deny predicate enters the object query, and the recorded entry
SHALL name the rule, the principal it names, the verb and the caller. In
`off` no deny SHALL be resolved and none SHALL be recorded. In `enforcing`
a deny SHALL apply as REQ-PPD-002 describes. Every enforcement path SHALL
read the same mode, so an object read and a list cannot resolve in
different modes within one request. The save-time refusals of REQ-PPD-002
and REQ-PPD-003 SHALL apply in every mode.

#### Scenario: a new deny refuses nobody on the day it is written
@e2e exclude an authorisation rule (a staged deny refuses nobody) with no screen of its own; asserted by PHPUnit

- **GIVEN** an instance that has never set the deny enforcement mode
- **AND** a deny of `read` for the group `waarnemers` on a schema they may read
- **WHEN** a member of that group reads an object of the schema
- **THEN** the read succeeds
- **AND** the system records that the deny would have refused it, naming the rule

#### Scenario: the list is unchanged while staging
@e2e exclude an HTTP contract (the list is unchanged while a deny is staging) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same instance, the same deny and a schema holding 100 readable objects
- **WHEN** the caller lists the schema
- **THEN** the total is 100

#### Scenario: the administrator turns it on
@e2e exclude an authorisation rule (an enforcing deny refuses the read); no screen exists yet for the deny enforcement mode

- **GIVEN** the same instance with the deny enforcement mode set to `enforcing`
- **WHEN** the same member reads the same object
- **THEN** the read is refused

#### Scenario: a contradiction is refused whatever the mode
@e2e exclude a validation rule (a grant and deny of one verb at one level is refused in any mode) with no screen of its own; asserted by PHPUnit

- **GIVEN** an instance in `staging`
- **WHEN** an administrator saves a block granting and denying `delete` to one group at one level
- **THEN** the save fails with HTTP 422

### Requirement: A match can admit by the caller's membership records

A `match` property MAY take an operator object `{ "$memberOf": <operand> }`.
The operand SHALL name a membership schema (`schema`, required), optionally
its register (`register`), the membership field whose values form the set
(`property`, required), the membership field that holds the caller's user id
(`match`, default `userId`), optional static filters (`where`) and an
optional validity window (`current: { from, until }`).

OpenRegister SHALL admit an object for that rule only when the object's value
for the property is in the set of `property` values held by the caller's
membership rows that pass `where` and `current`. The set SHALL be resolved by
`ConditionMatcher::resolveDynamicValue()` into `$in`, so the list query, its
count, the single-object verdict, property-level rules and deny rules read
the same set. The membership rows SHALL be read without the membership
schema's own RBAC and multitenancy, and the user match SHALL be re-checked on
every row read.

#### Scenario: a bookkeeper lists only the rows of their administrations
@e2e exclude an authorisation rule (a membership-record match limits a paged list) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema `boeking` with `read: [{ "group": "shillinq_bookkeeper", "match": { "administrationId": { "$memberOf": { "schema": "administration-membership", "property": "administrationId" } } } }]`
- **AND** user `anna` in group `shillinq_bookkeeper` has membership rows for `adm-1` and `adm-2`
- **AND** the `boeking` table holds rows of `adm-1`, `adm-2` and `adm-3`
- **WHEN** `anna` lists `boeking` with `_limit` and `_page`
- **THEN** every returned row has `administrationId` `adm-1` or `adm-2`
- **AND** the total count equals the number of `adm-1` and `adm-2` rows
- **AND** the pages together hold exactly those rows

#### Scenario: a single read of another administration's row is refused
@e2e exclude an authorisation rule (a single read of another administration's row is refused) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same schema and memberships
- **WHEN** `anna` reads a `boeking` row of `adm-3`
- **THEN** the per-object check refuses it, as the list excludes it

#### Scenario: the role filter and validity window narrow the set
@e2e exclude an authorisation rule (the role filter and validity window narrow the membership set) with no screen of its own; asserted by PHPUnit

- **GIVEN** the operand has `where: { "role": { "$in": ["boekhouder"] } }` and `current: { "from": "validFrom", "until": "validUntil" }`
- **AND** `anna` is `inkijker` in `adm-1`, `boekhouder` in `adm-2` until yesterday, and `boekhouder` in `adm-4` with no end date
- **WHEN** the set is resolved for `anna`
- **THEN** it is `["adm-4"]`

#### Scenario: whatever cannot be resolved denies
@e2e exclude an authorisation rule (an unresolvable membership match denies) with no screen of its own; asserted by PHPUnit

- **GIVEN** a `$memberOf` operand without `schema`, or naming a schema that does not exist, or a caller who is not signed in
- **WHEN** the rule is evaluated on a list or a single object
- **THEN** the rule admits no object
- **AND** the list query carries an impossible predicate rather than dropping the condition

#### Scenario: the set is read once per request
@e2e exclude a performance property (the membership set is read once per request) not observable in a page; asserted by PHPUnit

- **GIVEN** a list of 50 rows evaluated under a `$memberOf` rule
- **WHEN** the list and the per-object checks of the same request run
- **THEN** the membership rows are read once for that caller and operand

### Requirement: An aggregate over a property obeys that property's read rule (REQ-RBAC-140)

A facet, aggregation, grouping or other summary computed over a schema property
SHALL be shown only to a caller who may read that property. A summary that may
not be shown SHALL be ABSENT from the response rather than reported as zero or
empty, and the response SHALL name the fields withheld. Where the read rule
cannot be resolved, the summary SHALL be withheld.

#### Scenario: the value set is not readable to someone the values are not
@e2e exclude an HTTP contract (a facet over a read-governed property is withheld) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property carrying an authorization block or a scope
- **AND** a caller outside it who may list the register
- **WHEN** they request a facet over that property
- **THEN** no bucket for it is returned
- **AND** the field is named as withheld

#### Scenario: a sum is a value
@e2e exclude an authorisation rule (a sum over a governed property obeys its read rule) with no screen of its own; asserted by PHPUnit

- **GIVEN** a caller who may list a schema but may not read one of its properties
- **WHEN** they run an aggregation summing that property
- **THEN** it is refused

#### Scenario: a column heading is a value
- **GIVEN** a kanban view grouped on a property the caller may not read
- **WHEN** the board is opened
- **THEN** the distinct values are not returned as columns

#### Scenario: withheld is not none
@e2e exclude an HTTP contract (a withheld aggregate is told apart from none) with no screen of its own; asserted by PHPUnit

- **GIVEN** an aggregate withheld from a caller
- **WHEN** the response is read
- **THEN** the aggregate is absent rather than zero

#### Scenario: an ungoverned property is unaffected
@e2e exclude an HTTP contract (aggregates over ungoverned properties are unaffected) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with no property-level authorization
- **WHEN** any aggregate is requested
- **THEN** it is computed as before

### Requirement: App code MAY act for an organisation as a named app
OpenRegister SHALL offer `ObjectService::runForOrganisationAsApp(string $appId, string $organisationUuid, callable $operation)`. It MUST behave as `runForOrganisation()` (organisation context, anonymous caller, no system scope, organisation filter always applied) and MUST in addition name `$appId` as the acting app for the duration of the callable. The scope MUST be reachable only from PHP code. An app id that is not a Nextcloud app id (lower case letters, digits and underscores, starting with a letter) MUST be refused before the organisation is looked up and before the callable runs. The previous acting app MUST be in force again when the callable returns or throws; nested scopes MUST apply the innermost app.

#### Scenario: The app acts for the organisation without a user
- **GIVEN** organisation `org-a` exists and an administrator holds the session
- **WHEN** app code calls `runForOrganisationAsApp('portaliq', 'org-a', $fn)`
- **THEN** inside `$fn` the acting principal MUST be `app:portaliq`, the organisation `org-a`, the caller anonymous and the system scope inactive
- @e2e exclude {server-side primitive with no request surface; covered by PHPUnit}

#### Scenario: An invalid app id is refused
@e2e exclude a PHP service call (runForOrganisationAsApp refuses an invalid app id) with no screen of its own; asserted by PHPUnit
- **WHEN** app code calls `runForOrganisationAsApp('app:portaliq', 'org-a', $fn)`
- **THEN** an `InvalidArgumentException` MUST be thrown and `$fn` MUST NOT run

### Requirement: A schema MAY grant create to an app principal
While an app acts, a create by a caller without a session MUST be admitted when the schema's `create` rule names `app:<appId>` for that app. Only `create` MUST be admitted this way. A schema without an authorization block, without a `create` rule, with an empty `create` rule or with `public: true` MUST grant the principal nothing. Outside the scope, and for any other app, the entry MUST admit nobody. A verdict reached inside the scope MUST NOT be served from the permission cache outside it or to another app. A group derived at sign-in MUST NOT be an `app:` principal.

#### Scenario: The destination grants the portal app
@e2e exclude a PHP service call (an app principal granted create on the destination schema) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has `{ "create": ["app:portaliq"], "read": ["behandelaars"] }`
- **WHEN** portaliq creates a case inside `runForOrganisationAsApp('portaliq', 'org-a', ...)`
- **THEN** the create MUST be admitted and the case MUST be stamped with `org-a`

#### Scenario: Another app is not admitted
@e2e exclude a PHP service call (an app not named in the schema is not admitted) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same schema
- **WHEN** learniq creates inside `runForOrganisationAsApp('learniq', 'org-a', ...)`
- **THEN** the create MUST be refused

#### Scenario: Only create is admitted
@e2e exclude an authorisation rule (an app principal is admitted for create only) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `update` rule names `app:portaliq`
- **WHEN** portaliq updates inside the scope
- **THEN** the update MUST be refused

### Requirement: A schema declares a department by role matrix keyed on an object field

A schema's `authorization` block SHALL accept a `matrix` declaration naming
an object field, a user source (a group prefix or a person-schema property),
and rows of (field value, role group, actions). The engine SHALL compile
each row into a conditional scope on that schema so that enforcement runs
through the existing PHP and SQL paths and stays identical between them.
The value `$self` in a row SHALL resolve to the current user's own values
from the user source at query time.

#### Scenario: a group reads only its department's objects
@e2e exclude an authorisation rule (a department role matrix limits each group to its department's objects) with no screen of its own; asserted by PHPUnit

- **GIVEN** schema `case` with a matrix on field `department`, user source group prefix `dept:`, and a row `$self` for group `handlers` with actions `read`
- **AND** user A in groups `handlers` and `dept:VTH`, user B in groups `handlers` and `dept:Belastingen`
- **WHEN** each lists objects of schema `case`
- **THEN** A sees only cases whose `department` is `VTH` and B only cases whose `department` is `Belastingen`

#### Scenario: a matrix naming a missing field is refused
@e2e exclude a validation rule (a matrix naming a missing field is refused on save) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema save with a matrix on field `afdeling` that the schema does not declare
- **WHEN** the schema is saved
- **THEN** the save is refused naming the field

### Requirement: The matrix action set includes a resolvable `handle` verb

The matrix SHALL accept the canonical verbs and the custom verb `handle`.
`handle` SHALL resolve through the existing custom-verb voting pair and
SHALL fall back to `update` when no voter claims it.

#### Scenario: handle without a voter behaves as update
@e2e exclude an authorisation rule (handle without a voter behaves as update) with no screen of its own; asserted by PHPUnit

- **GIVEN** a matrix row granting `handle` and no registered voter for `handle`
- **WHEN** the user in that row updates an object of their department
- **THEN** the update is allowed

### Requirement: An admin edits the matrix as a grid with a per-user preview

The schema admin page SHALL render the matrix as a grid of field values by
role groups with action checkboxes, SHALL write only the `matrix`
declaration, and SHALL show, for a chosen user, the scopes the compiler
produces.

#### Scenario: the preview names the compiled scopes

- **GIVEN** a saved matrix and an admin who picks user A in the preview
- **WHEN** the preview loads
- **THEN** it lists one scope per action group with the condition on the field and A's resolved values

### Requirement: A property's existence is described only to a caller who may read it (REQ-RBAC-141)

A generated API description, of any kind, SHALL describe only the properties the
caller may read. A `required` list SHALL name only properties the same document
describes. The number of properties withheld SHALL be disclosed; their names
SHALL NOT. An administrator SHALL receive the complete description.

#### Scenario: a name is information
@e2e exclude an OAS contract (a governed property's name is withheld from callers who may not read it) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property carrying an authorization block or a scope
- **AND** a caller outside it
- **WHEN** they read the generated API description
- **THEN** the property is absent from it
- **AND** its example and permitted values are absent with it

#### Scenario: the document stays satisfiable
@e2e exclude an OAS contract (the generated description stays satisfiable) with no screen of its own; asserted by PHPUnit

- **GIVEN** a withheld property that the schema marks required
- **WHEN** the description is generated
- **THEN** it is not listed as required

#### Scenario: there is more here and it is not yours
@e2e exclude an OAS contract (the description signals withheld properties) with no screen of its own; asserted by PHPUnit

- **GIVEN** a caller from whom properties were withheld
- **WHEN** they read the description
- **THEN** it states how many were withheld
- **AND** does not name them

#### Scenario: an administrator sees the schema
@e2e exclude an OAS contract (an administrator's description lists every property) with no screen of its own; asserted by PHPUnit

- **GIVEN** an administrator
- **WHEN** they read the description
- **THEN** every property is present

#### Scenario: an ungoverned schema is described in full
@e2e exclude an OAS contract (an ungoverned schema is described in full) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema with no property-level authorization
- **WHEN** any caller reads the description
- **THEN** every property is present and no withheld count is stated

### Requirement: Rights are managed in a permission matrix screen (REQ-RSS-001)

OpenRegister's administrator settings SHALL include a permission matrix with one row per register and per schema and one column per action (read, create, update, delete) plus a public column. Each cell SHALL show the groups that hold the action and whether the grant is set on the schema itself or inherited from its register. An administrator SHALL be able to add or remove a group on a cell, and to assign a role to a group across a whole register in one step, and the change SHALL be saved to the schema's or register's `authorization` through the same save path as a schema edit. The matrix SHALL be shown in the administrator settings only, and a save by a caller who may not manage the schema or register SHALL be refused.

#### Scenario: An administrator grants a group read on a schema
- **GIVEN** an administrator on the permission matrix and a schema `melding` whose read cell is empty
- **WHEN** the administrator adds the group `wijkteam` to the read cell and saves
- **THEN** the schema's `authorization.read` holds `wijkteam`
- **AND** a member of `wijkteam` can list `melding` objects

#### Scenario: An inherited grant is told apart
- **GIVEN** a register that grants `read` to `medewerkers` and a schema in it with no read rule of its own
- **WHEN** the administrator opens the matrix
- **THEN** the schema's read cell shows `medewerkers` marked as inherited from the register

#### Scenario: A caller who may not manage the schema cannot save
@e2e exclude an HTTP contract (403 on a matrix save by a non-manager; the matrix screen is admin-only) with no screen of its own; asserted by PHPUnit
- **GIVEN** a user who may not manage schema `melding`
- **WHEN** the user sends the save the matrix makes
- **THEN** the response is 403 and the authorization is unchanged

### Requirement: An empty rule list means one thing in each layer (REQ-RBAC-142)

A schema cascade SHALL treat an empty or absent action as denied, because nothing
runs after it. A property authorization block SHALL treat an action it does not
name as carrying no restriction at that layer, with the object cascade still
deciding. Neither SHALL be changed to match the other without first measuring the
declarations that rely on it.

#### Scenario: a named property action still narrows
@e2e exclude an authorisation rule (a named property action still narrows) with no screen of its own; asserted by PHPUnit

- **GIVEN** a property naming a group for `read`
- **WHEN** somebody outside that group reads it
- **THEN** it is refused

#### Scenario: an unnamed property action does not narrow
@e2e exclude an authorisation rule (an unnamed property action does not narrow) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same property, naming nothing for `update`
- **WHEN** the property layer is asked
- **THEN** it raises no objection, and the object cascade decides

#### Scenario: a schema cascade's empty action is denied
@e2e exclude an authorisation rule (an empty schema-cascade action is denied) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema cascade declaring an action as an empty list
- **WHEN** permission is checked
- **THEN** it is denied, with only the admin and owner bypasses surviving

### Requirement: A grant may name a role slot on the record rather than a principal (REQ-GSR-001)

A per-object grant MAY name a party role declared on the record instead of a
user or a group. The verbs SHALL be held by whoever occupies that role at the
moment access is evaluated, SHALL move with the occupant when the role is
reassigned, and SHALL be held by nobody while the role is vacant. No grant
SHALL be copied onto the occupant. The scopes read SHALL name the slot as the
source of such a grant.

#### Scenario: the right follows the behandelaar
@e2e exclude an authorisation rule (a role-slot grant follows the record's behandelaar) with no screen of its own; asserted by PHPUnit

- **GIVEN** a case with a grant of `update` to the role `behandelaar`, held by one user
- **WHEN** the role is reassigned to a colleague
- **THEN** the colleague may update the case
- **AND** the first user may no longer update it
- **AND** no grant was edited

#### Scenario: an empty slot grants nothing
@e2e exclude an authorisation rule (an empty role slot grants nothing) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same case with the role vacant
- **WHEN** any user's access is evaluated
- **THEN** nobody holds the slot's verbs

#### Scenario: the answer names the slot
@e2e exclude an HTTP contract (effective scopes name the role slot behind a grant) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user holding access only through the slot
- **WHEN** their scopes are read for the case
- **THEN** the source of the grant is the role slot

### Requirement: A party relationship may grant dated access to the other party's records (REQ-GSR-002)

A party relationship type MAY declare the verbs it grants on the records of
the party at the other end. The grant SHALL hold only while the relationship
record's period is current, SHALL be resolved at evaluation time rather than
written onto the records, and SHALL be reported by the scopes read with the
relationship as its source. A relationship that has ended or has not started
SHALL grant nothing.

#### Scenario: a gemachtigde reads what they are entitled to read
@e2e exclude an authorisation rule (a party relationship grants dated read to a gemachtigde) with no screen of its own; asserted by PHPUnit

- **GIVEN** a relationship type `gemachtigde of` declaring `read`, and a current relationship between two parties
- **WHEN** the gemachtigde reads a record of the other party
- **THEN** the read is allowed
- **AND** the scopes read names the relationship as the source

#### Scenario: the access ends with the mandate

- **GIVEN** the same relationship, whose period has passed
- **WHEN** the same read is attempted
- **THEN** it is refused
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

#### Scenario: nothing is written onto the records
@e2e exclude a pure data rule (a party relationship writes nothing onto the records) with no screen of its own; asserted by PHPUnit

- **GIVEN** a relationship granting access to forty records
- **WHEN** the relationship is created
- **THEN** no grant is written on any of the forty

### Requirement: Handing work to somebody is its own verb (REQ-GSR-003)

`assign` SHALL be part of the governed permission vocabulary and SHALL
appear in the published permission catalogue. Reassigning a record SHALL be
gated on `assign` for the record rather than on an administrator check.
`assign` SHALL be grantable without `update`, and holding `update` SHALL NOT
imply it.

#### Scenario: a coordinator who cannot edit can still hand work over
@e2e exclude an authorisation rule (handover is its own verb, separate from update) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user holding `read` and `assign` on a record and not `update`
- **WHEN** they reassign it to a colleague
- **THEN** the reassignment succeeds
- **AND** a write to the record's data is still refused

#### Scenario: an editor cannot reassign by virtue of editing
@e2e exclude an authorisation rule (update alone does not allow reassigning) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user holding `read` and `update` and not `assign`
- **WHEN** they try to reassign the record
- **THEN** the reassignment is refused

#### Scenario: the verb is discoverable
@e2e exclude an HTTP contract (the handover verb appears in the permission catalogue) with no screen of its own; asserted by PHPUnit

- **GIVEN** the permission catalogue
- **WHEN** it is read
- **THEN** `assign` is listed with its description

### Requirement: Emergency self-granted access is declared, bounded and announced (REQ-GSR-004)

A schema MAY declare that emergency self-granted access is available, naming
the verbs it may grant and its maximum duration. A principal SHALL be able
to take such a grant on one record only by supplying a reason. The grant
SHALL carry exactly the declared verbs, SHALL expire at the declared
duration without any action, and SHALL NOT be renewable beyond an
administered limit. Taking it SHALL notify a declared recipient at that
moment. A schema that does not declare it SHALL refuse the attempt.

#### Scenario: somebody at the counter is helped, on the record
@e2e exclude an authorisation rule (emergency self-granted access is bounded and recorded) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema declaring emergency access granting `read` for four hours
- **WHEN** a handler takes it on one record with a reason
- **THEN** they may read that record
- **AND** the declared recipient is notified at that moment

#### Scenario: it is not a route to administration
@e2e exclude an authorisation rule (emergency access is not a route to administration) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same declaration
- **WHEN** the handler attempts to update the record under the grant
- **THEN** the write is refused

#### Scenario: it ends by itself

- **GIVEN** the same grant, four hours later
- **WHEN** the handler reads the record again
- **THEN** the read is refused
- @e2e exclude {time-dependent, covered by unit tests with a clock fixture}

#### Scenario: a schema that does not allow it refuses
@e2e exclude an authorisation rule (a schema that does not allow emergency access refuses it) with no screen of its own; asserted by PHPUnit

- **GIVEN** a schema declaring no emergency access
- **WHEN** a principal attempts to take it
- **THEN** the attempt is refused naming the schema

### Requirement: A grant may be marked as not travelling to descendants (REQ-GSR-005)

A per-object grant MAY be marked as not inheritable. Such a grant SHALL hold
on the object it is written on and SHALL NOT be resolved for any descendant
through the declared hierarchy, while remaining distinct from a deny, which
removes a verb inside its scope. The scopes read and the access review SHALL
report the flag beside the provenance of every grant.

#### Scenario: access to the parent does not reach the children
@e2e exclude an authorisation rule (a non-travelling grant on a parent does not reach its children) with no screen of its own; asserted by PHPUnit

- **GIVEN** a root object with a `read` grant marked not inheritable, and a child
- **WHEN** the grantee reads the child
- **THEN** the read is refused

#### Scenario: it is not a deny
@e2e exclude an authorisation rule (a non-travelling grant is not a deny on the child) with no screen of its own; asserted by PHPUnit

- **GIVEN** the same grantee holding a separate inheritable `read` grant on the root through a group
- **WHEN** they read the child
- **THEN** the read is allowed through the inheritable grant

#### Scenario: the review can be finished
@e2e exclude an HTTP contract (the access review names each grant's source and whether it travels); no screen exists yet for an object's access review

- **GIVEN** an object whose grants include inherited, direct and not-inheritable ones
- **WHEN** the access review is read
- **THEN** every grant names its source and whether it travels

### Requirement: Rules an app projects at runtime are declared rights (REQ-RPG-001)

OpenRegister SHALL offer apps the Kernel contract `RuntimeGroupRightsInterface`
to declare, per register or schema the app ships, the authorization rules it
writes at runtime for the groups it declares. A declaration SHALL replace the
app's earlier runtime declaration for that register or schema, and an empty one
SHALL withdraw it. The group-rights reconciler (REQ-RAH-003) SHALL treat a
runtime-declared rule as declared: it SHALL keep it, and restore it when it is
missing. It SHALL honour only rules of groups the app declares, on registers
and schemas of that app; a runtime rule of any other group SHALL be ignored.

#### Scenario: a handling team keeps its cases after another app imports
@e2e exclude a background job (the reconciler keeps a handling team's projected rules after another app imports) with no screen of its own; asserted by PHPUnit

- **GIVEN** dossiq declares group `behandelaars` and, at runtime, declares and writes `{group: behandelaars, match: {caseType: {$in: [ct-1]}}}` on read and update of schema `case`
- **WHEN** another app's configuration imports and the reconciler runs
- **THEN** the rule is still on `case`, and no audit row names it

#### Scenario: a withdrawn team rule is removed
<!-- @e2e exclude Covered by PHPUnit GroupReconcilerRightsTest::testWithoutTheRuntimeDeclarationTheSameRuleIsRemoved. -->

- **GIVEN** the team left every case type and dossiq declared the block without its rule
- **WHEN** the reconciler runs
- **THEN** the rule is removed and an audit row names the removal

#### Scenario: a runtime declaration cannot grant another group
@e2e exclude a background job (a runtime rule declaration cannot grant another group) with no screen of its own; asserted by PHPUnit

- **GIVEN** an app declares at runtime a `delete` rule for `team-noord`, a group it does not declare
- **WHEN** the reconciler runs
- **THEN** `team-noord` is not given `delete`

### Requirement: An object lists its grants with their origin

OpenRegister SHALL answer `GET /api/objects/{register}/{schema}/{id}/grants` with one row
per principal and origin. Each row MUST carry the principal (type, id, display name), the
verbs it holds on this record, the origin (`owner`, `shared`, `inherited` or `rule`), and
the level the grant is written at. A `shared` or `inherited` row MUST carry who created the
share (`sharedBy`, with a display name). An `inherited` row MUST name the ancestor record.
A `rule` row MUST carry the role it came through, if any, and the properties its condition
matched on (`matchedOn`). A rule naming an app identity (`app:<appId>`) MUST be a row of principal type `app`
with the app id as its id and display name, never a `group`. Rules naming the same principal at more than one level MUST fold into one
`rule` row that carries the widest level (`register`, then `schema`, then `object`), the
role of the entry at that level, and the verbs and `matchedOn` of all of them.

A rule with a condition MUST appear only when the condition fits this record, evaluated with
the same matcher the single-object decision uses. A condition that reads the asking user
MUST be reported with `relative: true` instead of being evaluated for the caller. Link
shares MUST NOT be listed. A verb an enforcing deny removes MUST NOT be in the row; a staged
deny MUST leave the verb and be reported in `denyEnforcement`.

A source that cannot be read MUST answer 500, never an empty list.

#### Scenario: A group reads a record through a conditional schema rule
@e2e exclude an HTTP contract (an object's grants list a conditional schema rule row); no screen exists yet for an object's grants
- **GIVEN** a schema `case` whose `read` rule holds `{"group": "woo-team", "match": {"caseType": {"$in": ["ct-1"]}}}`
- **AND** a record of `case` with `caseType` `ct-1`
- **WHEN** a caller who may read its grants asks for the record's grants
- **THEN** a row has principal type `group`, id `woo-team`, origin `rule`, level `schema` and `matchedOn` `["caseType"]`
- **AND** its `displayName` is the Nextcloud group's display name

#### Scenario: A group a rule names at two levels is one row
@e2e exclude an HTTP contract (a group named at two levels is one grants row); no screen exists yet for an object's grants
- **GIVEN** the schema `case` holds `{"group": "woo-team"}` under `read`
- **AND** a record's own authorization block holds `woo-team` under `update`
- **WHEN** a caller who may read its grants asks for the record's grants
- **THEN** exactly one `rule` row names `woo-team`, with level `schema` and verbs `read` and `update`

#### Scenario: An app a rule names is an app row
@e2e exclude an HTTP contract (an app named in a rule is an app grants row); no screen exists yet for an object's grants
- **GIVEN** the schema `case` holds `app:portaliq` under `read` and `create`
- **WHEN** a caller who may read its grants asks for the record's grants
- **THEN** one `rule` row has principal type `app`, id `portaliq` and display name `portaliq`
- **AND** asking with `principalTypes=user,group` leaves it out

#### Scenario: A conditional rule that does not fit the record is left out
@e2e exclude an HTTP contract (a conditional rule that does not fit the record is left out of its grants); no screen exists yet for an object's grants
- **GIVEN** the same rule
- **AND** a record of `case` with `caseType` `ct-2`
- **WHEN** a caller who may read its grants asks for the record's grants
- **THEN** no row names `woo-team`

#### Scenario: A share names who made it
@e2e exclude an HTTP contract (a share grants row names who made it); no screen exists yet for an object's grants
- **GIVEN** user `pjansen` shared a record with group `juridische-zaken`
- **WHEN** a caller who may read its grants asks for the record's grants
- **THEN** a row has principal `juridische-zaken`, origin `shared` and `sharedBy` `{"id": "pjansen", "displayName": "Pieter Jansen"}`

#### Scenario: A share on the parent shows on the child
@e2e exclude an HTTP contract (a parent's share shows on the child's grants); no screen exists yet for an object's grants
- **GIVEN** a parent record shared with user `tvisser` by `pjansen`
- **AND** a child record that inherits its parent's grants
- **WHEN** a caller who may read the child's grants asks for them
- **THEN** a row has principal `tvisser`, origin `inherited`, `inheritedFrom.uuid` the parent's uuid and `sharedBy.id` `pjansen`

#### Scenario: A condition on the asking user is relative
@e2e exclude an HTTP contract (a condition on the asking user is reported as relative); no screen exists yet for an object's grants
- **GIVEN** a schema `read` rule `{"group": "authenticated", "match": {"assignee": "$userId"}}`
- **WHEN** a caller who may read the grants asks for them
- **THEN** a row has principal type `authenticated`, origin `rule`, `relative` true and `matchedOn` `["assignee"]`

#### Scenario: A principal type filter
@e2e exclude an HTTP contract (the principalTypes filter on an object's grants); no screen exists yet for an object's grants
- **WHEN** the caller asks with `principalTypes=user,group`
- **THEN** no row has type `authenticated`, `public`, `remote` or `email`

#### Scenario: A link share is not a grant row
@e2e exclude an HTTP contract (a link share is not an object grants row); no screen exists yet for an object's grants
- **GIVEN** a record with a public link share
- **WHEN** a caller who may read its grants asks for them
- **THEN** no row has origin `shared` for that link

#### Scenario: An enforcing deny takes the verb out of the row
@e2e exclude an HTTP contract (an enforcing deny removes the verb from a grants row); no screen exists yet for an object's grants
- **GIVEN** a schema rule that grants `woo-team` read and update on a record
- **AND** an enforcing deny on update for `woo-team`
- **WHEN** a caller who may read the grants asks for them
- **THEN** the `woo-team` row's verbs are `["read"]`

### Requirement: Reading an object's grants needs its own right, checked before the read

The grants read MUST resolve the record through the RBAC boundary first. A caller who
cannot read the record MUST get 404. A caller who can read it MUST then be admitted as the
owner, a member of the owning group, an administrator, a holder of `manage` through a
written rule, a holder of the organisation's `grant_manage` special right on the record, or
a caller the record's `readGrants` rule admits. Anyone else MUST get 403. No share, ancestor
or rule MUST be read for a refused caller.

`readGrants` SHALL be a canonical verb in the permission catalogue. It MUST NOT resolve
default-open: a schema and register that do not write it admit nobody through it. A
`readGrants` entry with a `match` clause MUST be evaluated against the record.

#### Scenario: A reader of the record without the right is refused
@e2e exclude an HTTP contract (403 on an object's grants for a reader without readGrants) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller who reads a record through the schema's `read` rule
- **AND** the schema writes no `readGrants`, and the caller holds no other admitting right
- **WHEN** the caller asks for the record's grants
- **THEN** the answer is 403 and no share is read

#### Scenario: A caller who cannot read the record learns nothing
@e2e exclude an HTTP contract (an object's grants refused without revealing the record to a non-reader) with no screen of its own; asserted by PHPUnit
- **GIVEN** a caller the record's RBAC does not admit
- **WHEN** the caller asks for the record's grants
- **THEN** the answer is 404

#### Scenario: The assignee reads the grants through a conditional readGrants rule
@e2e exclude an HTTP contract (a conditional readGrants rule admits the assignee to an object's grants) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `readGrants` rule holds `{"group": "authenticated", "match": {"assignee": "$userId"}}`
- **AND** a record whose `assignee` is the caller
- **WHEN** the caller asks for the record's grants
- **THEN** the answer is 200 with the rows

#### Scenario: A grant_manage holder reads the grants
@e2e exclude an authorisation rule (grant_manage admits reading an object's grants) with no screen of its own; asserted by PHPUnit
- **GIVEN** a group that holds `grant_manage` on the record's organisation
- **WHEN** a member of that group, who can read the record, asks for its grants
- **THEN** the answer is 200

#### Scenario: A schema that writes nothing is not open
@e2e exclude an HTTP contract (an object's grants refused when the schema writes no readGrants) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with no `authorization` block
- **WHEN** a signed-in caller who is not the owner or an administrator asks for a record's grants
- **THEN** the answer is 403

### Requirement: An administrator exports the full authorisation matrix with provenance (REQ-RAH-001)

`GET /api/permissions/matrix` SHALL be administrator only and SHALL accept `format` (`csv` or `json`) and `level` (`group` or `user`). It SHALL list one row per subject (group, or user with their groups), register, schema and action from the permission catalogue, with `granted` true or false and the deciding rule as REQ-PPD-004 names it (register default, schema rule, role, object grant, ancestor or deny). Per-object grants SHALL be listed as their own rows. The export SHALL carry `generatedAt`, `generatedBy`, the instance id, the row count and a SHA-256 of the rows, as CSV header comment lines or JSON fields, SHALL be streamed, and SHALL write one administrative audit row naming the export's hash.

#### Scenario: an auditor receives the matrix
- **GIVEN** two registers, five schemas, groups `woo-coordinator` and `redactie`, and a deny on `update` for `redactie` on schema `besluit`
- **WHEN** a functional administrator downloads the matrix as CSV from the permissions page
- **THEN** every group, schema and action pair is a row, `redactie` and `besluit` and `update` reads `granted false` with the deny as rule, and the header names who generated it, when, the row count and the hash
- @e2e exclude covered by tests/Unit/Service/Authorization/PermissionMatrixExporterTest.php::testEveryGroupSchemaActionIsARow, tests/Unit/Service/Authorization/PermissionMatrixExporterTest.php::testADenyIsPrintedAsTheRule and tests/Unit/Service/Authorization/PermissionMatrixExporterTest.php::testTheHashCoversTheRows (phpunit)

#### Scenario: a non-administrator cannot export
@e2e exclude an HTTP contract (403 on the permission matrix export for a non-administrator) with no screen of its own; asserted by PHPUnit

- **GIVEN** a signed-in user who is not an administrator
- **WHEN** they call the export
- **THEN** the response is 403

#### Scenario: the hash proves the file
@e2e exclude a data-integrity property (the export's SHA-256 no longer matches an altered row) not observable in a page; asserted by PHPUnit

- **GIVEN** an exported matrix
- **WHEN** a row is altered afterwards
- **THEN** the SHA-256 of the rows no longer matches the header and the audit row

### Requirement: Nobody grants a right they do not hold (REQ-RAH-002)

Every write that grants a right (schema and register authorization blocks and role matrix, object shares carrying permissions, organisation roles, derived grant rules, API tokens) SHALL call one `GrantCeiling` check before storing. For a caller who is not a Nextcloud administrator, a grant SHALL be refused with 403 `{error: "grant-exceeds-granter", excess: [{register, schema, action}]}` when it gives an action on a register or schema the caller does not hold there by effective scope, and `manage` SHALL never be grantable. Nothing SHALL be stored on refusal. A grant within the caller's rights SHALL be stored as today.

#### Scenario: a functional administrator cannot hand out more than they have
@e2e exclude a validation rule (a functional administrator cannot grant more than they hold) with no screen of its own; asserted by PHPUnit
- **GIVEN** a delegated administrator who holds `read` and `update` on schema `publicatie` and is not a Nextcloud administrator
- **WHEN** they edit the schema's authorization to give group `redactie` `delete`
- **THEN** the save is refused naming `delete` on `publicatie`, and the block is unchanged

#### Scenario: every grant path is guarded
@e2e exclude a test-suite guard (every grant path is checked against the granter's rights) with no screen of its own; asserted by PHPUnit

- **GIVEN** the grant writing actions of the app
- **WHEN** the suite runs
- **THEN** each calls `GrantCeiling` before it stores

#### Scenario: a share cannot carry more than its sharer holds
@e2e exclude an authorisation rule (a share cannot carry more than its sharer holds) with no screen of its own; asserted by PHPUnit

- **GIVEN** a user with `read` only on an object
- **WHEN** they share it with `update`
- **THEN** the share is refused naming `update`

### Requirement: A product-owned group's rights are restored to what the product declares (REQ-RAH-003)

The configuration import SHALL store, per app, the rights its configuration declares for each declared group. `GroupReconciler` SHALL, for declared groups only, restore a declared right missing from a live authorization block and remove a right present in a live block but not declared, SHALL write one administrative audit row per change naming the group, the register or schema, the action, the direction and the app that declares it, and SHALL log it. It SHALL run on `GroupReconcilerJob` and at the end of every configuration import. It SHALL NOT change group membership, and SHALL NOT change entries for groups the app does not declare.

#### Scenario: an edited product group is reverted on upgrade
@e2e exclude a migration rule (an edited product group is reverted on upgrade import) with no screen of its own; asserted by PHPUnit
- **GIVEN** opencatalogi declares group `woo-redactie` with `update` on schema `publicatie`, and an administrator removed that right and added `delete`
- **WHEN** opencatalogi is upgraded and its configuration imports
- **THEN** `woo-redactie` again holds `update` and no longer holds `delete` on `publicatie`, and two audit rows name the reverts

#### Scenario: the organisation's own groups are left alone
@e2e exclude a background job (the reconciler leaves the organisation's own groups alone) with no screen of its own; asserted by PHPUnit

- **GIVEN** an organisation group `team-noord` added to the same schema
- **WHEN** the reconciler runs
- **THEN** `team-noord`'s entries are unchanged

#### Scenario: membership is the organisation's
@e2e exclude a background job (the reconciler leaves group membership to the organisation) with no screen of its own; asserted by PHPUnit

- **GIVEN** five users added to `woo-redactie` by an administrator
- **WHEN** the reconciler runs
- **THEN** the five are still members

### Requirement: App code MAY act for an organisation without a Nextcloud user
OpenRegister SHALL offer `ObjectService::runForOrganisation(string $organisationUuid, callable $operation)`. Inside the callable the named organisation MUST be the caller's organisation for every tenancy decision: the organisation filter, the `$organisation`, `$activeOrganisation` and `$organisation.uuid` tokens in read rules, and the organisation stamped on new objects. The context MUST be reachable only from PHP code; no request parameter, header or body field may open, close or change it. An empty or unknown organisation MUST be refused before the callable runs. The previous context MUST be in force again when the callable returns or throws, and nested contexts MUST apply the innermost organisation.

#### Scenario: The context names the caller's organisation
- **GIVEN** organisation `org-a` exists
- **WHEN** app code calls `runForOrganisation('org-a', $fn)` and `$fn` asks `OrganisationService::getActiveOrganisation()`
- **THEN** the answer MUST be `org-a`, whoever holds the Nextcloud session
- @e2e exclude {server-side primitive with no request surface; covered by PHPUnit}

#### Scenario: An unknown organisation is refused
@e2e exclude a PHP service call (runForOrganisation refuses an unknown organisation) with no screen of its own; asserted by PHPUnit
- **WHEN** app code calls `runForOrganisation('no-such-org', $fn)`
- **THEN** an `InvalidArgumentException` MUST be thrown and `$fn` MUST NOT run

#### Scenario: The context ends with its callable
@e2e exclude a server-side rule (the organisation context ends when its callable throws) with no screen of its own; asserted by PHPUnit
- **GIVEN** a context for `org-a` with a nested context for `org-b`
- **WHEN** the inner callable throws
- **THEN** `org-a` MUST be the context's organisation again, and after the outer callable no context MUST be active

### Requirement: Inside an organisation context the caller is anonymous
The callable MUST run as `runAsAnonymous()` runs it: the Nextcloud session user, an API token's grant and the trusted system scope MUST NOT apply. With RBAC on, only `public` rules MUST decide which rows are readable. `$user` tokens MUST resolve to nothing and deny.

#### Scenario: An administrator's session does not widen a portal read
@e2e exclude an HTTP contract (an administrator's session does not widen a portal read in an organisation context) with no screen of its own; asserted by PHPUnit
- **GIVEN** a browser holds an administrator's Nextcloud session
- **WHEN** a portal request reads inside a context for `org-a`
- **THEN** the read MUST be decided as for an anonymous caller in `org-a`, not as the administrator

### Requirement: Inside an organisation context the organisation filter always applies
Every read path (list, union search, facets, count, aggregation, export and the single-object read) MUST apply the organisation filter inside a context, also when the caller passes `_multitenancy: false`, when the schema switches multitenancy off, and when the caller's rules would waive it. The filter MUST admit the context's organisation, its parent chain and the shared master data holders of the table being read, and no other organisation. Rows with no organisation are admitted only where the register cascade admits them, as outside a context. A `public` rule MUST NOT lift the filter, and no rule, also not one marked `crossOrganisation: true`, MUST take the read across organisations.

#### Scenario: A public schema stays inside the organisation
@e2e exclude an authorisation rule (a public schema stays inside the organisation context) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `vacancy` has RBAC `{ "read": ["public"] }` and rows in `org-a` and `org-b`
- **WHEN** code reads the schema inside a context for `org-a`, on any read path
- **THEN** only `org-a`'s rows MUST be returned

#### Scenario: Switching multitenancy off does not reach across
@e2e exclude an authorisation rule (_rbac and _multitenancy false do not reach across an organisation context) with no screen of its own; asserted by PHPUnit
- **GIVEN** rows in `org-a` and `org-b`
- **WHEN** code inside a context for `org-a` reads with `_rbac: false` and `_multitenancy: false`
- **THEN** only `org-a`'s rows MUST be returned

#### Scenario: A marked rule does not cross inside a context
@e2e exclude an authorisation rule (a crossOrganisation rule does not cross inside an organisation context) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `case` has `{ "group": "public", "match": { "status": "open" }, "crossOrganisation": true }`
- **WHEN** code reads the schema inside a context for `org-a`
- **THEN** open rows of `org-b` MUST NOT be returned

### Requirement: Writes inside an organisation context belong to that organisation
A new object written inside a context MUST be stamped with the context's organisation. A client-supplied `@self.organisation` MUST NOT override it. The owner MUST be the explicit owner the app passes, otherwise the system identity. An update inside a context MUST NOT find, and so MUST NOT change, an object of another organisation.

#### Scenario: A system-saved booking gets the employer's organisation
@e2e exclude a storage rule (a system-saved booking gets the employer's organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** learniq saves a booking with `_rbac: false` on a public route inside a context for the employer's organisation `org-a`
- **WHEN** the booking is created
- **THEN** its `@self.organisation` MUST be `org-a`

### Requirement: Audit rows name the organisation a context acted for
An audit row written inside a context MUST carry the context's organisation uuid in `resultSummary.organisationContext`, set before the row is inserted so the hash chain seals it. Its `user` MUST read as the system, as for every write without a Nextcloud user.

#### Scenario: A portal write is attributable
@e2e exclude a storage rule (a write inside an organisation context is attributable) with no screen of its own; asserted by PHPUnit
- **WHEN** an object is created inside a context for `org-a`
- **THEN** its audit row MUST carry `resultSummary.organisationContext = "org-a"` and `user = "System"`

### Requirement: Matrix `handle` resolution
A department matrix row granting `handle` MUST compile to `handle` when the schema declares `handle` in its
`x-openregister-action` configuration, and MUST fall back to `update` otherwise.

#### Scenario: The schema declares handle
@e2e exclude an HTTP contract (a matrix compiled for a schema declaring handle) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose configuration declares the action `handle` and whose matrix keys on `assignedGroup`
- **AND** a matrix row for group `handlers`, value `$self`, actions `update` and `handle`
- **WHEN** the matrix compiles for a caller in group `handlers`
- **THEN** the compiled rules MUST contain a `handle` rule for group `handlers`
- **AND** an `update` rule for group `handlers`

#### Scenario: The schema does not declare handle
@e2e exclude a server-side rule (a matrix on a schema without handle compiles without it) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema that does not declare `handle`
- **AND** a matrix row granting `handle`
- **WHEN** the matrix compiles
- **THEN** the row MUST compile to `update` and no `handle` rule

### Requirement: The principal vocabulary includes `private`

The RBAC principal vocabulary SHALL include `private` alongside the existing
`public`, `authenticated`, `admin`, `user:<uid>` and group-name principals.

`private` differs from the others in kind: the existing principals answer "who
does this rule admit", while `private` declares "this object answers to nobody but
its owner, administrators, and whoever is invited on it". It is therefore resolved
against the OBJECT, not only against the schema's rule list.

Adding it SHALL NOT change how any existing principal resolves. A schema or object
that does not use `private` SHALL be decided exactly as before.

#### Scenario: Existing principals are unaffected

- **WHEN** a schema grants read to `public`, to `authenticated`, to a group, or to `user:<uid>`
- **THEN** each resolves exactly as it did before `private` existed
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\PermissionHandlerPrincipalVocabularyTest::testExistingPrincipalsResolveAsBefore

#### Scenario: An unknown principal still fails closed

- **WHEN** a rule names a principal that is not in the vocabulary
- **THEN** it admits nobody
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Object\PermissionHandlerPrincipalVocabularyTest::testAnUnknownPrincipalAdmitsNobody

### Requirement: A new principal or operator lands on every enforcement path at once

Any addition to the principal or conditional-operator vocabulary SHALL be
implemented in the single-object verdict path, the relation-path verdict, and BOTH
list-emitting paths, in the same change.

A principal or operator honoured by some paths and not others SHALL be treated as
an access-control defect rather than an inconsistency: over-filtering hides objects
a caller is entitled to, and under-filtering exposes objects they are not. This
requirement exists because two such divergences were found in one change — a dotted
dynamic token that resolved only on the single-object path, and a pseudo-group
admitted only by the list path.

Verdict parity SHALL be demonstrated against a live database, with a session
present, and the demonstration SHALL fail if either implementation is disabled.

#### Scenario: Parity is demonstrated, not assumed

- **WHEN** a new principal or operator is added
- **THEN** one fixture set is run through the single-object path and the list path
- **AND** the verdicts are compared to each other and to the expected verdict
- **AND** disabling either implementation makes the comparison fail

#### Scenario: The demonstration runs with a session

- **WHEN** verdict parity is demonstrated
- **THEN** it runs with an authenticated non-administrator session
- **AND** it does not rely on a context where the list path bypasses RBAC entirely

## ZGW Autorisaties Mapping Guide

OpenRegister's existing group-based RBAC maps directly to ZGW autorisaties concepts. No additional code is required -- this is a configuration and documentation concern.

### Consumer = Nextcloud User

A ZGW **Applicatie** (consumer application) maps to an OpenRegister **Consumer** entity. Each Consumer has a `userId` field that links it to a Nextcloud user. Authentication is handled via OpenRegister's multi-auth support (JWT, Basic Auth, OAuth2, API Key), and each authenticated request is resolved to a Nextcloud user identity.

| ZGW Concept | OpenRegister Equivalent |
|---|---|
| Applicatie | Consumer entity with `userId` field |
| Applicatie.clientIds | Consumer authentication credentials (JWT subject, API key, etc.) |
| Applicatie.label | Consumer name |

### Scope = Nextcloud Group

A ZGW **scope** (e.g., `zaken.lezen`, `zaken.aanmaken`) maps to a **Nextcloud group**. Schema-level and property-level authorization rules reference groups for CRUD access control.

| ZGW Scope | OpenRegister Configuration |
|---|---|
| `zaken.lezen` | Schema property `authorization.read: [{ "group": "zaken-lezen" }]` |
| `zaken.aanmaken` | Schema property `authorization.create: [{ "group": "zaken-aanmaken" }]` |
| `zaken.bijwerken` | Schema property `authorization.update: [{ "group": "zaken-bijwerken" }]` |
| `zaken.verwijderen` | Schema property `authorization.delete: [{ "group": "zaken-verwijderen" }]` |

To grant a consumer a scope, add the consumer's Nextcloud user to the corresponding Nextcloud group.

### heeftAlleAutorisaties = Admin Group

The ZGW `heeftAlleAutorisaties` flag (superuser access) maps to **admin group membership** in Nextcloud. Users in the admin group bypass all schema-level and property-level authorization checks.

### maxVertrouwelijkheidaanduiding = Property-Level Authorization

ZGW confidentiality levels (`maxVertrouwelijkheidaanduiding`) map to OpenRegister's **property-level authorization** with conditional matching. Properties can be restricted based on group membership with conditions like organisation context (`$organisation`), user identity (`$userId`), or custom conditions via `ConditionMatcher`.

Example: restricting a confidential property to specific groups:
```json
{
  "vertrouwelijkAanduiding": {
    "type": "string",
    "authorization": {
      "read": [{ "group": "vertrouwelijk-lezen", "condition": { "$organisation": "{{ object.bronorganisatie }}" } }],
      "update": [{ "group": "vertrouwelijk-schrijven" }]
    }
  }
}
```

### Query-Time Filtering

OpenRegister's `MagicRbacHandler` automatically filters query results at the database level based on the authenticated user's group memberships. This ensures that API list endpoints only return objects the consumer is authorised to see -- equivalent to ZGW's filtered listing behaviour based on autorisaties.

## Nextcloud Integration Analysis

**Status**: Implemented

**Existing Implementation**: `OasService` (`lib/Service/OasService.php`) extracts RBAC groups from schema property authorization blocks via `extractSchemaGroups()` and generates OAuth2 scopes in `components.securitySchemes.oauth2.flows.authorizationCode.scopes`. The `extractGroupFromRule()` method handles both simple string rules and conditional rule objects. Per-operation security requirements are applied via `applyRbacToOperation()` -- GET uses `readGroups`, POST uses `createGroups`, PUT uses `updateGroups`, DELETE uses `deleteGroups`. `PermissionHandler` (`lib/Service/Object/PermissionHandler.php`) enforces schema-level RBAC with admin bypass, owner privileges, public/authenticated pseudo-groups, and conditional matching with `$organisation` variable resolution. `PropertyRbacHandler` (`lib/Service/PropertyRbacHandler.php`) enforces property-level RBAC with `canReadProperty()`, `canUpdateProperty()`, `filterReadableProperties()`, and `getUnauthorizedProperties()`. `MagicRbacHandler` (`lib/Db/MagicMapper/MagicRbacHandler.php`) applies RBAC as SQL WHERE clauses with dynamic variable resolution (`$organisation`, `$userId`, `$now`), operator conditions (`$eq/$ne/$gt/$gte/$lt/$lte/$in/$nin/$exists`), multi-tenancy bypass detection, and raw SQL generation for UNION queries. `ConditionMatcher` (`lib/Service/ConditionMatcher.php`) evaluates conditional authorization rules with operator delegation to `OperatorEvaluator`. `SecurityService` (`lib/Service/SecurityService.php`) provides rate limiting and security event logging. `AuthorizationService` (`lib/Service/AuthorizationService.php`) handles JWT, Basic Auth, OAuth2, and API key authentication, resolving all methods to Nextcloud users. `Consumer` (`lib/Db/Consumer.php`) maps API consumers to Nextcloud users. `BaseOas.json` (`lib/Service/Resources/BaseOas.json`) provides the foundation with `basicAuth` and `oauth2` security schemes. `Schema` entity (`lib/Db/Schema.php`) provides `getAuthorization()`, `hasPropertyAuthorization()`, `getPropertyAuthorization()`, and `getPropertiesWithAuthorization()` for authorization configuration access.

**Nextcloud Core Integration**: The RBAC scopes system maps Nextcloud group memberships directly to OAuth2 scopes in the generated OpenAPI specification. This creates a bridge between Nextcloud's native group-based access control (managed via `OCP\IGroupManager`) and standard OAuth2 scope semantics understood by external API consumers. When a Consumer entity authenticates via JWT or API key, it is resolved to a Nextcloud user via `Consumer::getUserId()`, and that user's group memberships determine the effective scopes. The MCP discovery endpoint also exposes these scopes, enabling OAuth2 clients to understand available permissions. This approach is consistent with how Nextcloud itself handles app-level permissions through group restrictions. SSO-provisioned groups (SAML, OIDC, LDAP) work immediately without any OpenRegister-specific synchronisation.

**Recommendation**: The RBAC-to-OAuth2 scope mapping is fully implemented and provides excellent interoperability between Nextcloud's group system and standard API authorization patterns. Minor enhancements could include: (1) exposing available scopes in Nextcloud's capabilities API for programmatic discovery, (2) adding a dedicated permission matrix UI for administrators, (3) implementing register-level default authorization that cascades to schemas without explicit authorization, and (4) adding explicit audit log entries for RBAC policy changes (currently only object-level audit trails exist).

### Current Implementation Status
- **Fully implemented -- OAS scope generation**: `OasService::extractSchemaGroups()` extracts groups from both schema-level and property-level authorization blocks. `extractGroupFromRule()` handles simple string and conditional object rules. `getScopeDescription()` generates human-readable descriptions. `createOas()` populates `components.securitySchemes.oauth2.flows.authorizationCode.scopes` dynamically.
- **Fully implemented -- per-operation security**: `OasService::applyRbacToOperation()` adds operation-level `security` blocks mapping HTTP methods to CRUD authorization groups. Admin is always included.
- **Fully implemented -- schema-level RBAC**: `PermissionHandler` with `hasPermission()`, `checkPermission()`, `hasGroupPermission()`, `getAuthorizedGroups()`, and `evaluateMatchConditions()`.
- **Fully implemented -- property-level RBAC**: `PropertyRbacHandler` with `canReadProperty()`, `canUpdateProperty()`, `filterReadableProperties()`, `getUnauthorizedProperties()`, and conditional rule evaluation via `ConditionMatcher`.
- **Fully implemented -- database-level RBAC**: `MagicRbacHandler` with `applyRbacFilters()` (QueryBuilder), `buildRbacConditionsSql()` (raw SQL for UNION), `hasPermission()` (validation), `hasConditionalRulesBypassingMultitenancy()`, and full operator/variable support.
- **Fully implemented -- scope caching**: `MagicRbacHandler.$cachedActiveOrg`, `ConditionMatcher.$cachedActiveOrg`, `OasService.$schemaRbacMap`.
- **Fully implemented -- multi-tenancy integration**: `MagicRbacHandler::hasConditionalRulesBypassingMultitenancy()` detects when RBAC conditionals should override multi-tenancy filtering.
- **Fully implemented -- consumer identity mapping**: `Consumer` entity with `userId` field, `AuthorizationService` resolving all auth methods to Nextcloud users.
- **Partially implemented -- scope audit**: `PermissionHandler::getAuthorizedGroups()` provides per-schema audit; OAS provides machine-readable audit; explicit RBAC policy change audit logging is not implemented.
- **Not implemented -- register-level default authorization**: Schemas without explicit authorization default to open access; no register-level cascade mechanism exists.
- **Not implemented -- permission matrix UI**: No admin UI for visualising schemas vs. groups with CRUD checkboxes.
- **Not implemented -- scope migration tooling**: No automated handling when Nextcloud groups are renamed; manual schema authorization updates required.

### Standards & References
- **OAuth 2.0 (RFC 6749)** -- Authorization framework for scope-based access control
- **OpenAPI Specification 3.1.0** -- Security scheme definitions and per-operation security requirements
- **ZGW Autorisaties API (VNG)** -- Dutch government authorization patterns and scope naming conventions
- **Nextcloud Group-based access control** -- `OCP\IGroupManager` for underlying authorization model
- **ABAC (NIST SP 800-162)** -- Attribute-Based Access Control for conditional rule evaluation
- **BIO (Baseline Informatiebeveiliging Overheid)** -- Dutch government baseline information security requirements
- **RBAC (NIST)** -- Role-Based Access Control model for role hierarchy and permission management

### Requirement: The crossOrganisation marker is validated, compiled and migrated
Saving a schema whose authorization rule carries a `crossOrganisation` value that is not a boolean MUST be refused with the message `Authorization 'crossOrganisation' for action '<action>' in <context> must be true or false; set it to true only on a rule that may read other organisations' rows`. A department matrix row marked `crossOrganisation: true` MUST compile into a rule that carries the marker. Schema and register lookups MUST read `{"group": "public"}` with no match as public, the same as `"public"`. On upgrade, a repair step MUST add the marker to every stored read rule that binds a field other than `_organisation` to the caller's organisation or membership and is held through a named group, and MUST log, per schema, the plain group and `public` read rules that now keep the caller's organisation filter.

#### Scenario: A non-boolean marker is refused
@e2e exclude a validation rule (a non-boolean crossOrganisation marker is refused on save) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with read rule `{ "group": "hr", "crossOrganisation": "yes" }`
- **WHEN** the schema is saved
- **THEN** the save MUST be refused with the message above

#### Scenario: A matrix row keeps its marker when compiled
@e2e exclude a server-side rule (a matrix row keeps its crossOrganisation marker when compiled) with no screen of its own; asserted by PHPUnit
- **GIVEN** a matrix row `{ "group": "aanbod", "where": { "provider": "$organisation" }, "crossOrganisation": true }`
- **WHEN** the matrix compiles
- **THEN** the compiled read rule MUST carry `"crossOrganisation": true`

#### Scenario: The repair step marks a bound-field rule and leaves plain rules
- **GIVEN** a stored schema with read rules `["hr", { "group": "aanbod-beheerder", "match": { "provider": "$organisation" } }]`
- **WHEN** the repair step runs
- **THEN** the second rule MUST carry `"crossOrganisation": true`
- **AND** `"hr"` MUST be left as it is and logged as narrowed
- **AND** a second run MUST change nothing
- @e2e exclude {repair step unit test}

### Requirement: Only an administrator may add a crossing

A write to a schema's authorization by a caller who is not an administrator MUST be refused with 403 when the new block holds a rule or matrix row with `"crossOrganisation": true` that the old block did not hold in that form and in that place. Such a caller MAY change the other rules, keep a marked rule as it is, and remove a marker. The rule applies to update, patch, draft publish and upload, and it judges the block the schema would store: an `authorization` sent as JSON text is judged decoded.

A schema or register MUST store a body key only under its exact property name, so `Authorization`, `Organisation` or `Owner` store nothing. An upload over an existing schema MUST NOT change its `id`, `organisation`, `owner` or `created`.

#### Scenario: A schema manager adds the marker
@e2e exclude an HTTP contract (403 when a non-admin schema manager adds a crossOrganisation marker) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose `manage` rule names a group the caller is in, and the caller is not an administrator
- **WHEN** the caller writes a read rule with `"crossOrganisation": true` that was not there
- **THEN** the write MUST be refused with 403 and nothing MUST be stored

#### Scenario: A schema manager edits around a marker
@e2e exclude an HTTP contract (a schema manager's write keeping a marked rule succeeds) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same caller and a schema whose read rule an administrator marked
- **WHEN** the caller adds another read rule and keeps the marked rule as it is
- **THEN** the write MUST succeed

#### Scenario: A marked rule moves to another action
@e2e exclude an HTTP contract (403 when a schema manager moves a marked rule to another action) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same caller and a schema with a marked rule under `update`
- **WHEN** the caller moves that rule to `read`
- **THEN** the write MUST be refused with 403

#### Scenario: The marker is sent in another form
@e2e exclude an HTTP contract (403 on a crossOrganisation marker sent as JSON text or another key spelling) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same caller
- **WHEN** the caller sends the marked block as JSON text, or under the key `Authorization`
- **THEN** the JSON text MUST be refused with 403 and the other spelling MUST store nothing

#### Scenario: A manager tries to move a schema
@e2e exclude an HTTP contract (a schema upload by a manager cannot change organisation or owner) with no screen of its own; asserted by PHPUnit
- **GIVEN** the same caller
- **WHEN** the caller uploads a document with `organisation`, `Organisation`, `owner` or `Owner`
- **THEN** the schema MUST keep its organisation and owner

#### Scenario: A repair step keeps an explicit choice
- **GIVEN** a stored read rule with `"crossOrganisation": false`
- **WHEN** the repair step runs
- **THEN** the rule MUST be left as written
- @e2e exclude {repair step unit test}

### Cross-References
- **`auth-system`** -- Defines the authentication flow (JWT, Basic Auth, API key, OAuth2, SSO) that resolves identities before RBAC evaluation; the scope model depends on authenticated identity
- **`rbac-zaaktype`** -- Implements schema-level RBAC per zaaktype/objecttype; uses `PermissionHandler` and `MagicRbacHandler` defined here
- **`row-field-level-security`** -- Extends the authorization model with row-level (conditional matching) and field-level (PropertyRbacHandler) security; scopes capture the group requirements but not the runtime conditions

### Requirement: An operator can close reads on schemas without rules

`enforce_default_closed` closes writes only. A separate app config flag, `enforce_default_closed_reads` (boolean, default `false`), SHALL close `read` and `list` on a schema whose resolved authorization declares no rules: with the flag set, such a schema's objects SHALL be readable and listable only by their owner and by administrators, in the permission check and in the SQL filter of list queries alike, and live-update push SHALL target only the owner. A schema that opts in with `public: true`, or declares any rule, is not affected. With the flag unset, which is where every instance starts, reads SHALL behave as before. The flag is published as `enforceDefaultClosedReads` beside `enforceDefaultClosed` in the API capabilities. Decision (#2432, 8 Dec 2026): read/list get a separate opt-in flag to close them.

#### Scenario: Reads stay open without the flag
@e2e exclude an authorisation rule (reads stay open to non-owners in the organisation without the flag) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without an authorization block and `enforce_default_closed_reads` unset
- **WHEN** a signed-in non-owner of the same organisation reads or lists its objects
- **THEN** the read MUST succeed and the list MUST include the non-private objects

#### Scenario: The flag closes reads to non-owners
@e2e exclude an HTTP contract (the flag closes reads and lists to non-owners) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema without an authorization block and `enforce_default_closed_reads` set to true
- **WHEN** a signed-in caller who does not own an object reads it or lists the schema
- **THEN** the read MUST be refused and the list MUST hold only the caller's own objects

#### Scenario: An explicit public opt-in stays readable
@e2e exclude an HTTP contract (an explicit public opt-in stays readable under the flag) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with `public: true` and `enforce_default_closed_reads` set to true
- **WHEN** a signed-in caller reads one of its objects
- **THEN** the read MUST succeed
