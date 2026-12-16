# Lane ci-ncvue (Ruben, 16 Dec 2026): nextcloud-vue follows the fleet's CI rules

Read accounts/WORKER.md first. nextcloud-vue develops on `development` (the only repo that still does); one PR from feature/ci-ncvue to development, non-draft when ready.
In ConductionNL/nextcloud-vue/.github/workflows:
1. code-quality.yml: push only on main, beta, development (drop feature/**, bugfix/**, hotfix/**, feat/vue-3 unless that branch is still live: check `git ls-remote`); pull_request types [opened, synchronize, reopened, ready_for_review] with jobs skipped on drafts (`if: github.event_name != 'pull_request' || github.event.pull_request.draft == false`).
2. documentation.yml: on pull_request only when docs/**, src/** (component docs), styleguide config or package*.json changed (paths), and never on drafts; pushes to main/beta stay.
3. branch-protection.yml: skip on drafts, add ready_for_review.
4. If code-quality runs a test matrix (Node versions etc.), run one cell on PRs into development and the full matrix on pushes to main and beta (release lines), as ADR-142 does for the apps.
Read back every changed file; YAML must parse. Touch accounts/done/ci-ncvue when the PR is open.
