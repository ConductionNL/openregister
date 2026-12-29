# Tasks

- [x] 1. `ServiceAccounts`: membership of the configurable service-account group, fail closed on an empty name
- [x] 2. `DelegationConsentService::grantStanding`: admin only, service-account members only, no expiry, attributed
- [x] 3. `describe()` reports `standing`
- [x] 4. `POST /api/delegations` with `standing: true`; 403 on refusal; principal is the session user
- [x] 5. Log creation and revocation of a standing grant with the administrator
- [x] 6. Unit tests: admin over a member, over a non-member, non-admin, revoke stops the next run, 30-day default for people unchanged
- [x] 7. Review fixes: re-check principal admin and service membership at every use (`StandingGrantConditions` in `DelegationResolver`), refuse an empty scope, reuse a live identical grant, audit through `CriticalActionPerformedEvent` and warning, 400 on a non-boolean `standing`
- [ ] 8. Prove on cloud.conduction.nl: save a flow with `runAs: integriq-sync` after a standing grant
