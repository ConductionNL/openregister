# User profile and account management

| Property   | Value |
|------------|-------|
| Status     | Removed: OpenRegister serves no login, profile or account routes of its own |
| App        | OpenRegister |

## Overview

OpenRegister does not manage accounts. You sign in and out through Nextcloud. You change your profile, password, avatar, notification settings and personal data in Nextcloud's own personal settings (`/settings/user` and `/settings/user/security`). Nextcloud applies the instance's password policy, second-factor rules, brute-force throttling and session revocation there.

A client that needs the signed-in user reads Nextcloud's OCS user API (`GET /ocs/v2.php/cloud/user`), or `getCurrentUser()` from `@nextcloud/auth` in the browser.

The account page in OpenRegister (`/mijn-account`) keeps one thing: the editor that limits what an app password may do in OpenRegister. It uses the scoped token routes under `/api/tokens/`.

## Removed routes (breaking change)

These routes are no longer served and answer 404. The same paths under `/api/v1/` are removed too.

| Method | URL | Former route name | Use instead |
|--------|-----|-------------------|-------------|
| POST | `/api/user/login` | `user#login` | Nextcloud login, or an app password |
| POST | `/api/user/logout` | `user#logout` | Nextcloud logout |
| GET | `/api/user/me` | `user#me` | `GET /ocs/v2.php/cloud/user` |
| PUT | `/api/user/me` | `user#updateMe` | Nextcloud personal settings, or `PUT /ocs/v2.php/cloud/users/{userId}` |
| PUT | `/api/user/me/password` | `user#changePassword` | Nextcloud security settings |
| POST | `/api/user/me/avatar` | `user#uploadAvatar` | Nextcloud personal settings |
| DELETE | `/api/user/me/avatar` | `user#deleteAvatar` | Nextcloud personal settings |
| GET | `/api/user/me/export` | `user#exportData` | Nextcloud's user migration export |
| GET | `/api/user/me/notifications` | `user#getNotificationPreferences` | Nextcloud notification settings |
| PUT | `/api/user/me/notifications` | `user#updateNotificationPreferences` | Nextcloud notification settings |
| GET | `/api/user/me/activity` | `user#getActivity` | Nextcloud Activity app |
| GET | `/api/user/me/tokens` | `user#listTokens` | Nextcloud app passwords |
| POST | `/api/user/me/tokens` | `user#createToken` | Nextcloud app passwords |
| DELETE | `/api/user/me/tokens/{id}` | `user#revokeToken` | Nextcloud app passwords |
| POST | `/api/user/me/deactivate` | `user#requestDeactivation` | Ask an administrator |
| GET | `/api/user/me/deactivation-status` | `user#getDeactivationStatus` | Ask an administrator |
| DELETE | `/api/user/me/deactivate` | `user#cancelDeactivation` | Ask an administrator |

The profile update event (`OCA\OpenRegister\Event\UserProfileUpdatedEvent`) is no longer dispatched. Listen for Nextcloud's own `OCP\User\Events\UserChangedEvent` instead.

## Key components

| Component | File | Purpose |
|-----------|------|---------|
| `TokensSection` | `src/components/userSettings/TokensSection.vue` | The scoped app password editor in the user settings dialog |
