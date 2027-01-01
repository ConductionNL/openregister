## Why

A portal submit lands on another app's schema. When that destination is open to the public (`"create": ["public"]`), `runForOrganisation()` already admits it. When the destination is closed (a dossiq case), every way in is wrong today: `runForOrganisation()` evaluates as anonymous by design and is refused, and `runAsSystem()` is reserved for install and migration (ADR-099, `SystemOperationContextBoundaryTest`) and must not be reached from a request path.

The coordinator decided on 29 November 2026 (delegated by Ruben, FINISH-ORDER DECISIONS, option (a)) that OpenRegister adds an app principal for organisation writes. It blocks buildiq forms-fee-on-submit T07, dossiq woo-request-takes-over-from-opencatalogi 6.1 and a-portal-filed-case-opens-like-a-staff-created-one 1.5.

## What changes

- **`ObjectService::runForOrganisationAsApp(string $appId, string $organisationUuid, callable $operation)`.** Runs the callable exactly as `runForOrganisation()` does, with the named app as the acting app (`AppPrincipalContext`, a static PHP scope like the other three).
- **A create is also decided for `app:<appId>`.** For a caller without a session inside that scope, a create is admitted when the schema's `create` rule names `app:<appId>`. The destination app grants it on its own schema (`"create": ["app:portaliq"]`); withdrawing the grant closes the door.
- **Nothing else widens.** Only create; reads, updates and deletes are decided as in `runForOrganisation()`. A schema without a block, without a create rule or with `public: true` grants the principal nothing. The system scope is never opened. The permission cache keys the acting app. A group derived at sign-in is never an `app:` principal.

## Impact

- New: `Service\AppPrincipalContext`, `ObjectService::runForOrganisationAsApp()`.
- Changed: `PermissionHandler::anonymousVerdict()` (asks the app principal first, create only), `buildPermissionCacheKey()`, `derivedGroupsFor()`.
- No behaviour change outside the new scope.
- Follow-ups in other repos, stacked: dossiq's case schema grants `create: app:portaliq`; portaliq submits bindings whose destination is closed to the public through `runForOrganisationAsApp('portaliq', ...)` and validates them with `portal-system`.
