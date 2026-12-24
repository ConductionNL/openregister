# Standing grants over service accounts

## Why
The Jira, Tempo and GitHub sync flows run as a service account (for example `integriq-sync`, in group `service`), so synced changes show as the sync. Saving such a flow is refused because its author holds no grant to act as the service account. The consent route works for people, but a granted request always expires after 30 days and nobody can answer for a service account, so a permanent sync would stop every month.

## What changes
- An administrator may give a **standing grant** over a member of the service-account group (app config `delegation_service_account_group`, default `service`) without that account answering: `POST /api/delegations` with `standing: true`. The principal is still the session user.
- A standing grant has no expiry, carries a scope like every other grant, and is withdrawn with the existing revoke route.
- Creating and revoking a standing grant is written to the log with the administrator; using it is already logged with `grantedBy`.
- Never over an account outside that group: a person's consent stays mandatory, and the 30-day default for people is unchanged.
- Flows: the grant is checked at save and at run, as today; nothing in the flow code changes.

## Out of scope
- An admin-chosen expiry on a standing grant.
- A delegations screen (there is none today); the API and its `standing` field are the surface.

Tracking: ConductionNL/hydra#871
