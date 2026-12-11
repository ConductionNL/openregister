# Tasks: rbac-default-authenticated

> Flip the absent-authorization default from public to authenticated
> (ADR-032 `kind: code`). Checkbox budget: 4 tasks × 2 = 8 unindented
> `- [ ]` lines (cap 20).
>
> ORDER IS LOAD-BEARING. Task 1 audits, Task 2 marks the intended-public
> schemas, and only then does Task 3 flip the default. Flipping first turns
> fifteen apps' public surfaces blank and calls it a security fix.

## Implementation Tasks

### Task 1: Audit every unmarked schema, by name
- **spec_ref**: `openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-the-fleets-unmarked-schemas-must-be-audited-before-the-default-flips`
- **files**: `docs/rbac-unmarked-schema-audit.md`
- **acceptance_criteria**:
  - Every schema with no authorization is LISTED BY NAME with an intent: public, authenticated, or restricted. 504 of them at the 2026-08-15 measurement across 15 apps — scholiq 118, shillinq 114, procest 85, openconnector 39, decidesk 34, hermiq 28, pipelinq 26, docudesk 20, openregister 16, larpingapp 9, portaliq 9, and four more
  - The survey is re-run at review time rather than quoted — the number moves as apps ship schemas, and a stale denominator makes the audit read as complete when it is not
  - Each app's own maintainers state the intent for their schemas; this task collects and records, it does not decide on their behalf
  - Done 29 Nov 2026: re-run on every development head, 319/997 unmarked counting register-level blocks, 19 public-endpoint hits classified at their call sites, none intended public; intent per the coordinator decision of 29 Nov (option a). `docs/scripts/rbac-public-endpoint-survey.py <workspace>` re-runs it.
- [x] Implement
- [x] Test

### Task 2: Give the intended-public schemas an explicit rule
- **spec_ref**: `openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller`
- **files**: per-app `lib/Settings/*_register.json`, per-app register tests
- **acceptance_criteria**:
  - Every schema the audit marked intended-public carries an explicit `read` rule for group `public`, merged BEFORE the default flips
  - Each app asserts its public set per schema by NAME — a count passes while the wrong schemas are marked, and the wrong ones here are somebody's payslips
  - No schema gains an anonymous WRITE rule as a side effect; read-only is asserted
  - Done by decision, nothing to mark (29 Nov 2026, coordinator option (a), recorded in `docs/rbac-unmarked-schema-audit.md` "Decision on Task 1"): the intended-public set among the 319 unmarked schemas is EMPTY. The one genuinely anonymous surface, decidiq's ORI endpoints, is already opened by its register's `read: ["authenticated", "public"]`, and no schema was given an anonymous rule, so none gained a write. An app that later marks a schema public does it in its own PR with its own per-name test.
- [x] Implement
- [x] Test

### Task 3: Flip the default to authenticated
- **spec_ref**: `openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-an-unmarked-schema-must-require-an-authenticated-caller`
- **files**: `lib/Service/PropertyRbacHandler.php`, plus the object-level RBAC path, `tests/Unit/Service/PropertyRbacHandlerTest.php`
- **acceptance_criteria**:
  - Absent authorization resolves to authenticated; the schema → register → default order is otherwise unchanged, with a test pinning that a register rule still wins over the default
  - The anonymous/authenticated PAIR is asserted on one unmarked schema: anonymous gets nothing, authenticated gets rows. A change that returned nothing to everybody passes the first assertion alone
  - An app-shaped test drives a `#[PublicPage]` controller reading an unmarked schema through `ObjectService` — the HTTP object API already refuses anonymous callers, so an HTTP-only test passes before the change and proves nothing
  - The three explicit shapes — `public`, `authenticated`, named group — are asserted byte-identical to before
- [x] Implement
  - Done 7 Dec 2026 (integriq-p1, OVERFLOW): `PermissionHandler::noRulesVerdict()` no longer admits the `public` pseudo-group on a block that declares no rule (only `public: true` opts in), and MagicRbacHandler's three no-rules branches (`applyAccessConditions`, `conditionsSql`, `authorizationAdmitsCaller`) leave an anonymous caller only the owner terms, i.e. nothing. One predicate, `NarrowedAuthorization::defaultRefusesAnonymous()`, decides both planes. The cascade (schema, then register, then default) is untouched. The blockers below are cleared: integriq#4381, #4382 and #4380 and dossiq#8505 are merged; the remaining operator step (link a Nextcloud user to each consumer the setup checks name) is decided as "at upgrade, guided by those checks", not a gate on the code.
- [x] Test
  - Unit, 7 Dec 2026: `PermissionHandlerDefaultAuthenticatedTest` pins the pair on one unmarked schema (anonymous refused, a signed-in caller without groups admitted), the empty block, the register rule still winning, and `public` / `public: true` / `authenticated` / named-group answering as before; `MagicRbacConfidentialityTest` pins the list predicate (anonymous gets no row of an unmarked schema). The six golden recordings changed only in their anonymous x unmarked cells (checked key by key) and were re-recorded. Left open: the `#[PublicPage]`-controller-through-`ObjectService` scenario on a live Nextcloud 34 + PostgreSQL 16.
  - BLOCKED (or-09 lane, 5 Dec 2026): dossiq's ZGW surfaces and integriq's self-authenticating endpoints read OpenRegister with no Nextcloud user; under the flip they get nothing. ADR-091's migration path (or an app-authority read on those paths) has to land in dossiq and integriq first, as the audit's "What still gates Task 3" says. Flipping now would be an outage on the app the fleet is finishing.
  - dossiq's half measured 6 Dec 2026 (dossiq-4, OVERFLOW; dossiq development 12424dd5): 519 of dossiq's 581 schemas carry no `authorization`, but its ZGW surface never reads them as nobody on purpose. `ZgwAuthMiddleware` answers 401 to a call without a credential, and `ApiCredentialResolver::bindConsumerUser` runs every resolved call as its consumer's Nextcloud user, so under the flip such a call is authenticated and keeps its rows. ZGW reads outside a request already pass `_rbac: false` (`ZtcTypeNameResolver`, `ZgwRuleLookups`, `BrcCrossRegisterSync`, `BrcDecisionDeletion`). The one dossiq path the flip empties is a consumer with no usable user (none, unknown or disabled): dossiq#8505 (REQ-PAA-05) names each such consumer in the administration overview ("Dossiq API consumers"), checked live on Nextcloud 34.0.6 + PostgreSQL 16. That is dossiq's migration path: link a user to each named consumer before upgrading. Still blocking: integriq's self-authenticating endpoints (40 `#[PublicPage]` controllers, 37 without a user binding or `_rbac: false` in the controller itself; 157 of 214 schemas unmarked), not yet read one by one.
  - integriq's credentialed half measured 6 Dec 2026 (dossiq-4, OVERFLOW; integriq development 321feaf): a credentialed call is checked by OpenRegister's AuthorizationService through `OpenRegisterCredentialBridge`, which makes the consumer's user act; a signed webhook runs as its connection's account and is refused without one (`WebhookGate`, REQ-CM-020). The gap is again a consumer without a usable user: integriq#4380 (REQ-009) names each one in the overview ("Integriq: API consumers"), live on Nextcloud 34.0.6 + PostgreSQL 16; integriq's four shipped example consumers have no user, so a fresh install warns. Left before the flip: the integriq `#[PublicPage]` routes that answer with no credential at all (health, IdP metadata, OpenAPI documents, well-known, LTI, EUDI, SMS/StUF receivers), read one by one against the unmarked schemas they touch, plus a person's call on when operators have linked users.
  - integriq's uncredentialed `#[PublicPage]` routes read one by one 6 Dec 2026 (dossiq-4, OVERFLOW; integriq development 8d1b6fc, 40 controllers, 400 RBAC-checked OpenRegister calls in `lib/`). Thirteen receivers (DSO, Open Formulieren, Peppol, ROD, OSO, UWLR/EduV, Verzuimloket, StUF-ZKN, iWMO/iJW, NotifyNL, Verdict, CloudEvents, intake channels) and the SMS status callback run their work as the connection's account through `WebhookGate`; Scim, Endpoints (credentialed path), ProductChannels and GatewayOpenApi act as the consumer's user; health, OpenAPI, well-known, IdP metadata and login, LTI, unsubscribe links, payments, sandbox checkout and source-destroyed touch only locked schemas (`source`, `consumer`, `lti_platform`, `payment_intent`, `sender_identity` ...), integriq's own tables, or reads already passing `_rbac: false`. Three groups ran as the anonymous caller on unmarked schemas and would have failed under the flip: the ZGW notification callback (`notificaties_abonnement`), the EUDI wallet and consumer writes (`eudi_credential_offer`, `eudi_issuance_session`, `eudi_status_list`) and a public endpoint's product and GET-endpoint lookups (`api_product`, `endpoint`). integriq#4381 (REQ-010) moves them to the app's authority (`_rbac: false`); its test fails 15/15 on 8d1b6fc. What the flip still empties in integriq by design: a public endpoint (`isPublic`) whose target schema has no rule; the operator marks that schema public; integriq#4382 (REQ-011) names each such endpoint in the administration overview ("Integriq: public endpoints"). Left before the flip: integriq#4381 and #4382 merged (queued MERGE PLEASE), and a person's call on when operators have linked users to their consumers (dossiq#8505, integriq#4380 name them).
  - Live 11 Dec 2026 (or-a5): Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main 602ce6ce. One register, schema `unmarked-note` (no authorization) and schema `public-note` (`read: ["public"]`), two objects each, created by admin. `objects#index`, a `@PublicPage` controller that reads through `ObjectService`: anonymous gets 0 rows of `unmarked-note`, a signed-in user without groups (`alice`) gets 2, admin 2; `public-note` gives anonymous 2. `objects#show`: anonymous 404 on the unmarked object, 200 for alice; 200 for anonymous on the public one. Anonymous create answers 403 on both schemas and anonymous update 404 (unmarked) / 403 (public), so the explicit public read rule gained no anonymous write. The integriq and dossiq paths the 5 Dec block named are the 6 Dec measurements above (integriq#4381 moves the three anonymous groups to the app's authority).

### Task 4: Make a default refusal observable, once per schema
- **spec_ref**: `openspec/changes/rbac-default-authenticated/specs/rbac-default-authenticated/spec.md#requirement-a-refusal-on-the-default-must-be-observable`
- **files**: `lib/Service/PropertyRbacHandler.php`, `tests/Unit/Service/PropertyRbacHandlerTest.php`
- **acceptance_criteria**:
  - A refusal that came from the ABSENT default logs the schema name and says so; a refusal from a declared rule does not — conflating them makes the audit useless exactly when it is needed
  - Emitted once per schema per request, not once per row: an unthrottled line on a list endpoint is a log flood, and a flood is what gets logging switched off
  - The message names the remedy (declare authorization, or add the `public` group) so the operator does not have to find this spec to act on it
- [x] Implement
- [x] Test
  - Done 7 Dec 2026 (integriq-p1, OVERFLOW): a refusal by the absent default logs `cause: absent-default` with the schema id and slug and a message naming the remedy (`AuthorizationRuleEvaluator::ABSENT_DEFAULT_REFUSAL`), once per schema per request across both planes (the shared `firstRefusal()` memory, keyed per schema without the verb). A declared rule's refusal keeps `no-rule` / `rule-refused`. `PermissionHandlerDefaultAuthenticatedTest::testADefaultRefusalIsLoggedOncePerSchemaWithTheRemedy` and `testARuleRefusalIsNotMarkedAsTheDefault`.
  - BLOCKED with Task 3: under today's public default the absent default never refuses, so there is no default refusal to observe yet. The object plane already logs an anonymous refusal once per schema, verb and cause (`PermissionHandler::recordAnonymousRefusal()`, consolidate-permission-handling Task 4), with `cause: no-rule` naming an undeclared verb; Task 4 adds the "came from the absent default" marker in the same line when Task 3 lands.

> 5 Dec (or-04): the delta archives now. It MODIFIED two requirements of a capability that has no spec yet (`openspec/specs/rbac-default-authenticated` does not exist), which archive refuses for a new spec; all three requirements are now ADDED, text unchanged. `openspec archive` dry run on a copy: + 3, applied, and the new spec validates. Tasks 3 and 4 stay open (BLOCKED, see above).
