# GitHub provider rules for an organisation sync

## Why
The GitHub dry run of the integrations-as-flow-configuration programme (iafc-or-hygiene group D) was refused by the `github` provider's allow rules on four kinds of call: the Link-header next page (`/repositories/{id}/...`), the organisation's repository list, the organisation webhooks, and an issue comment. The programme uses `generic-bearer` for now, so nothing is blocked today.

## What changes
Seven allow rules on the `github` provider, each with a `$why`:
- read: `GET /repositories/*`, `GET /orgs/*/repos`, `GET /orgs/*/hooks`, `GET /orgs/*/hooks/*`;
- write: `POST /orgs/*/hooks`, `DELETE /orgs/*/hooks/*`, `POST /repos/*/issues/*/comments`.

The dry run asked for a plain `GET /orgs/*`; this proposal grants only the repository list and the hooks. Widening a security scope needs Ruben's yes before merge, so the PR stays a draft until he decides.
