---
status: done
---

# Profile Actions

## Purpose

OpenRegister does not manage accounts. Password changes, avatars, notification preferences, personal activity history, personal API tokens, the personal data export and account deactivation belong to Nextcloud's own personal settings (`/settings/user`, `/settings/user/security`), which apply the instance's password policy, second-factor rules and session revocation. The self-service routes OpenRegister used to serve under `/api/user/me/*` are removed, together with the service code that only they used.

The profile read and update routes `GET` and `PUT /api/user/me`, `POST /api/user/login` and `POST /api/user/logout` remain while an external frontend still depends on them; they are specified in [auth-system](../auth-system/spec.md).

**Cross-references**: [auth-system](../auth-system/spec.md) (authentication), [account-self-service](../account-self-service/spec.md) (the account page).

## Requirements

### Requirement: The removed self-service routes MUST NOT be served

The app's route table MUST NOT register a route under `/api/user/me/` (password, avatar, export, notifications, activity, tokens, deactivate, deactivation-status), and `UserController` MUST NOT carry the actions that served them. A request to one of those paths MUST be answered by Nextcloud's router as not found.

#### Scenario: A former self-service path is not routed
- **GIVEN** the app's route table
- **WHEN** it is searched for any route whose URL starts with `/api/user/me/`
- **THEN** none MUST be found, unversioned or under `/api/v1/`
- **AND** `UserController` MUST have no `changePassword`, `uploadAvatar`, `deleteAvatar`, `exportData`, `getNotificationPreferences`, `updateNotificationPreferences`, `getActivity`, `listTokens`, `createToken`, `revokeToken`, `requestDeactivation`, `getDeactivationStatus` or `cancelDeactivation` method
- @e2e exclude {asserted by RemovedUserRoutesTest against appinfo/routes.php and the controller's methods}

### Requirement: UserService MUST build the profile the remaining profile routes return

`UserService` MUST assemble the profile that `GET /api/user/me` returns and apply the changes of `PUT /api/user/me`. It MUST NOT change passwords on its own path, store avatars, keep notification preferences, issue API tokens, export personal data or record deactivation requests.

#### Scenario: Build comprehensive user data array
- **GIVEN** an authenticated `IUser`
- **WHEN** `buildUserDataArray($user)` is called
- **THEN** the result MUST include profile fields, group memberships, quota information, language/locale, backend capability flags (`displayName`, `email`, `password`, `avatar`), and an `organisations` block (`active`, `all`, `total`)
- **AND** organisation stats MUST be memoised per request so a second call within the same request does not re-query
- @e2e exclude {asserted by the UserService unit tests}

## Standards & References

- Nextcloud personal settings (`/settings/user`, `/settings/user/security`)

## Cross-References

- `auth-system` -- Authentication and the remaining profile routes
- `account-self-service` -- The account page, which keeps only the scoped app password editor
