# Tasks: lifecycle-guards-see-the-stored-object

- [x] 1.1 `LifecycleGuardContext` and `LifecycleTransitionGuardInterface`; `LifecycleValidationListener::runGuard()` calls `checkTransition()` for a guard that implements it.
- [x] 1.2 `LifecycleInitialStateListener` refuses a create whose lifecycle value is not the resolved initial state, fails closed on an unresolvable initial, and lets `SystemOperationContext` through.
- [x] 1.3 Tests: a guard receiving the stored object, a payload that cannot fool it, a payload guard unchanged; a create in a later state, in the initial state, as the system, through the `property` alias, against a dynamic initial and an unresolvable one.
- [x] 1.4 `createStates`: listener, annotation validator, round-trip test through save, export and update.
- [x] 1.5 `historic=true` on the register import: admin-only, rows keep their state through `KeepLifecycleStatesScope` (no elevation, ADR-099).
- [x] 1.6 The create-that-becomes-an-update order (design D-3b), after #5404. Landed as change `create-over-taken-identifier-runs-update-path` (archived 2026-11-12): `MagicMapper::insertObjectIn()` holds the creating refusal until the write knows it is a create; `MagicMapperRefusedCreateComposedTest` covers it.
- [x] 2.1 App lanes move the guards in design D-4 to `checkTransition()` and read ownership from `$context->stored`.
  - buildiq#2092: ApplicationVersionOwnerGuard (application, scope, owner).
  - humaniq#1432: NoSelfApprovalGuard, ChangeApproverRoleGuard, HandoffReleaseGuard, RightToWorkGuard, LeaveBuySellApprovalGuard, PayrollRunApprovedGuard; LeaveApprovalStepGuard's owner fields now from the stored request. HrReopenGuard (humaniq#787) already reads the stored claim.
  - learniq#3122: the twelve learner and four-eyes guards in D-4. CohortMembershipGuard stays on the payload: it checks a cohort has learners before activate, and adding them in that write is legitimate.
  - shillinq: PurchaseOrderApprovalGuard no longer exists; purchase order approvals are tasks and `approvalChain` is locked by PurchaseOrderDecisionLockListener. Nothing to move.
  - Each app has unit tests where a payload renaming the owner is refused through `checkTransition()`.
