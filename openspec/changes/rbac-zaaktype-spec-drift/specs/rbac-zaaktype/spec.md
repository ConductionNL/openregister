# rbac-zaaktype Specification (delta)

## MODIFIED Requirements

### Requirement: Authorization policies MUST be configurable per schema
Each schema in a register MUST support an authorization policy that defines which Nextcloud groups or users may perform CRUD operations on its objects.

#### Scenario: Define full access for a group
- GIVEN schema `vergunningen` with an authorization block that names group `vth-behandelaars` on `create`, `read`, `update` and `delete`
- WHEN a user in `vth-behandelaars` creates, reads, updates, or deletes a vergunning object
- THEN all operations MUST succeed

#### Scenario: Deny access to unauthorized users
- GIVEN schema `bezwaarschriften` with only `juridisch-team` authorized
- WHEN a user NOT in `juridisch-team` attempts any CRUD operation on bezwaarschriften
- THEN the system MUST return HTTP 403 Forbidden

#### Scenario: Schema metadata stays readable to a user outside the group
- GIVEN schema `bezwaarschriften` with only `juridisch-team` authorized
- WHEN a user NOT in `juridisch-team` lists or reads the schema
- THEN the schema's definition MUST still be returned, because the authorization block governs the objects of the schema and not its definition
- AND the same user MUST get HTTP 403 Forbidden on every CRUD operation on its objects

### Requirement: Authorization policies MUST be configurable per schema (zaaktype)

#### Scenario: Deny access to unauthorized users for a zaaktype
- **GIVEN** schema `bezwaarschriften` with only `juridisch-team` authorized for all CRUD operations
- **WHEN** a user NOT in `juridisch-team` attempts any CRUD operation on bezwaarschriften
- **THEN** the system MUST return HTTP 403 Forbidden
- **AND** `PermissionHandler::checkPermission()` MUST throw an Exception with message containing "does not have permission"
- **AND** the schema's definition stays readable, as in "Schema metadata stays readable to a user outside the group"
