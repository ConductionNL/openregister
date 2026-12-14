# Lane modularity-cycle-core-processes (openregister)

Repo ConductionNL/openregister, base `main`. One small PR, then end.

Goal: main is back to 0 references against the functional-area order, and the modularity ratchet passes on main.

Measured on main 84229a63a28 (14 Dec 2026):
- `python3 tools/sig/modularity_check.py` -> `2 references against the order`, violation degree 0.0039.
- `python3 tools/sig/analyse_dependencies.py --out /tmp/dep` -> report.md "Area pairs that reference each other in both directions": Core / Processes, 2 references Core -> Processes, most referenced `Kernel/Contracts/Processes/LookupReadInterface.php`.
- `python3 tools/sig/modularity_check.py --check` fails on main: `newly exposed to another area: lib/Exception/ObjectStateMarker.php`.

Do:
1. Find the two Core -> Processes references. A contract under lib/Kernel/Contracts belongs to the Kernel area: if the component map (scripts/component-map.csv, sigrid.components.yaml, sigrid.yaml; ComponentDefinitionTest keeps them in sync) files Kernel/Contracts/Processes under Processes, fix the mapping. Otherwise move the contract into Kernel or invert the reference through a Kernel contract, the way ADR-014 describes.
2. Make lib/Exception/ObjectStateMarker.php not newly exposed (move it to the area that uses it, or to Kernel if it is shared), or re-record the baseline only if the exposure is deliberate and say why in the PR.
3. Verify: modularity_check.py shows 0 references against the order and `--check` passes; analyse_dependencies.py lists no Core / Processes pair; run tests/Unit/Architecture/ComponentDependencyRulesTest.php, ComponentDefinitionTest and the unit tests of every class you touched.
4. Open the PR from branch `cloud/mod-X90-core-processes-cycle` on base main, so the modularity lander lands it. Commit trailer `Assisted-by: ClaudeCode:claude-opus-5-5`; no Co-Authored-By, no Signed-off-by. Never write the scanner vendor's name or its platform name in branch names, commits, PR titles or bodies.
5. Append to COORDINATOR-QUEUE.md on sig-pipeline/state: `- <utc> modularity-cycle-core-processes PR <n>: <refs before -> after> [skip ci]`, then create accounts/done/modularity-cycle-core-processes.

Why: the reply to the external reviewers (sent this week) says this cycle goes away this week.
