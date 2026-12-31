---
status: done
---

# rbac-zaaktype Specification

## Purpose

Implement role-based access control (RBAC) at the zaaktype (case type) and objecttype level. Users and groups MUST only access records belonging to types they are authorized for. This covers read, write, and delete permissions scoped to specific register schema combinations, enabling fine-grained data compartmentalization across departments.

**Tender demand**: 86% of analyzed government tenders require RBAC per zaaktype.
## Requirements
### Requirement: Authorization policies MUST be configurable per schema
Each schema in a register MUST support an authorization policy that defines which Nextcloud groups or users may perform CRUD operations on its objects.

#### Scenario: Define read-only access for a group
- GIVEN a register `zaken` with schema `bezwaarschriften`
- AND group `juridisch-team` is granted `read` permission on `bezwaarschriften`
- WHEN a user in `juridisch-team` attempts to list bezwaarschriften objects
- THEN the system MUST return the objects
- AND when the same user attempts to create or update a bezwaarschrift
- THEN the system MUST return HTTP 403 Forbidden
- @e2e exclude an authorisation rule (403 on create/update for a group holding only read on a schema) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAReadOnlyGroupReadsAndIsRefusedCreateAndUpdate (a group holding only read on `bezwaarschriften` reads it, and `checkPermission` refuses create and update with a NotAuthorizedException, the 403)

#### Scenario: Define full access for a group
@e2e exclude an authorisation rule (a group named on all four verbs lets a member create, read, update and delete) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAGroupNamedOnEveryVerbMayUseAllFour
- GIVEN schema `vergunningen` with an authorization block that names group `vth-behandelaars` on `create`, `read`, `update` and `delete`
- WHEN a user in `vth-behandelaars` creates, reads, updates, or deletes a vergunning object
- THEN all operations MUST succeed

#### Scenario: Deny access to unauthorized users
@e2e exclude an authorisation rule (a user outside the authorised group is refused on every CRUD verb) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerRbacTest::testTheRestrictedSchemaRefusesAUserOutsideTheGroup and phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAUserOutsideTheGroupIsRefusedOnEveryVerbWithTheSameMessage
- GIVEN schema `bezwaarschriften` with only `juridisch-team` authorized
- WHEN a user NOT in `juridisch-team` attempts any CRUD operation on bezwaarschriften
- THEN the system MUST return HTTP 403 Forbidden

#### Scenario: Schema metadata stays readable to a user outside the group
@e2e exclude a deliberate openness (SchemasController leaves reading schema metadata open for frontends and puts only object data behind PermissionHandler) with no screen of its own; the refusal that does apply is asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAUserOutsideTheGroupIsRefusedOnEveryVerbWithTheSameMessage
- GIVEN schema `bezwaarschriften` with only `juridisch-team` authorized
- WHEN a user NOT in `juridisch-team` lists or reads the schema
- THEN the schema's definition MUST still be returned, because the authorization block governs the objects of the schema and not its definition
- AND the same user MUST get HTTP 403 Forbidden on every CRUD operation on its objects

### Requirement: Authorization policies MUST support user-level overrides
Individual users MUST be grantable permissions independent of group membership for delegation scenarios.

#### Scenario: Delegated access for a single user
- GIVEN schema `personeelszaken` restricted to group `hr-team`
- AND user `extern-adviseur` is individually granted `read` on `personeelszaken`
- WHEN `extern-adviseur` lists personeelszaken objects
- THEN the system MUST return the objects
- AND `extern-adviseur` MUST NOT be able to write or delete
- @e2e exclude an authorisation rule (per-user read override on a group-restricted schema, without write or delete) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testADelegatedReaderReadsAndMayNotWriteOrDelete (`extern-adviseur`, outside `hr-team`, holds read only on `personeelszaken`, and a colleague in the same group holds nothing)

### Requirement: Permission checks MUST apply to API endpoints
All REST API endpoints (list, get, create, update, delete) MUST enforce the authorization policy before processing the request.

#### Scenario: API request without permission
@e2e exclude an HTTP contract (403 on GET /api/objects/{register}/{schema} without read permission) with no screen of its own; the API check is Newman's job
- GIVEN an authenticated API consumer mapped to user `api-user`
- AND `api-user` has no permissions on schema `vertrouwelijk`
- WHEN the consumer sends GET /api/objects/{register}/{schema}
- THEN the system MUST return HTTP 403 Forbidden

#### Scenario: API request with read-only permission
@e2e exclude an HTTP contract (403 on POST /api/objects/{register}/{schema} with read-only permission) with no screen of its own; the API check is Newman's job
- GIVEN `api-user` has `read` on schema `meldingen`
- WHEN the consumer sends POST /api/objects/{register}/{schema}
- THEN the system MUST return HTTP 403 Forbidden
- AND GET requests MUST succeed

### Requirement: Admin users MUST bypass authorization policies
Users with Nextcloud admin or OpenRegister admin role MUST have unrestricted access to all schemas and objects.

#### Scenario: Admin bypasses RBAC
- GIVEN schema `vertrouwelijk` with access restricted to `directie` group
- WHEN a Nextcloud admin user accesses `vertrouwelijk` objects
- THEN all CRUD operations MUST succeed regardless of group membership
- @e2e exclude a permission verdict with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerRbacTest::testAdminBypassesEveryCrudRuleOfARestrictedSchema and phpunit:Service\Object\PermissionHandlerRbacTest::testTheRestrictedSchemaRefusesAUserOutsideTheGroup

### Requirement: Authorization changes MUST be logged in the audit trail
Every change to an authorization policy MUST produce an audit trail entry recording who changed what.

#### Scenario: Permission grant logged
@e2e exclude a storage rule (rbac.permission_granted audit entry on a grant); no screen exists yet for RBAC change audit entries, lib/ does not emit them
- GIVEN admin grants `read,write` on schema `meldingen` to group `kcc-team`
- THEN an audit trail entry MUST be created with action `rbac.permission_granted`
- AND the entry MUST record the schema, group, and permissions granted

#### Scenario: Permission revocation logged
@e2e exclude a storage rule (rbac.permission_revoked audit entry and permission cache invalidation); no screen exists yet for RBAC change audit entries, lib/ does not emit them
- GIVEN admin revokes `write` from group `kcc-team` on schema `meldingen`
- THEN an audit trail entry MUST be created with action `rbac.permission_revoked`
- AND existing sessions of affected users SHOULD have their cached permissions invalidated

### Requirement: The admin UI MUST provide a permission matrix view
Administrators MUST be able to view and edit permissions in a matrix of schemas vs groups/users with CRUD checkboxes.

#### Scenario: View permission matrix
- GIVEN a register with 5 schemas and 3 groups
- WHEN the admin navigates to the register's authorization settings
- THEN a matrix MUST be displayed with schemas as rows and groups as columns
- AND each cell MUST show read/write/delete checkboxes reflecting current permissions

### Requirement: Authorization policies MUST be configurable per schema (zaaktype)
Each schema in a register MUST support an authorization policy that defines which Nextcloud groups or users may perform CRUD operations on its objects. The authorization block on the schema entity SHALL be the primary mechanism for zaaktype-scoped access control, where each schema maps to a zaaktype or objecttype.

#### Scenario: Define read-only access for a group on a specific zaaktype
- **GIVEN** a register `zaken` with schema `bezwaarschriften` (representing zaaktype "Bezwaarschrift")
- **AND** group `juridisch-team` is granted `read` permission on `bezwaarschriften`
- **WHEN** a user in `juridisch-team` attempts to list bezwaarschriften objects
- **THEN** the system MUST return the objects
- **AND** when the same user attempts to create or update a bezwaarschrift
- **THEN** the system MUST return HTTP 403 Forbidden
- @e2e exclude an authorisation rule (403 on create/update for a read-only group, PermissionHandler-level) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAReadOnlyGroupReadsAndIsRefusedCreateAndUpdate (`juridisch-team` reads `bezwaarschriften` and is refused create and update with a NotAuthorizedException, the 403)

#### Scenario: Define full CRUD access for a group on a zaaktype
- **GIVEN** schema `vergunningen` with authorization: `{ "read": ["vth-behandelaars"], "create": ["vth-behandelaars"], "update": ["vth-behandelaars"], "delete": ["vth-behandelaars"] }`
- **WHEN** a user in `vth-behandelaars` creates, reads, updates, or deletes a vergunning object
- **THEN** all operations MUST succeed
- **AND** `PermissionHandler::hasPermission()` MUST return `true` for each action
- @e2e exclude an authorisation rule (PermissionHandler::hasPermission true for every CRUD action of a fully authorised group) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAGroupNamedOnEveryVerbMayUseAllFour (`hasPermission` is true for all four verbs for a `vth-behandelaars` member and false for each for a user outside it)

#### Scenario: Deny access to unauthorized users for a zaaktype
@e2e exclude an authorisation rule (PermissionHandler::checkPermission throws "does not have permission" on every CRUD verb for a user outside the group) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAUserOutsideTheGroupIsRefusedOnEveryVerbWithTheSameMessage
- **GIVEN** schema `bezwaarschriften` with only `juridisch-team` authorized for all CRUD operations
- **WHEN** a user NOT in `juridisch-team` attempts any CRUD operation on bezwaarschriften
- **THEN** the system MUST return HTTP 403 Forbidden
- **AND** `PermissionHandler::checkPermission()` MUST throw an Exception with message containing "does not have permission"
- **AND** the schema's definition stays readable, as in "Schema metadata stays readable to a user outside the group"

#### Scenario: Separate read and write permissions per zaaktype
- **GIVEN** schema `meldingen-openbare-ruimte` with authorization: `{ "read": ["kcc-team", "behandelaars"], "create": ["kcc-team"], "update": ["behandelaars"], "delete": ["admin"] }`
- **WHEN** a user in `kcc-team` (but not `behandelaars`) creates a melding
- **THEN** the create operation MUST succeed
- **AND** when the same user attempts to update the melding
- **THEN** the system MUST return HTTP 403 Forbidden (user can create but not update)
- @e2e exclude an authorisation rule (create allowed but update 403 when create and update name different groups) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testACreatorWhoIsNoBehandelaarMayCreateButNotUpdate (a `kcc-team` member may create and read a melding, and `checkPermission` refuses the update)

#### Scenario: Multiple groups authorized for the same zaaktype action
- **GIVEN** schema `klachten` with authorization: `{ "read": ["kcc-team", "juridisch-team", "management"] }`
- **WHEN** a user in any of those three groups reads klachten
- **THEN** access MUST be granted because `PermissionHandler::hasPermission()` iterates over all user groups and returns `true` on first match
- @e2e exclude an authorisation rule (hasPermission matches any of several groups listed for one action) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testEachListedGroupReadsAndAnUnlistedOneDoesNot (a member of each of the three listed groups reads klachten, the listed group sitting second among their groups, and a member of none is refused)

### Requirement: Authorization policies MUST support user-level overrides for delegation
Individual users MUST be grantable permissions independent of group membership to support delegation scenarios such as external advisors, temporary assignments, and escalation paths. User-level overrides SHALL take precedence over group-level denials.

#### Scenario: Delegated access for a single user on a zaaktype
- **GIVEN** schema `personeelszaken` restricted to group `hr-team`
- **AND** user `extern-adviseur` is individually granted `read` on `personeelszaken` via user-level override
- **WHEN** `extern-adviseur` lists personeelszaken objects
- **THEN** the system MUST return the objects
- **AND** `extern-adviseur` MUST NOT be able to write or delete (only explicitly granted permissions apply)
- @e2e exclude an authorisation rule (per-user read override on a group-restricted schema, PermissionHandler-level) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testADelegatedReaderReadsAndMayNotWriteOrDelete (`extern-adviseur` holds read only on `personeelszaken`, no create, update or delete, and a colleague in the same group holds nothing)

#### Scenario: Temporary delegation with expiry
@e2e exclude an authorisation rule (time-bound user delegation granted before and denied after its expiry date) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `bezwaarschriften` restricted to group `juridisch-team`
- **AND** user `vervanger-1` is granted temporary `read,update` access with expiry date `2026-04-01`
- **WHEN** `vervanger-1` accesses bezwaarschriften before the expiry date
- **THEN** access MUST be granted
- **AND** after `2026-04-01`, the delegation MUST automatically expire and access MUST be denied

#### Scenario: A delegation ending on `_expires` reads the record's own expiry
- **GIVEN** a user override `{ "user": "vervanger-1", "match": { "_expires": { "$gt": "$now" } } }`
- **WHEN** it is evaluated against a record
- **THEN** `_expires` MUST be read from the record's own `expires`, which the match envelope carries (the rendered `@self` does not)
- **AND** a record that expired, or has no expiry, MUST NOT be admitted by it
- **AND** a body key `_expires` or a data `@self.expires` MUST NOT answer it
- **AND** saving such a rule MUST NOT be refused as a condition on unknown record metadata
- @e2e exclude an authorisation rule (_expires in a user override match resolves to the record's own expiry) with no screen of its own; asserted by phpunit:Db\MatchEnvelopeExpiresTest::testADelegationEndsWhenTheRecordExpires (the rule admits a record expiring tomorrow and refuses one that expired and one with no expiry), Db\MatchEnvelopeExpiresTest::testTheBodyDoesNotAnswerForTheExpiry (a body `_expires` and a data `@self.expires` in 2099 do not admit an expired record), Db\MatchEnvelopeExpiresTest::testTheRenderedSelfIsUnchanged (the rendered `@self` carries no `expires`) and Db\MatchEnvelopeExpiresTest::testExpiresIsRecordMetadata (`_expires` is known record metadata, so the rule is not refused on save)

#### Scenario: Delegation does not affect group permissions
- **GIVEN** user `jan` is in group `kcc-team` which has `read` on schema `meldingen`
- **AND** `jan` is individually granted `update` on `meldingen` via delegation
- **WHEN** `jan` reads or updates a melding
- **THEN** both operations MUST succeed (group `read` + delegated `update` are combined)
- **AND** revoking the delegation MUST NOT affect `jan`'s group-based `read` permission
- @e2e exclude an authorisation rule (group read combined with delegated update, delegation revocation leaving group read) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testRevokingADelegationLeavesTheGroupRead (`jan` holds read through `kcc-team` and update through a `user:jan` entry, and with that entry gone keeps read alone)

### Requirement: Role-to-zaaktype mapping MUST support per-zaaktype role differentiation
The system MUST support a model where a user can have different roles for different zaaktypes, analogous to ZGW's per-zaaktype autorisatie model and Dimpact ZAC's PABC architecture. This SHALL be achieved through Nextcloud group naming conventions that encode both the role and the zaaktype scope.

#### Scenario: User has different roles for different zaaktypes
- **GIVEN** user `behandelaar-1` is in groups `vergunningen-behandelaar` and `klachten-raadpleger`
- **AND** schema `vergunningen` has authorization: `{ "read": ["vergunningen-behandelaar", "vergunningen-raadpleger"], "update": ["vergunningen-behandelaar"] }`
- **AND** schema `klachten` has authorization: `{ "read": ["klachten-raadpleger", "klachten-behandelaar"], "update": ["klachten-behandelaar"] }`
- **WHEN** `behandelaar-1` reads klachten
- **THEN** access MUST be granted (via `klachten-raadpleger` group)
- **AND** when `behandelaar-1` updates a klacht, access MUST be denied (not in `klachten-behandelaar`)
- **AND** when `behandelaar-1` updates a vergunning, access MUST be granted (in `vergunningen-behandelaar`)
- @e2e exclude an authorisation rule (per-zaaktype role groups granting read on one schema and update on another) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testARoleGroupCountsOnlyForItsOwnZaaktype (`behandelaar-1` reads klachten, is refused the klacht update and may update a vergunning)

#### Scenario: Wildcard domain group grants access to all zaaktypes of a role level
- **GIVEN** group `elk-zaaktype-raadpleger` is referenced in multiple schema authorization rules via a shared group pattern
- **AND** user `manager-1` is in group `elk-zaaktype-raadpleger`
- **WHEN** `manager-1` reads objects from any schema that includes `elk-zaaktype-raadpleger` in its `read` authorization
- **THEN** access MUST be granted across all those schemas
- @e2e exclude an authorisation rule (one shared group named in many schemas' read rules grants read on all of them) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testASharedGroupReadsEveryZaaktypeThatNamesIt (`elk-zaaktype-raadpleger` reads the three schemas that name it, may update none of them, and does not read one that does not name it)

#### Scenario: Role hierarchy through group composition
- **GIVEN** the role hierarchy: raadpleger (read-only) < behandelaar (read+write) < coordinator (read+write+assign) < beheerder (all)
- **AND** user `coordinator-1` is in groups `vergunningen-coordinator`, `vergunningen-behandelaar`, `vergunningen-raadpleger`
- **WHEN** `coordinator-1` performs any operation on vergunningen
- **THEN** the cumulative permissions from all groups MUST be combined (union of permissions)
- @e2e exclude an authorisation rule (union of permissions across a user's cumulative role groups) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testCumulativeRoleGroupsGiveTheUnionOfTheirVerbs (a raadpleger holds read only, and `coordinator-1` in the coordinator, behandelaar and raadpleger groups holds create, read and update, the union, and not the beheerder's delete)

### Requirement: The system MUST enforce a zaaktype x operation x role permission matrix
Administrators MUST be able to configure and view a permission matrix that maps (zaaktype/schema) x (CRUD operation) x (role/group) combinations. This matrix SHALL be the canonical representation of all zaaktype-scoped access control rules.

#### Scenario: View permission matrix for a register
- **GIVEN** a register `zaakregistratie` with 5 schemas (zaaktypen) and 4 groups
- **WHEN** the admin navigates to the register's authorization settings
- **THEN** a matrix MUST be displayed with schemas as rows and groups as columns
- **AND** each cell MUST show read/create/update/delete checkboxes reflecting current permissions from each schema's `authorization` block

#### Scenario: Edit permissions via the matrix view
- **GIVEN** the permission matrix is displayed for register `zaakregistratie`
- **WHEN** the admin checks the `update` checkbox for schema `klachten` and group `kcc-team`
- **THEN** the schema's `authorization.update` array MUST be updated to include `kcc-team`
- **AND** the change MUST take effect immediately for subsequent API requests

#### Scenario: Matrix reflects conditional authorization rules
- **GIVEN** schema `meldingen` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **WHEN** the permission matrix is displayed
- **THEN** the `read` cell for `behandelaars` on `meldingen` MUST show a conditional indicator (e.g., icon or tooltip)
- **AND** hovering/clicking MUST reveal the match condition: `_organisation = $organisation`

#### Scenario: Export permission matrix as CSV
- **GIVEN** a register with 20 schemas and 10 groups
- **WHEN** the admin exports the permission matrix
- **THEN** a CSV file MUST be generated with columns: schema, group, read, create, update, delete, conditions
- **AND** each row MUST represent one schema-group combination

### Requirement: The system MUST support vertrouwelijkheidaanduiding (confidentiality levels) per zaaktype
The ZGW standard defines 8 confidentiality levels (vertrouwelijkheidaanduiding) that MUST be enforceable per zaaktype. Each role/group MUST have a maximum vertrouwelijkheidaanduiding (maxVertrouwelijkheidaanduiding) that limits which objects they can access within a zaaktype based on the object's confidentiality level.

#### Scenario: Object filtered by vertrouwelijkheidaanduiding
- **GIVEN** schema `zaken` has a property `vertrouwelijkheidaanduiding` with type `string` and enum values: `openbaar`, `beperkt_openbaar`, `intern`, `zaakvertrouwelijk`, `vertrouwelijk`, `confidentieel`, `geheim`, `zeer_geheim`
- **AND** the authorization rule for group `kcc-team` includes a conditional match: `{ "group": "kcc-team", "match": { "vertrouwelijkheidaanduiding": { "$in": ["openbaar", "beperkt_openbaar", "intern"] } } }`
- **WHEN** a user in `kcc-team` lists zaken
- **THEN** `MagicRbacHandler::applyRbacFilters()` MUST add a SQL WHERE clause filtering on the vertrouwelijkheidaanduiding field
- **AND** only zaken with vertrouwelijkheidaanduiding `openbaar`, `beperkt_openbaar`, or `intern` MUST be returned
- **AND** zaken with `vertrouwelijk` or higher MUST NOT be visible
- @e2e exclude a query predicate with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicRbacHandlerGoldenTest::testPredicatesAndAnswersMatchGolden (a member's conditional rule with `$in` becomes a SQL `<field> IN (...)` clause on the read, case 'web / mysql / member / in list', and an outsider gets 1 = 0)

#### Scenario: Higher clearance group sees more confidential objects
- **GIVEN** group `management` has authorization with match: `{ "vertrouwelijkheidaanduiding": { "$in": ["openbaar", "beperkt_openbaar", "intern", "zaakvertrouwelijk", "vertrouwelijk", "confidentieel"] } }`
- **AND** group `kcc-team` has match: `{ "vertrouwelijkheidaanduiding": { "$in": ["openbaar", "beperkt_openbaar", "intern"] } }`
- **WHEN** a user in `management` and a user in `kcc-team` both list the same schema
- **THEN** the management user MUST see objects up to `confidentieel`
- **AND** the kcc-team user MUST only see objects up to `intern`
- @e2e exclude an authorisation rule (conditional vertrouwelijkheidaanduiding $in match giving two groups different visible sets) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testAHigherClearanceGroupReadsMoreConfidentialObjects (with the real condition matcher, a `management` member reads objects up to `confidentieel` and a `kcc-team` member up to `intern`, and neither reads `geheim`)

#### Scenario: Admin bypasses vertrouwelijkheidaanduiding filtering
- **GIVEN** a user in the `admin` group
- **WHEN** they list objects from any schema regardless of vertrouwelijkheidaanduiding
- **THEN** all objects MUST be returned because `PermissionHandler::hasPermission()` returns `true` immediately for admin group members
- @e2e exclude an authorisation rule (admin passes a conditional match rule unevaluated, and the SQL side adds no WHERE) with no screen of its own; asserted by phpunit:Db\MagicMapper\MagicRbacHandlerTest::testAdminBypassShortCircuitsBeforeConditionMatcher and phpunit:Db\MagicMapper\MagicRbacHandlerDenyTest::testAnAdministratorStillBypasses

#### Scenario: Vertrouwelijkheidaanduiding enforcement on single object access
@e2e exclude an HTTP contract (403 without data leak on GET /api/objects/{register}/{schema}/{id} above the user's confidentiality level) with no screen of its own; the API check is Newman's job
- **GIVEN** a user in `kcc-team` with maxVertrouwelijkheidaanduiding `intern`
- **AND** object `zaak-123` has `vertrouwelijkheidaanduiding: "vertrouwelijk"`
- **WHEN** the user sends GET `/api/objects/{register}/{schema}/zaak-123`
- **THEN** the system MUST return HTTP 403 Forbidden
- **AND** the response MUST NOT leak the object's data

#### Scenario: Confidentiality level hierarchy ordering
@e2e exclude an authorisation rule (ordinal comparison of the eight ZGW vertrouwelijkheidaanduiding levels) with no screen of its own; asserted by PHPUnit
- **GIVEN** the ZGW vertrouwelijkheidaanduiding enum with ordering: `openbaar` (1) < `beperkt_openbaar` (2) < `intern` (3) < `zaakvertrouwelijk` (4) < `vertrouwelijk` (5) < `confidentieel` (6) < `geheim` (7) < `zeer_geheim` (8)
- **WHEN** comparing confidentiality levels for access decisions
- **THEN** the system MUST use ordinal comparison (lower number = less restrictive)
- **AND** a user with maxVertrouwelijkheidaanduiding at level N MUST be able to access objects at level N or below

### Requirement: Cross-zaaktype access MUST be supported for coordinator and management roles
Users with coordinator or management roles MUST be able to access objects across multiple zaaktypes for work distribution, reporting, and oversight purposes, without requiring individual zaaktype-level permissions for each schema.

#### Scenario: Coordinator with cross-zaaktype read access
@e2e exclude an authorisation rule (one coordinator group in several schemas' read rules grants read across them) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `coordinator-1` is in group `alle-zaken-coordinator`
- **AND** schemas `vergunningen`, `klachten`, `meldingen` all include `alle-zaken-coordinator` in their `read` authorization
- **WHEN** `coordinator-1` lists objects from any of those schemas
- **THEN** access MUST be granted for all three schemas

#### Scenario: Management dashboard aggregates across zaaktypes
@e2e exclude an HTTP contract (cross-schema GraphQL aggregation returns only schemas the group may read) with no screen of its own; the API check is Newman's job
- **GIVEN** user `manager-1` is in group `management` which has `read` on all zaaktype schemas
- **WHEN** `manager-1` queries a cross-schema aggregation endpoint (e.g., GraphQL query spanning multiple schemas)
- **THEN** objects from all authorized schemas MUST be returned
- **AND** schemas where `management` is NOT in the `read` authorization MUST be excluded

#### Scenario: Coordinator can reassign across zaaktypes
@e2e exclude an authorisation rule (update on assignedTo succeeds across schemas where the user holds update) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `coordinator-1` has `update` permission on both `vergunningen` and `klachten` schemas
- **WHEN** `coordinator-1` updates a vergunning object's `assignedTo` field
- **THEN** the update MUST succeed
- **AND** `coordinator-1` MUST also be able to update a klacht object's `assignedTo` field in the same session

### Requirement: Permission checks MUST apply to all API endpoints consistently
All REST API endpoints (list, get, create, update, delete), GraphQL queries and mutations, MCP tool invocations, and public endpoints MUST enforce the zaaktype-scoped authorization policy via `PermissionHandler::checkPermission()` before processing the request.

#### Scenario: REST API request without zaaktype permission
@e2e exclude an HTTP contract (403 with a missing-permission message on GET /api/objects/{register}/{schema}) with no screen of its own; the API check is Newman's job
- **GIVEN** an authenticated API consumer mapped to user `api-user`
- **AND** `api-user` has no permissions on schema `vertrouwelijk-zaaktype`
- **WHEN** the consumer sends GET `/api/objects/{register}/vertrouwelijk-zaaktype`
- **THEN** the system MUST return HTTP 403 Forbidden
- **AND** the response body MUST include a clear error message about missing permission

#### Scenario: REST API request with read-only zaaktype permission
@e2e exclude an HTTP contract (403 naming the required create permission on POST /api/objects/{register}/{schema}) with no screen of its own; the API check is Newman's job
- **GIVEN** `api-user` has `read` on schema `meldingen`
- **WHEN** the consumer sends POST `/api/objects/{register}/meldingen`
- **THEN** the system MUST return HTTP 403 Forbidden
- **AND** GET requests MUST succeed
- **AND** the error message MUST indicate that `create` permission is required

#### Scenario: GraphQL query enforces zaaktype RBAC
@e2e exclude an HTTP contract (GraphQL partial error with extensions.code FORBIDDEN for an unreadable schema) with no screen of its own; the API check is Newman's job
- **GIVEN** user `medewerker-1` has `read` on schema `vergunningen` but NOT on `bezwaarschriften`
- **WHEN** `medewerker-1` executes a GraphQL query: `{ vergunningen { edges { node { title } } } bezwaarschriften { edges { node { title } } } }`
- **THEN** `vergunningen` data MUST be returned
- **AND** `bezwaarschriften` MUST return a partial error with `extensions.code: "FORBIDDEN"`

#### Scenario: MCP tool invocation enforces zaaktype RBAC
@e2e exclude an MCP contract (insufficient-permission error on an objects create tool call) with no screen of its own; asserted by PHPUnit
- **GIVEN** an MCP client authenticated as user `mcp-user`
- **AND** `mcp-user` has `read` on schema `meldingen` but NOT `create`
- **WHEN** the MCP client calls `mcp__openregister__objects` with action `create` on the `meldingen` schema
- **THEN** the MCP response MUST contain an error indicating insufficient permissions

#### Scenario: Bulk operations enforce per-object zaaktype permission
@e2e exclude an HTTP contract (bulk update partial success with per-object errors for an unauthorised schema) with no screen of its own; the API check is Newman's job
- **GIVEN** a user submits a bulk update request affecting 50 objects across 3 schemas
- **AND** the user has `update` on 2 of the 3 schemas
- **THEN** objects in authorized schemas MUST be updated
- **AND** objects in the unauthorized schema MUST be rejected with individual error entries
- **AND** a partial success response MUST be returned

### Requirement: The frontend MUST render permission-aware UI components
The frontend application MUST adapt its UI based on the current user's zaaktype permissions, hiding or disabling actions the user cannot perform and omitting schemas the user cannot access.

#### Scenario: Schema list filters based on user permissions
- **GIVEN** a register with 10 schemas (zaaktypen)
- **AND** the current user has `read` permission on 6 of them
- **WHEN** the user views the register's schema list in the UI
- **THEN** only the 6 accessible schemas MUST be displayed
- **AND** the 4 inaccessible schemas MUST NOT appear in navigation or listing

#### Scenario: CRUD buttons disabled based on zaaktype permissions
- **GIVEN** a user has `read` on schema `vergunningen` but NOT `create` or `delete`
- **WHEN** the user views the vergunningen object list
- **THEN** the "New" / "Create" button MUST be hidden or disabled
- **AND** the "Delete" action on individual objects MUST be hidden or disabled
- **AND** the "Edit" action MUST be hidden or disabled (no `update` permission)

#### Scenario: Form fields reflect property-level RBAC within a zaaktype
- **GIVEN** schema `zaken` has property `interneAantekening` with authorization: `{ "read": [{ "group": "redacteuren" }], "update": [{ "group": "redacteuren" }] }`
- **AND** the user is NOT in group `redacteuren`
- **WHEN** the user views a zaak object detail page
- **THEN** the `interneAantekening` field MUST NOT be rendered in the form
- **AND** `PropertyRbacHandler::filterReadableProperties()` MUST have omitted it from the API response

#### Scenario: Confidentiality badge displayed for restricted objects
- **GIVEN** objects with varying `vertrouwelijkheidaanduiding` levels are displayed in a list
- **WHEN** the user views the list
- **THEN** each object MUST display a visual indicator of its confidentiality level (e.g., badge or icon)
- **AND** objects near the user's maximum clearance SHOULD display a warning indicator

### Requirement: All zaaktype access decisions MUST be logged in the audit trail
Every access attempt (granted or denied) against a zaaktype-scoped schema MUST produce an audit trail entry for compliance with BIO (Baseline Informatiebeveiliging Overheid) and AVG requirements.

#### Scenario: Permission grant event logged
@e2e exclude a storage rule (rbac.permission_granted audit entry with schema, group, actor and timestamp); no screen exists yet for RBAC change audit entries, lib/ does not emit them
- **GIVEN** admin grants `read,write` on schema `meldingen` to group `kcc-team`
- **THEN** an audit trail entry MUST be created with action `rbac.permission_granted`
- **AND** the entry MUST record the schema UUID, schema title, group name, permissions granted, and the admin user who made the change
- **AND** the entry MUST include a timestamp in ISO 8601 format

#### Scenario: Permission revocation event logged
@e2e exclude a storage rule (rbac.permission_revoked audit entry with previous and new state); no screen exists yet for RBAC change audit entries, lib/ does not emit them
- **GIVEN** admin revokes `write` from group `kcc-team` on schema `meldingen`
- **THEN** an audit trail entry MUST be created with action `rbac.permission_revoked`
- **AND** existing sessions of affected users SHOULD have their cached permissions invalidated
- **AND** the audit entry MUST record the previous and new permission states

#### Scenario: Access denied event logged
@e2e exclude a storage rule (rbac.access_denied audit entry on an API 403) with no screen of its own; lib/ does not emit it yet
- **GIVEN** user `ongeautoriseerd` attempts to read objects from schema `vertrouwelijk`
- **AND** `ongeautoriseerd` has no permissions on `vertrouwelijk`
- **WHEN** the request is denied with HTTP 403
- **THEN** an audit trail entry MUST be created with action `rbac.access_denied`
- **AND** the entry MUST record: user ID, schema, attempted action, timestamp, IP address
- **AND** the `confidentiality` field on the AuditTrail entity MUST reflect the schema's sensitivity

#### Scenario: Bulk permission change produces individual audit entries
@e2e exclude a storage rule (one audit entry per schema on a bulk permission change); no screen exists yet for RBAC change audit entries, lib/ does not emit them
- **GIVEN** admin assigns permissions on 5 schemas to group `nieuwe-afdeling` in one bulk operation
- **THEN** 5 individual audit trail entries MUST be created (one per schema)
- **AND** each entry MUST be independently queryable

#### Scenario: Audit trail for vertrouwelijkheidaanduiding-based denial
@e2e exclude a storage rule (confidentiality_level_exceeded audit entry on an API 403) with no screen of its own; lib/ does not emit it yet
- **GIVEN** user `kcc-1` with maxVertrouwelijkheidaanduiding `intern` attempts to access object with `vertrouwelijkheidaanduiding: "vertrouwelijk"`
- **WHEN** the request is denied
- **THEN** the audit entry MUST record both the user's max level and the object's actual level
- **AND** the audit entry MUST indicate the denial reason as `confidentiality_level_exceeded`

### Requirement: Bulk permission assignment MUST be supported for efficient onboarding
Administrators MUST be able to assign a permission template (a set of zaaktype permissions) to a group or user in a single operation, supporting department onboarding and role provisioning.

#### Scenario: Assign permission template to a new department group
@e2e exclude no screen exists yet for applying a named permission template to a group (the matrix bulk role assignment applies one role, not a template)
- **GIVEN** a permission template `kcc-standaard` defines: `{ "meldingen": ["read", "create"], "klachten": ["read", "create"], "producten": ["read"] }`
- **AND** a new group `kcc-den-haag` is created
- **WHEN** admin applies template `kcc-standaard` to group `kcc-den-haag`
- **THEN** the authorization blocks of schemas `meldingen`, `klachten`, and `producten` MUST be updated to include `kcc-den-haag` with the specified permissions
- **AND** a single bulk audit trail entry MUST be created referencing all affected schemas

#### Scenario: Copy permissions from existing group
@e2e exclude no screen exists yet for copying all permissions from one group to another
- **GIVEN** group `kcc-amsterdam` has permissions on 8 schemas
- **WHEN** admin copies all permissions from `kcc-amsterdam` to new group `kcc-rotterdam`
- **THEN** the authorization blocks of all 8 schemas MUST be updated to include `kcc-rotterdam`
- **AND** the permissions MUST be identical to `kcc-amsterdam`'s permissions on each schema

#### Scenario: Revoke all permissions for a group across all schemas
@e2e exclude no screen exists yet for revoking all of a group's permissions across schemas
- **GIVEN** group `vertrekkende-afdeling` has permissions on 12 schemas
- **WHEN** admin revokes all permissions for `vertrekkende-afdeling`
- **THEN** the authorization blocks of all 12 schemas MUST be updated to remove `vertrekkende-afdeling`
- **AND** 12 individual `rbac.permission_revoked` audit entries MUST be created

### Requirement: Delegation and escalation patterns MUST be supported within zaaktype authorization
The system MUST support delegation (granting temporary access to another user) and escalation (elevating access for a specific case) within the zaaktype authorization framework.

#### Scenario: Case-specific delegation to another user
@e2e exclude an authorisation rule (owner-based access after reassigning _owner or assignedTo, hasGroupPermission owner match) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `behandelaar-1` is handling case `zaak-456` in schema `vergunningen`
- **AND** `behandelaar-1` delegates `zaak-456` to `collega-2` by updating the object's `_owner` or `assignedTo` field
- **WHEN** `collega-2` accesses `zaak-456`
- **THEN** access MUST be granted via the owner-based access rule in `PermissionHandler::hasGroupPermission()` (where `$objectOwner === $userId`)
- **AND** `collega-2` MUST still require `read` permission on the zaaktype schema to list other objects

#### Scenario: Escalation to supervisor within same zaaktype
@e2e exclude an authorisation rule (coordinator group's schema-level read and update on an escalated case) with no screen of its own; asserted by PHPUnit
- **GIVEN** case `zaak-789` in schema `bezwaarschriften` needs supervisor review
- **AND** user `supervisor-1` is in group `bezwaarschriften-coordinator`
- **WHEN** `supervisor-1` accesses `zaak-789`
- **THEN** access MUST be granted via the coordinator group's schema-level authorization
- **AND** `supervisor-1` MUST be able to update the case status

#### Scenario: Cross-zaaktype escalation with temporary delegation
@e2e exclude an authorisation rule (individual user delegation on another schema not affecting the user's group peers) with no screen of its own; asserted by PHPUnit
- **GIVEN** case `zaak-101` in schema `vergunningen` requires legal review
- **AND** user `jurist-1` is in group `juridisch-team` which has permissions only on `bezwaarschriften`
- **WHEN** admin grants `jurist-1` temporary individual access to schema `vergunningen` with `read` permission
- **THEN** `jurist-1` MUST be able to read objects in `vergunningen`
- **AND** the delegation MUST NOT affect other users in `juridisch-team`

### Requirement: ZGW Autorisaties API concepts MUST be mapped to OpenRegister primitives
The system MUST provide a clear mapping from ZGW Autorisaties API concepts (Applicatie, scope, maxVertrouwelijkheidaanduiding, heeftAlleAutorisaties) to OpenRegister's group-based RBAC model, ensuring compliance with VNG standards.

#### Scenario: ZGW Applicatie maps to Consumer + Nextcloud user
@e2e exclude a pure data mapping rule (ZGW Applicatie to a jwt Consumer and its Nextcloud user) with no screen of its own
- **GIVEN** a ZGW Applicatie with `clientIds: ["zaaksysteem-1"]` and `heeftAlleAutorisaties: false`
- **WHEN** configured in OpenRegister
- **THEN** a Consumer entity MUST be created with `authorizationType: jwt` and `userId` pointing to a dedicated Nextcloud user
- **AND** the Nextcloud user's group memberships MUST define the Applicatie's effective scopes

#### Scenario: ZGW scope maps to Nextcloud group
@e2e exclude a pure data mapping rule (ZGW scopes to Nextcloud group names in schema authorization) with no screen of its own
- **GIVEN** the ZGW scopes: `zaken.lezen`, `zaken.aanmaken`, `zaken.bijwerken`, `zaken.verwijderen`
- **WHEN** configuring equivalent access in OpenRegister
- **THEN** Nextcloud groups SHALL be named to match the scope pattern (e.g., `zaken-lezen`, `zaken-aanmaken`)
- **AND** schema authorization blocks SHALL reference these groups: `{ "read": ["zaken-lezen"], "create": ["zaken-aanmaken"], "update": ["zaken-bijwerken"], "delete": ["zaken-verwijderen"] }`

#### Scenario: ZGW heeftAlleAutorisaties maps to admin group
@e2e exclude an authorisation rule (heeftAlleAutorisaties as admin group: hasPermission true, applyRbacFilters adds no WHERE) with no screen of its own; asserted by PHPUnit
- **GIVEN** a ZGW Applicatie with `heeftAlleAutorisaties: true`
- **WHEN** the corresponding Nextcloud user is added to the `admin` group
- **THEN** `PermissionHandler::hasPermission()` MUST return `true` immediately for all schemas and actions
- **AND** `MagicRbacHandler::applyRbacFilters()` MUST return without adding WHERE clauses

#### Scenario: ZGW maxVertrouwelijkheidaanduiding maps to conditional authorization
@e2e exclude a pure data mapping rule (ZGW maxVertrouwelijkheidaanduiding to a conditional $in match filtered in SQL) with no screen of its own
- **GIVEN** a ZGW Applicatie with autorisatie: `{ "zaaktype": "https://catalogi.nl/zaaktypen/uuid-1", "scopes": ["zaken.lezen"], "maxVertrouwelijkheidaanduiding": "zaakvertrouwelijk" }`
- **WHEN** configured in OpenRegister
- **THEN** the corresponding schema authorization MUST include a conditional match: `{ "group": "zaaksysteem-1-lezen", "match": { "vertrouwelijkheidaanduiding": { "$in": ["openbaar", "beperkt_openbaar", "intern", "zaakvertrouwelijk"] } } }`
- **AND** objects with vertrouwelijkheidaanduiding higher than `zaakvertrouwelijk` MUST be filtered at the database level

#### Scenario: ZGW Autorisaties API compatibility endpoint
@e2e exclude an HTTP contract (ZGW /autorisaties/v1/applicaties via Twig mapping templates) with no screen of its own; the API check is Newman's job
- **GIVEN** the system exposes ZGW-compatible API endpoints via the zgw-api-mapping spec
- **WHEN** an external system queries the equivalent of `/autorisaties/v1/applicaties`
- **THEN** the response MUST be translatable to ZGW Autorisaties API format via Twig mapping templates
- **AND** each Applicatie's scopes MUST reflect the Nextcloud user's effective group-based permissions

### Requirement: Zaakcatalogus inheritance MUST be supported for zaaktype authorization defaults
When a register models a zaakcatalogus (catalog of zaaktypen), schemas (zaaktypen) within that catalogus SHALL be able to inherit default authorization rules from the catalogus level, with per-zaaktype overrides.

#### Scenario: Schema inherits default authorization from register
- **GIVEN** register `zaakregistratie` has a default authorization policy: `{ "read": ["alle-medewerkers"], "create": ["behandelaars"] }`
- **AND** schema `standaard-zaak` has no explicit authorization block
- **WHEN** a user in `alle-medewerkers` reads `standaard-zaak` objects
- **THEN** the system MUST fall back to the register's default authorization
- **AND** access MUST be granted
- @e2e exclude an authorisation rule (schema without an authorization block falls back to the register default) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testASchemaWithoutABlockReadsTheRegisterDefault (a schema without a block in register `zaakregistratie` gives `alle-medewerkers` read and `behandelaars` create, as the register says, and an outsider nothing)

#### Scenario: Schema-level authorization overrides register defaults
- **GIVEN** register `zaakregistratie` has default authorization allowing `alle-medewerkers` to read
- **AND** schema `vertrouwelijk-zaaktype` has explicit authorization: `{ "read": ["directie"] }`
- **WHEN** a user in `alle-medewerkers` (but NOT `directie`) reads `vertrouwelijk-zaaktype`
- **THEN** the schema-level authorization MUST take precedence
- **AND** access MUST be denied with HTTP 403
- @e2e exclude an authorisation rule (schema-level authorization overrides the register default with a 403) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerZaaktypeGroupRulesTest::testASchemaBlockOverridesTheRegisterDefault (the schema's `directie` read wins over the register's `alle-medewerkers` read, and `checkPermission` refuses the register reader with a NotAuthorizedException)

#### Scenario: New zaaktype automatically inherits catalogus permissions
- **GIVEN** register `zaakregistratie` has default authorization rules
- **WHEN** a new schema is created in `zaakregistratie` without specifying authorization
- **THEN** the new schema MUST inherit the register's default authorization
- **AND** the inherited rules MUST be visible in the schema's authorization configuration

### Requirement: Multi-tenant zaaktype isolation MUST restrict cross-tenant visibility
In multi-tenant deployments, zaaktype authorization MUST be combined with organisation-level isolation so that users can only access objects belonging to their active organisation AND matching their zaaktype permissions.

#### Scenario: Same zaaktype, different organisations
- **GIVEN** schema `vergunningen` is used by organisations `gemeente-a` and `gemeente-b`
- **AND** user `behandelaar-a` (active org: `gemeente-a`) is in group `vergunningen-behandelaar`
- **AND** user `behandelaar-b` (active org: `gemeente-b`) is in group `vergunningen-behandelaar`
- **WHEN** `behandelaar-a` lists vergunningen
- **THEN** only vergunningen with `_organisation = gemeente-a` MUST be returned
- **AND** vergunningen from `gemeente-b` MUST NOT be visible
- @e2e exclude an authorisation rule (a list run inside one organisation returns no row of another, for every group rule shape) with no screen of its own; asserted by phpunit:Db\MagicMapper\OrganisationContextTenancyTest::testTheFilteredQueryStaysInTheOrganisation

#### Scenario: Cross-tenant zaaktype access for SaaS administrators
@e2e exclude an authorisation rule (admin bypasses MultiTenancyTrait and lists objects of every organisation) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `saas-admin` is in the `admin` group
- **WHEN** `saas-admin` lists vergunningen
- **THEN** vergunningen from ALL organisations MUST be returned
- **AND** `MultiTenancyTrait` MUST be bypassed for admin users

#### Scenario: RBAC conditional rule with organisation scoping
@e2e exclude an authorisation rule (resolveDynamicValue $organisation adds t._organisation to the RBAC SQL alongside multi-tenancy) with no screen of its own; asserted by PHPUnit
- **GIVEN** schema `meldingen` has authorization: `{ "read": [{ "group": "behandelaars", "match": { "_organisation": "$organisation" } }] }`
- **AND** user `jan` is in `behandelaars` with active organisation `org-uuid-1`
- **WHEN** `jan` queries meldingen
- **THEN** `MagicRbacHandler::resolveDynamicValue('$organisation')` MUST return `org-uuid-1`
- **AND** the SQL condition MUST include `t._organisation = 'org-uuid-1'`
- **AND** multi-tenancy filtering and RBAC filtering MUST work together additively

#### Scenario: Organisation switch changes effective zaaktype access
@e2e exclude an authorisation rule (switching active organisation changes the _organisation filter on later queries) with no screen of its own; asserted by PHPUnit
- **GIVEN** user `jan` is a member of two organisations: `gemeente-a` and `gemeente-b`
- **AND** `jan` has `vergunningen-behandelaar` permissions in both
- **WHEN** `jan` switches active organisation from `gemeente-a` to `gemeente-b`
- **THEN** subsequent queries MUST filter on `_organisation = gemeente-b`
- **AND** no data from `gemeente-a` MUST be returned

### Requirement: Admin users MUST bypass all zaaktype authorization policies
Users with Nextcloud admin or OpenRegister admin role MUST have unrestricted access to all schemas and objects regardless of zaaktype-level authorization configuration.

#### Scenario: Admin bypasses zaaktype RBAC
- **GIVEN** schema `vertrouwelijk` with access restricted to `directie` group
- **WHEN** a Nextcloud admin user accesses `vertrouwelijk` objects
- **THEN** all CRUD operations MUST succeed regardless of group membership
- **AND** `PermissionHandler::hasPermission()` MUST detect `in_array('admin', $userGroups)` and return `true` immediately
- @e2e exclude an authorisation rule (admin group short-circuit in PermissionHandler::hasPermission) with no screen of its own; asserted by phpunit:Service\Object\PermissionHandlerRbacTest::testAdminBypassesEveryCrudRuleOfARestrictedSchema (a user in the `admin` group may use every verb on a schema restricted to `directie`) and Service\Object\PermissionHandlerRbacTest::testTheRestrictedSchemaRefusesAUserOutsideTheGroup (the same schema refuses a user outside `directie`)

#### Scenario: Admin sees all zaaktypen in schema listing
- **GIVEN** a register with 15 schemas, each with different authorization groups
- **WHEN** an admin user views the schema listing
- **THEN** all 15 schemas MUST be visible
- **AND** no RBAC filtering MUST be applied to the schema list

#### Scenario: Admin bypasses vertrouwelijkheidaanduiding restrictions
@e2e exclude an authorisation rule (admin queries add no confidentiality WHERE clause) with no screen of its own; asserted by PHPUnit
- **GIVEN** objects with `vertrouwelijkheidaanduiding: "zeer_geheim"`
- **WHEN** an admin user queries these objects
- **THEN** all objects MUST be returned regardless of confidentiality level
- **AND** no SQL WHERE clause for confidentiality MUST be added

### Requirement: VNG compliance testing MUST validate zaaktype authorization behavior
Automated tests MUST verify that the zaaktype-scoped RBAC implementation complies with ZGW Autorisaties API patterns, ensuring interoperability with other VNG-compliant systems.

#### Scenario: Test zaaktype-scoped read filtering
@e2e exclude a VNG compliance test-suite run (zaaktype-scoped read filtering, 403 vs empty list over the API) with no screen of its own
- **GIVEN** a test register with 3 schemas and 3 groups with varying permissions
- **WHEN** the VNG compliance test suite runs
- **THEN** each user MUST only see objects from schemas they are authorized for
- **AND** the test MUST verify HTTP 403 for unauthorized schema access
- **AND** the test MUST verify that list endpoints return empty results (not 403) when the user has `read` permission but no objects exist

#### Scenario: Test vertrouwelijkheidaanduiding filtering
@e2e exclude a VNG compliance test-suite run (exact object counts per confidentiality level over the API) with no screen of its own
- **GIVEN** objects at all 8 confidentiality levels in a single schema
- **AND** a user with maxVertrouwelijkheidaanduiding `intern`
- **WHEN** the compliance test runs
- **THEN** only objects with levels `openbaar`, `beperkt_openbaar`, and `intern` MUST be returned
- **AND** the test MUST verify exact count matches

#### Scenario: Test heeftAlleAutorisaties (admin bypass)
@e2e exclude a VNG compliance test-suite run (HTTP 200 on every schema and level for an admin-mapped consumer) with no screen of its own
- **GIVEN** a user mapped to the `admin` group
- **WHEN** the compliance test accesses all schemas and all confidentiality levels
- **THEN** all requests MUST succeed with HTTP 200
- **AND** no authorization filtering MUST be applied

#### Scenario: Test cross-zaaktype isolation between API consumers
@e2e exclude a VNG compliance test-suite run (isolation between two API Consumers) with no screen of its own
- **GIVEN** two API consumers (Consumer entities) with different zaaktype permissions
- **WHEN** each consumer authenticates and queries the same register
- **THEN** each MUST only receive objects from their authorized schemas
- **AND** neither consumer MUST be able to infer the existence of unauthorized schemas from API responses

## Analysis

### Current Implementation Status
- **Fully implemented — schema-level RBAC**: `PermissionHandler` (`lib/Service/Object/PermissionHandler.php`) enforces authorization policies per schema. It checks group membership for CRUD operations and returns HTTP 403 for unauthorized access.
- **Fully implemented — property-level RBAC**: `PropertyRbacHandler` (`lib/Service/PropertyRbacHandler.php`) enforces field-level authorization within schemas, supporting read/update restrictions per property.
- **Fully implemented — database-level RBAC filtering**: `MagicRbacHandler` (`lib/Db/MagicMapper/MagicRbacHandler.php`) applies RBAC filters at the SQL query level, ensuring unauthorized objects are never returned in list queries.
- **Fully implemented — admin bypass**: The `PermissionHandler` checks for admin group membership and bypasses all authorization checks for admin users.
- **Fully implemented — conditional authorization**: `ConditionMatcher` (`lib/Service/ConditionMatcher.php`) and `OperatorEvaluator` (`lib/Service/OperatorEvaluator.php`) evaluate conditional RBAC rules with organisation matching, user identity, and custom conditions.
- **Fully implemented — multi-tenancy integration**: `MultiTenancyTrait` (`lib/Db/MultiTenancyTrait.php`) enforces organisation-scoped access alongside RBAC.
- **Fully implemented — schema authorization configuration**: `Schema` entity (`lib/Db/Schema.php`) stores authorization blocks defining group-based access rules per CRUD operation.
- **Partially implemented — audit trail for RBAC changes**: Audit trail exists for object changes (`AuditTrailController`, `lib/Controller/AuditTrailController.php`) but specific `rbac.permission_granted`/`rbac.permission_revoked` events for authorization policy changes are not explicitly logged.
- **Not implemented — user-level overrides**: Individual user permissions independent of group membership are not directly supported. Users must be added to groups for authorization.
- **Not implemented — permission matrix UI**: No admin UI displaying a matrix of schemas vs groups with CRUD checkboxes exists. Schema authorization is configured via the schema editor, not a dedicated matrix view.

### Standards & References
- ZGW Autorisaties API (VNG) for Dutch government zaaktype-based authorization patterns
- Nextcloud Group-based access control (IGroupManager)
- OAuth 2.0 scopes for API consumer authorization
- BIO (Baseline Informatiebeveiliging Overheid) for government security requirements
- AVG/GDPR for data compartmentalization requirements
- Common Ground principles for role-based access in government systems

### Specificity Assessment
- **Specific and largely implemented**: The core RBAC infrastructure (schema-level, property-level, database-level filtering, admin bypass, conditional matching) is fully in place.
- **Well-defined scenarios**: Clear scenarios for read-only access, full access, unauthorized access, delegated access, and API enforcement.
- **Missing implementations**:
  - User-level overrides (delegation without group membership) need a design decision
  - Permission matrix UI needs frontend development
  - RBAC change audit events need explicit logging
- **Open questions**:
  - Should user-level overrides be stored on the schema or as a separate entity?
  - How should the permission matrix UI handle large numbers of schemas and groups?
  - Should RBAC policy changes be versioned for rollback capability?
