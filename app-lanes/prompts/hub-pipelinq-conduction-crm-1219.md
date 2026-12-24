# Lane hub-pipelinq-conduction-crm-1219: Conduction's CRM out of Jira, into pipelinq

Goal (Ruben 19 Dec 2026): set up pipelinq on cloud.conduction.nl as Conduction's own CRM. Today the CRM is buried in Jira. Earlier decision (jira-migration `05-migration-plan.md`): BEHEER and ISO operational issues become pipelinq tickets.

## Do
1. **Map** (in ConductionNL/jira-migration, PRIVATE):
   - From `raw/projects*.json`, the issue types, components and fields, find which Jira projects or issue types are CRM: leads, offers/quotes, customers, contacts, sales follow-ups, support/beheer tickets.
   - Write `10b-crm-mapping.md` with the Jira source → pipelinq entity (lead, request, ticket, organisation, contact moment), status → pipeline stage, and field → property.
   - Contacts are Nextcloud addressbook entities, so do not invent a customer schema (pipelinq's ContactImportService and the contact person and organisation pattern).
   - pipelinq's timeEntry is out of scope. Hours go to humaniq (lane hub-jira-worklogs-humaniq-1219).
2. **Configure** (in ConductionNL/pipelinq, public):
   - If pipelinq lacks a mechanism for it, add an opsx change for an installable CRM package, generic like dossiq's `lib/Settings/packages/conduction-issues/`: sales pipeline stages, ticket categories, and an `externalKey` property for the Jira key.
   - Keep it generic. It must hold no Conduction client names.
3. **Import** (in jira-migration):
   - `importer/pipelines/crm.py`, following the existing pipeline pattern (`base.py`, dry run by default, `assert_project_allowed()`, a progress file).
   - Run it through the scrub stage of lane hub-jira-scrub-github-writer-1219 for secrets. Client data is fine here because pipelinq is private to Conduction.
   - Do a dry run over the dump, then a local load into a stack with pipelinq on main, and a read-back. Report counts only in `reports/pipelinq-crm-load.md`.

Finished when the mapping, the pipelinq package (merged into main) and `crm.py` (merged) exist and the local load reads back. Put the open mapping questions in FOR-RUBEN and create accounts/done/hub-pipelinq-conduction-crm-1219.

## Rules (apply to every hub-migration lane)
- Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. App repos: base `main`, branch `feature/<lane>`, small PRs, `Refs #n` never `Closes`. Commits as Ruben van der Linde; no Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.
- Never read, print, log or commit credential files or token values (`~/.jira-migration.env`, `.npmrc`, `*.env`, keychains). You get no real Passwork, Jira, Tempo, GitHub-App or e-Boekhouden credentials: build against fixtures and dry runs. A real run is Ruben's, from the laptop, after he approves your dry-run report.
- Client data never leaves private repos. Public app repos get generic code and generic config only: no client names, people, amounts or issue text from the Jira dump, not even in tests, fixtures, PR bodies or COORDINATOR-QUEUE.md.
- Code is generic and named by what it does (an issue-tracker sync, an accounting source), never by a customer or procedure. Spec first (opsx change in the owning repo), then build. A new screen needs a drawn board on identity.conduction.nl/screens first; if none exists, draw it before building the screen.
- Verify per CLAUDE.md: diff check while building, the full suite once before pushing. Do not fix inherited findings.
- You may take several runs. Push what you reach, and log where you stopped in `accounts/app-state/<lane>.md`. Hand back each PR as `READY <repo>#<pr> <lane> <one line>` in COORDINATOR-QUEUE.md. Put anything that needs Ruben in accounts/FOR-RUBEN.md under `## <lane>`.
