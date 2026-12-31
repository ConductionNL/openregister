# The rbac-zaaktype deny and full-access scenarios say what the permission check does

## Why

Three scenarios of `rbac-zaaktype` describe something the code does not do. The two deny scenarios say a schema a user may not use MUST NOT appear in their schema listing, but the schema listing is not filtered: `SchemasController` leaves reading schema metadata open for frontends, and only object data goes through `PermissionHandler`. "Define full access for a group" grants `read,write,delete`, but an authorization block names `create`, `read`, `update` and `delete`, and no `write` verb exists. That left the scenarios without a test that could pass.

## What changes

- The two deny scenarios drop the schema-listing clause and keep what holds today: HTTP 403 on every CRUD verb, and `checkPermission` naming "does not have permission".
- A new scenario says schema metadata stays readable to a user outside the group, which is the deliberate choice in `SchemasController`. Hiding schemas would be new behaviour and needs its own change.
- "Define full access for a group" is written in the four verbs of an authorization block.
- Each of these scenarios names the tests that assert it. `PermissionHandlerZaaktypeGroupRulesTest` is new and covers the four-verb grant and the refusal of a user outside the group on every verb.

## Out of scope

- Filtering the schema listing by authorization.

Tracking: ConductionNL/openregister#18549
