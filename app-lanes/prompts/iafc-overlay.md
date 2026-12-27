# Lane iafc-overlay: bring the Conduction overlay (private ConductionNL/jira-migration #16) in line with the merged packages (22 Dec 2026)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. Repo: PRIVATE ConductionNL/jira-migration, PR #16 (branch `feature/integriq-config-overlay`, folder `integriq-config/`). Never copy anything from it into a public repo, a public branch, or RESULTS.md beyond PR numbers and counts.

Since #16 was written, the integriq packages (`configurations/atlassian-jira-tempo/`, `configurations/github-issues/`) changed on integriq main: #4995, #5001, #5014, #5023, plus the keep/unmapped change in iafc-iq-sync-fixes item 31. In particular:
- notes are synced notes (`dedupe: externalId`, `adopt`, external author, no "via Jira:" prefix);
- case-write passes `inputs {resultType}`;
- `settings.comments.enabled`, `backfillClosed`, and the GitHub read through `/search/issues`;
- runAs placeholders;
- the CRM SLA register is 'pipelinq'.
1. Merge the overlay with the current package shapes. The overlay only sets Conduction's values (orgs, projects, user maps, case types, runAs, repositories: ConductionNL/openregister for GitHub to start). It must not override what the packages now fix.
2. Validate the overlay files against the package schemas/tests the repo has, or add a small check.
3. Make the PR ready with a clear body. Do not merge: the coordinator merges.
When done, append to `iafc/RESULTS.md` (counts and PR number only), create `accounts/done/iafc-overlay`, say finished.
