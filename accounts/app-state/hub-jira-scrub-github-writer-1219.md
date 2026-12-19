# hub-jira-scrub-github-writer-1219

## 2026-12-19 cx-1 (run 1)
- Branch `feature/hub-jira-scrub-github-writer-1219` in ConductionNL/jira-migration (private).
- Built all three parts, with tests (scrubber 30, writer 17, importer incremental 12; importer suite 319 OK):
  - `scrubber/` (python -m scrubber): gitleaks default rules on stdin + generic secret rules, PEM/SSH/DER,
    classifier PII, person + client names (public targets). Salted fingerprints (`reports/.scrub-salt`, committed
    on purpose so laptop and cloud fingerprints agree). Reports: scrub-review.csv, rotation-list.md.
  - `writer/` (python -m writer): dry run default; --live needs --approved-report <sha256> which must equal the
    hash of the report rebuilt from current inputs; SQLite progress, pending before POST; held = unapproved fingerprint.
    Private route -> ConductionNL/internal-issues (repo does not exist yet: Ruben).
  - `python -m importer dump --since YYYY-MM-DD`: probe /myself, search/jql paging, comments+changelog, Tempo updatedFrom.
- Tuned on the real dump: branch names were tripping the high-entropy rule; Conduction itself is a Tempo customer
  and was being redacted as a client. Both fixed.
- Next: reviewer goes through reports/scrub-review.csv -> reports/scrub-approved.csv. The PR needs Ruben's review
  (private repo, no CI). After merge: create accounts/done/<lane> and the FOR-RUBEN commands.
- PR: ConductionNL/jira-migration#3 (non-draft). Dry run: 1604 open issues, 1196 ready, 408 held.
- 2026-12-19T17:44:54Z cx-1: jira-migration#3 merged 17:44Z. Lane DONE. The live run is Ruben's (FOR-RUBEN).
