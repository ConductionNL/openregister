# Tasks: an app declares object access rather than guarding it

## 1. The contract, written down

- [x] 1.1 Document the declaration form in the schema `authorization`
      reference: the principal vocabulary, the `match` clause, `$userId`,
      `$user.groups`, `$organisation`, `$now` and `$contains`, with the
      assignee and assignees example.
- [x] 1.2 State that an app-side guard needs a comment naming the expression
      it tried and why it failed.
      Both in `docs/Features/access-control.md`, "An app declares object access;
      it does not guard it".
- [x] 1.3 A verb an app declares can say the block decides it (`PermissionVerb`
      `rulesDecide: true`): `PermissionHandler::customVerbVerdict()` then lets the
      schema's rules answer instead of refusing an unvoted verb. Found while
      building 6.1 in dossiq on a live Nextcloud 34 + PostgreSQL 16: the case
      schema's `handle` verb (Ruben 5 Dec 2026, option b of dossiq
      case-access-declared-not-guarded) could not be saved undeclared, and once
      declared it was refused for everyone. Tests:
      `PermissionHandlerChainContractTest::testADeclaredVerbTheRulesDecideIsAnsweredByTheBlock`,
      `PermissionVerbRulesDecideTest`. Doc: "A verb of your own that the block decides".

## 2. The undecidable posture

- [x] 2.1 Read `authorization.onUndecidable` at schema save, validate it
      against `closed` and `open`, default `closed`.
- [x] 2.2 Apply it in `PermissionHandler` at every branch that today returns
      early on an unresolvable object or a caught throwable.
- [x] 2.3 Apply it in `MagicRbacHandler` so the list path takes the same
      posture as the find path.
- [x] 2.4 Log the unanswerable question with the missing input, at warning,
      under both postures.

Build note (2): `UndecidablePosture` reads the key from the schema's OWN block,
because the resolved block is what failed. It is a control key in
`PermissionCatalogueInterface::CONTROL_KEYS`, and a block holding only
`onUndecidable` still cascades to its register (otherwise the posture would
switch the cascade off and never apply). The undecidable branches are the
unresolvable-authorization ones: `PermissionHandler::evaluatePermission()`, and
on the list side the filter, the row predicate conditions, the row verdict and
`callerQualifiesForAction()`. The tenancy helpers
(`admitsOrganisationlessRowsThroughCascade()`, `updateCrossesOrganisations()`)
keep refusing, because they decide whether to lift the organisation filter and
not whether to grant access. On 2.4: `open` logs at warning with the schema,
action, caller, object and the missing input. `closed` keeps the existing
fail-closed line unchanged, at error, which is above warning and names the
schema, action, caller and the missing input. That keeps the recorded golden
logs stable.

## 3. Grant issuer

- [x] 3.1 Record the issuer on a per-object grant.
- [x] 3.2 Resolve the issuer's own access from their grant in
      `ObjectGrantResolver`, on both layers.
- [x] 3.3 Revoke the derived access when the grant is revoked.

Build note (3): the issuer is the grant's own `sharedBy`, which
`ObjectSharingService::shareOnFolder()` already sets to the calling user, so
nothing new is stored. `ObjectGrantResolver::resolve()` reads a second pass,
`IManager::getSharesBy()` with reshares off, over the same principal share
types and through the same stored-folder check and widest-wins composition as
a received grant. The map it fills is the one both layers read (`isGranted()`
on the find path, `grantedObjectUuidsFor()` on the list path), so they cannot
disagree. A revoked share is no longer returned, so the issuer's access goes
with it; nothing is inferred from any other row. Link and email shares are
minted by the app's account (`ShareLinkService`), so they carry no human
issuer and are outside this pass. Test: `tests/Unit/Service/Rbac/ObjectGrantIssuerTest.php`.

## 4. The orphan validator

- [x] 4.1 Call `TokenGrantValidator::refusalFor()` on the grant issue path and
      return its reason to the caller.
      Already on main: `ConsumersController::grantRefusal()` calls
      `TokenGrantValidator::refusalFor()` on consumer create and update and
      answers its reason; the validator is no longer an orphan.

## 5. Tests

- [x] 5.1 Unit tests: the four contract scenarios, both postures, issuer
      derive and revoke, and the validator refusals on the issue path. Doubles
      use `onlyMethods`.
- [x] 5.2 `tests/e2e/api-direct/object-access-contract.spec.ts`, probing with
      an ordinary authenticated user who should be refused.
      > 5 Dec 2026: live on Nextcloud 34 + PostgreSQL 16 (OpenRegister main), 4 passed: the D-1 block on a schema; the assignee and a member of `assignees` read on the single read and in the list; an ordinary authenticated stranger is refused on both (the member is the control that this is the rule, not tenancy); only the assignee may write.
- [x] 5.3 A test asserting `PermissionHandler` and `MagicRbacHandler` answer
      the same set for one declaration, which is the layer-agreement guard.

Build note (5): the contract scenarios and the layer-agreement guard are
`tests/Unit/Service/Rbac/ObjectAccessContractTest.php`. It runs the real
`PermissionHandler` (find) and the real `MagicRbacHandler` (list, compiled by
`MagicSearchHandler` and executed on an SQLite table, row verdict too) over one
real `ConditionMatcher`, for the D-1 declaration: the assignee, a member of
`assignees`, a stranger whose refusal names the principals and the rule, the
`permittedActionsFor()` answer against the enforcement, and per caller the find
set equal to the list set. Both postures are
`PermissionHandlerUndecidablePostureTest` and `MagicRbacUndecidablePostureTest`;
issuer derive and revoke is `ObjectGrantIssuerTest`; the validator's reason on
the issue path is `ConsumersControllerTest`. On the issue path the issuer's
verbs are the catalogue's verbs, so the "wider than the issuer" refusal is only
reachable through the validator's own tests (`TokenGrantValidatorRefusalTest`).
5.2 is an e2e spec against a live instance and is left for the e2e lane.

## 6. Consuming apps

- [x] 6.1 dossiq: write the case `authorization` block in the installer,
      delete `Service/Sharing/CaseAccessPolicy` and `Service/CaseAccessGuard`,
      and drop the call sites to an ordinary read.
      > dossiq#8266 (5 Dec 2026, change case-access-declared-not-guarded): the case block declares
      > `onUndecidable: closed` and a `handle` verb (assignee only; Ruben's option b, a team's `update` does not
      > reach it), declared in the catalogue with `rulesDecide` (1.3 here, #11962). Every call site asks
      > OpenRegister's PermissionHandler for `read` or `handle` through dossiq's `CaseAccessQuestion`; the guard,
      > its contract and `CaseAccessPolicy` are deleted. Verified live on NC 34 + PostgreSQL 16.
      BLOCKED on dossiq's own change `case-access-declared-not-guarded`
      (dossiq#8221, leased by a dossiq lane): the authorization block is
      already in the installer, the deletion (125 lib files) is that change.
- [x] 6.2 Name zaakafhandelapp, decidiq and keepiq as adopters in the
      connection registry follow-up, one PR each.
      > decidiq: decidiq#2653 (5 Dec 2026, integriq-2). Its ten object-access
      > guards each name the expression tried (`$memberOf` over participant
      > rows, `match` on `_owner`/`isPublished`, a per-body group) and why it
      > fails (meeting-to-body hops, the owner fallback, untemplatable group
      > names); BoardEvaluation's rule was already declared. A source test
      > fails on a new guard without the note.
      > keepiq: nothing to adopt, measured. Its vault keeps secrets, folders
      > and shares in its own tables (`lib/Db/*Mapper`), not as OpenRegister
      > objects, so no schema `authorization` block applies.
      > zaakafhandelapp: moved out of this change (6 Dec 2026, dossiq-1, DECISION in
      > COORDINATOR-QUEUE.md). The fleet lanes may not touch that repository, so its
      > adopter PR is a NOTE for whoever owns zaakafhandelapp; it needs nothing from
      > OpenRegister that this change has not shipped (the block, `onUndecidable`,
      > issuer grants, the one-question API). Archiving does not wait on it.
