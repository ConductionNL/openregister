# Lane ci-codeql-apps (Ruben, 16 Dec 2026, ADR-145): CodeQL only towards releases, in every app

Read accounts/WORKER.md first (one PR per repo, non-draft when ready, feature/ci-codeql to main).
ADR-145 (.github#1086) moved CodeQL off pull requests into main in the shared workflows, but every app still has its own .github/workflows/codeql.yml that runs on pull_request into main and on push to main (seen on decidiq and openregister, 17 Dec 00:50Z). In each of the 20 fleet apps (and nextcloud-vue: there the release lines are main and beta):
- codeql.yml triggers: pull_request into beta and stable* only (types opened, synchronize, reopened, ready_for_review; skip drafts), push to beta and stable* only, keep the weekly schedule (it is the main branch's security net) and workflow_dispatch.
- If 'CodeQL' or 'Analyze (...)' is a REQUIRED status check in the app's main ruleset, do not remove the trigger: keep pull_request into main but make the analyze job report skipped on PRs into main (job-level if on github.base_ref), so the ruleset is satisfied.
Read back every file; YAML must parse. Touch accounts/done/ci-codeql-apps when the PRs are open.
