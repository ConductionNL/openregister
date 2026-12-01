---
status: draft
---

# RBAC scopes: an app may create for an organisation on a schema that grants it

## ADDED Requirements

### Requirement: App code MAY act for an organisation as a named app
OpenRegister SHALL offer `ObjectService::runForOrganisationAsApp(string $appId, string $organisationUuid, callable $operation)`. It MUST behave as `runForOrganisation()` (organisation context, anonymous caller, no system scope, organisation filter always applied) and MUST in addition name `$appId` as the acting app for the duration of the callable. The scope MUST be reachable only from PHP code. An app id that is not a Nextcloud app id (lower case letters, digits and underscores, starting with a letter) MUST be refused before the organisation is looked up and before the callable runs. The previous acting app MUST be in force again when the callable returns or throws; nested scopes MUST apply the innermost app.

#### Scenario: The app acts for the organisation without a user
- **GIVEN** organisation `org-a` exists and an administrator holds the session
- **WHEN** app code calls `runForOrganisationAsApp('portaliq', 'org-a', $fn)`
- **THEN** inside `$fn` the acting principal MUST be `app:portaliq`, the organisation `org-a`, the caller anonymous and the system scope inactive
- @e2e exclude {server-side primitive with no request surface; covered by PHPUnit}

#### Scenario: An invalid app id is refused
- **WHEN** app code calls `runForOrganisationAsApp('app:portaliq', 'org-a', $fn)`
- **THEN** an `InvalidArgumentException` MUST be thrown and `$fn` MUST NOT run
- @e2e exclude {covered by PHPUnit}

### Requirement: A schema MAY grant create to an app principal
While an app acts, a create by a caller without a session MUST be admitted when the schema's `create` rule names `app:<appId>` for that app. Only `create` MUST be admitted this way. A schema without an authorization block, without a `create` rule, with an empty `create` rule or with `public: true` MUST grant the principal nothing. Outside the scope, and for any other app, the entry MUST admit nobody. A verdict reached inside the scope MUST NOT be served from the permission cache outside it or to another app. A group derived at sign-in MUST NOT be an `app:` principal.

#### Scenario: The destination grants the portal app
- **GIVEN** schema `case` has `{ "create": ["app:portaliq"], "read": ["behandelaars"] }`
- **WHEN** portaliq creates a case inside `runForOrganisationAsApp('portaliq', 'org-a', ...)`
- **THEN** the create MUST be admitted and the case MUST be stamped with `org-a`
- @e2e exclude {covered by PHPUnit on PermissionHandler; the live walk runs in buildiq forms-fee-on-submit T07}

#### Scenario: Another app is not admitted
- **GIVEN** the same schema
- **WHEN** learniq creates inside `runForOrganisationAsApp('learniq', 'org-a', ...)`
- **THEN** the create MUST be refused
- @e2e exclude {covered by PHPUnit}

#### Scenario: Only create is admitted
- **GIVEN** a schema whose `update` rule names `app:portaliq`
- **WHEN** portaliq updates inside the scope
- **THEN** the update MUST be refused
- @e2e exclude {covered by PHPUnit}
