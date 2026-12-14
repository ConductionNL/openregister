# Lane modularity-cycle-core-search (openregister)

Repo ConductionNL/openregister, base `main`. One small PR, then end.

Measured on main 2aedb5954ed (14 Dec 2026, 09:41Z): `python3 tools/sig/modularity_check.py` -> 2 references against the order, violation degree 0.0032; `--check` fails with "3 entries of exposed_files gone: lower the baseline". `python3 tools/sig/analyse_dependencies.py --out /tmp/dep` lists two-way area pairs:
- Core / Search, 2 refs Core -> Search, targets lib/Kernel/Contracts/Search/AggregationCacheInterface.php and lib/Kernel/Contracts/Search/TimeseriesRequestValidatorInterface.php
- Compliance / Core, 1 ref Core -> Compliance, target lib/Service/Archival/RecordCategoryWrite.php (also "1 file not matched by the functional definition")

The same thing happened with Kernel/Contracts/Processes this morning (fixed in #15864: the contract moved so the component map files it under Kernel). Do the same here: contracts under lib/Kernel/Contracts belong to Kernel in scripts/component-map.csv / sigrid.components.yaml / sigrid.yaml (ComponentDefinitionTest keeps them in sync); place RecordCategoryWrite in the functional definition, or invert that reference through a Kernel contract (ADR-014). Then lower the exposed_files baseline the --check asks for.

Verify: modularity_check.py shows 0 references against the order and --check passes; analyse_dependencies.py lists no two-way pair; run ComponentDependencyRulesTest, ComponentDefinitionTest and the unit tests of the classes you touched. Consider also a test that fails when a file under lib/Kernel/Contracts/<Area>/ is mapped to <Area>, so this stops recurring.

Open the PR from branch `cloud/mod-X91-core-search-cycle` on base main so the modularity lander lands it. Trailer `Assisted-by: ClaudeCode:claude-opus-5-5`; no Co-Authored-By, no Signed-off-by. Never write the scanner vendor's or its platform's name in branch names, commits, PR titles or bodies. Append `- <utc> modularity-cycle-core-search PR <n>: <refs before -> after> [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state, then create accounts/done/modularity-cycle-core-search.

Why: the reply to the external reviewers (sent 14 Dec) says this cycle goes away this week.
