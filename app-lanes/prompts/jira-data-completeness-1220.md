# Lane jira-data-completeness-1220: what Jira holds, what we carry, what we lose, and how to port it natively

Ruben, 20 Dec 2026: before Jira is dropped, prove we have ALL of its data and carry it in native form. Example: labels were flattened to JSON text on dossiq cases, although Jira, Nextcloud/dossiq and GitHub all support tags or labels. Sub-tasks and task lists exist natively in Jira (sub-tasks), Nextcloud (Tasks/VTODO, dossiq tasks) and GitHub (sub-issues, task lists).

Repositories: ConductionNL/jira-migration (PRIVATE: dump `raw/`, docs `03-deep-inventory.md`, `06-additional-data-audit.md`, `10-data-holes-review.md`, `10b-crm-mapping.md`, `10c-strippenkaart-mapping.md`, reports), integriq (the live sync, lane integriq-jira-tempo-sync-1220), dossiq, humaniq, pipelinq, shillinq, planninq.

## Do
1. **Inventory** from `raw/fields.json`, issue samples, project configs, boards, filters, dashboards, sprints, changelogs, attachments metadata and the Tempo files. List every Jira and Tempo entity and field in use, with a count of how much data each carries. At least: summary, description (ADF rich text), status and workflow, resolution, priority, issue type, labels, components, fix and affects versions, epics/parent, sub-tasks, issue links (types), watchers, voters, assignee, reporter, creator, created/updated/due/resolved dates, original and remaining estimate, time spent, story points, sprints, boards, rank, custom fields (each one), comments (with ADF, mentions, edits), attachments, changelog/history, worklogs (with Tempo attributes, accounts, customers), Tempo plans, teams, holidays, filters and dashboards.
2. **Gap matrix** `11-fidelity-matrix.md` (private repo). For each item: count, target (dossiq case field or tag, Nextcloud system tag, dossiq or Nextcloud task, case relation, Nextcloud file in the case folder, audit trail entry, humaniq entry, pipelinq object, GitHub label or sub-issue on publish), current state (native / flattened / dropped / not needed, with the reason), and the port plan.
   - Labels → native tags (dossiq/OpenRegister tags or Nextcloud system tags, whichever dossiq uses), and GitHub labels on publish.
   - Sub-tasks → native tasks linked to the parent case, and GitHub sub-issues or a task list on publish.
   - Links → case relations.
   - Attachments → files in the case's Nextcloud folder, never on GitHub.
   - Changelog → audit trail entries with the original timestamp and author.
   - Rich text → Markdown/HTML that dossiq renders.
3. **Fix the losses** where the target app supports the native form: mapping changes in integriq's jira-tempo-sync (coordinate through its app-state file; do not fork its PRs) and, where needed, a small generic feature in the target app (opsx change, board first if it is a screen).
4. **Report** for Ruben, kept short: what is carried 1:1, what is carried lossy and why that is acceptable, and what is deliberately not carried (e.g. Jira dashboards). That is the go/no-go list for dropping Jira.

Finished when the matrix is committed, every "dropped" or "flattened" item has either a merged fix or an accepted reason, and the report is in FOR-RUBEN under `## jira-data-completeness-1220`. Then create accounts/done/jira-data-completeness-1220. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No trailers. Kill processes by PID only. Client data stays in the private repo. Public repos get generic code and synthetic fixtures only.
