# Lane fix-larpinq-spec-gaps-1220: larpinq setting-management, notifications and pdf-export gaps (coordinator DECIDED 20 Dec 04:5xZ)

Repository: ConductionNL/larpinq, base `main`, ONE PR from `feature/fix-larpinq-spec-gaps-<worker>-20261220` (one commit per item). Follow accounts/WORKER.md (git identity, no AI trailers, no [skip ci], one PR per repo per run, draft while unfinished, READY line when done). Background and the local stack recipe: accounts/app-state/larpinq.md (FINDINGS line under cx-6 20 Dec, STACK line). Read openspec/specs/setting-management, notifications and pdf-export first, and the ADRs (~/adr/INDEX.md plus larpinq's own).

Items, in this order:
1. **Delete of a populated world is blocked** (setting-management delete-blocked-while-populated). A DELETE of a world that still has characters (or other rows whose `setting` points at it) answers 409 with how many rows block it; the UI shows that reason and offers no delete. Prefer OpenRegister's own referential guard (onDelete restrict on the schema's setting relation) over app code; if OR has no such dialect, a pre-delete lifecycle guard. PHPUnit or Newman test for the 409, Playwright for the UI.
2. **Stranded references** (stranded-setting-reference). After item 1 no new strandings can arise. Add a repair step that sets `setting` to empty on rows whose world no longer exists, so they show as shared under every lens again (no row is deleted; log how many were repaired). Test it.
3. **notifications character-approved**: the spec is canon. Recipients are the manage-ACL holders plus the gamemasters group, not only the owner. Extend the rule; test the recipient list.
4. **pdf-export**: run-sheet and character-sheet templates get a category, so 'no-run-sheet-templates-available' and 'run-sheet-templates-do-not-pollute-the-character-sheet-picker' hold. Test both.
5. **admin-settings spec drift** (default-configuration / configkeys-alignment): revise the spec text to the current CONFIG_KEYS model ({type}_register/_schema/_source); code stands. Validate with `npx --yes @fission-ai/openspec@latest validate --strict`.

Verification before READY: phpcs + PHPUnit for touched units, `npm run lint`, vitest, and the touched Playwright specs on a local stack (app-state STACK line). Name the ADRs in the PR body. Do not use `Fixes`/`Closes` for issues someone else opened.

The lane is finished when the PR is open and READY (or merged): create accounts/done/fix-larpinq-spec-gaps-1220. Items that do not fit go into accounts/app-state/larpinq.md with where you stopped; the next run continues on the same branch.
