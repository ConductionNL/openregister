# rbac-scopes

## ADDED Requirements

### Requirement: The object read gate is one SQL filter on the read action

Listing objects SHALL be filtered in SQL by `MagicRbacHandler::buildRbacConditionsSql()` with action `read`, and by no second filter after the rows are loaded. A schema's authorization block SHALL decide the read as follows: an empty block SHALL add no rule of its own, so only a row's own privacy (an object scoped private, or a draft) still narrows the list; a `read` rule SHALL admit the callers it names, where `authenticated` admits every signed-in caller and no anonymous one; a non-empty block without a `read` key SHALL admit the owner of a row and administrators only. An app whose lists are empty for non-admins SHALL be fixed in its own register by declaring `read`, not by changing OpenRegister.

#### Scenario: A schema readable by every signed-in user
@e2e exclude an authorisation rule (the authenticated read rule admits signed-in callers in the list filter) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose authorization block is `{ "read": ["authenticated"], "create": ["admin"] }`
- **WHEN** a signed-in caller without an app role lists its objects
- **THEN** the read filter admits the caller without restricting the rows to the caller's own
- **AND** the same list without a session admits no row

#### Scenario: A non-empty block without read is owner-only
@e2e exclude an authorisation rule (a non-empty block without read leaves a non-admin only their own rows) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema whose authorization block is `{ "create": ["admin"], "update": ["admin"], "delete": ["admin"] }`
- **WHEN** a signed-in caller who is not an administrator lists its objects
- **THEN** the read filter admits only the rows the caller owns
- **AND** an anonymous caller is admitted no row

#### Scenario: An empty block is open
@e2e exclude an authorisation rule (an empty authorization block adds no read rule) with no screen of its own; asserted by PHPUnit
- **GIVEN** a schema with an empty authorization block
- **WHEN** a signed-in caller lists its objects
- **THEN** the read filter is the one a read rule admitting the caller gives: the caller's own rows plus every row that is not itself private

#### Scenario: There is one read gate
@e2e exclude a code-structure rule (no post-load read filter exists beside the SQL gate) with no screen of its own; asserted by PHPUnit
- **GIVEN** OpenRegister on `main`
- **WHEN** a list request runs
- **THEN** the only read filter is `MagicRbacHandler::buildRbacConditionsSql()` with action `read`
- **AND** `PermissionHandler` has no method `filterObjectsForPermissions()`
