# Lane promo-format-<app> (18 Dec 2026): unblock a test-coverage promotion held on formatting

Args: REPO and PR. Wherever this text says thematiq or #3480, read REPO and PR.

Read accounts/WORKER.md first. The promotion PR ConductionNL/thematiq#3480 (feature/test-coverage -> main) has been held since 17 Dec ~14:45Z on one check: 'Frontend Check (format)'. Find the files the check names (`gh pr checks 3480 -R ConductionNL/thematiq`, then the job log), check out feature/test-coverage, merge origin/main into it (no rebase, no force), run the repo's formatter on exactly those files (`npx prettier --write <files>` or the repo's format script), confirm `npm run lint` and the format check pass locally (if the promotion also names Vue Quality (eslint) or lint-check, fix those errors too), commit `style(thematiq): format the files the promotion's format check names` and push to feature/test-coverage. Do not open a new PR. Touch accounts/done/$LANE when pushed.
