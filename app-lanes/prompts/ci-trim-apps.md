# Lane ci-trim-apps (Ruben, 16 Dec 2026): app workflows that run on everything for nothing

Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first (no AI trailers, no [skip ci]; one PR per app from feature/ci-trim to main, non-draft when ready).

Measured 16 Dec 14:00Z: 544 queued runs; per-app workflows that run regardless of what changed take a large share: Documentation 49 (docs site built on every PR), Scorecard 24 (supply-chain scan on every push to main), Spec Validation 20, Lint Check 19, l10n 18.

In each of the 20 fleet apps, in .github/workflows/ (keep every other trigger as it is; drafts already skip CI via draft-no-ci-apps, keep that `if:`):
1. Scorecard (scorecard.yml): only `schedule` (weekly, keep or add a weekly cron) and `workflow_dispatch`. Remove the push trigger.
2. Documentation (documentation.yml): pull_request only with `paths: [docs/**, website/**, docusaurus*, *.md, package*.json of the docs site]` (whatever this app's docs build reads); push to main only with the same paths; deploys on main stay.
3. l10n: pull_request/push only with `paths: [l10n/**, src/**, lib/**, templates/**, appinfo/**]` (the inputs of the l10n check).
4. Spec Validation: pull_request/push only with `paths: [openspec/**]`.
5. Lint Check: pull_request only with `paths: [src/**, *.js, *.ts, *.vue, package*.json, eslint/prettier/stylelint config]`.
Important: if any of these is a REQUIRED status check in the app's main ruleset, a paths filter leaves it pending forever. Check `gh api repos/ConductionNL/<app>/rulesets/<id>` (the 'ADR-122: main is the integration branch' ruleset): for a required one, do not use `paths:` on the trigger; instead keep the trigger and make the job exit early (job-level `if` on the output of a small changes step) so it reports success/skipped. Read back every changed file; YAML must parse (actionlint if available).
Touch accounts/done/ci-trim-apps when the 20 PRs are open.
