# GitHub provider rules for an organisation sync

## Why
The GitHub dry run of the integrations-as-flow-configuration programme (iafc-or-hygiene group D) was refused by the `github` provider's allow rules on four kinds of call: the Link-header next page (`/repositories/{id}/...`), the organisation's repository list, the organisation webhooks, and an issue comment. The programme uses `generic-bearer` for now, so nothing is blocked today.

## What changes
Five allow rules on the `github` provider, each with a `$why`:
- read: `GET /repositories/*`, `GET /orgs/*/repos`, `GET /orgs/*/hooks`, `GET /orgs/*/hooks/*`;
- write: `POST /repos/*/issues/*/comments`.

Registering or removing an organisation webhook (`POST /orgs/*/hooks`, `DELETE /orgs/*/hooks/*`) stays refused: it changes organisation settings, so the webhook is configured by hand (coordinator decision, 22 Dec).

The dry run asked for a plain `GET /orgs/*`; this proposal grants only the repository list and the hooks. The two write rules on organisation settings were the part that needed Ruben's yes; they are dropped, so what ships is read access plus the issue comment.
