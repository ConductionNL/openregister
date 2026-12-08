# Tasks: a-completion-outcome-is-one-the-task-offers

- [x] 1.1 `TaskService::finish()` refuses an outcome outside a task's non-empty offered outcomes on `complete`, before any write; no offered outcomes and `resolve` are unchanged. **Acceptance:** unit tests for an offered outcome, an unoffered one (refused, task unchanged), a task without outcomes, and `resolve`.
