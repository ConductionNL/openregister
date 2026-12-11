# User profile and account management

| Property   | Value |
|------------|-------|
| Status     | Account self-service removed; profile read and update kept |
| App        | OpenRegister |

## Overview

OpenRegister does not manage accounts. You change your password, avatar, notification settings and personal data in Nextcloud's own personal settings (`/settings/user` and `/settings/user/security`). Nextcloud applies the instance's password policy, second-factor rules and session revocation there.

The account page in OpenRegister (`/mijn-account`) keeps one thing: the editor that limits what an app password may do in OpenRegister. It uses the scoped token routes under `/api/tokens/`.

## Removed routes (breaking change)

These routes are no longer served and answer 404. Use Nextcloud's personal settings, or its OCS user API (`/ocs/v2.php/cloud/user`), instead.

| Method | URL | Former route name |
|--------|-----|-------------------|
| PUT | `/api/user/me/password` | `user#changePassword` |
| POST | `/api/user/me/avatar` | `user#uploadAvatar` |
| DELETE | `/api/user/me/avatar` | `user#deleteAvatar` |
| GET | `/api/user/me/export` | `user#exportData` |
| GET | `/api/user/me/notifications` | `user#getNotificationPreferences` |
| PUT | `/api/user/me/notifications` | `user#updateNotificationPreferences` |
| GET | `/api/user/me/activity` | `user#getActivity` |
| GET | `/api/user/me/tokens` | `user#listTokens` |
| POST | `/api/user/me/tokens` | `user#createToken` |
| DELETE | `/api/user/me/tokens/{id}` | `user#revokeToken` |
| POST | `/api/user/me/deactivate` | `user#requestDeactivation` |
| GET | `/api/user/me/deactivation-status` | `user#getDeactivationStatus` |
| DELETE | `/api/user/me/deactivate` | `user#cancelDeactivation` |

The same paths under `/api/v1/` are removed too.

## Routes that remain

An external frontend still calls these, so they stay until it moves to Nextcloud's login and OCS user API.

| Method | URL | Route name | Description |
|--------|-----|------------|-------------|
| GET | `/api/user/me` | `user#me` | Read the current user's profile |
| PUT | `/api/user/me` | `user#updateMe` | Update the current user's profile |
| POST | `/api/user/login` | `user#login` | Password login |
| POST | `/api/user/logout` | `user#logout` | Logout |

## Key components

| Component | File | Purpose |
|-----------|------|---------|
| `UserController` | `lib/Controller/UserController.php` | The four remaining routes |
| `UserService` | `lib/Service/UserService.php` | Builds and updates the profile |
| `TokensSection` | `src/views/account/sections/TokensSection.vue` | The scoped app password editor on the account page |
