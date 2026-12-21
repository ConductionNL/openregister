# Lane jira-cutover-runbook-1221 (Ruben, 21 Dec 2026: plan the production cutover this week)

Read accounts/WORKER.md first. Repo: ConductionNL/jira-migration (plus openregister#16470 and jira-migration#4, whose merge the CRM load waits on).

Goal: one runbook Ruben runs himself, with an administrator account, against production: the Jira/Tempo worklogs load, the historical timesheet approval (jira-migration#5: sandbox approved 735 of 735, 38,369 entries / 92,021.71 h, second run approves nothing) and the real CRM load (`python3 -m importer --env <prod> crm`, dry run first, then --apply; historic import answers 403 without an administrator).

1. Get the prerequisites merged: jira-migration#4, #5 and openregister#16470 (READY lines when green; the laptop merges).
2. Write docs/cutover-runbook.md in jira-migration on a feature/cutover-runbook branch: order of steps, the exact commands with --env prod, the dry-run output to expect (numbers from the sandbox runs), what to check after each step, how to stop or roll back, and the SLA terms the CRM load needs filled in (list them as open fields for Ruben). No credentials in the file.
3. PR to main, non-draft when it reads well; write `- <UTC> jira-cutover-runbook-1221 (pool <worker>) READY jira-migration#<n> RUNBOOK` in COORDINATOR-QUEUE.md. Ruben runs it; the lane never runs anything against production.

End heartbeat: `end jira-cutover-runbook-1221 <state>`. Create accounts/done/jira-cutover-runbook-1221 when the runbook PR is merged.
