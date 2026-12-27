# Lane perf-grant-probe-1222 (Ruben, 22 Dec 2026: build, then Ruben reviews before merge)

Read accounts/WORKER.md first. Repo: ConductionNL/openregister. ACCESS-CONTROL CODE.

Cross-register search: MagicSearchHandler::organisationBoundaryConditionsSql -> multitenancyApplies -> rbacKeepsOrganisationBoundary -> currentCallerHoldsObjectGrants -> hasAnyGrant resolves the caller's whole per-object share map (12 share-manager reads over 6 principal types, issued + received) just to answer 'holds any grant?' (~5.3 ms per request; PERF-HANDOFF.md line 758).

1. Add a cheap any-grant probe (one EXISTS-style query, or the share manager's cheapest existence call) used ONLY by hasAnyGrant; the full resolve stays for every caller that needs the map.
2. Tests: for every principal type (user, group, circle/team, link, federated, guest, as present) and both directions (issued, received), the probe answers exactly what the full resolve answers, including 'no grants', revoked and expired shares. Mutation-check it (break the probe, see the tests fail).
3. PR to feature/performance as a DRAFT, measurement before/after in the body, and write in accounts/FOR-RUBEN.md: '<UTC> openregister#<n> any-grant probe (access control) is ready for your review; merge only after your OK.' Never mark it ready yourself.
End heartbeat: `end perf-grant-probe-1222 draft #<n>`. Done when the draft is up and the FOR-RUBEN line is written.
