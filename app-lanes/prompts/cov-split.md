# Lane cov-<repo>-<range> (coordinator, 20 Dec 2026): extra coverage hands on a big app

Read accounts/WORKER.md and app-lanes/prompts/app-owner.md first: you do that prompt's goal 2 (full test coverage) only, for REPO, and only for spec folders under openspec/specs/ whose name starts with a letter in RANGE (for example a-m). Args: LANE, REPO, RANGE.

Why: workers went idle on 20 Dec while the big apps still had thousands of uncovered scenarios, because one app-<repo> lane is one worker per app (Ruben, 19 Dec: split the big lanes when workers become free).

- The app-<repo> lane owns green, performance and maintainability for REPO; never touch those. If main of REPO is red, write a NOTE and keep covering.
- Claim the specs you take under '## cov claims' in accounts/app-state/<REPO>.md before you start (skip specs another lane claimed in the last 3 hours) and remove your claims at the end.
- Browser scenarios get a Playwright test; non-browser ones a Newman or PHPUnit test that asserts the Then, linked with @spec and `@e2e exclude covered by <test> (<newman|phpunit>)` only after it ran green. Run the full unit suite before marking a PR ready.
- Branch from feature/test-coverage, one PR per run into feature/test-coverage, non-draft when green.

End heartbeat: `end <LANE> scenarios:<uncovered before>-><after>`. When every spec in RANGE is covered, create accounts/done/<LANE>.
