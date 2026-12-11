---
status: done
---

# Profile Actions

## Purpose

OpenRegister does not manage accounts. Sign-in, sign-out, the profile, password changes, avatars, notification preferences, personal activity history, personal API tokens, the personal data export and account deactivation belong to Nextcloud: its login, its personal settings (`/settings/user`, `/settings/user/security`) and its OCS user API (`/ocs/v2.php/cloud/user`). Nextcloud applies the instance's password policy, second-factor rules, brute-force throttling and session revocation there. The routes OpenRegister used to serve under `/api/user/` are removed, together with `UserController`, `UserService` and the login lockout code that only they used.

**Cross-references**: [auth-system](../auth-system/spec.md) (authentication), [account-self-service](../account-self-service/spec.md) (the account page).

## Requirements

### Requirement: The removed user routes MUST NOT be served

The app's route table MUST NOT register `/api/user/me`, a route under `/api/user/me/`, `/api/user/login` or `/api/user/logout`, unversioned or under `/api/v1/`, and the app MUST NOT ship a `UserController`. A request to one of those paths MUST be answered by Nextcloud's router as not found.

#### Scenario: A former user path is not routed
- **GIVEN** the app's route table
- **WHEN** it is searched for `/api/user/me`, `/api/user/me/*`, `/api/user/login` or `/api/user/logout`
- **THEN** none MUST be found, unversioned or under `/api/v1/`
- **AND** no route MUST name the `user` controller
- **AND** the class `OCA\OpenRegister\Controller\UserController` MUST NOT exist
- @e2e exclude {asserted by RemovedUserRoutesTest against appinfo/routes.php and the autoloader}

## Standards & References

- Nextcloud personal settings (`/settings/user`, `/settings/user/security`)

## Cross-References

- `auth-system`: authentication
- `account-self-service`: the account page, which keeps only the scoped app password editor
