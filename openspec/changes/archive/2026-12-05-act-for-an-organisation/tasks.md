## 1. Context

- [x] 1.1 `OrganisationContext` static scope: stack of organisation uuids, restored in `finally`, innermost wins, empty uuid refused.
- [x] 1.2 `ObjectService::runForOrganisation()`: refuses an unknown organisation, runs the callable as anonymous inside the context.

## 2. Tenancy follows the context

- [x] 2.1 `OrganisationService::getActiveOrganisation()` answers with the context's organisation; `getUserActiveOrganisations()` and `getOrganisationForNewEntity()` follow.
- [x] 2.2 `MagicOrganizationHandler::resolveOrganizationScope()` returns the context's scope before the system and admin branches.
- [x] 2.3 `ConditionMatcher` keys its organisation memo by the context, so `$organisation` resolves to the context's organisation.
- [x] 2.4 `MagicRbacHandler`: inside a context a `public` rule does not lift the organisation filter and no rule crosses organisations.
- [x] 2.5 `MagicSearchHandler`: inside a context the organisation filter applies whatever `_multitenancy`, the schema or RBAC say.
- [x] 2.6 The bypass shortcuts in `MagicMapper` (single find, cross-table find, deleted scans) and the bulk-delete filter read `_multitenancy` through `OrganisationContext::multitenancy()`.

## 3. Writes and audit

- [x] 3.1 New objects are stamped with the context's organisation; the owner is the explicit `_owner` or the system identity.
- [x] 3.2 `OrganisationContextAttribution` stamps `resultSummary.organisationContext` on audit rows before insert.

## 4. Tests

- [x] 4.1 Scope tests: nesting, restore after a throw, empty uuid.
- [x] 4.2 Real-SQL tenancy probe: a context for org A reads no org B rows on list, union, single read and the aggregation decision, for public, conditional public, marked and plain rules, with `_multitenancy` off.
- [x] 4.3 Organisation, matcher, stamping and audit attribution unit tests.

## 5. Adoption (other repos)

- [x] 5.1 portaliq: every claim-scoped read runs inside the context with multitenancy on.
  - Built in portaliq as `portal-acts-for-its-organisation` (archived 2026-11-17, 6/6 tasks): `PortalTenantContext` hands out `OrganisationScopedObjectService`, which runs every call inside `runForOrganisation()`; `PortalObjectReader` (collection, scoped page, object, scope value: the claim and via reads), `PortalObjectWriter` and `PortalAccountsByClaim` use it through `ActsForTheOrganisation`. Live 5 Dec 2026 (lane portaliq, overflow; NC 34.0.6 on PG 16.16, OR main, portaliq development 770b6c2b): two organisations each own one `kvkCompany`; through `PortalTenantContext::objectServiceForUuid()` with `_rbac` and `_multitenancy` false, org A reads its own row and not B's and vice versa (both also read the 14 Default Organisation rows, the parent chain); without a context the same call returns all 16.
- [x] 5.2 learniq: employer writes and the occ invite run inside the context; redundant app-side checks removed.
  > Done 5 Dec (portaliq lane, overflow): learniq#3144. Employer writes already ran inside the context (learniq's archived system-saved-bookings-get-the-employer-organisation, `PortalEmployerBookings::inCompanyOrganisation()`). The occ invite now reads the company inside `runForOrganisation(<portal organisation uuid>)` and its app-side `PortalTenant::owns()` comparison is gone; the signed-in staff path keeps its comparison (a plain group rule lifts the organisation filter there), and the `organisationRef` checks in the bookings stay (they separate companies inside one organisation). Verified by learniq's unit suite (1108 portal/controller/command tests OK, doubles model the context's filter); a live run could not start PostgreSQL in that sandbox.
  > BLOCKED 5 Dec (or-08): learniq's code; handed to the learniq lane in COORDINATOR-QUEUE.md (HANDOFF learniq).
  > Read 5 Dec on learniq development: learniq keeps its own tenancy (`EmployerCompanyTenancyInterface`, the `organisationRef` comparisons in `PortalEmployerBookings` and `EmployerCertificateFiles`, `occ learniq:portal:employer-tenancy-report`). Adopting the context means mapping a learniq `organisationRef` to an OpenRegister organisation uuid and then removing access checks; that is a learniq change of its own (none is open), verified on a stack with learniq, not a line edit.
