# Lane iafc-wp14-sync-nodes: finish openregister PR #16592 (join, collect, entity-read, anti-join refuseEmptyRight), 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it.

PR #16592, branch `feature/wp14-flow-sync-nodes`, head `2364bc41cbb` (main merged after #16587).

## State
- lint, migration-version, phpcs and phpstan: 0.
- phpmd: inherited only. The one finding in a touched file is FlowEngine TooManyMethods; the branch adds no method there.
- **check:modularity: a NEW red from this branch.** `unit_ratchet.py --check` fails, though it passes on main. The units over the bounds are in:
  - `lib/Service/Flow/Nodes/AntiJoinNode.php`, `CollectNode.php`, `EntityReadNode.php` and `JoinNode.php`;
  - `lib/Service/Flow/FlowEntityReaders.php`, `FlowEntityReadRequest.php` and `FlowInclusiveJoin.php`;
  - interfacing in `lib/Listener/FlowNodes/ItemListFlowNodes.php` and `ObjectLookupFlowNodes.php`.
- psalm was killed and gave no verdict.
- The Flow phpunit run was stopped at 3,451 of 4,293 tests, with 1 error seen.

## What remains
1. Merge origin/main.
2. Split the oversized units, or cut their parameters, to the bounds. Don't rewrite the baseline to get past it.
3. Run psalm, phpmd and check:modularity.
4. Run `phpunit --no-coverage` to the end on:
   - `tests/Unit/Service/Flow`;
   - `tests/Unit/Listener/FlowNodes` and `tests/Unit/Listener/Flow*Test.php`;
   - `tests/Unit/Service/ProcessesServiceBindingsTest.php`;
   - `tests/Unit/Architecture`;
   - `tests/Unit/Exception/FlowAndFileRefusalsTest.php`.
   Find the one error, and fix it if it is the branch's own.
5. Update the PR body with the results and the inherited reds. Push.

**Note:** lane iafc-wp15-tokens builds on this branch. Push your fixes early, so it can merge them.

**Trap:** unit_ratchet reads 0 files without a git index, so an export gives a false pass.
