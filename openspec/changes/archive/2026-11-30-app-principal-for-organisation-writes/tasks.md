## 1. Scope

- [x] 1.1 `AppPrincipalContext` static scope: stack of app ids, restored in `finally`, innermost wins, invalid app id refused, principal `app:<appId>`.
- [x] 1.2 `ObjectService::runForOrganisationAsApp()`: refuses an invalid app id and an unknown organisation, then runs the callable as `runForOrganisation()` with the app acting.

## 2. Permission

- [x] 2.1 `PermissionHandler::anonymousVerdict()` admits a create whose rule names `app:<appId>` while that app acts; only create; no block, no create rule or `public: true` grants nothing.
- [x] 2.2 The permission cache keys the acting app, so a verdict inside the scope is never served outside it or to another app.
- [x] 2.3 A derived group is never an `app:` principal.

## 3. Tests

- [x] 3.1 Scope tests: nesting, restore after a throw, invalid app ids.
- [x] 3.2 `runForOrganisationAsApp()` tests: context, anonymity, system scope yields, refusals, restore.
- [x] 3.3 PermissionHandler tests: granted app, other app, outside the scope, other verbs, blocks without a create rule, cache separation, public create unchanged.

## 4. Adoption (other repos)

- [x] 4.1 dossiq: the case schema grants `create: ["app:portaliq"]`. Landed as dossiq#7166.
- [x] 4.2 portaliq: closed-destination bindings submit through `runForOrganisationAsApp('portaliq', $org, ...)`, validated with `portal-system`. Landed as portaliq#2988 (fails closed until this PR is on main).
