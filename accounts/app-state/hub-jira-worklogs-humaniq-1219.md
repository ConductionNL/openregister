# hub-jira-worklogs-humaniq-1219 (state)

## 2026-12-19 cx-3
- jira-migration#1 (DRAFT, branch feature/hub-jira-worklogs-humaniq-1219): worklogs pipeline retargeted from pipelinq timeEntry to humaniq Employee + TimeEntry; dossiq case link (dossiq:case by externeSleutel); e-mail user map from work/nextcloud-users.json; >24h split; per person-month largest-remainder rounding; B2 on every path; --since; provenance sidecar; validator on hrmq.timeEntry; OCS-APIREQUEST header; preflight refusing a load whose bulk writes skip humaniq stamping. 324 unit tests pass.
- Dry run full dump: 38,334 worklogs / 38,369 entries, 92,021.70 h Tempo vs 92,021.71 h stored, worst person-month 0.005 h. reports/humaniq-hours-load.md (totals only).
- Local stack (NC35 + MariaDB, php -S, openregister/humaniq/dossiq main; humaniq 28:70 TimeEntry, 28:67 Employee, dossiq 29:160 case): 200-entry trial read back exact and fully stamped. Needs `occ config:app:set openregister fire_events_on_bulk_writes --value=true` (else stamping skipped). SQLite cannot run the bulk upsert (MySQL syntax): use MariaDB.
- Full load started in the sandbox (~3.3 entries/s, ~3 h); may not finish inside the run. See the run-end line in heartbeat for where it got.

## Next
1. Full local load + read-back (scan hrmq.timeEntry, compare per person-month to the dry run; `validate` hours checks read hrmq.timeEntry now). Setup: cp -a /opt/nextcloud-35, MariaDB db nc/nc, install --database mysql, apps from main + ~/st/bin/composer-cloud.sh, app config above, env file with baseUrl localhost:8080 and targets 28:67 / 28:70 / 29:160 (check ids), JIRA_MIG_BULK_EVENTS_ON=1, `worklogs --resume`. Run it with nohup; ~3 h.
2. Case links: install dossiq package conduction-issues and some cases with externeSleutel to prove linking live (only cases from the issue-sync lane are real).
3. Then mark #1 ready (READY line), cutover commands in FOR-RUBEN, done file.
- 2026-12-19T17:15:02Z cx-3: full sandbox load (no --resume; --resume now pages the collection) stopped after 1,814 entries: one bulk chunk had 1 of 200 entries refused by OpenRegister ("Bulk save incomplete: 1 of 200 ... See failures"); the importer's HttpError text cuts the failures off, and replaying entries 1800-2000 afterwards saved them all, so the refused entry and reason are unknown. Next run: make HttpError keep the 'failures' list (first few), re-run the full load with nohup, read back. Also pushed to #1: unchanged-counts-as-saved, split-aware validator, paged --resume.
