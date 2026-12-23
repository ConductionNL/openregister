# Lane iafc-or-main-green: openregister main fails ComponentDependencyRulesTest after WP15 (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. openregister, branch from `main`; one small PR to main.

## The red
`tests/Unit/Architecture/ComponentDependencyRulesTest::testNoComponentEdgeBeyondTheBaseline` fails on main (since #16636, WP15):
`lib/Repair/PinPerArrivalMerges.php -> lib/Db/FlowMapperInterface.php (Remainder -> Processes)`. ADR-013 Rule 1: reference the other component through a contract in `lib/Kernel/Contracts`, and never add the edge to the baseline.

## Fix
- The repair step pages EVERY stored flow (all organisations, no session) and rewrites a flow's `nodes`. `Kernel\Contracts\Processes\FlowDefinitionsInterface` is scoped to the caller's organisation, so it doesn't fit as it is.
- Add a narrow Kernel contract for maintenance across stored flows, for example `FlowGraphMaintenanceInterface`: page the stored flows (uuid, nodes, edges) and replace one flow's nodes. Implement it in Processes, bind it, and let `PinPerArrivalMerges` use only that contract.
- Keep the repair step's behaviour and its tests. Add a test for the binding.
- Also fix the 7 Flow tests on main that still use `@dataProvider` instead of attributes (`DataProvidersAreAttributesTest`, reported in RESULTS.md).
- Verify: `tests/Unit/Architecture` and `tests/Unit/Repair` to the end, plus the static stages.

When the PR is open and green, append to `app-lanes/prompts/iafc/RESULTS.md`, create `accounts/done/iafc-or-main-green`, and say finished.
