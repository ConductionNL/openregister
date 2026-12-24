> **STOPPED 24 Dec 2026: built locally by the coordinator (apps-extra-11) on Ruben's order ("This is blocking so lets build and fix it locally"). Do not lease.**

# Lane iafc-slim-flow-items: a sync flow reads its settings once instead of copying them into every item (24 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. Repos: integriq (packages, branch `fix/slim-flow-items` from `main`) and openregister only if an engine capability is missing (branch `feature/flow-run-constants` from `main`). Small PRs.

## Why
On cloud.conduction.nl (PHP memory_limit 512M for web AND cli; Ruben decided NOT to raise it) the Jira backfill cannot run: the `jira-issues-poll` dry run over 446 issues died with "Allowed memory size of 536870912 bytes exhausted (tried to allocate 18886656 bytes) at doctrine/dbal/src/Types/JsonType.php#46", request at 458 MB. Every item the poll fans out carries `{settings, jiraStatuses, issue, polledNow}`: the whole `jira-tempo-settings` mapping (user map of 129 accounts, case type profiles, status tables, CRM config) and the Jira status list are copied into each of the 446 items (~119 KB per item), and the run holds those items in several step traces and sub-flow seeds at once. The backfill must fit in 512 MB with room to spare, for 445 issues today and growing.

## What to build
- **Constants live once per run, not per item.** Settings and lookup tables a flow computes once (the `settings` mapping, `jiraStatuses`, categories) go into the run context (or a run-scoped store the engine already has: check `FlowToken` / `context` / `flow-state` first) and each item carries only its own data (`issue`, `polledNow`). Steps and mappings read settings from the context. Sub-flows (`jira-issue-upsert`, `jira-issue-relations`, `jira-issue-children`, `tempo-worklog-upsert`, `tempo-leave`, `crm-issue-upsert`, the GitHub ones) receive the context, not a copy per item. If OpenRegister cannot pass run context into a waited sub-flow or let a mapping read it, add that generic capability in openregister first (spec + tests), then use it.
- Do the same review for every flow in `configurations/atlassian-jira-tempo/` and `configurations/github-issues/`.
- **Prove it:** a test (or a measured local run on a synthetic fixture of 500 issues with a settings blob of the real size, no real data) shows peak memory of the poll's dry run and real run, before and after. Target: under 256 MB for 500 issues. Put the numbers in the PR body.
- The outcomes must not change: the synthetic parity fixture (WP7 7.1) gives the same created/updated/unchanged counts before and after.

## Do NOT
Do not raise memory limits as the fix. No real Jira/Tempo data. Do not merge or release; the coordinator (local session apps-extra-11) merges and cuts the integriq beta.

## Finished
PR(s) open, verification as COMMON says, memory numbers in the PR body. Append links to `iafc/RESULTS.md`, create `accounts/done/iafc-slim-flow-items`, say finished.
