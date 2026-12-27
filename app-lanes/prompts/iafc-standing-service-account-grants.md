# Lane iafc-standing-service-account-grants: an admin gives a standing grant over a service account (24 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: openregister, branch `feature/standing-service-account-grants` from `main`. Spec first (openspec change in the same PR), then the build; split into two PRs if it grows.

## Why
Ruben (24 Dec): the Jira/Tempo and GitHub flows on cloud.conduction.nl run as the service account `integriq-sync` (group `service`, see the memory note on service accounts), so synced changes show as the sync. Saving a flow whose trigger has `runAs: integriq-sync` is refused: `"cluade" holds no grant to act as "integriq-sync"` (`lib/Service/Delegation/DelegationResolver.php`). The consent route (`/api/delegations`, `DelegationConsentService`) works for people, but a granted request always expires (`DEFAULT_LIFETIME = 'P30D'`) and the answer cannot extend it, so a permanent sync would stop every month. Ruben chose: standing grants for service accounts.

## What to build
- **A standing grant over a service account.** An administrator may grant, without the acted-as user answering (a service account has no person to answer), a grant whose acted-as identity is a member of a configurable group (app config `delegation_service_account_group`, default `service`). It has no expiry (or an explicit, admin-chosen one), a scope like every other grant, and it is revocable from the same consent surface. Never for a user outside that group: a human's consent stays mandatory.
- **Audited:** creating, using and revoking a standing grant writes the audit trail with the admin who granted it.
- **Flows:** saving a flow whose `runAs` names a service account the author holds a standing grant over passes; at run time the same check passes. Decide and state whether the grant is checked at save, at run, or both (today's behaviour), and keep it consistent.
- **Surface:** the delegations screen shows standing grants with who granted them and a revoke button; the API `POST /api/delegations` gains a `standing: true` path that only an admin may use and only over a service-account group member. Keep `DelegationController`'s rule that the principal is always the session user.
- Tests: an admin grants over a `service` member (passes), over a non-member (refused), a non-admin tries (refused), revoke stops the next run, the 30-day default for people is unchanged.

## Do NOT
Do not weaken consent for human accounts. Do not merge or release; the coordinator (local session apps-extra-11) merges.

## Finished
PR(s) open, openregister verification as COMMON says, inherited reds named. Append links to `iafc/RESULTS.md`, create `accounts/done/iafc-standing-service-account-grants`, say finished.
