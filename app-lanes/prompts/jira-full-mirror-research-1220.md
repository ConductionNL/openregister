# Lane jira-full-mirror-research-1220: research how dossiq (and the hub) fully mirrors Conduction's Jira, and what else lives in Jira

Ruben, 20 Dec 2026: research how dossiq should correctly and fully mirror Jira, and what else Conduction has in Jira beyond issues (dashboards and so on), so nothing is lost when Jira is dropped after January. This is RESEARCH and DESIGN. You do not build here: you produce a decision-ready report and a list of proposed lanes. Fidelity of issue data itself (fields, labels → tags, sub-tasks → tasks, issue types, workflows) is lane jira-data-completeness-1220. Reference it, don't redo it.

## Material (all read-only snapshots, private repo ConductionNL/jira-migration)
- PR #11 `raw/jira-config/` (merge it, or read the branch `data/jira-config-20261220`): issue types, workflows (566 transitions with rules), workflow and issue-type schemes, fields (107 custom) with select options, plus `inventory/`:
  - 15 dashboards with 100 gadgets (type and config);
  - 167 filters with JQL, owner, sharing and favourites;
  - 27 boards;
  - 12 automation rules, full definitions, with secrets redacted;
  - 8 Advanced Roadmaps plans;
  - permission, notification and issue-security schemes, 248 screens, field configurations, priorities, resolutions, link types, project categories;
  - 47 groups, 136 users;
  - 3 admin webhooks (Miro, and one to `conduction.integrations.commonground.nu`; find out what that integration does and whether it must move);
  - installed apps: Miro, Statuspage, Jira Toolkit, Atlassian Home;
  - an Assets workspace with no visible schemas.
  - There are no JSM service desks.
- The dump `raw/` (issues, changelogs, sprints, boards, Tempo plans/teams/accounts/customers/holidays), and the docs `03-deep-inventory.md`, `06-additional-data-audit.md`, `07-planix-assessment.md`, `09-planniq-plan.md`, `10-data-holes-review.md`.
- The target apps' specs and capabilities: dossiq (case types, flows, views, dashboards), planninq (projects, boards, sprints, roadmaps; it owns the project entity), launchpad (dashboards and widgets), pipelinq, humaniq, shillinq, integriq (sources, syncs, webhooks), OpenRegister (flows, x-openregister-notifications, RBAC, saved views/searches), Nextcloud (groups, Deck, Tasks, Talk, Calendar).

## Answer, per Jira capability
For each one: what Conduction actually uses (with counts and how alive it is: last used, favourites, enabled), the target in the hub, the gap, and the recommendation (port as config, a small generic feature, or a deliberate drop).
- Dashboards and gadgets → launchpad / dossiq dashboards: map each gadget type to a widget, or note that it is missing.
- Filters/JQL → saved searches or views. Which JQL constructs dossiq/OpenRegister search can express, and which it cannot.
- Boards and sprints → planninq or dossiq kanban views. Roadmaps/Plans → planninq.
- Automation rules → OpenRegister flows / integriq / n8n. List each of the 12 rules, its trigger and actions, and its hub equivalent. The redacted Slack webhooks → Nextcloud Talk or notifications.
- Permission, notification and issue-security schemes → OpenRegister RBAC, case access, the notifications dialect, confidentiality. Groups and users → Nextcloud groups and users (map by e-mail; who is missing).
- Screens and field configurations → dossiq case-type forms.
- The integrations (Miro, Statuspage, the commonground.nu webhook) → what replaces each, or whether it is dropped.
- Anything else you find in the material.

## Output
1. `12-full-mirror-research.md` in jira-migration (private): the capability table above, plus an architecture recommendation for how dossiq and the hub mirror Jira during the January parallel run (integriq webhooks, Jira one-way, ids, which app owns what).
2. A public, generic docs contribution: extend the dossiq docs page "Jira to dossiq: what maps to what" (lane jira-data-completeness-1220 owns it; coordinate through its app-state file) with the non-issue capabilities (dashboards, filters, boards, automation, permissions). Use generic examples only.
3. In FOR-RUBEN under `## jira-full-mirror-research-1220`: a one-screen summary and a numbered list of proposed build lanes (name, app, one line each, priority). The coordinator queues them. You do not.

Finished when 1-3 are done. Then create accounts/done/jira-full-mirror-research-1220. Rules: accounts/WORKER.md. No trailers. Kill processes by PID only. Client data, names and secrets stay in the private repo. Never print a redacted value back.
