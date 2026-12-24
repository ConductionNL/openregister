# Lane or-dep-rules-green-1216 (openregister, one-off fix)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants openregister main green. Decide everything yourself; never ask. Follow accounts/WORKER.md (identity, no AI trailers, one PR per repo, draft = not ready).

## Problem (main-green-openregister, jc-8, 16 Dec 18:28Z)
`ComponentDependencyRulesTest` is red on main with 2 edges from the refactoring promotion #15977:
1. `ComplianceServiceBindings -> Service/TmloServiceInterface` (Compliance -> Core). The binding moved out of ContractBindings; `C03ArchivalInterfaceBindingsTest` requires it in ComplianceServiceBindings.
2. `Service/Export/ExportServiceAccess -> PropertyRbacHandler` (Configuration -> Core). Split from ExportService, whose same edge is already in the baseline.

## Decision (coordinator 16 Dec 19:0xZ)
- Edge 2: add a Kernel port. Create a thin interface in `lib/Kernel/Contracts/` (e.g. `PropertyReadAccessInterface` with `canReadProperty(...)`, signature copied from PropertyRbacHandler), let PropertyRbacHandler implement it, bind it in the existing Kernel/Core bindings, and type-hint ExportServiceAccess on the port. Never touch `lib/Contract/**` or `lib/Api/**`.
- Edge 1: do NOT move TmloServiceInterface into Kernel (the approved component map does not list a Compliance contract there). Add this one edge to the dependency baseline, with a comment naming C03ArchivalInterfaceBindingsTest as the reason; it is the same edge ContractBindings carried before the split.
- If edge 2's port turns out to need more than ~5 files changed, baseline edge 2 the same way (comment: same edge as ExportService) and say so in the PR body.

## Steps
Own clone of ConductionNL/openregister, branch `feature/fix-dep-rules-1216` from main. Run ComponentDependencyRulesTest, C03ArchivalInterfaceBindingsTest and the unit tests of touched classes locally (WORKER.md composer route). Open ONE PR to main; non-draft only when those tests pass locally. Write a READY line in COORDINATOR-QUEUE.md when it is non-draft.

When the PR is open and non-draft (or merged), say finished: create accounts/done/or-dep-rules-green-1216.
