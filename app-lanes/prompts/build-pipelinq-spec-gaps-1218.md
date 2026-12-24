# Lane build-pipelinq-spec-gaps-1218: close the app gaps cov-pw-pipelinq found against pipelinq's specs

Repository: ConductionNL/pipelinq, base `main`, branch `feature/fix-spec-gaps-1218`. One PR per run (push onto the same branch on later runs). Write `Refs #n` for issues others opened, never `Closes`.

Coordinator decision (delegated by Ruben, 18 Dec 2026 18:1xZ): pipelinq's specs in `openspec/specs/` are canon; where cov-pw-pipelinq found the app falls short of a scenario, the app is fixed, the spec stays. Source list: `app-lanes/log/cov-pw-pipelinq.md` on this state branch (the 'product gap vs spec' / 'scenario NOT matching the app' entries). Known now:
- client-management: deleting a client with linked contact persons, open requests or open leads warns and names them (not the generic 'permanently delete X?'); 'Export as vCard' action on a client (pipelinq already imports vCard); summary strip adds won leads, open-lead count and client-since.
- products: the lead's product picker lists only active products; the lead's line table has a grand-total row; export file name and columns as the spec says.
- product categories: parent/child hierarchy, and removing a category with products or children warns and names them.

Work in that order (client-management first); each item is one commit with unit tests (PHPUnit or Vitest) and en+nl strings in `l10n/source/` then `npm run l10n:build`. Where cov-pw-pipelinq left a `test.fixme` for an item, turn it into a passing test in the same commit. Read the pipelinq ADRs in `openspec/architecture/` and `~/adr/INDEX.md` first; procedures are configuration (register / manifest), not new services, where the register can express it.

Draft PR while items remain; non-draft and a `READY pipelinq#<n> build-pipelinq-spec-gaps-1218 <one line>` queue line when every item is done and lint, psalm and touched tests pass. Log each run in `app-lanes/log/build-pipelinq-spec-gaps-1218.md` (what is done, what is next). When every item above is merged, say finished.
