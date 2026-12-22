# Lane iafc-readonly-schema-guard: an import must never silently turn the read-only guard off (22 Dec 2026, priority 0, SECURITY)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. integriq (and openregister, if the fix belongs in the import or the property-drop path); PRs to main.

## Found on the local :8080 before the first e-Boekhouden import
- integriq main has the read-only guard (#5018). Its source properties `readOnly` and `readOnlyAllow` are declared in `lib/Settings/register.d/source-read-only-guard.json`, which is loaded only on an app upgrade or a repair.
- An instance whose stored source schema predates that (here schema 1057, v1.19.1) does not declare them, so OpenRegister would DROP `readOnly` from an imported source as an undeclared property (the known silent drop).
- `ReadOnlySource` then sees `readOnly` absent and treats the source as writable. An import of `configurations/eboekhouden-shillinq` would have produced a WRITE-CAPABLE source for Conduction's live administration. The coordinator caught it before the import.

## Fix (fail closed, everywhere)
1. **The configuration import and its preview refuse** a source document that sets `readOnly` (or `readOnlyAllow`) when the stored source schema cannot hold those properties. The message says which schema version is needed and how to get it (app upgrade). Test it.
2. **`ReadOnlySource` / CallService:** when the source's own stored document has no `readOnly` but the source's configuration (or a package marker) says it was imported as read-only, refuse every non-GET. Or better: make the guard not depend on a schema that may lag. For example, keep the switch in a part of the source that is always stored (the `configuration` object, which is free-form), and read it from both places. Choose the most robust option, spec it, and test it with a stored schema that lacks the properties.
3. **Schema readiness:** make the integriq schema that declares `readOnly`/`readOnlyAllow` arrive without depending on a version bump (for example a register.d import that also runs when the register's own version is behind, or a startup check that logs an error when the declared properties are missing).
4. Also: `occ` has no command to (re)import integriq's register.d. Consider adding `occ integriq:register:import` (idempotent) for operators.

When the PR(s) are open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-readonly-schema-guard`, say finished.
