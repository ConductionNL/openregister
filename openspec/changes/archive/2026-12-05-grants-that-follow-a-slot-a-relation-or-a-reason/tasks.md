# Tasks: grants-that-follow-a-slot-a-relation-or-a-reason

> **What this change has delivered so far, and what it has not.** The change is
> size L and covers four grant kinds, one verb and one flag. Delivered: the
> `assign` verb in the governed vocabulary (3.1, 3.3) and the grant that does
> not travel (5.1, 5.2, 6.4), which is the half `rbac-inherits-to-children`
> left open and the one an access review cannot finish without, and the grant
> to a slot (1.1 to 1.4, and the slot half of 6.1), and break glass (4.1 to
> 4.5, 6.3).
>
> NOT delivered: the break-glass e2e (6.5), which needs a live instance.
> The relationship grant (2.x) was delivered in the fifth pass; the notes
> below record why it waited and how the blocker was resolved.
>
> - **The slot grant (1.x), delivered**: in the third pass, now that
>   `party-roles-beyond-the-requester` is archived and the slot exists. A
>   per-object grant names a party role in the object's own `_authorization`
>   (`{"partyRole": "behandelaar"}` in an action's rule list), and
>   `PermissionHandler` admits whoever occupies that role on the object at the
>   moment of evaluation (`PartyRoleSlotResolver`, over the existing link rows:
>   a user link, inside its period). Nothing is copied onto a person. Left
>   deliberately narrow, and each narrowing fails closed: a slot written on the
>   schema or register is not honoured (the schema validator refuses it and the
>   list emitters filter on the schema block, so honouring it on a read alone
>   would let a read and a list disagree); a slot does not reopen a `private`
>   object; a party without an account or a CardDAV contact holds the role but
>   never the access; a slot never travels to descendants. List visibility
>   through a slot, a schema-level slot and an object-level `/api/scopes`
>   read are follow-ups.
> - **The relationship grant (2.x)** hangs on the party relationship record of
>   `relations-that-travel-and-what-they-expose` REQ-RTE-003, unbuilt for the
>   same reason. A grant with no record to hang on and no period to read has
>   nothing to be dated by, and a relationship grant that does not expire is
>   the failure the row is about.
> - **Break glass (4.x), delivered** in the fourth pass. A schema declares
>   `x-openregister-break-glass` in its configuration (verbs, an ISO-8601
>   `maxDuration`, the `notify` users/groups, optionally the `groups` that may
>   take it); `manage` is refused, a recipient is required, and a malformed
>   declaration is refused at save and offers nothing at runtime.
>   `POST /api/objects/{register}/{schema}/{id}/break-glass` with a `reason`
>   takes it: the take IS one sealed row of the chained audit trail
>   (`break_glass.taken`, carrying grantee, verbs, period and reason), so
>   nothing is written onto the record and the grant cannot be edited. The one
>   evaluator reads it after the deny pass and the slot, only for the declared
>   verbs and only while the take holds; every use is a `break_glass.used` row.
>   Taking it again while it holds is refused unless the app setting
>   `break_glass_run_limit` (ISO-8601) allows the run to grow, and then only to
>   the first take plus that limit. Narrow on purpose: a single record (list
>   visibility does not follow), and the scopes read does not yet name break
>   glass as a source.
> - **3.2, the reassignment gate**: delivered in the second pass for
>   openregister's own path, `ObjectOwnershipService::assign`. dossiq's
>   `CaseAccessGuard`-shaped coordinator check is dossiq's to move.
> - **Since then**: `party-roles-beyond-the-requester` has been archived, and
>   the slot grant of 1.x is built on it (third pass). The relationship grant
>   (2.x) stays blocked: the relationship validation and period reading of
>   `relations-that-travel-and-what-they-expose` is not built in openregister,
>   and the party relationship schema is pipelinq's. Fourth pass: still
>   blocked, and on one more missing piece. A relationship grant must tell
>   which Nextcloud account IS the party at the granting end, and openregister
>   has no account-to-party identity: a party link names a party object or an
>   account, never both, and pipelinq's `relationship` names two contact or
>   client objects. Inventing that mapping here would be the parallel model
>   ADR-022 refuses.

> - **Fifth pass, the relationship grant (2.x), delivered.** The two blockers
>   above are answered without a second model. The relationship record stays
>   pipelinq's schema; openregister only reads it, through the declaration on
>   that schema. The account-to-party identity is the existing link row: a
>   user acts for a party when they hold a declared `actsAs` role on the
>   party's own record, the same row and reader a grant to a slot uses. Narrow
>   on purpose, like the slot: a single record (list visibility does not
>   follow a relationship), and the schema-level `/api/scopes` passes no
>   object, so only the object-level provenance names it.

## 1. A grant to a slot

- [x] 1.1 A per-object grant may name a party role on the record instead of a principal. (`{"partyRole": "<role>"}` in an action's rule list of the object's own `_authorization`; optional `match` read as a user override's is. Honoured on the object's own block only.)
- [x] 1.2 Resolution reads the current occupant at evaluation time; an empty slot grants nothing. (`PartyRoleSlotResolver::rolesHeldBy()`, read on every question, never memoised; a missing slot, a vacant one, a malformed role value, an occupant outside the link's period, an unreadable link table or no resolver all grant nothing. Asked after every principal and after the deny pass, so it only adds where the rules said no and a deny still wins.)
- [x] 1.3 Replacing the occupant moves the access with no grant edited, and is audited. (`SlotOccupantAuditListener` on the person-link events writes `party.slot-occupant-changed` through `AuditTrailMapper::recordObjectEvent`, the existing chained path, when a user's link on an object whose own block names a slot is added, changed or removed; the trail's structure is untouched.)
- [x] 1.4 The scopes read names the slot as the source of the grant. (`PermissionHandler::provenanceFor()` with an object: `source: slot`, `slot: <role>`, `declaredAt: object`, beside the existing provenance; other records keep their shape. `/api/scopes` itself is schema-level and passes no object, so it cannot name a slot yet.)

## 2. A grant from a relationship

- [x] 2.1 A party relationship type declares the verbs it grants on the other party's records. (Done 5 Dec: `x-openregister-relationship-grants` on the relationship schema, read by `RelationshipGrantDeclaration`: `types` maps each relationship type to its verbs, `manage` refused; `fields` defaults to pipelinq's `relationship` properties; refused at save by `AccessDeclarationChecks::checkRelationshipGrants()`. The account-to-party question is answered with the existing link rows, not a new identity column: a user acts for a party through a user link on the party's own record in one of the declared `actsAs` roles, read by `PartyRoleSlotResolver`. A record is the other party's through its primary-party link, or the declared `recordRoles`.)
- [x] 2.2 The grant holds only for the period of the relationship record. (Done 5 Dec: `PartyRelationshipGrantResolver`, asked by `PermissionHandler` after the slot and before break glass; the period is read from the relationship record on every question through `PartyRelationship::isCurrentOn()`, both days inclusive; nothing is written onto the records.)
- [x] 2.3 An ended or future-dated relationship grants nothing. (Done 5 Dec: and an unreadable date, a missing end, an undeclared type or a failed lookup grant nothing either.)
- [x] 2.4 The scopes read names the relationship as the source. (Done 5 Dec: `PermissionHandler::provenanceFor()` with an object answers `source: relationship` with the record, type, ends and period, only where no rule granted the verb; a deny still wins. As with the slot, `/api/scopes` itself is schema-level and passes no object.)

## 3. The assign verb

- [x] 3.1 `assign` enters the governed verb vocabulary and the published catalogue.
- [x] 3.2 The reassignment path is gated on `assign`, not on the administrator check. (`ObjectOwnershipService::assign`: an administrator still may; anybody else only where the record's cascaded authorization block declares `assign` and admits them, and on every child of a cascade. An undeclared `assign` stays with administrators, so an upgrade grants nobody a new right. The bulk `reassign` stays an administrator action. dossiq's own coordinator check moves with dossiq.)
- [x] 3.3 `assign` is grantable without `update`, and holding `update` does not imply it.

## 4. Break glass

- [x] 4.1 A schema declares whether emergency self-granted access is available, the verbs it may grant and its maximum duration.
- [x] 4.2 Taking it requires a reason and grants exactly the declared verbs for the declared period.
- [x] 4.3 The grant expires by itself and cannot be extended by taking it again beyond an administered limit.
- [x] 4.4 Taking it notifies a declared recipient at that moment, and writes the reason to the chained audit trail.
- [x] 4.5 Every read made under the grant is audited as made under it.

## 5. A grant that does not travel

- [x] 5.1 A grant may be marked not inheritable, and is then not resolved for descendants.
- [x] 5.2 The scopes read and the access review report the flag beside the provenance.

## 6. Tests

- [x] 6.1 Unit tests for the slot resolution, the empty slot, the occupant change and the relationship period. (Slot: `tests/Unit/Service/Rbac/SlotGrantResolutionTest.php`, `tests/Unit/Service/Rbac/PartyRoleSlotResolverTest.php`, `tests/Unit/Listener/SlotOccupantAuditListenerTest.php`. Done 5 Dec, relationship period with a clock fixture: `tests/Unit/Service/Rbac/RelationshipGrantResolutionTest.php`, `tests/Unit/Service/Rbac/RelationshipGrantDeclarationTest.php`.)
- [x] 6.2 Unit tests for `assign` granted alone and for the reassignment refusal without it. (tests/Unit/Service/Rbac/ObjectOwnershipAssignVerbTest.php)
- [x] 6.3 Unit tests with a clock fixture for the break-glass expiry and the extension limit. (`tests/Unit/Service/Rbac/BreakGlassPolicyTest.php`, `BreakGlassServiceTest.php`, `BreakGlassResolutionTest.php`, `BreakGlassDeclarationTest.php`, `tests/Unit/Controller/BreakGlassControllerTest.php`)
- [x] 6.4 Unit tests for the not-inheritable grant against the ancestor resolution.
- [x] 6.5 An e2e over break glass taken with a reason, used, and expired. (5 Dec 2026: `tests/e2e/ci/break-glass.spec.ts`, live on Nextcloud 34 + PostgreSQL 16, 4 passed: refused before; a take without a reason 400 and grants nothing; a take with a reason 201 opens the record for reading only, with `break_glass.taken` (with the reason) and `break_glass.used` on the audit trail; closed again after the one-minute period. The e2e found that the single read never asked the permission handler, so a holding take opened nothing through `GET /api/objects/{register}/{schema}/{id}`; fixed in `ObjectsController::foundForShow()` (a scoped miss on a schema that declares break glass re-reads the row inside the caller's organisations and returns it only when the handler grants `read`; `ObjectsControllerBreakGlassReadTest`, 2 of 3 red on main).)
- [x] 6.6 Deduplication check (ADR-012) recorded in the PR body.
