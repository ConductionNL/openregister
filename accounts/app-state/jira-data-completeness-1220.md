# jira-data-completeness-1220

## 2026-12-20T12:21:03Z cx-7
- jira-migration#9 (feature/fidelity-matrix -> main, NON-draft, head 6628d37): 11-fidelity-matrix.md = dd-6 pass 1 (importer vs dump) + pass 2 (integriq live mapper) + cx-7 pass 3 (cases.py route of #7; the 'check' rows measured). scripts/fidelity_inventory.py -> reports/fidelity-inventory.json (counts only; 6 s on the full dump), importer/tests/test_fidelity_inventory.py 3 OK.
- cases.py (#7, branch feature/publish-target-proposal, dd-3's lane) sets NO dates (every case dated on load day), writes labels as a list property (refused by schema, PR #8), first component only, no resolution/parent/links/watchers; comments.py and attachments.py still target planniq.task, not the case.
- NEXT (step 3, fixes): (1) dates + labels/components/jira-status/jira-type as case tags in cases.py (after #7 merges, or coordinate on #7) and in integriq#4937's JiraIssueCaseMapper (via integriq-jira-tempo-sync-1220's app-state, not a fork); (2) retarget comments/attachments to the dossiq case; (3) relations; (4) changelog -> audit trail; (5) shared ADF->Markdown. Then the FOR-RUBEN report.
- Settled: issuerestriction all empty; Security/Quality 81 real values, Bron 25 real values (rest defaults); votes 0; development not needed.
