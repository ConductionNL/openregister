> **STOPPED 24 Dec 2026: built locally by the coordinator (apps-extra-11) on Ruben's order ("This is blocking so lets build and fix it locally"). Do not lease.**

# Lane iafc-package-fixes-from-cloud: fold the hand fixes made on cloud back into the packages (24 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. Repos: integriq (branch `fix/package-fixes-from-cloud` from `main`) and the PRIVATE repo ConductionNL/jira-migration (branch `fix/overlay-from-cloud`, its default branch). One small PR each.

## What the coordinator fixed by hand on cloud.conduction.nl (24 Dec), and what has to land in the packages
1. **`onError` inside `config` is read by nothing** (OpenRegister refuses to publish such a flow: "config.onError is read by nothing; the engine takes the policy from the EDGE, beside type"). The policy belongs on the node, beside `type`. Found in `configurations/atlassian-jira-tempo/flows/`: `strippenkaart-sync.json` (budget-read, cards-read, worklogs-read = stop), `jira-issue-children.json` (watchers-call = continue), `crm-poll.json` (lookups-read = stop). Move each up one level. Then grep EVERY flow in `configurations/**/flows/*.json` for the same mistake and fix it, and add a unit test that loads every shipped flow and fails on a `config.onError`.
2. **The Jira case type is not set by anything on a fresh instance.** The overlay leaves `caseType` / `caseTypes` to the old app config `jira_tempo_sync`, which a new instance does not have, so every case write failed: `Property 'caseType' should match format 'uuid' but '' does not`. The case type is dossiq's `conduction-issues` package (on request: `occ dossiq:package:install conduction-issues`; its Issue case type has the fixed uuid5 `0be24be1-2157-58fb-9e70-3757dbe32f61`). Fix: the overlay (`integriq-config/mappings/jira-tempo-settings.json`, built by `integriq-config/build.php`) carries `caseType` = that id; and integriq's `configurations/atlassian-jira-tempo/README.md` setup step says to install dossiq's `conduction-issues` package first and where the case type is set.
3. **The overlay's `synchronizations/jira-issues.json` was stale** against the package (missing the 22 Dec fix that quotes Jira project keys; `check.php` fails). Rebuild the overlay with `build.php` against current integriq main, run `check.php` (0 problems), commit.
4. **Sub-flows must be published before a dry run of the poll flow descends into them**: imported flows arrive as drafts; the poll's dry run then reports `performed: false` for the sub-flow step and 0 outcomes. Document it in the package README ("publish the manual-trigger sub-flows: jira-issue-upsert, jira-issue-relations, jira-issue-children, tempo-worklog-upsert, tempo-leave, crm-issue-upsert"), or better: make the import publish manual-trigger flows that only run when called. Pick the doc fix if the import change is not small.

## Do NOT
No real Jira or Tempo data in tests or fixtures. Do not merge; the coordinator (local session apps-extra-11) merges.

## Finished
Both PRs open, integriq `composer check:strict` once, inherited reds named. Append links to `iafc/RESULTS.md`, create `accounts/done/iafc-package-fixes-from-cloud`, say finished.
