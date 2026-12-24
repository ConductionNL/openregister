# Lane hub-jira-worklogs-humaniq-1219: one-off Tempo history → humaniq hours

Goal (Ruben 19 Dec 2026): Conduction's hours move from Tempo to humaniq **once**, with no ongoing sync. After the cutover people log hours in humaniq, and dossiq shows them through humaniq's hours leaf (dossiq spec `case-hours-via-humaniq-leaf`).

Repository: **ConductionNL/jira-migration** (PRIVATE), base `main`. `importer/pipelines/worklogs.py` was written for pipelinq `timeEntry` (38,334 entries, 92,021.7 h, validated locally in Aug). `leave.py` already targets hrmq, now humaniq. The dump has 39,390 worklogs (100,285.4 h), all resolving to a stored issue, plus `raw/tempo-accounts.json`, `tempo-customers.json` and `tempo-team-members.json`.

## Do
1. Read humaniq's time-entry schema (`lib/Settings/*.json` / register.d, `TimeEntryController`, spec `hours-leaf`) and how a time entry points at a dossiq case.
2. Retarget `worklogs.py` (and `leave.py` if the app id or schema moved) to humaniq:
   - user by email to a Nextcloud user id, with unmapped users reported;
   - the Jira issue to the dossiq Issue case whose `externeSleutel` = the Jira key (dossiq package `conduction-issues`), with a missing case reported and the entry still imported with the key kept;
   - the Tempo account and customer to whatever humaniq and dossiq use for client or project (planninq owns the project entity);
   - the WBSO attribute kept as data (WBSO is parked, so leave its provenance fields blank).
3. Keep the B2 rule: `environments.json` `issueSet`, with `assert_project_allowed()` on every pipeline.
4. Prove it:
   - `--dry-run` over the full dump, with total hours equal to the Tempo sum, per user and per month;
   - then a real LOAD into a local stack with humaniq, dossiq and openregister on main, with a read-back of the totals.
   - Write the result to `reports/humaniq-hours-load.md`. It must contain totals only, no names.
5. Make it work with the incremental dump from lane hub-jira-scrub-github-writer-1219 (`--since`), so that the final cutover is: refresh dump, then dry run, then load.

Finished when the retargeted pipeline is merged and the local load matches Tempo totals to 0.1 h. Write the cutover commands in FOR-RUBEN and create accounts/done/hub-jira-worklogs-humaniq-1219.

## Rules (apply to every hub-migration lane)
- Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. App repos: base `main`, branch `feature/<lane>`, small PRs, `Refs #n` never `Closes`. Commits as Ruben van der Linde; no Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.
- Never read, print, log or commit credential files or token values (`~/.jira-migration.env`, `.npmrc`, `*.env`, keychains). You get no real Passwork, Jira, Tempo, GitHub-App or e-Boekhouden credentials: build against fixtures and dry runs. A real run is Ruben's, from the laptop, after he approves your dry-run report.
- Client data never leaves private repos. Public app repos get generic code and generic config only: no client names, people, amounts or issue text from the Jira dump, not even in tests, fixtures, PR bodies or COORDINATOR-QUEUE.md.
- Code is generic and named by what it does (an issue-tracker sync, an accounting source), never by a customer or procedure. Spec first (opsx change in the owning repo), then build. A new screen needs a drawn board on identity.conduction.nl/screens first; if none exists, draw it before building the screen.
- Verify per CLAUDE.md: diff check while building, the full suite once before pushing. Do not fix inherited findings.
- You may take several runs. Push what you reach, and log where you stopped in `accounts/app-state/<lane>.md`. Hand back each PR as `READY <repo>#<pr> <lane> <one line>` in COORDINATOR-QUEUE.md. Put anything that needs Ruben in accounts/FOR-RUBEN.md under `## <lane>`.
