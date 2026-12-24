# Lane jira-strippenkaart-shillinq-1220: strippenkaarten (prepaid hour cards) move from Jira into shillinq

Ruben, 20 Dec 2026: strippenkaart management belongs in **shillinq**. A strippenkaart is prepaid credit: shillinq holds the purchased hours and the balance, humaniq hours draw it down, and pipelinq shows it on the client.

Repositories: ConductionNL/jira-migration (PRIVATE, main), ConductionNL/shillinq (main).

## Do
1. In the dump (`raw/`: Tempo accounts, customers, plans, issue fields, projects), find where strippenkaarten live: purchased bundles, the hours per bundle, the client, the period, and how consumption was booked. Write `10c-strippenkaart-mapping.md` in jira-migration (private).
2. shillinq: if it has no generic prepaid-credit concept, add an opsx change for one: a prepaid hours bundle per client with purchased hours, price, validity, balance, and draw-down by approved humaniq time entries linked to that client or project, with a low-balance signal. Keep it generic and drawn on a board first. If it does exist, map onto it.
3. jira-migration `importer/pipelines/strippenkaart.py`: dry run by default, a progress file, history kept (the opening balance at cutover is the remaining hours). Do a local load and read-back, with counts only in `reports/`.

Finished when the mapping, the shillinq change (merged) and the pipeline (merged) exist and the local load reads back. Then create accounts/done/jira-strippenkaart-shillinq-1220.

Rules: accounts/WORKER.md. No trailers. Kill processes by PID only. Client names and amounts stay in the private repo.
